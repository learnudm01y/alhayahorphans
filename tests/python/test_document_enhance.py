import contextlib
import hashlib
import importlib.util
import io
import json
import math
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest import mock

SCRIPT = Path(__file__).resolve().parents[2] / "scripts" / "document-enhance.py"
SPEC = importlib.util.spec_from_file_location("document_enhance", SCRIPT)
doc = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(doc)
AVAILABLE = doc.DEPENDENCIES_AVAILABLE
if AVAILABLE:
    import cv2
    import numpy as np
    from PIL import Image


class ContractTests(unittest.TestCase):
    def test_invalid_arguments_are_one_private_json_object(self):
        output = io.StringIO()
        with contextlib.redirect_stdout(output):
            code = doc.main(["--input", "private-person-path", "--unexpected"])
        self.assertEqual(code, 1)
        self.assertEqual(json.loads(output.getvalue()), {"status": "failed", "reason": "invalid_arguments"})
        self.assertEqual(len(output.getvalue().splitlines()), 1)

    def test_missing_dependencies_have_structured_failure(self):
        output = io.StringIO()
        with mock.patch.object(doc, "DEPENDENCIES_AVAILABLE", False), contextlib.redirect_stdout(output):
            code = doc.main(["--input", str(SCRIPT), "--output", str(SCRIPT.with_suffix(".jpg"))])
        self.assertEqual(code, 1)
        self.assertEqual(json.loads(output.getvalue()), {"status": "failed", "reason": "missing_dependencies"})

    def test_cli_failure_is_json_without_traceback_or_paths(self):
        result = subprocess.run([sys.executable, "-B", str(SCRIPT), "--unknown", "sensitive-name"],
                                capture_output=True, text=True, timeout=15, check=False)
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(json.loads(result.stdout), {"status": "failed", "reason": "invalid_arguments"})
        self.assertNotIn("sensitive-name", result.stdout + result.stderr)
        self.assertNotIn("Traceback", result.stderr)


