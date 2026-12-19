# DocQuadNet-256 corner detection ported from MakeACopy (https://github.com/egdels/makeacopy),
# Copyright 2026 Christian Kierdorf, Apache License, Version 2.0.
# http://www.apache.org/licenses/LICENSE-2.0
#
# Derived from de.schliweb.makeacopy.ml.docquad.DocQuadLetterbox, .DocQuadPostprocessor
# (REFINE_5X5_QUADRATIC) and de.schliweb.makeacopy.ml.corners.DocQuadDetector; modified for this
# project: the mask head is not used, the heat-map decode is vectorised, and the product gates are
# this pipeline's own (a small sheet is refused because nothing downstream can be measured on it).
"""The corner network, used only when the heuristic sheet finder declines a phone photo.

``find_sheet`` traces the page border in the pixels, so a dim or curved sheet with no visible edge
gives it nothing and it correctly refuses to guess. DocQuadNet was trained for exactly that case: it
returns a heat-map peak per corner instead of an edge, which survives a shadowed border. The decode
here mirrors the upstream rules byte-for-byte in behaviour -- black letterbox, RGB over 255,
``(index + 0.5) * 4`` into 256-space, inverse letterbox -- because that is how the accuracy was
measured, and a different convention moves the corners by several source pixels.

Everything in this module has to work with the network absent: ``import ncnn`` happens inside the
functions and the blobs are optional files, so a server without them behaves exactly as before.
"""
import hashlib
import importlib.util
import math
import os
from pathlib import Path

import cv2
import numpy as np

SIDE = 256                # the network input is a 256 square
HEAT = 64                 # each corner head is a 64x64 logit map
MODEL_NAME = "docquadnet256_trained_opset17.ncnn"
MODEL_DIRECTORY = Path(__file__).resolve().parents[1] / "storage" / "app" / "models" / "docquad"
# The blobs are deliberately not in git. Deploy downloads them beside this directory, and these are
# the digests it has to match -- the same values the upstream assets carry in their SHA256SUMS.
PINS = {"param": "540f94262c5f7602570217cf170e4ebb0bf92aa13ed2c2931e9399f4febed64c",
        "bin": "e48a54ab5d9ca1a2b4f23aa1f2b56b2480c3bb19caa036e02e1d7d0413b41c0a"}
MIN_CONFIDENCE = 0.5      # the weakest corner must be more likely than not
MIN_AREA_SHARE = 0.10     # below a tenth of the frame there is no page to rectify
OUTSIDE_TOLERANCE = 0.25  # upstream: a corner may sit a quarter of a frame past the border
_THREAD_LIMIT = 1         # the enhancement worker is single-threaded by contract

_ENGINE = {}


def paths():
    """The two blob paths, overridable so a deployment can keep them off the code checkout."""
    directory = Path(os.environ.get("DOCUMENT_QUAD_MODEL_DIR") or MODEL_DIRECTORY)
    return tuple(directory / f"{MODEL_NAME}.{suffix}" for suffix in ("param", "bin"))


def verify(candidates):
    """True only when both blobs exist and match the pinned digests, so a truncated download is refused."""
    for name, path in zip(PINS, candidates):
        if not path.is_file():
            return False
        if hashlib.sha256(path.read_bytes()).hexdigest() != PINS[name]:
            return False
    return True


def build(candidates, threads=_THREAD_LIMIT):
    """The loaded net, or None. ncnn is imported here so its absence never breaks the module."""
    try:
        import ncnn
    except Exception:
        return None
    try:
        net = ncnn.Net()
        net.opt.num_threads = threads
        net.opt.lightmode = True
        net.load_param(str(candidates[0]))
        net.load_model(str(candidates[1]))
    except Exception:
        return None
    return net


def engine():
    """The process-wide net; loading costs tens of milliseconds and the worker runs one page at a time."""
    if "net" not in _ENGINE:
        _ENGINE["net"] = build(paths()) if verify(paths()) else None
    return _ENGINE["net"]


def usable():
    """Whether a real inference is possible, for callers that would rather skip than be told no."""
    if importlib.util.find_spec("ncnn") is None:
        return False
    return verify(paths())


