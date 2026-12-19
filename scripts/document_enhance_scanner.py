# Scanner-grade raster stages for document-enhance.py, ported to NumPy/OpenCV from
# MakeACopy (https://github.com/egdels/makeacopy), Copyright 2026 Christian Kierdorf,
# Apache License, Version 2.0. http://www.apache.org/licenses/LICENSE-2.0
#
# Derived from de.schliweb.makeacopy.utils.image.raster.Enhance,
# de.schliweb.makeacopy.utils.image.ImageOps (auto dewarp estimation) and
# de.schliweb.makeacopy.utils.image.DewarpModel; modified for this project: integer
# luma and the Otsu/threshold helpers are vectorized, the mesh renderer is replaced by
# cv2.resize/cvx2.remap, and the straightness gate is expressed relative to page size.
"""The "Enhanced" scanner look and the cylindrical page-flattening that precedes it.

whiten_paper lifts the paper to white per block, which also removes shadows and colour
casts; blacken_ink stretches the darkest ink to black through a tone curve; unsharp
tightens the luma. estimate_edge_profiles traces the two horizontal page edges of a quad
and dewarp resamples the ruled surface between them onto a rectangle, so a page that
bulges in the middle of a phone photo comes out straight instead of trapezoidal.
"""
import math

import cv2
import numpy as np

# --- Enhance.java ---------------------------------------------------------------
BLOCKS = 40                 # blocks per long axis for the paper estimate
MIN_BLOCK = 16              # never analyse a block smaller than this
PAPER_SHARE = 0.25          # brightest share of a block that counts as its paper
PAPER_MIN = 0.7             # a block is paper at this share of the typical block luma
# MakeACopy trusts a textureless block down to a third of the typical block luma. That is too
# generous for this pipeline: a printed grey card, a redaction box or a stamp panel is textureless
# too, sits at well under half the paper, and would be read as shaded paper and bleached. Mild
# fold and corner shading stays above this share, so only a deep grey block keeps its own tone.
SHADOW_MIN = 0.55
# Shading and a printed grey area both look like a flat block of mid luma, and trusting the second
# one as a white point erases it. The two separate over an area rather than a block: light falls off
# continuously, so a shaded region spans a range of block values, while an inked panel, a stamp field
# or a security tint sits at one value from edge to edge.
SHADOW_SPREAD = 0.12
FLAT = 6.0                  # block luma within this of its median is textureless
PAPER_LIFT = 1.05           # paper is lifted past white so it clips
MAX_GAIN = 3.0              # cap on any per-channel lift
BLACK_SHARE = 0.005         # share of pixels allowed below the ink floor
MAX_BLACK = 64              # cap on that ink floor
INK = 0.6                   # how far mid tones are pulled towards the ink
KERNEL = np.array([1, 6, 15, 20, 15, 6, 1], np.float32) / 64.0
AMOUNT = 0.8                # unsharp strength
THRESHOLD = 3               # luma steps below this are not edges
CHANGED = 0.5               # mean step that counts as an operation having done something

# --- ImageOps.java dewarp estimation -------------------------------------------
ESTIMATE_MAX_EDGE = 1600    # analysis is capped here; curvature is scale invariant
ESTIMATE_WIDTH = 600        # width of the rectified band the edges are traced in
ESTIMATE_BINS = 32          # column samples of the paper envelope
ESTIMATE_MIN_BINS = 10      # fewer traced bins than this is not an estimate
ESTIMATE_EXPAND_FRAC = 0.18  # quad extension that keeps a bulging edge visible
ESTIMATE_MAX_OFFSET = 0.2   # chord-normalized offset ceiling
ESTIMATE_SATURATED = 0.3    # share of bins still at the band edge before we give up
PROFILE_SAMPLES = 33        # matches the remap grid so the traced shape survives

# --- ImageOps.java dewarp remesh ------------------------------------------------
STRAIGHT_TOLERANCE_PX = 1.5  # MakeACopy measures this on a screen-sized bitmap
STRAIGHT_TOLERANCE_FRAC = 0.0015
ARC_SAMPLES = 128
GRID = 33
EDGE_INSET = 0.012          # do not sample the ragged page edge or the desk behind it


def luma(rgb):
    """Rec. 601 luma as integers, the same weights Enhance.java uses."""
    plane = rgb.astype(np.uint16)
    return (77 * plane[..., 0] + 150 * plane[..., 1] + 29 * plane[..., 2]) >> 8