@unittest.skipUnless(AVAILABLE, "OpenCV, NumPy and Pillow are required; no dependencies are installed by tests")
class DocumentTests(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.root = Path(self.directory.name).resolve()
        self.source = self.root / "private-original.png"
        self.output = self.root / "derivative.jpg"

    def tearDown(self):
        self.directory.cleanup()

    @staticmethod
    def page():
        image = np.full((1000, 780, 3), 248, np.uint8)
        for y in range(150, 820, 48):
            cv2.putText(image, "REGISTRATION DOCUMENT 0123456789", (65, y),
                        cv2.FONT_HERSHEY_SIMPLEX, 0.70, (32, 32, 32), 1, cv2.LINE_AA)
        cv2.putText(image, "FAINT TEXT 0123456789", (65, 870),
                    cv2.FONT_HERSHEY_SIMPLEX, 0.70, (185, 185, 185), 1, cv2.LINE_AA)
        return image

    @classmethod
    def shadow_page(cls):
        page = cls.page().astype(np.float32)
        gradient = np.linspace(0.72, 1.0, page.shape[1], dtype=np.float32)
        return np.rint(page * gradient[None, :, None]).astype(np.uint8)

    def save(self, rgb, **kwargs):
        Image.fromarray(rgb).save(self.source, **kwargs)
        return hashlib.sha256(self.source.read_bytes()).digest()

    def process(self, rgb, osd=(0, None), **kwargs):
        digest = self.save(rgb)
        with mock.patch.object(doc, "osd_rotation", return_value=osd):
            result = doc.enhance(self.source, self.output, **kwargs)
        self.assertEqual(digest, hashlib.sha256(self.source.read_bytes()).digest())
        self.assertEqual(set(result), {"status", "reason", "operations", "warnings", "width", "height"})
        self.assertNotIn(str(self.root), json.dumps(result))
        self.assertNotIn("private-original", json.dumps(result))
        return result

    def output_array(self):
        with Image.open(self.output) as image:
            self.assertEqual(image.format, "JPEG")
            return np.array(image.convert("RGB"))

    def test_encoded_enhancement_respects_cropped_file_limit(self):
        image = np.random.default_rng(123).integers(0, 256, (1800, 1400, 3), dtype=np.uint8)
        data, size, _, _ = doc.encode_jpeg(image, 3200)
        self.assertLessEqual(len(data), 250 * 1024)
        self.assertGreaterEqual(min(size), 420)

    def test_shadow_is_reduced_without_erasing_faint_text(self):
        before = self.shadow_page()
        result = self.process(before, osd=(0, "osd_unavailable"))
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("illumination_normalization", result["operations"])
        self.assertIn("osd_unavailable", result["warnings"])
        after = self.output_array()
        before_range = np.ptp(np.percentile(before[25, :, 0], [10, 90]))
        after_range = np.ptp(np.percentile(after[25, :, 0], [10, 90]))
        self.assertLess(after_range, before_range * 0.85)
        faint = self.page()[845:875, :, 0] < 210
        before_background = np.broadcast_to(before[830, :, 0], faint.shape)
        after_background = np.broadcast_to(after[830, :, 0], faint.shape)
        before_contrast = np.mean(before_background[faint] - before[845:875, :, 0][faint].astype(float))
        after_contrast = np.mean(after_background[faint] - after[845:875, :, 0][faint].astype(float))
        self.assertGreater(before_contrast, 15)
        self.assertGreater(after_contrast, before_contrast * 0.8)
        self.assertLessEqual(self.output.stat().st_size, 5_000_000)

    @classmethod
    def dim_page(cls, factor=0.35):
        """A whole page under-exposed to a third of paper white, as a bad phone flash gives it."""
        return np.rint(cls.page().astype(np.float32) * factor).astype(np.uint8)

    @classmethod
    def desk_photo(cls, background=130, seed=5):
        canvas = np.full((1250, 1000, 3), background, np.uint8)
        canvas = np.clip(canvas + np.random.default_rng(seed).integers(-7, 8, canvas.shape),
                         0, 255).astype(np.uint8)
        canvas[125:1125, 110:890] = cls.page()
        return np.clip(canvas.astype(np.float32) * 0.52 + np.array([0, 3, 10], np.float32),
                       0, 255).astype(np.uint8)

    def test_low_light_photo_on_a_desk_is_cropped_and_whitened(self):
        photo = self.desk_photo()
        self.assertEqual(doc.find_sheet(photo, doc.text_evidence(photo)), (None, False))
        result = self.process(photo)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("perspective", result["operations"])
        self.assertIn("illumination_normalization", result["operations"])
        self.assertIn("paper_whitening", result["operations"])
        gray = self.output_array().mean(axis=2)
        self.assertGreaterEqual(float(np.percentile(gray, 90)), 250)
        self.assertAlmostEqual(result["height"] / result["width"], 1000 / 780, delta=0.06)

    def test_dim_scan_without_a_sheet_edge_is_whitened_in_place(self):
        dim = np.clip(self.page().astype(np.float32) * 0.55 + np.array([0, 2, 8], np.float32),
                      0, 255).astype(np.uint8)
        result = self.process(dim)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("illumination_normalization", result["operations"])
        self.assertIn("paper_whitening", result["operations"])
        self.assertNotIn("perspective", result["operations"])
        after = self.output_array()
        gray = after.mean(axis=2)
        self.assertGreaterEqual(float(np.percentile(gray, 90)), 250)
        paper = after[30:80, 100:650].reshape(-1, 3)
        self.assertLess(float(np.ptp(np.median(paper, axis=0))), 6)

    @classmethod
    def warm_cast_photo(cls):
        """A dim phone capture whose paper carries a strong orange cast.

        The channel scales reproduce the measured paper of the real capture
        (170, 145, 113) so the fixture sits inside the dim-paper window.
        """
        page = cls.page().astype(np.float32) * np.array([0.685, 0.585, 0.456], np.float32)
        return np.clip(page, 0, 255).astype(np.uint8)

    @classmethod
    def folded_warm_cast_photo(cls):
        """The warm capture again, but with a broad vertical fold and a dark corner.

        Both are shading rather than ink: the fold is ~55 L under the paper beside it and
        ~55 px wide, so the 15px closing cannot bridge it the way it bridges a stroke. That
        asymmetry is the only thing separating it from faint text at the same depth.
        """
        rgb = cls.warm_cast_photo().astype(np.float32)
        h, w = rgb.shape[:2]
        xs = np.linspace(0, 1, w, dtype=np.float32)
        fold = np.exp(-((xs - 0.36) / 0.035) ** 2)
        ys, xx = np.mgrid[0:h, 0:w].astype(np.float32)
        corner = np.clip(1 - np.hypot(xx / w, ys / h - 1) / 0.5, 0, 1) ** 2
        shade = 1 - 0.22 * fold[None, :, None] - 0.26 * corner[:, :, None]
        return np.clip(rgb * shade, 0, 255).astype(np.uint8)

    def test_warm_cast_photo_is_neutralised_then_whitened(self):
        photo = self.warm_cast_photo()
        self.assertLess(float(doc.paper_pixels(photo).mean()), 0.08)
        result = self.process(photo)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("cast_removal", result["operations"])
        self.assertIn("paper_whitening", result["operations"])
        after = self.output_array()
        gray = after.mean(axis=2)
        self.assertGreaterEqual(float(np.percentile(gray, 90)), 250)
        paper = after[30:80, 100:650].reshape(-1, 3)
        self.assertLess(float(np.ptp(np.median(paper, axis=0))), 8)
        strokes = after[150:820, 65:715].astype(np.float32)
        self.assertLess(float(np.percentile(strokes.mean(axis=2), 2)), 110)

    def test_fold_and_corner_shading_flatten_without_erasing_faint_text(self):
        photo = self.folded_warm_cast_photo()
        result = self.process(photo)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("paper_flattening", result["operations"])
        self.assertEqual(result["operations"].count("paper_flattening"), 1)
        before = photo.mean(axis=2).astype(np.float32)
        after = self.output_array().mean(axis=2).astype(np.float32)
        # The fold column has to stop being a dip in an otherwise blank paper row.
        fold = 281
        band = slice(20, 70)
        dip_before = float(np.median(before[band, fold + 90:fold + 150])
                           - np.median(before[band, fold - 8:fold + 8]))
        dip_after = float(np.median(after[band, fold + 90:fold + 150])
                          - np.median(after[band, fold - 8:fold + 8]))
        self.assertGreater(dip_before, 15)
        self.assertLess(abs(dip_after), 4)
        corner = slice(940, 995), slice(5, 60)
        self.assertLess(float(np.median(before[corner])), 215)
        self.assertGreaterEqual(float(np.median(after[corner])), 250)
        # The raw capture sits entirely under 150, so haze is measured against the
        # whitening-only output: without the stage 3.7% of the page stays mid-tone,
        # with it 0.5%.
        self.assertLess(float(((after >= 150) & (after <= 250)).mean()), 0.02)
        self.assertLess(float(np.percentile(after[150:820, 65:715], 2)), 110)
        faint = self.page()[845:875, :, 0] < 210
        before_contrast = float(np.mean(np.broadcast_to(before[830, :], faint.shape)[faint]
                               - before[845:875, :][faint]))
        after_contrast = float(np.mean(np.broadcast_to(after[830, :], faint.shape)[faint]
                              - after[845:875, :][faint]))
        self.assertGreater(before_contrast, 12)
        self.assertGreater(after_contrast, before_contrast * 0.7)

    def test_flatten_cast_lifts_broad_shading_without_reducing_stroke_contrast(self):
        """The gate's contract: shading is paper, strokes stay ink, contrast never falls.

        A 45px-wide fold and a 2px stroke can sit the same depth under their paper, so the
        only honest test is that local contrast survives the lift rather than guessing at
        a threshold that separates them.
        """
        page = self.page().astype(np.float32)
        xs = np.linspace(0, 1, page.shape[1], dtype=np.float32)
        shade = 1 - 0.22 * np.exp(-((xs - 0.4) / 0.045) ** 2)[None, :, None]
        hazy = np.clip(page * shade, 0, 255).astype(np.uint8)
        before = hazy.mean(axis=2).astype(np.float32)
        after = doc.flatten_cast(hazy).mean(axis=2).astype(np.float32)

        def span(g):
            return float(np.percentile(g, 90) - np.percentile(g, 10))

        fold, band = 312, slice(20, 70)
        self.assertGreater(float(np.median(before[band, fold + 120:fold + 190])
                                 - np.median(before[band, fold - 10:fold + 10])), 25)
        self.assertLess(abs(float(np.median(after[band, fold + 120:fold + 190])
                                  - np.median(after[band, fold - 10:fold + 10]))), 4)
        glyphs = slice(183, 199), slice(70, 400)
        self.assertGreater(span(before[glyphs]), 60)
        self.assertGreaterEqual(span(after[glyphs]), span(before[glyphs]))

    def test_neutral_scan_is_untouched_by_cast_removal(self):
        dim = np.clip(self.page().astype(np.float32) * 0.55 + np.array([0, 2, 8], np.float32),
                      0, 255).astype(np.uint8)
        self.assertGreaterEqual(float(doc.paper_pixels(dim).mean()), 0.08)
        result = self.process(dim)
        self.assertEqual(result["status"], "enhanced")
        self.assertNotIn("cast_removal", result["operations"])
        self.assertNotIn("paper_flattening", result["operations"])

    @classmethod
    def letterboxed_scene(cls):
        rng = np.random.default_rng(7)
        canvas = np.full((1600, 720, 3), 132, np.uint8)
        for y in range(0, 1600, 36):
            canvas[y:y + 3, :] = (158, 148, 176)
        canvas = np.clip(canvas + rng.integers(-6, 7, canvas.shape), 0, 255).astype(np.uint8)
        canvas[:500] = 6
        canvas[1300:] = 6
        card = np.full((260, 320, 3), 232, np.uint8)
        for y in range(30, 240, 30):
            cv2.putText(card, "ID 0123456789", (14, y), cv2.FONT_HERSHEY_SIMPLEX,
                        0.55, (35, 35, 35), 1, cv2.LINE_AA)
        book = np.full((240, 580, 3), 240, np.uint8)
        for y in range(25, 220, 26):
            cv2.putText(book, "VACCINE 4.26194343 28/11/2016", (16, y),
                        cv2.FONT_HERSHEY_SIMPLEX, 0.5, (30, 30, 40), 1, cv2.LINE_AA)
        canvas[540:800, 60:380] = cv2.GaussianBlur(card, (0, 0), 1.1)
        canvas[830:1070, 60:640] = cv2.GaussianBlur(book, (0, 0), 1.1)
        return np.clip(canvas.astype(np.float32) * 0.62 + np.array([2, 4, 10], np.float32),
                       0, 255).astype(np.uint8)

    def test_letterboxed_photo_of_several_documents_is_cropped_and_sharpened(self):
        photo = self.letterboxed_scene()
        result = self.process(photo)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("letterbox_trim", result["operations"])
        self.assertIn("scene_exposure", result["operations"])
        self.assertNotIn("paper_whitening", result["operations"])
        self.assertIn("scene_sharpen", result["operations"])
        self.assertEqual(result["width"], 720)
        self.assertEqual(result["height"], 800)
        after = self.output_array().astype(np.float32)
        strokes = after[330:570, 60:640].mean(axis=2)
        self.assertLess(float(strokes.min()), 90)
        self.assertGreaterEqual(float(np.percentile(strokes, 95)), 240)
        cloth_region = after[0:200, 640:710]
        cloth = cv2.cvtColor(cloth_region.astype(np.uint8), cv2.COLOR_RGB2HSV)[:, :, 1]
        self.assertGreater(float(cloth.mean()), 10)
        self.assertLess(float(cloth_region.mean()), 230)

    def test_letterbox_trim_leaves_full_frame_content_alone(self):
        page = self.page()
        self.assertIs(doc.trim_borders(page), page)

    def test_tall_scene_exposure_uses_a_mask_sized_like_its_pixels(self):
        scene = cv2.resize(self.letterboxed_scene()[500:1300], (760, 1100))
        result, operations = doc.photometric(scene, doc.text_evidence(scene))
        self.assertEqual(result.shape, scene.shape)
        self.assertIn("scene_exposure", operations)

    def test_saturated_stamp_color_is_not_whitened(self):
        before = self.shadow_page()
        before[30:65, 40:80] = (185, 30, 45)
        result = self.process(before)
        self.assertEqual(result["status"], "enhanced")
        after = self.output_array()
        np.testing.assert_allclose(after[38:57, 48:72].mean(axis=(0, 1)), (185, 30, 45), atol=4)

    def test_faint_ink_stays_dark_and_pale_seals_gain_saturation(self):
        before = self.shadow_page()
        cv2.putText(before, "FAINT INK 0123456789", (65, 880), cv2.FONT_HERSHEY_SIMPLEX,
                    0.9, (150, 150, 150), 2, cv2.LINE_AA)
        before[30:65, 40:80] = (150, 170, 205)
        result = self.process(before)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("paper_whitening", result["operations"])
        self.assertIn("color_vibrance", result["operations"])
        after = self.output_array().astype(np.float32)
        band_before = before[845:895, 60:700].astype(np.float32)
        core = np.all(band_before == 150, axis=2)
        self.assertGreater(int(core.sum()), 500)
        self.assertLess(float(after[845:895, 60:700][core].mean()), 140)
        self.assertGreaterEqual(float(np.percentile(after.mean(axis=2), 90)), 250)
        seal_before = cv2.cvtColor(before[30:65, 40:80], cv2.COLOR_RGB2HSV)
        seal_after = cv2.cvtColor(after[30:65, 40:80].astype(np.uint8), cv2.COLOR_RGB2HSV)
        self.assertGreater(float(seal_after[:, :, 1].mean()), float(seal_before[:, :, 1].mean()) * 1.2)
        self.assertLess(abs(float(seal_after[:, :, 0].mean()) - float(seal_before[:, :, 0].mean())), 3)

    def test_neutral_photo_regions_are_not_mapped_to_paper_white(self):
        before = self.shadow_page()
        before[100:260, 450:700] = (35, 40, 45)
        for x in range(465, 690, 35):
            cv2.circle(before, (x, 180), 10, (95, 100, 105), -1)
        result = self.process(before)
        self.assertEqual(result["status"], "enhanced")
        after = self.output_array()
        region = cv2.cvtColor(after[100:260, 450:700], cv2.COLOR_RGB2GRAY)
        self.assertLess(float(np.percentile(region, 95)), 220)

    def test_blank_tiny_low_contrast_and_blurred_inputs_remain_untouched(self):
        cases = [np.full((1000, 780, 3), 248, np.uint8),
                 np.full((150, 120, 3), 220, np.uint8),
                 np.clip(self.page().astype(float) * 0.015 + 245, 0, 255).astype(np.uint8),
                 cv2.GaussianBlur(self.page(), (0, 0), 10)]
        for image in cases:
            with self.subTest(shape=image.shape, spread=int(np.ptp(image))):
                digest = self.save(image)
                with mock.patch.object(doc, "osd_rotation") as osd:
                    result = doc.enhance(self.source, self.output)
                self.assertEqual(result["status"], "unchanged")
                self.assertEqual(result["operations"], [])
                self.assertFalse(self.output.exists())
                self.assertEqual(digest, hashlib.sha256(self.source.read_bytes()).digest())
                osd.assert_not_called()

    def test_colored_identity_card_and_photo_are_not_whitened(self):
        for background in ((150, 205, 240), (235, 185, 145)):
            with self.subTest(background=background):
                page = self.page()
                mask = page[:, :, 0] > 240
                page[mask] = background
                page[40:120, 560:700] = (80, 100, 160)
                result = self.process(page)
                self.assertEqual(result["status"], "unchanged")
                self.assertFalse(self.output.exists())

    def test_colored_document_can_rotate_without_whitening(self):
        page = self.page()
        page[page[:, :, 0] > 240] = (150, 205, 240)
        result = self.process(page, osd=(180, None))
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("rotate_180", result["operations"])
        self.assertNotIn("illumination_normalization", result["operations"])
        np.testing.assert_allclose(self.output_array()[-25, -25], (150, 205, 240), atol=4)

    def test_unstructured_grayscale_marks_are_not_treated_as_document_text(self):
        page = np.full((1000, 780, 3), 242, np.uint8)
        random = np.random.default_rng(12)
        for x, y, radius in random.integers([20, 20, 2], [760, 980, 10], size=(180, 3)):
            cv2.circle(page, (int(x), int(y)), int(radius), (70, 70, 70), -1)
        result = self.process(page)
        self.assertEqual(result["status"], "unchanged")
        self.assertFalse(self.output.exists())

    def test_clean_scan_is_not_reencoded_without_improvement(self):
        result = self.process(self.page())
        self.assertEqual(result["status"], "unchanged")
        self.assertEqual(result["reason"], "no_confident_improvement")
        self.assertFalse(self.output.exists())

    def test_detected_sheet_is_rectified_and_corner_content_survives(self):
        page = self.page()
        for x, y in ((22, 22), (735, 22), (22, 955), (735, 955)):
            page[y:y + 15, x:x + 15] = (190, 20, 35)
        corners = np.float32([[95, 105], [905, 145], [860, 1145], [135, 1125]])
        source_corners = np.float32([[0, 0], [779, 0], [779, 999], [0, 999]])
        matrix = cv2.getPerspectiveTransform(source_corners, corners)
        photo = cv2.warpPerspective(page, matrix, (1000, 1250), borderValue=(75, 75, 75))
        result = self.process(photo)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("perspective", result["operations"])
        after = self.output_array()
        self.assertLess(float((after.mean(axis=2) < 100).mean()),
                        float((photo.mean(axis=2) < 100).mean()) * 0.45)
        red = (after[:, :, 0] > 130) & (after[:, :, 1] < 70) & (after[:, :, 2] < 85)
        h, w = red.shape
        for section in (red[:h // 2, :w // 2], red[:h // 2, w // 2:],
                        red[h // 2:, :w // 2], red[h // 2:, w // 2:]):
            self.assertGreater(int(section.sum()), 50)
        self.assertNotAlmostEqual(result["height"] / result["width"], 2 ** 0.5, places=2)

    def test_internal_table_border_is_not_mistaken_for_sheet(self):
        page = self.page()
        cv2.rectangle(page, (42, 50), (742, 945), (30, 30, 30), 3)
        quad, ambiguous = doc.find_sheet(page, doc.text_evidence(page))
        self.assertIsNone(quad)
        self.assertFalse(ambiguous)
        result = self.process(page)
        self.assertNotIn("perspective", result["operations"])

    def test_small_sheet_and_uncertain_boundary_are_not_cropped(self):
        page = self.page()
        for background, size in ((75, (490, 630)), (237, (780, 1000))):
            canvas = np.full((1250, 1000, 3), background, np.uint8)
            resized = cv2.resize(page, size)
            x, y = (1000 - size[0]) // 2, (1250 - size[1]) // 2
            canvas[y:y + size[1], x:x + size[0]] = resized
            quad, _ = doc.find_sheet(canvas, doc.text_evidence(canvas))
            self.assertIsNone(quad)

    def test_conflicting_large_sheets_are_ambiguous(self):
        page = self.page()
        q1 = np.int32([[[50, 70]], [[730, 70]], [[730, 930]], [[50, 930]]])
        q2 = np.int32([[[60, 95]], [[708, 95]], [[708, 905]], [[60, 905]]])
        with mock.patch.object(doc.cv2, "findContours", return_value=([q1, q2], None)), \
                mock.patch.object(doc, "sheet_boundary", return_value=True):
            quad, ambiguous = doc.find_sheet(page, doc.text_evidence(page))
        self.assertIsNone(quad)
        self.assertTrue(ambiguous)

    @staticmethod
    def projection_score(rgb):
        ink = (cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY) < 130).sum(axis=1).astype(float)
        return float(np.square(ink).sum() / max(ink.sum(), 1))

    def test_deskew_uses_text_lines_in_both_directions(self):
        for rotation in (-2.4, 2.4):
            with self.subTest(rotation=rotation):
                if self.output.exists():
                    self.output.unlink()
                page = self.page()
                matrix = cv2.getRotationMatrix2D((390, 500), rotation, 1)
                tilted = cv2.warpAffine(page, matrix, (780, 1000), borderValue=(255, 255, 255))
                evidence = doc.text_evidence(tilted)
                angle = doc.deskew_angle(evidence)
                self.assertIsNotNone(angle)
                self.assertAlmostEqual(angle, -rotation, delta=0.35)
                result = self.process(tilted)
                self.assertIn("deskew", result["operations"])
                self.assertGreater(self.projection_score(self.output_array()), self.projection_score(tilted) * 1.15)

    def test_large_angle_and_rules_alone_do_not_trigger_deskew(self):
        matrix = cv2.getRotationMatrix2D((390, 500), 9, 1)
        tilted = cv2.warpAffine(self.page(), matrix, (780, 1000), borderValue=(255, 255, 255))
        self.assertIsNone(doc.deskew_angle(doc.text_evidence(tilted)))
        ruled = np.full((1000, 780, 3), 248, np.uint8)
        for y in range(100, 900, 50):
            cv2.line(ruled, (30, y), (740, y + 22), (30, 30, 30), 2)
        self.assertIsNone(doc.deskew_angle(doc.text_evidence(ruled)))

    def test_expanded_rotation_does_not_clip_edge_marks(self):
        page = np.full((600, 800, 3), 255, np.uint8)
        for x, y in ((0, 0), (790, 0), (0, 590), (790, 590)):
            page[y:y + 10, x:x + 10] = 0
        rotated = doc.rotate_expanded(page, 4)
        self.assertGreater(rotated.shape[0], 600)
        self.assertGreater(rotated.shape[1], 800)
        self.assertGreater(int((rotated[:, :, 0] < 100).sum()), 360)
        np.testing.assert_array_equal(rotated[0, 0], (255, 255, 255))

    def test_exif_is_transposed_once_and_removed_from_derivative(self):
        image = Image.fromarray(self.page())
        exif = Image.Exif()
        exif[274] = 6
        exif[315] = "private metadata"
        image.save(self.source, format="JPEG", quality=96, exif=exif)
        digest = hashlib.sha256(self.source.read_bytes()).digest()
        loaded, size, operations = doc.load_image(self.source, 3200, 24_000_000)
        self.assertEqual(size, (1000, 780))
        self.assertEqual(loaded.shape, (780, 1000, 3))
        self.assertEqual(operations, ["exif_transpose"])
        with mock.patch.object(doc, "osd_rotation", return_value=(0, "osd_low_confidence")):
            result = doc.enhance(self.source, self.output)
        self.assertEqual(result["status"], "enhanced")
        self.assertEqual(result["operations"].count("exif_transpose"), 1)
        with Image.open(self.output) as output:
            self.assertEqual(output.size, (1000, 780))
            self.assertFalse(output.getexif())
        self.assertEqual(digest, hashlib.sha256(self.source.read_bytes()).digest())

    def test_transparency_is_composited_on_white(self):
        page = self.page()
        rgba = np.dstack((page, np.where(page[:, :, 0] > 240, 0, 255).astype(np.uint8)))
        rgba[rgba[:, :, 3] == 0, :3] = 0
        result = self.process(rgba)
        self.assertEqual(result["status"], "enhanced")
        self.assertIn("alpha_to_white", result["operations"])
        output = self.output_array()
        self.assertGreater(int(output[10:40, 10:40].min()), 250)
        self.assertLess(int(output.min()), 50)

    def test_corrupt_and_truncated_images_fail_without_output(self):
        for data in (b"not an image", b"\x89PNG\r\n\x1a\ncorrupt"):
            self.source.write_bytes(data)
            with self.assertRaisesRegex(doc.DocumentError, "invalid_image"):
                doc.enhance(self.source, self.output)
            self.assertEqual(self.source.read_bytes(), data)
            self.assertFalse(self.output.exists())
        self.save(self.page(), format="JPEG")
        data = self.source.read_bytes()[:1000]
        self.source.write_bytes(data)
        with self.assertRaisesRegex(doc.DocumentError, "invalid_image"):
            doc.enhance(self.source, self.output)
        self.assertFalse(self.output.exists())

    def test_multiframe_tiff_and_animated_png_are_rejected(self):
        image = Image.fromarray(self.page())
        second = Image.new("RGB", image.size, "white")
        for format_name in ("TIFF", "PNG"):
            image.save(self.source, format=format_name, save_all=True, append_images=[second])
            with self.assertRaisesRegex(doc.DocumentError, "multiframe_image"):
                doc.enhance(self.source, self.output)
            self.assertFalse(self.output.exists())

    def test_header_limits_are_checked_before_load(self):
        self.source.write_bytes(b"header")
        for size, format_name, frames, expected in (
                ((6000, 5000), "JPEG", 1, "pixel_limit"),
                ((780, 1000), "GIF", 1, "unsupported_format"),
                ((780, 1000), "TIFF", 2, "multiframe_image")):
            with self.subTest(reason=expected):
                image = mock.MagicMock(size=size, format=format_name, n_frames=frames)
                image.__enter__.return_value = image
                with mock.patch.object(doc.Image, "open", return_value=image):
                    with self.assertRaisesRegex(doc.DocumentError, expected):
                        doc.load_image(self.source, 3200, 24_000_000)
                image.load.assert_not_called()

    def test_input_and_existing_output_can_never_be_overwritten(self):
        digest = self.save(self.shadow_page())
        with self.assertRaisesRegex(doc.DocumentError, "same_path"):
            doc.enhance(self.source, self.source)
        self.output.write_bytes(b"existing derivative")
        with self.assertRaisesRegex(doc.DocumentError, "output_exists"):
            doc.enhance(self.source, self.output)
        self.assertEqual(self.output.read_bytes(), b"existing derivative")
        self.assertEqual(digest, hashlib.sha256(self.source.read_bytes()).digest())
        with self.assertRaisesRegex(doc.DocumentError, "output_exists"):
            doc.write_output(self.output, b"replacement")
        self.assertEqual(self.output.read_bytes(), b"existing derivative")

    def test_failed_output_write_removes_only_its_partial_derivative(self):
        digest = self.save(self.page())
        with mock.patch.object(doc.os, "fsync", side_effect=OSError("private filesystem details")):
            with self.assertRaisesRegex(doc.DocumentError, "output_write_failed"):
                doc.write_output(self.output, b"partial output")
        self.assertFalse(self.output.exists())
        self.assertEqual(digest, hashlib.sha256(self.source.read_bytes()).digest())

    def test_relative_paths_and_unbounded_arguments_are_rejected(self):
        self.save(self.page())
        with self.assertRaisesRegex(doc.DocumentError, "absolute_paths_required"):
            doc.enhance("relative.png", self.output)
        for kwargs in ({"max_side": 3201}, {"max_pixels": 24_000_001}, {"max_pixels": 0},
                       {"osd_timeout": 31}, {"osd_timeout": float("nan")}, {"max_side": 0}):
            with self.subTest(kwargs=kwargs), self.assertRaisesRegex(doc.DocumentError, "invalid_arguments"):
                doc.enhance(self.source, self.output, **kwargs)

    def test_output_and_detection_resolutions_are_bounded(self):
        large = cv2.resize(self.page(), (1560, 2000))
        evidence = doc.text_evidence(large)
        self.assertLessEqual(max(evidence["gray"].shape), 1200)
        result = self.process(large, osd=(180, None), max_side=1000)
        self.assertEqual(result["status"], "enhanced")
        self.assertLessEqual(max(result["width"], result["height"]), 1000)
        self.assertIn("resize", result["operations"])
        self.assertEqual(self.output_array().shape[:2], (result["height"], result["width"]))

    def test_high_entropy_jpeg_adapts_to_five_megabytes(self):
        noisy = np.random.default_rng(8).integers(0, 256, (2300, 2300, 3), dtype=np.uint8)
        data, size, resized, quality = doc.encode_jpeg(noisy, 3200)
        self.assertLessEqual(len(data), 5_000_000)
        self.assertTrue(resized or quality < 94)
        self.assertGreaterEqual(quality, 82)
        self.assertLessEqual(max(size), 3200)
        with Image.open(io.BytesIO(data)) as image:
            self.assertEqual(image.format, "JPEG")
            self.assertEqual(image.size, size)
            image.load()

    def test_jpeg_resize_fallback_is_real_and_bounded(self):
        noisy = np.random.default_rng(3).integers(0, 256, (1000, 780, 3), dtype=np.uint8)
        with mock.patch.object(doc, "MAX_JPEG_BYTES", 300_000):
            data, size, resized, quality = doc.encode_jpeg(noisy, 3200)
        self.assertLessEqual(len(data), 300_000)
        self.assertTrue(resized)
        self.assertLess(max(size), 1000)
        self.assertGreaterEqual(quality, 82)

    def test_osd_clockwise_directions_in_processing(self):
        for angle in (90, 180, 270):
            with self.subTest(angle=angle):
                if self.output.exists():
                    self.output.unlink()
                page = self.page()
                page[20:45, 25:55] = (190, 20, 35)
                result = self.process(page, osd=(angle, None))
                self.assertIn(f"rotate_{angle}", result["operations"])
                output = self.output_array()
                mask = (output[:, :, 0] > 130) & (output[:, :, 1] < 70) & (output[:, :, 2] < 85)
                ys, xs = np.where(mask)
                x, y = float(xs.mean()) / output.shape[1], float(ys.mean()) / output.shape[0]
                expected = {90: (0.96, 0.05), 180: (0.95, 0.96), 270: (0.04, 0.95)}[angle]
                self.assertAlmostEqual(x, expected[0], delta=0.04)
                self.assertAlmostEqual(y, expected[1], delta=0.04)

    def test_low_confidence_and_missing_osd_do_not_prevent_safe_improvements(self):
        for warning in ("osd_low_confidence", "osd_unavailable", "osd_timeout", "osd_insufficient_text"):
            with self.subTest(warning=warning):
                if self.output.exists():
                    self.output.unlink()
                result = self.process(self.shadow_page(), osd=(0, warning))
                self.assertEqual(result["status"], "enhanced")
                self.assertIn(warning, result["warnings"])
                self.assertFalse(any(op.startswith("rotate_") for op in result["operations"]))


    # ---- scanner profile (ported from MakeACopy, Apache-2.0) --------------------

    @classmethod
    def curved_sheet(cls, amplitude=30, background=118, inset=60):
        """A bowed sheet on a desk, with the quad of its straight corner chords.

        The half-sine displaces every row by the same amount, which is the cylindrical
        case the dewarp model is built for: both horizontal edges bulge downward by
        `amplitude` at the centre and meet their chords at the corners. A black rule near
        the foot of the page gives the tests something unambiguous to trace.
        """
        page = cls.page()
        height, width = page.shape[:2]
        cv2.line(page, (0, 930), (width - 1, 930), (4, 4, 4), 6)
        pad = amplitude + 14
        canvas = np.full((height + 2 * pad, width + 2 * inset, 3), background, np.uint8)
        xs, ys = np.meshgrid(np.arange(canvas.shape[1], dtype=np.float32),
                             np.arange(canvas.shape[0], dtype=np.float32))
        bow = amplitude * np.sin(np.pi * np.clip(xs - inset, 0, width - 1) / (width - 1))
        sheet = cv2.remap(page, xs - inset, ys - pad - bow, cv2.INTER_LINEAR,
                          borderMode=cv2.BORDER_CONSTANT, borderValue=(background,) * 3)
        quad = np.float32([[inset, pad], [inset + width - 1, pad],
                           [inset + width - 1, pad + height - 1], [inset, pad + height - 1]])
        return sheet, quad

    @staticmethod
    def rule_rows(rgb):
        """Row of the printed rule, sampled per column, for curvature measurement."""
        gray = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY).astype(np.float32)
        height, width = gray.shape
        start, stop = int(height * 0.88), int(height * 0.99)
        step = max(1, width // 40)
        return np.array([start + int(np.argmin(gray[start:stop, x]))
                         for x in range(int(width * 0.12), int(width * 0.88), step)], float)

    def test_whiten_paper_lifts_shaded_paper_to_white(self):
        page = self.shadow_page()
        lifted = doc.scanner.whiten_paper(page)
        self.assertEqual(lifted.shape, page.shape)
        self.assertEqual(lifted.dtype, np.uint8)
        self.assertGreaterEqual(float(np.percentile(lifted[25, :, 0], 90)), 250)
        self.assertLess(int(lifted[130:152, :, 0].min()), 150)

    def test_whiten_paper_neutralises_a_colour_cast(self):
        dim = np.full((600, 600, 3), (180, 190, 215), np.uint8)
        lifted = doc.scanner.whiten_paper(dim)
        np.testing.assert_array_equal(lifted, np.full(dim.shape, 255, np.uint8))

    def test_blacken_ink_darkens_midtones_without_brightening(self):
        strip = np.tile(np.arange(256, dtype=np.uint8), (8, 1))
        mapped = doc.scanner.blacken_ink(np.dstack([strip] * 3))[0, :, 0].astype(int)
        self.assertTrue(bool(np.all(mapped <= np.arange(256))))
        self.assertLess(mapped[8], 8)
        self.assertLess(mapped[160], 150)
        self.assertGreater(mapped[255], 250)

    def test_unsharp_adds_definition_without_touching_flat_paper(self):
        flat = np.full((200, 200, 3), 240, np.uint8)
        np.testing.assert_array_equal(doc.scanner.unsharp(flat), flat)
        soft = cv2.GaussianBlur(self.page(), (0, 0), 1.6)

        def definition(image):
            return cv2.Laplacian(cv2.cvtColor(image, cv2.COLOR_RGB2GRAY), cv2.CV_32F).var()

        self.assertGreater(definition(doc.scanner.unsharp(soft)), definition(soft) * 1.15)

    def test_enhance_document_reports_only_the_steps_that_changed(self):
        enhanced, operations = doc.scanner.enhance_document(self.page())
        self.assertTrue(operations)
        self.assertTrue(set(operations) <= {"paper_lift", "ink_curve", "unsharp"})
        _, second = doc.scanner.enhance_document(enhanced)
        self.assertNotIn("paper_lift", second)

    def test_edge_profiles_recover_a_known_bow(self):
        sheet, quad = self.curved_sheet()
        profiles = doc.scanner.estimate_edge_profiles(sheet, quad)
        self.assertIsNotNone(profiles)
        expected = 30.0 / (quad[1][0] - quad[0][0])
        for profile in profiles:
            self.assertEqual(len(profile), 33)
            self.assertAlmostEqual(float(profile[0]), 0.0, delta=0.006)
            self.assertAlmostEqual(float(profile[16]), expected, delta=0.006)

    def test_edge_profiles_need_a_visible_page_edge(self):
        plain = self.page()
        quad = np.float32([[0, 0], [plain.shape[1] - 1, 0],
                           [plain.shape[1] - 1, plain.shape[0] - 1], [0, plain.shape[0] - 1]])
        self.assertIsNone(doc.scanner.estimate_edge_profiles(plain, quad))

    def test_dewarp_straightens_a_bowed_page(self):
        sheet, quad = self.curved_sheet()
        self.assertGreater(float(np.ptp(self.rule_rows(sheet))), 20)
        rectified = doc.scanner.dewarp(sheet, quad, doc.scanner.estimate_edge_profiles(sheet, quad), 3200)
        self.assertIsNotNone(rectified)
        self.assertLess(float(np.ptp(self.rule_rows(rectified))), 6)
        self.assertLess(float(np.std(self.rule_rows(rectified))), 2.0)

    def test_dewarp_declines_when_there_is_nothing_to_straighten(self):
        sheet, quad = self.curved_sheet(amplitude=0)
        self.assertIsNone(doc.scanner.dewarp(sheet, quad, (None, None), 3200))
        flat = np.full(33, 0.0005)
        self.assertIsNone(doc.scanner.dewarp(sheet, quad, (flat, flat.copy()), 3200))

    def test_curved_sheet_is_dewarped_instead_of_only_rectified(self):
        sheet, quad = self.curved_sheet()
        with mock.patch.object(doc, "find_sheet", return_value=(quad, False)):
            straight = self.process(sheet)
            self.assertNotIn("dewarp", straight["operations"])
            self.assertGreater(float(np.ptp(self.rule_rows(self.output_array()))), 20)
            self.output.unlink()
            curved = self.process(sheet, profile="scanner")
        self.assertIn("dewarp", curved["operations"])
        self.assertLess(float(np.ptp(self.rule_rows(self.output_array()))), 12)

    def test_scanner_profile_lifts_a_dim_page_the_default_declines(self):
        dim = self.dim_page()
        self.assertEqual(self.process(dim, osd=(0, "osd_unavailable"))["status"], "unchanged")
        self.output.unlink(missing_ok=True)
        result = self.process(dim, osd=(0, "osd_unavailable"), profile="scanner")
        self.assertEqual(result["status"], "enhanced")
        self.assertEqual([op for op in result["operations"] if op in ("paper_lift", "ink_curve", "unsharp")],
                         ["paper_lift", "ink_curve", "unsharp"])
        after = self.output_array()
        self.assertGreaterEqual(float(np.percentile(after[25, :, 0], 90)), 250)
        faint = self.page()[845:875, :, 0] < 210
        background = np.broadcast_to(after[830, :, 0], faint.shape).astype(float)
        self.assertGreater(float(np.mean(background[faint] - after[845:875, :, 0][faint].astype(float))), 40)

    def test_whiten_paper_leaves_a_dark_card_at_its_own_tone(self):
        page = np.full((600, 600, 3), 220, np.uint8)
        page[180:420, 150:450] = 88
        gray = cv2.cvtColor(doc.scanner.whiten_paper(page), cv2.COLOR_RGB2GRAY)
        self.assertGreaterEqual(float(np.percentile(gray[20:60, :], 90)), 250)
        self.assertLess(float(np.percentile(gray[200:400, 170:430], 95)), 150)

    def test_whiten_paper_leaves_a_broad_grey_panel_at_its_own_tone(self):
        page = np.full((600, 600, 3), 220, np.uint8)
        page[120:480, 120:480] = 152
        gray = cv2.cvtColor(doc.scanner.whiten_paper(page), cv2.COLOR_RGB2GRAY)
        self.assertGreaterEqual(float(np.percentile(gray[20:60, :], 90)), 250)
        self.assertLess(float(np.percentile(gray[200:400, 200:400], 90)), 200)

    def test_whiten_paper_flattens_a_broad_shadow_dip(self):
        canvas = np.full((600, 600, 3), 224, np.uint8)
        ys, xs = np.mgrid[0:600, 0:600].astype(np.float32)
        shade = 1 - 0.42 * np.exp(-(((xs - 300) / 150) ** 2 + ((ys - 300) / 260) ** 2))
        page = np.rint(canvas * shade[..., None]).astype(np.uint8)
        center = slice(240, 360)
        self.assertLess(float(np.percentile(page[center, center, 0], 50)), 175)
        gray = cv2.cvtColor(doc.scanner.whiten_paper(page), cv2.COLOR_RGB2GRAY)
        self.assertGreaterEqual(float(np.percentile(gray, 90)), 250)
        self.assertGreaterEqual(float(np.percentile(gray[center, center], 50)), 245)
        self.assertGreaterEqual(float(np.percentile(gray[center, center], 5)), 235)

    def test_scanner_profile_keeps_photo_regions_out_of_paper_white(self):
        before = self.dim_page()
        before[100:260, 450:700] = (35, 40, 45)
        result = self.process(before, osd=(0, "osd_unavailable"), profile="scanner")
        self.assertIn("paper_lift", result["operations"])
        output = cv2.cvtColor(self.output_array(), cv2.COLOR_RGB2GRAY)
        self.assertGreaterEqual(float(np.percentile(output[930, 450:700], 90)), 250)
        self.assertLess(float(np.percentile(output[110:150, 460:690], 95)), 140)

    def test_scanner_profile_keeps_a_grey_panel_off_paper_white(self):
        page = self.page()
        page[900:985, 200:580] = (158, 156, 152)
        result = self.process(page, osd=(0, "osd_unavailable"), profile="scanner")
        self.assertIn("paper_lift", result["operations"])
        output = cv2.cvtColor(self.output_array(), cv2.COLOR_RGB2GRAY)
        self.assertGreaterEqual(float(np.percentile(output[20:60, :], 90)), 250)
        self.assertLess(float(np.percentile(output[905:980, 240:540], 90)), 215)

    def test_scanner_profile_on_a_flat_sheet_still_uses_perspective(self):
        result = self.process(self.desk_photo(), profile="scanner")
        self.assertIn("perspective", result["operations"])
        self.assertNotIn("dewarp", result["operations"])

    def test_scanner_chain_needs_a_confirmed_text_layout(self):
        result = self.process(cv2.GaussianBlur(self.page(), (0, 0), 10), profile="scanner")
        self.assertFalse({"paper_lift", "ink_curve", "unsharp"} & set(result["operations"]))

    def test_conservative_profile_is_the_default_for_every_input(self):
        for name in ("page", "shadow_page", "desk_photo"):
            with self.subTest(fixture=name):
                self.output.unlink(missing_ok=True)
                first = self.process(getattr(self, name)())
                default = self.output.read_bytes() if self.output.exists() else None
                self.output.unlink(missing_ok=True)
                second = self.process(getattr(self, name)(), profile="conservative")
                self.assertEqual(second["status"], first["status"])
                self.assertEqual(second["operations"], first["operations"])
                written = self.output.read_bytes() if self.output.exists() else None
                self.assertEqual(written, default)

    def test_scanner_and_dewarp_are_accepted_and_validated(self):
        for argv in (["--profile", "aggressive"], ["--dewarp", "sometimes"]):
            with self.subTest(flag=argv):
                output = io.StringIO()
                with contextlib.redirect_stdout(output):
                    code = doc.main(["--input", str(SCRIPT), "--output",
                                     str(self.root / "unused.jpg")] + argv)
                self.assertEqual(code, 1)
                self.assertEqual(json.loads(output.getvalue()),
                                 {"status": "failed", "reason": "invalid_arguments"})
        for argv in (["--profile", "scanner"], ["--profile", "conservative", "--dewarp", "off"]):
            with self.subTest(accepted=argv):
                output = io.StringIO()
                with contextlib.redirect_stdout(output):
                    doc.main(["--input", str(SCRIPT), "--output", str(self.root / "unused.jpg")] + argv)
                self.assertNotEqual(json.loads(output.getvalue())["reason"], "invalid_arguments")

    def test_scanner_profile_fails_structurally_without_the_module(self):
        self.save(self.shadow_page())
        with mock.patch.object(doc, "scanner", None), self.assertRaises(doc.DocumentError) as caught:
            doc.enhance(self.source, self.output, profile="scanner")
        self.assertEqual(str(caught.exception), "scanner_unavailable")


@unittest.skipUnless(AVAILABLE, "OpenCV, NumPy and Pillow are required")
class QuadNetTests(unittest.TestCase):
    """DocQuadNet corner heat-maps as the sheet fallback when ``find_sheet`` declines.

    ncnn and the model blobs are optional at run time, so every gate is proved with synthetic
    heat-maps here; only the last test needs the real network and it skips without it. The
    page fixtures are borrowed from the raster suite rather than duplicated.
    """

    # Peak cells for a page that fills the frame of a 400x200 image, and the cell centres decode
    # reports for them (heat-map index + 0.5), in the model's TL TR BR BL order.
    PEAKS = ((17.0, 1.0), (47.0, 1.0), (47.0, 63.0), (17.0, 63.0))
    CENTRES = ((17.5, 1.5), (47.5, 1.5), (47.5, 63.5), (17.5, 63.5))

    def setUp(self):
        self.module = doc.quadnet
        self.directory = tempfile.TemporaryDirectory()
        self.root = Path(self.directory.name).resolve()
        self.source = self.root / "private-original.png"
        self.output = self.root / "derivative.jpg"

    def tearDown(self):
        self.directory.cleanup()

    @staticmethod
    def channel(x, y, amplitude=8.0, spread=1.4, floor=0.0):
        """One 64x64 heat-map channel: ``floor + amplitude * exp(-d^2 / 2 spread^2)``."""
        columns, rows = np.meshgrid(np.arange(64, dtype=np.float32), np.arange(64, dtype=np.float32))
        return (floor + amplitude * np.exp(-(((columns - x) ** 2 + (rows - y) ** 2)
                                            / (2 * spread ** 2)))).astype(np.float32)

    def maps(self, corners, **kwargs):
        """(4, 64, 64) heat-maps peaking at the given points, in the model's TL TR BR BL order."""
        return np.stack([self.channel(*corner, **kwargs) for corner in corners])

    def save(self, rgb):
        Image.fromarray(rgb).save(self.source)
        return self.source.read_bytes()

    def render(self, rgb, **kwargs):
        self.save(rgb)
        with mock.patch.object(doc, "osd_rotation", return_value=(0, None)):
            result = doc.enhance(self.source, self.output, **kwargs)
        self.assertEqual(set(result),
                         {"status", "reason", "operations", "warnings", "width", "height"})
        return result

    # --- letterbox: the network sees a centred black-padded 256 square ------------

    def test_letterbox_fits_the_long_side_and_pads_with_black(self):
        rgb = np.full((400, 200, 3), 255, np.uint8)
        canvas, scale, offset = self.module.letterbox(rgb)
        self.assertEqual(canvas.shape, (256, 256, 3))
        self.assertAlmostEqual(scale, 0.64)
        self.assertEqual(offset, (64, 0))
        self.assertEqual(int(canvas[128, 10, 0]), 0)
        self.assertEqual(int(canvas[128, 100, 0]), 255)

    # --- heat-map decode: peak -> sub-pixel point in 64-space ---------------------

    def test_refine_locates_a_peak_between_heat_map_cells(self):
        """A peak is reported as a cell centre, so a vertex at 23.4 comes back as 23.9."""
        truth = (23.4, 41.8)
        heat = self.channel(*truth, amplitude=6.0, spread=1.8)
        x, y, peak = self.module.refine(heat)
        self.assertAlmostEqual(x, truth[0] + 0.5, delta=0.05)
        self.assertAlmostEqual(y, truth[1] + 0.5, delta=0.05)
        self.assertAlmostEqual(float(peak), float(heat.max()))

    def test_refine_falls_back_to_a_centroid_when_the_peak_is_degenerate(self):
        corner = np.zeros((64, 64), np.float32)
        corner[0:3, 0:3] = 4.0  # argmax sits on the border, so there is nothing to fit a parabola to
        x, y, peak = self.module.refine(corner)
        self.assertAlmostEqual(float(peak), 4.0)
        self.assertAlmostEqual(x, 1.5, delta=0.3)
        self.assertAlmostEqual(y, 1.5, delta=0.3)

    def test_decode_keeps_the_model_corner_order_and_weakest_confidence(self):
        points, confidence = self.module.decode(self.maps(self.PEAKS))
        np.testing.assert_allclose(points, np.asarray(self.CENTRES, np.float32), atol=0.05)
        self.assertAlmostEqual(confidence, float(1.0 / (1.0 + math.exp(-8.0))), places=3)

    def test_decode_confidence_is_the_weakest_of_the_four_peaks(self):
        maps = self.maps(self.PEAKS)
        _, full = self.module.decode(maps)
        maps[2] = self.channel(*self.PEAKS[2], amplitude=1.0, floor=-4.0)
        points, weak = self.module.decode(maps)
        np.testing.assert_allclose(points, np.asarray(self.CENTRES, np.float32), atol=0.1)
        self.assertGreater(full, 0.9)
        self.assertLess(weak, 0.12)

    # --- gates: when the network's answer must not be trusted ---------------------

    def test_quad_maps_heat_map_corners_back_onto_the_image(self):
        rgb = np.full((400, 200, 3), 240, np.uint8)
        sheet, info = self.module.quad(rgb, self.maps(self.PEAKS))
        self.assertIsNone(info.get("reason"), info)
        self.assertGreater(info["confidence"], 0.9)
        np.testing.assert_allclose(sheet, [[9.375, 9.375], [196.875, 9.375],
                                           [196.875, 396.875], [9.375, 396.875]], atol=0.2)

    def test_quad_declines_a_weak_detection(self):
        rgb = np.full((400, 200, 3), 240, np.uint8)
        sheet, info = self.module.quad(rgb, self.maps(self.PEAKS, amplitude=1.0, floor=-4.0))
        self.assertIsNone(sheet)
        self.assertEqual(info["reason"], "low_confidence")

    def test_quad_declines_crossed_corners(self):
        rgb = np.full((400, 200, 3), 240, np.uint8)
        crossed = (self.PEAKS[0], self.PEAKS[2], self.PEAKS[1], self.PEAKS[3])
        sheet, info = self.module.quad(rgb, self.maps(crossed))
        self.assertIsNone(sheet)
        self.assertEqual(info["reason"], "invalid_quad")

    def test_quad_declines_a_sheet_that_is_too_small_to_work_on(self):
        rgb = np.full((400, 200, 3), 240, np.uint8)
        scrap = ((29.0, 29.0), (33.0, 29.0), (33.0, 33.0), (29.0, 33.0))
        sheet, info = self.module.quad(rgb, self.maps(scrap))
        self.assertIsNone(sheet)
        self.assertEqual(info["reason"], "sheet_too_small")

    def test_detect_reports_an_unavailable_engine_instead_of_failing(self):
        rgb = np.full((400, 200, 3), 240, np.uint8)
        with mock.patch.object(self.module, "heatmaps", return_value=None):
            sheet, info = self.module.detect(rgb)
        self.assertIsNone(sheet)
        self.assertEqual(info["reason"], "engine_unavailable")

    # --- the blobs are optional, and never used unless they are exactly what we pinned

    def test_a_blob_that_does_not_match_the_pin_disables_the_model(self):
        for blob in ("param", "bin"):
            with self.subTest(blob=blob), tempfile.TemporaryDirectory() as tmp:
                directory = Path(tmp)
                for name in ("param", "bin"):
                    (directory / f"docquadnet256_trained_opset17.ncnn.{name}").write_bytes(
                        b"pinned" if name == blob else b"correct")
                paths = tuple(directory / f"docquadnet256_trained_opset17.ncnn.{name}"
                              for name in ("param", "bin"))
                with mock.patch.object(self.module, "PINS", {
                        "param": hashlib.sha256(b"correct").hexdigest(),
                        "bin": hashlib.sha256(b"correct").hexdigest()}):
                    self.assertFalse(self.module.verify(paths))

    def test_missing_blobs_disable_the_model_without_an_error(self):
        missing = (self.root / "absent.param", self.root / "absent.bin")
        self.assertFalse(self.module.verify(missing))

    def test_build_gives_up_when_ncnn_cannot_be_imported(self):
        with mock.patch.dict(sys.modules, {"ncnn": None}):
            self.assertIsNone(self.module.build(self.module.paths()))

    def test_usable_is_false_without_an_importable_engine_and_verified_blobs(self):
        with mock.patch.object(self.module, "verify", return_value=False):
            self.assertFalse(self.module.usable())

    # --- wiring into enhance(): a fallback only, and only when the heuristics decline

    def test_quad_net_supplies_a_sheet_that_find_sheet_declined(self):
        photo = DocumentTests.desk_photo()
        target = np.float32([[110, 125], [889, 125], [889, 1124], [110, 1124]])
        seen = []
        original = doc.perspective

        def spy(rgb, quad, max_side):
            seen.append(np.asarray(quad, np.float32).copy())
            return original(rgb, quad, max_side)

        with contextlib.ExitStack() as stack:
            stack.enter_context(mock.patch.object(doc, "osd_rotation", return_value=(0, None)))
            stack.enter_context(mock.patch.object(doc, "find_sheet", return_value=(None, False)))
            stack.enter_context(mock.patch.object(doc, "perspective", side_effect=spy))
            stack.enter_context(mock.patch.object(self.module, "detect",
                                                  return_value=(target, {"confidence": 0.91})))
            self.save(photo)
            result = doc.enhance(self.source, self.output, quad="auto")
        self.assertIn("quad_net", result["operations"])
        self.assertIn("perspective", result["operations"])
        self.assertEqual(len(seen), 1)
        np.testing.assert_allclose(seen[0], target, atol=1.0)

    def test_an_ambiguous_sheet_is_not_resolved_with_the_quad_net(self):
        photo = DocumentTests.desk_photo()
        target = np.float32([[110, 125], [889, 125], [889, 1124], [110, 1124]])
        with contextlib.ExitStack() as stack:
            stack.enter_context(mock.patch.object(doc, "osd_rotation", return_value=(0, None)))
            stack.enter_context(mock.patch.object(doc, "find_sheet", return_value=(None, True)))
            detect = stack.enter_context(mock.patch.object(self.module, "detect",
                                                           return_value=(target, {})))
            self.save(photo)
            result = doc.enhance(self.source, self.output, quad="auto")
        detect.assert_not_called()
        self.assertIn("geometry_ambiguous", result["warnings"])

    def test_quad_off_never_consults_the_model(self):
        photo = DocumentTests.desk_photo()
        with contextlib.ExitStack() as stack:
            stack.enter_context(mock.patch.object(doc, "osd_rotation", return_value=(0, None)))
            stack.enter_context(mock.patch.object(doc, "find_sheet", return_value=(None, False)))
            detect = stack.enter_context(mock.patch.object(self.module, "detect"))
            self.save(photo)
            for kwargs in ({}, {"quad": "off"}):
                self.output.unlink(missing_ok=True)
                doc.enhance(self.source, self.output, **kwargs)
        detect.assert_not_called()

    def test_quad_net_is_reported_only_when_the_geometry_actually_changed(self):
        photo = DocumentTests.desk_photo()
        target = np.float32([[110, 125], [889, 125], [889, 1124], [110, 1124]])
        with contextlib.ExitStack() as stack:
            stack.enter_context(mock.patch.object(doc, "osd_rotation", return_value=(0, None)))
            stack.enter_context(mock.patch.object(doc, "find_sheet", return_value=(None, False)))
            stack.enter_context(mock.patch.object(self.module, "detect",
                                                  return_value=(target, {"confidence": 0.9})))
            stack.enter_context(mock.patch.object(doc, "perspective", return_value=None))
            self.save(photo)
            result = doc.enhance(self.source, self.output, quad="auto")
        self.assertNotIn("quad_net", result["operations"])

    def test_a_network_quad_at_the_frame_border_still_rectifies(self):
        """The network fills a close-up photo, so its corners touch the edge and cannot be expanded."""
        photo = DocumentTests.desk_photo()
        border = np.float32([[8, 6], [991, 6], [991, 1243], [8, 1243]])
        seen = []
        original = doc.perspective

        def spy(rgb, quad, max_side):
            seen.append(np.asarray(quad, np.float32).copy())
            return original(rgb, quad, max_side)

        with contextlib.ExitStack() as stack:
            stack.enter_context(mock.patch.object(doc, "osd_rotation", return_value=(0, None)))
            stack.enter_context(mock.patch.object(doc, "find_sheet", return_value=(None, False)))
            stack.enter_context(mock.patch.object(doc, "perspective", side_effect=spy))
            stack.enter_context(mock.patch.object(self.module, "detect",
                                                  return_value=(border, {"confidence": 0.95})))
            self.save(photo)
            result = doc.enhance(self.source, self.output, quad="auto")
        self.assertIn("quad_net", result["operations"])
        self.assertIn("perspective", result["operations"])
        expanded = seen[0].mean(axis=0) + (seen[0] - seen[0].mean(axis=0)) * 1.025
        self.assertTrue(np.all(expanded[:, 0] < photo.shape[1]))
        self.assertTrue(np.all(expanded[:, 1] < photo.shape[0]))
        self.assertLess(float(np.abs(seen[0] - border).max()), 12.0)

    def test_fit_quad_leaves_an_interior_quad_alone(self):
        interior = np.float32([[100, 100], [800, 100], [800, 1000], [100, 1000]])
        np.testing.assert_allclose(doc.fit_quad(interior, 1000, 1250), interior, atol=1e-3)

    # --- the network can find a printed border instead of the sheet, which cuts letterheads and stamps

    def test_beyond_sheet_reads_the_band_outside_the_quad(self):
        photo = DocumentTests.desk_photo()
        printed_frame = np.float32([[180, 190], [820, 190], [820, 1060], [180, 1060]])
        page = np.float32([[110, 125], [889, 125], [889, 1124], [110, 1124]])
        self.assertGreater(doc.beyond_sheet(photo, printed_frame), 0.9)
        self.assertLess(doc.beyond_sheet(photo, page), 0.1)

    def test_a_quad_surrounded_by_more_paper_is_not_cropped(self):
        """A printed frame inside a big sheet: the paper continues past every edge, so nothing is cut."""
        photo = DocumentTests.desk_photo()
        frame = np.float32([[180, 190], [820, 190], [820, 1060], [180, 1060]])
        with contextlib.ExitStack() as stack:
            stack.enter_context(mock.patch.object(doc, "osd_rotation", return_value=(0, None)))
            stack.enter_context(mock.patch.object(doc, "find_sheet", return_value=(None, False)))
            stack.enter_context(mock.patch.object(self.module, "detect",
                                                  return_value=(frame, {"confidence": 0.93})))
            self.save(photo)
            result = doc.enhance(self.source, self.output, quad="auto")
        self.assertNotIn("quad_net", result["operations"])
        self.assertNotIn("perspective", result["operations"])
        self.assertIn("quad_net_page_continues", result["warnings"])
        after = cv2.imdecode(np.frombuffer(self.output.read_bytes(), np.uint8), cv2.IMREAD_COLOR)
        self.assertEqual(after.shape[:2], photo.shape[:2])

    def test_a_quad_at_a_real_sheet_edge_still_crops(self):
        photo = DocumentTests.desk_photo()
        target = np.float32([[110, 125], [889, 125], [889, 1124], [110, 1124]])
        with contextlib.ExitStack() as stack:
            stack.enter_context(mock.patch.object(doc, "osd_rotation", return_value=(0, None)))
            stack.enter_context(mock.patch.object(doc, "find_sheet", return_value=(None, False)))
            stack.enter_context(mock.patch.object(self.module, "detect",
                                                  return_value=(target, {"confidence": 0.95})))
            self.save(photo)
            result = doc.enhance(self.source, self.output, quad="auto")
        self.assertIn("quad_net", result["operations"])
        self.assertNotIn("quad_net_page_continues", result["warnings"])

    def test_the_quad_flag_is_validated_like_the_other_switches(self):
        output = io.StringIO()
        with contextlib.redirect_stdout(output):
            code = doc.main(["--input", str(SCRIPT), "--output", str(self.root / "unused.jpg"),
                             "--quad", "sometimes"])
        self.assertEqual(code, 1)
        self.assertEqual(json.loads(output.getvalue()),
                         {"status": "failed", "reason": "invalid_arguments"})
        with self.assertRaises(doc.DocumentError) as caught:
            doc.enhance(str(SCRIPT), str(self.root / "unused.jpg"), quad="sometimes")
        self.assertEqual(str(caught.exception), "invalid_arguments")

    def test_the_pinned_network_locates_a_sheet_the_edge_rules_cannot_see(self):
        """The accuracy gate: the real blobs on a dim desk photo whose border vanishes in shadow."""
        if not self.module.usable():
            self.skipTest("ncnn and the pinned blobs are required for the network itself")
        photo = DocumentTests.desk_photo()
        target = np.float32([[110, 125], [889, 125], [889, 1124], [110, 1124]])
        self.assertEqual(doc.find_sheet(photo, doc.text_evidence(photo)), (None, False))
        sheet, info = self.module.detect(photo)
        self.assertIsNotNone(sheet, f"declined: {info}")
        diagonal = float(np.hypot(*(target[2] - target[0])))
        error = float(np.sqrt(((sheet - target) ** 2).sum(1)).mean()) / diagonal * 100.0
        self.assertLess(error, 3.0, f"corner error {error:.2f}% of the diagonal")
        self.assertGreater(info["confidence"], 0.5)

    def test_the_network_crops_a_dim_desk_photo_end_to_end(self):
        """Wiring plus the real blobs: the page comes back framed, not full-frame."""
        if not self.module.usable():
            self.skipTest("ncnn and the pinned blobs are required for the network itself")
        photo = DocumentTests.desk_photo()
        with mock.patch.object(doc, "find_sheet", return_value=(None, False)):
            result = self.render(photo, quad="auto")
        self.assertIn("quad_net", result["operations"])
        self.assertIn("perspective", result["operations"])
        self.assertAlmostEqual(result["width"] / float(result["height"]), 780.0 / 1000.0, delta=0.06)


@unittest.skipUnless(AVAILABLE, "OpenCV, NumPy and Pillow are required")
class OsdTests(unittest.TestCase):
    def test_confident_osd_runs_cli_without_shell_and_sets_thread_limit(self):
        rgb = np.full((300, 400, 3), 240, np.uint8)
        for angle in (0, 90, 180, 270):
            response = subprocess.CompletedProcess([], 0,
                f"Rotate: {angle}\nOrientation confidence: 15.25\nScript: Latin\n".encode(), b"")
            with mock.patch.object(doc.subprocess, "run", return_value=response) as run:
                rotation, warning = doc.osd_rotation(rgb, "binary path/tesseract;not-a-shell", 4)
            self.assertEqual((rotation, warning), (angle, None))
            args, kwargs = run.call_args
            self.assertIsInstance(args[0], list)
            self.assertEqual(args[0][0], "binary path/tesseract;not-a-shell")
            self.assertIn("--psm", args[0])
            self.assertEqual(args[0][args[0].index("--psm") + 1], "0")
            self.assertEqual(kwargs["env"]["OMP_THREAD_LIMIT"], "1")
            self.assertEqual(kwargs["timeout"], 4)
            self.assertFalse(kwargs["shell"])
            self.assertTrue(kwargs["input"].startswith(b"\x89PNG"))

    def test_low_confidence_and_invalid_output_never_rotate(self):
        rgb = np.full((300, 400, 3), 240, np.uint8)
        for stdout, expected in ((b"Rotate: 90\nOrientation confidence: 14.99\n", "osd_low_confidence"),
                                 (b"Rotate: 45\nOrientation confidence: 99\n", "osd_invalid"),
                                 (b"Rotate: 180\nOrientation confidence: nan\n", "osd_invalid"),
                                 (b"private OCR text and path", "osd_invalid")):
            response = subprocess.CompletedProcess([], 0, stdout, b"private path")
            with mock.patch.object(doc.subprocess, "run", return_value=response):
                self.assertEqual(doc.osd_rotation(rgb, "tesseract", 15), (0, expected))

    def test_missing_timeout_and_insufficient_text_are_safe_skips(self):
        rgb = np.full((300, 400, 3), 240, np.uint8)
        for error, warning in ((FileNotFoundError("private path"), "osd_unavailable"),
                               (subprocess.TimeoutExpired("private path", 1), "osd_timeout"),
                               (OSError("private details"), "osd_failed")):
            with mock.patch.object(doc.subprocess, "run", side_effect=error):
                self.assertEqual(doc.osd_rotation(rgb, "tesseract", 1), (0, warning))
        response = subprocess.CompletedProcess([], 1, b"", b"Too few characters. private path")
        with mock.patch.object(doc.subprocess, "run", return_value=response):
            self.assertEqual(doc.osd_rotation(rgb, "tesseract", 1), (0, "osd_insufficient_text"))

    def test_rotation_direction_maps_pixels_clockwise(self):
        rgb = np.arange(18, dtype=np.uint8).reshape(2, 3, 3)
        for degrees, target in ((90, (0, -1)), (180, (-1, -1)), (270, (-1, 0))):
            rotated = doc.rotate_clockwise(rgb, degrees)
            np.testing.assert_array_equal(rotated[target], rgb[0, 0])
            self.assertEqual(sorted(rotated.ravel().tolist()), sorted(rgb.ravel().tolist()))
        np.testing.assert_array_equal(doc.rotate_clockwise(rgb, 0), rgb)


if __name__ == "__main__":
    unittest.main()