def placement(width, height):
    """The letterbox mapping: float scale plus the integral offsets the resized page is pasted at."""
    scale = min(SIDE / float(width), SIDE / float(height))
    new_width, new_height = max(1, int(round(width * scale))), max(1, int(round(height * scale)))
    return scale, ((SIDE - new_width) // 2, (SIDE - new_height) // 2)


def letterbox(rgb):
    """The network's view of ``rgb``: centred on black, which is the padding colour it was trained on."""
    height, width = rgb.shape[:2]
    scale, (left, top) = placement(width, height)
    new_width, new_height = max(1, int(round(width * scale))), max(1, int(round(height * scale)))
    canvas = np.zeros((SIDE, SIDE, 3), np.uint8)
    canvas[top:top + new_height, left:left + new_width] = cv2.resize(
        rgb, (new_width, new_height), interpolation=cv2.INTER_LINEAR)
    return canvas, scale, (left, top)


def heatmaps(rgb):
    """The four corner logit maps for ``rgb`` as ``(4, 64, 64)``, or None without a working engine."""
    net = engine()
    if net is None:
        return None
    canvas, _, _ = letterbox(rgb)
    try:
        import ncnn
        mat = ncnn.Mat.from_pixels(canvas, ncnn.Mat.PixelType.PIXEL_RGB, SIDE, SIDE)
        mat.substract_mean_normalize([0.0, 0.0, 0.0], [1 / 255.0] * 3)
        extractor = net.create_extractor()
        extractor.input("in0", mat)
        code, out = extractor.extract("out0")
        array = out.numpy()
    except Exception:
        return None
    if code != 0:
        return None
    return array.reshape(4, HEAT, HEAT) if array.ndim == 3 else np.moveaxis(array, 2, 0)


def refine(heatmap):
    """Peak position in heat-map space: a 1D parabolic fit per axis, else a 5x5 softmax centroid."""
    index = int(np.argmax(heatmap))
    y, x = divmod(index, heatmap.shape[1])
    value = float(heatmap[y, x])
    offsets, fitted = [], []
    for position, size, line in ((x, heatmap.shape[1], heatmap[y]),
                                 (y, heatmap.shape[0], heatmap[:, x])):
        delta, parabolic = 0.0, False
        if 0 < position < size - 1:
            left, centre, right = (float(line[position - 1]), float(line[position]),
                                   float(line[position + 1]))
            denominator = left - 2.0 * centre + right
            if denominator < -1e-12:
                delta = min(0.5, max(-0.5, 0.5 * (left - right) / denominator))
                parabolic = True
        offsets.append(delta)
        fitted.append(parabolic)
    if any(fitted):
        return x + 0.5 + offsets[0], y + 0.5 + offsets[1], value
    columns = slice(max(0, x - 2), min(heatmap.shape[1], x + 3))
    rows = slice(max(0, y - 2), min(heatmap.shape[0], y + 3))
    window = heatmap[rows, columns]
    weights = np.exp(window - float(window.max()))
    total = float(weights.sum())
    if not total or not math.isfinite(total):
        return x + 0.5, y + 0.5, value
    grid_x, grid_y = np.meshgrid(np.arange(columns.start, columns.stop, dtype=np.float64),
                                 np.arange(rows.start, rows.stop, dtype=np.float64))
    return (float((weights * (grid_x + 0.5)).sum()) / total,
            float((weights * (grid_y + 0.5)).sum()) / total, value)


def decode(maps):
    """The four refined peaks in model order (TL, TR, BR, BL) and the weakest corner confidence."""
    refined = [refine(heatmap) for heatmap in maps]
    points = np.array([(x, y) for x, y, _ in refined], np.float32)
    confidence = min(1.0 / (1.0 + math.exp(-value)) for _, _, value in refined)
    return points, confidence


def is_convex(quad):
    """Strictly convex and traversed TL->TR->BR->BL: clockwise once y grows downwards."""
    quad = np.asarray(quad, np.float64)
    edges = np.roll(quad, -1, axis=0) - quad
    following = np.roll(edges, -1, axis=0)
    cross = edges[:, 0] * following[:, 1] - edges[:, 1] * following[:, 0]
    return bool(np.all(np.isfinite(cross)) and np.all(cross > 0.0))


def valid(quad, width, height):
    """Upstream's plausibility check: finite, near the frame, and a non-degenerate quadrilateral."""
    quad = np.asarray(quad, np.float64)
    if quad.shape != (4, 2) or not np.all(np.isfinite(quad)):
        return False
    if np.any(quad[:, 0] < -width * OUTSIDE_TOLERANCE) or np.any(quad[:, 0] > width * (1 + OUTSIDE_TOLERANCE)):
        return False
    if np.any(quad[:, 1] < -height * OUTSIDE_TOLERANCE) or np.any(quad[:, 1] > height * (1 + OUTSIDE_TOLERANCE)):
        return False
    return is_convex(quad)


def area(quad):
    """Shoelace magnitude of a simple quadrilateral."""
    points = np.asarray(quad, np.float64)
    forward = points[:, 0] * np.roll(points, -1, axis=0)[:, 1]
    backward = points[:, 1] * np.roll(points, -1, axis=0)[:, 0]
    return abs(float(forward.sum() - backward.sum())) / 2.0


def quad(rgb, maps):
    """The page quad in image coordinates, or the reason this detection must not be used."""
    height, width = rgb.shape[:2]
    scale, (left, top) = placement(width, height)
    points, confidence = decode(maps)
    answer = np.stack([(points[:, 0] * 4.0 - left) / scale,
                       (points[:, 1] * 4.0 - top) / scale], axis=1)
    if confidence < MIN_CONFIDENCE:
        return None, {"confidence": confidence, "reason": "low_confidence"}
    if not valid(answer, width, height):
        return None, {"confidence": confidence, "reason": "invalid_quad"}
    if area(answer) < MIN_AREA_SHARE * width * height:
        return None, {"confidence": confidence, "reason": "sheet_too_small"}
    return answer.astype(np.float32), {"confidence": confidence}


def detect(rgb):
    """One pass of the network over ``rgb``: a quad, or the reason there is not one."""
    maps = heatmaps(rgb)
    if maps is None:
        return None, {"reason": "engine_unavailable"}
    return quad(rgb, maps)
