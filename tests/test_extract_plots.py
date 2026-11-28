import importlib.util
import unittest
from pathlib import Path
from unittest.mock import patch

import cv2
import numpy as np

path = Path(__file__).resolve().parents[1] / "tools" / "extract_plots.py"
spec = importlib.util.spec_from_file_location("extract_plots", path)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class PlotExtractionTests(unittest.TestCase):
    def setUp(self):
        self.image = np.zeros((100, 160, 3), dtype=np.uint8)
        cv2.rectangle(self.image, (10, 10), (50, 50), (100, 220, 240), -1)
        cv2.rectangle(self.image, (80, 10), (120, 50), (100, 220, 240), -1)
        self.config = {
            "hsv_lower": [15, 15, 150],
            "hsv_upper": [45, 255, 255],
            "regions": [[0, 0, 160, 100]],
            "min_area": 100,
            "max_area": 3000,
            "close_kernel": 1,
            "erode_kernel": 1,
            "approx_epsilon": 0.02,
            "low_confidence": 0.7,
        }

    def test_duplicates_are_flagged_and_not_exported(self):
        with patch.object(module, "recognize", side_effect=[("1", 0.9), ("1", 0.8)]):
            shapes, report = module.extract(self.image, self.config, {"1", "2"})
        self.assertEqual(shapes, {})
        self.assertEqual(report["duplicates"], ["1"])
        self.assertEqual(report["missing"], ["1", "2"])
        self.assertEqual(len(report["candidates"]), 2)

    def test_unexpected_and_low_confidence_are_reported(self):
        with patch.object(module, "recognize", side_effect=[("1", 0.4), ("9", 0.9)]):
            shapes, report = module.extract(self.image, self.config, {"1", "2"})
        self.assertEqual(set(shapes), {"1"})
        self.assertEqual(report["low_confidence"], ["1"])
        self.assertEqual(report["missing"], ["2"])
        self.assertEqual(report["unexpected"], ["9"])
        self.assertEqual(len(shapes["1"]["polygon"]), 4)

    def test_line_extraction_finds_closed_regions_in_clean_image(self):
        image = np.full((100, 160, 3), (210, 245, 255), np.uint8)
        for x in [20, 50, 80, 110]:
            cv2.line(image, (x, 10), (x, 90), (190, 190, 190), 1)
        for y in [10, 30, 50, 70, 90]:
            cv2.line(image, (20, y), (110, y), (190, 190, 190), 1)
        config = {
            "line_threshold": 3, "line_gap": 3, "min_area": 30, "max_area": 1000,
            "min_width": 10, "max_width": 40, "min_height": 10, "max_height": 30,
            "regions": [[0, 0, 160, 100]], "hsv_lower": [10, 0, 180],
            "hsv_upper": [45, 100, 255], "minimum_fill": 0.5, "approx_epsilon": 0.02,
        }
        candidates = module.detect_image_line_regions(image, config)
        self.assertTrue(candidates)
        self.assertTrue(all(4 <= len(candidate["polygon"]) <= 6 for candidate in candidates))


if __name__ == "__main__":
    unittest.main()