def whiten_paper(rgb):
    """Lift every block's paper to white, filling shadowed blocks from their neighbours."""
    height, width = rgb.shape[:2]
    size = max(MIN_BLOCK, -(-max(width, height) // BLOCKS))
    columns, rows = -(-width // size), -(-height // size)
    plane = luma(rgb)
    channels = rgb.astype(np.float32)
    paper = np.zeros((3, columns * rows), np.float32)
    lumas = np.zeros(columns * rows, np.float32)
    flat = np.zeros(columns * rows, bool)
    for y in range(rows):
        y0, y1 = y * size, min(height, (y + 1) * size)
        for x in range(columns):
            x0, x1 = x * size, min(width, (x + 1) * size)
            block = plane[y0:y1, x0:x1]
            histogram = np.bincount(block.ravel(), minlength=256)
            count = block.size
            median = int(np.searchsorted(histogram.cumsum(), (count + 1) // 2))
            tail = histogram[::-1].cumsum()
            cut = 255 - int(np.searchsorted(tail, count * PAPER_SHARE))
            index = y * columns + x
            inside = block >= cut
            for channel in range(3):
                paper[channel, index] = channels[y0:y1, x0:x1, channel][inside].mean()
            lumas[index] = (77 * round(paper[0, index]) + 150 * round(paper[1, index])
                            + 29 * round(paper[2, index])) >> 8
            flat[index] = lumas[index] - median <= FLAT
    typical = float(np.sort(lumas)[lumas.size // 2])
    bright = lumas >= typical * PAPER_MIN
    candidates = flat & (lumas >= typical * SHADOW_MIN) & ~bright
    valid = bright | _shaded_region(candidates, lumas, columns, rows, typical)
    _fill_from_neighbours(paper, valid, columns, rows, typical)
    for channel in range(3):
        grid = paper[channel].reshape(rows, columns)
        paper[channel] = _box_blur(_box_blur(grid, columns, rows), columns, rows).ravel()
    gains = np.clip(PAPER_LIFT * 255 / np.maximum(paper, 1.0), 1.0, MAX_GAIN)
    lifted = channels.copy()
    for channel in range(3):
        field = cv2.resize(gains[channel].reshape(rows, columns), (width, height),
                           interpolation=cv2.INTER_LINEAR)
        lifted[..., channel] *= field
    return np.clip(np.rint(lifted), 0, 255).astype(np.uint8)


def blacken_ink(rgb):
    """Stretch the darkest tones to black and pull mid tones down towards them."""
    plane = luma(rgb)
    histogram = np.bincount(plane.ravel(), minlength=256)
    target = plane.size * BLACK_SHARE
    black = min(int(np.searchsorted(histogram.cumsum(), target, side="right")), 255)
    ink = min(black, MAX_BLACK)
    steps = np.maximum(0, np.arange(256) - ink) / float(255 - ink)
    curve = np.clip(np.rint(255.0 * (steps - INK * steps * (1 - steps) ** 2)), 0, 255)
    return cv2.LUT(rgb, curve.astype(np.uint8))


def unsharp(rgb):
    """Add the luma's 7-tap binomial detail back onto all three channels equally."""
    plane = luma(rgb).astype(np.float32)
    blurred = np.rint(cv2.filter2D(plane, -1, KERNEL.reshape(1, -1),
                                   borderType=cv2.BORDER_REPLICATE))
    blurred = np.rint(cv2.filter2D(blurred, -1, KERNEL.reshape(-1, 1),
                                   borderType=cv2.BORDER_REPLICATE))
    difference = plane - blurred
    detail = np.where(np.abs(difference) >= THRESHOLD, np.rint(AMOUNT * difference), 0.0)
    return np.clip(np.rint(rgb.astype(np.float32) + detail[..., None]), 0, 255).astype(np.uint8)


def enhance_document(rgb):
    """The full "Enhanced" chain, naming only the stages that measurably changed the page."""
    operations = []
    work = rgb
    for name, stage in (("paper_lift", whiten_paper), ("ink_curve", blacken_ink),
                        ("unsharp", unsharp)):
        candidate = stage(work)
        if _changed(candidate, work):
            work = candidate
            operations.append(name)
    return work, operations


def estimate_edge_profiles(rgb, quad):
    """Trace the top and bottom page edges of ``quad`` into chord-normalized offset profiles.

    Returns ``(top, bottom)``, either entry ``None`` when that edge is hidden, or ``None``
    overall when no reliable envelope exists. Offsets follow the model convention: a
    fraction of the edge chord, positive along the chord direction rotated by +90 degrees,
    so a page edge bulging downward into the frame is positive.
    """
    quad = np.asarray(quad, np.float32).reshape(4, 2)
    height, width = rgb.shape[:2]
    scale = min(1.0, ESTIMATE_MAX_EDGE / float(max(width, height)))
    if scale < 1.0:
        rgb = cv2.resize(rgb, (max(1, int(round(width * scale))), max(1, int(round(height * scale)))),
                         interpolation=cv2.INTER_AREA)
        quad = quad * np.float32(scale)
    top_width = math.hypot(*(quad[1] - quad[0]))
    bottom_width = math.hypot(*(quad[2] - quad[3]))
    left_height = math.hypot(*(quad[3] - quad[0]))
    right_height = math.hypot(*(quad[2] - quad[1]))
    average_width = 0.5 * (top_width + bottom_width)
    average_height = 0.5 * (left_height + right_height)
    if average_width < 8 or average_height < 8:
        return None
    band_width = ESTIMATE_WIDTH
    band_height = int(np.clip(round(band_width * average_height / average_width), 80, 1200))
    extension = int(round(band_height * ESTIMATE_EXPAND_FRAC))
    extended = band_height + 2 * extension
    # The curved edge typically bulges outside its chord, so rectify a taller band than the
    # quad itself or the trace stops at the chord and reports a straight page.
    left = (quad[3] - quad[0]) / left_height
    right = (quad[2] - quad[1]) / right_height
    band = np.float32([quad[0] - left * ESTIMATE_EXPAND_FRAC * left_height,
                       quad[1] - right * ESTIMATE_EXPAND_FRAC * right_height,
                       quad[2] + right * ESTIMATE_EXPAND_FRAC * right_height,
                       quad[3] + left * ESTIMATE_EXPAND_FRAC * left_height])
    points = np.float32([[0, 0], [band_width, 0], [band_width, extended], [0, extended]])
    # OpenCV warps with a destination-to-source matrix, so the band is rectified with the
    # image-to-band map and the traced envelope is carried back with its inverse.
    to_band = cv2.getPerspectiveTransform(band, points)
    to_image = cv2.getPerspectiveTransform(points, band)
    strip = cv2.warpPerspective(rgb, to_band, (band_width, extended), flags=cv2.INTER_LINEAR,
                                borderMode=cv2.BORDER_REPLICATE)
    plane = np.rint(cv2.cvtColor(strip, cv2.COLOR_RGB2GRAY).astype(np.float32))
    plane = cv2.GaussianBlur(plane, (3, 3), 0, borderType=cv2.BORDER_REFLECT_101)
    threshold = _otsu(plane)
    width_bin, margin = band_width // ESTIMATE_BINS, band_width // 20
    top_points, bottom_points = [], []
    top_saturated = bottom_saturated = 0
    for index in range(ESTIMATE_BINS):
        x0, x1 = index * width_bin, min(band_width, (index + 1) * width_bin)
        if x1 <= margin or x0 >= band_width - margin:
            continue
        x0, x1 = max(x0, margin), min(x1, band_width - margin)
        if x1 <= x0:
            continue
        profile = plane[:, x0:x1].mean(axis=1)
        bright = profile >= threshold
        if not bright.any():
            continue
        first = int(np.argmax(bright))
        last = int(bright.size - 1 - np.argmax(bright[::-1]))
        if last <= first:
            continue
        center = 0.5 * (x0 + x1)
        top_points.append((center, _subpixel(profile, first, threshold, True)))
        bottom_points.append((center, _subpixel(profile, last, threshold, False)))
        top_saturated += first <= 1
        bottom_saturated += last >= extended - 2
    if len(top_points) < ESTIMATE_MIN_BINS:
        return None
    limit = len(top_points) * ESTIMATE_SATURATED
    traced = np.float32([top_points, bottom_points])[:, :, None, :]
    envelope = np.vstack([cv2.perspectiveTransform(traced[index], to_image)
                          for index in range(2)]).reshape(-1, 2)
    top = None if top_saturated > limit else _fit_edge(envelope[:len(top_points)], quad[0], quad[1])
    bottom = None if bottom_saturated > limit else _fit_edge(envelope[len(top_points):],
                                                             quad[3], quad[2])
    if top is None and bottom is None:
        return None
    return top, bottom


def dewarp(rgb, quad, profiles, max_side):
    """Resample the ruled surface between the traced edges onto an upright rectangle."""
    if profiles is None or rgb.size == 0:
        return None
    quad = np.asarray(quad, np.float32).reshape(4, 2)
    top, bottom = profiles
    sides = np.linalg.norm(np.roll(quad, -1, axis=0) - quad, axis=1)
    chords = (sides[0], sides[2])
    tolerance = max(STRAIGHT_TOLERANCE_PX, STRAIGHT_TOLERANCE_FRAC * max(chords))
    sagitta = max(_mid_sagitta(top, chords[0]), _mid_sagitta(bottom, chords[1]))
    if sagitta < tolerance:
        return None
    height, width = rgb.shape[:2]
    out_width, out_height = _bounded(math.ceil(0.5 * (chords[0] + chords[1])),
                                     math.ceil(0.5 * (sides[1] + sides[3])), max_side)
    parameters = np.linspace(0.0, 1.0, GRID)
    axis = EDGE_INSET + (1.0 - 2.0 * EDGE_INSET) * parameters
    top_curve = _curve(quad[0], quad[1], top)
    bottom_curve = _curve(quad[3], quad[2], bottom)
    upper = top_curve(_arc_lookup(top_curve, axis))
    lower = bottom_curve(_arc_lookup(bottom_curve, axis))
    weight = axis[:, None]
    grid_x = (1 - weight) * upper[None, :, 0] + weight * lower[None, :, 0]
    grid_y = (1 - weight) * upper[None, :, 1] + weight * lower[None, :, 1]
    size = (out_width, out_height)
    map_x = cv2.resize(grid_x.astype(np.float32), size, interpolation=cv2.INTER_LINEAR)
    map_y = cv2.resize(grid_y.astype(np.float32), size, interpolation=cv2.INTER_LINEAR)
    return cv2.remap(rgb, map_x, map_y, cv2.INTER_LINEAR, borderMode=cv2.BORDER_REPLICATE)


def _changed(after, before):
    return float(np.mean(np.abs(after.astype(np.int16) - before.astype(np.int16)))) > CHANGED


def _bounded(width, height, max_side):
    scale = min(1.0, max_side / float(max(width, height)))
    return max(1, int(width * scale)), max(1, int(height * scale))


def _neighbour_mean(values, mask, columns, rows):
    """Sum and count of the masked 3x3 neighbourhood, ignoring anything past the grid border."""
    padded = np.zeros((rows + 2, columns + 2), np.float32)
    counted = np.zeros((rows + 2, columns + 2), np.float32)
    padded[1:-1, 1:-1] = values.reshape(rows, columns) * mask.reshape(rows, columns)
    counted[1:-1, 1:-1] = mask.reshape(rows, columns)
    total = np.zeros((rows, columns), np.float32)
    count = np.zeros((rows, columns), np.float32)
    for dy in (-1, 0, 1):
        for dx in (-1, 0, 1):
            total += padded[1 + dy:1 + dy + rows, 1 + dx:1 + dx + columns]
            count += counted[1 + dy:1 + dy + rows, 1 + dx:1 + dx + columns]
    return total, count


def _shaded_region(candidates, lumas, columns, rows, typical):
    """Keep the flat mid-luma blocks that belong to a grey area out of the paper estimate.

    Decided per connected region so a printed panel keeps its tone right up to its own border
    instead of leaving a bleached rim around a grey core.
    """
    if not candidates.any():
        return np.zeros(lumas.size, bool)
    count, labels = cv2.connectedComponents(candidates.reshape(rows, columns).astype(np.uint8),
                                            connectivity=8)
    lowest = np.full(count, np.inf, np.float32)
    highest = np.full(count, -np.inf, np.float32)
    np.minimum.at(lowest, labels.ravel(), lumas)
    np.maximum.at(highest, labels.ravel(), lumas)
    return candidates & ((highest - lowest) >= typical * SHADOW_SPREAD)[labels.ravel()]


def _fill_from_neighbours(paper, valid, columns, rows, typical):
    """Give shadowed and content blocks the paper level of the page around them.

    A block of photo or dark desk is deliberately not trusted to set its own white point:
    it inherits one, so it keeps its tone while the paper beside it is lifted.
    """
    if not valid.any():
        paper[:] = typical
        return
    remaining = ~valid
    while remaining.any():
        _, count = _neighbour_mean(np.ones(rows * columns, np.float32), valid, columns, rows)
        count = count.ravel()
        newly = remaining & (count > 0)
        if not newly.any():
            paper[:, remaining] = typical
            return
        reach = np.maximum(count, 1.0)
        for channel in range(3):
            total, _ = _neighbour_mean(paper[channel], valid, columns, rows)
            paper[channel] = np.where(newly, total.ravel() / reach, paper[channel])
        valid = valid | newly
        remaining &= ~newly


def _box_blur(grid, columns, rows):
    total, count = _neighbour_mean(grid.ravel(), np.ones(rows * columns, bool), columns, rows)
    return total / np.maximum(count, 1.0)


def _otsu(plane):
    """Otsu threshold of an 8-bit plane, keeping the lowest winner on a tie."""
    histogram = np.bincount(np.clip(np.rint(plane), 0, 255).astype(np.int64).ravel(), minlength=256)
    total = histogram.sum()
    below = np.cumsum(histogram)
    weighted = np.cumsum(histogram * np.arange(256))
    above = total - below
    candidates = np.flatnonzero((below > 0) & (above > 0))
    if not candidates.size:
        return 128
    mean_below = weighted[candidates] / below[candidates]
    mean_above = (weighted[-1] - weighted[candidates]) / above[candidates]
    score = below[candidates] * above[candidates] * (mean_below - mean_above) ** 2
    return int(candidates[int(np.argmax(score))])


def _subpixel(profile, index, threshold, top):
    neighbour = index - 1 if top else index + 1
    if neighbour < 0 or neighbour >= profile.size:
        return float(index)
    inside, outside = float(profile[index]), float(profile[neighbour])
    if inside == outside:
        return float(index)
    return neighbour + (threshold - outside) / (inside - outside) * (index - neighbour)


def _fit_edge(points, start, stop):
    """Least-squares fit of off(u) = u(1-u)(c0 + c1*u + c2*u^2), which vanishes at corners."""
    if points is None or len(points) < 5:
        return None
    chord = stop - start
    length = float(np.hypot(*chord))
    if length < 1e-9:
        return None
    direction = chord / length
    normal = np.array([-direction[1], direction[0]])
    offsets = points - start
    parameter = offsets @ direction / length
    value = offsets @ normal / length
    basis = np.stack([parameter * (1 - parameter), parameter ** 2 * (1 - parameter),
                      parameter ** 3 * (1 - parameter)], axis=1)
    try:
        coefficients, *_ = np.linalg.lstsq(basis, value, rcond=1e-12)
    except np.linalg.LinAlgError:
        return None
    if not np.all(np.isfinite(coefficients)):
        return None
    steps = np.linspace(0.0, 1.0, PROFILE_SAMPLES)
    fitted = steps * (1 - steps) * (coefficients[0] + coefficients[1] * steps
                                    + coefficients[2] * steps ** 2)
    return np.clip(fitted, -ESTIMATE_MAX_OFFSET, ESTIMATE_MAX_OFFSET)


def _curve(start, stop, profile):
    """Edge curve as a function of the chord parameter: straight, or the traced envelope."""
    chord = stop - start
    length = float(np.hypot(*chord))
    normal = np.array([-chord[1], chord[0]]) / length if length > 1e-9 else np.zeros(2)

    def sample(parameter):
        parameter = np.asarray(parameter, np.float64)
        point = start[None, :] + parameter[:, None] * chord[None, :]
        if profile is None or length < 1e-9:
            return point
        steps = np.linspace(0.0, 1.0, len(profile))
        offset = np.interp(parameter, steps, profile) * length
        return point + offset[:, None] * normal[None, :]

    return sample


def _arc_lookup(curve, axis):
    """Reparameterize a curve by arc length so text does not slide sideways mid-page."""
    steps = np.linspace(0.0, 1.0, ARC_SAMPLES)
    points = curve(steps)
    segments = np.linalg.norm(np.diff(points, axis=0), axis=1)
    total = segments.sum()
    if total <= 1e-9:
        return np.asarray(axis, np.float64)
    distance = np.concatenate([[0.0], np.cumsum(segments)]) / total
    return np.interp(axis, distance, steps)


def _mid_sagitta(profile, chord):
    if profile is None:
        return 0.0
    return abs(float(profile[len(profile) // 2])) * chord
