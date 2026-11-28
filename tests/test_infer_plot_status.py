import sys
import unittest
from pathlib import Path
from unittest.mock import patch

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "tools"))
import infer_plot_status as inference


class StatusInferenceTests(unittest.TestCase):
    def setUp(self):
        self.config = {
            "yellow_lower": [18, 110, 110], "yellow_upper": [38, 255, 255],
            "green_lower": [39, 70, 50], "green_upper": [90, 255, 255],
            "minimum_coverage": 0.98, "paint_fraction": 0.5, "low_confidence": 0.7,
        }
        self.polygon = [[2, 2], [17, 2], [17, 17], [2, 17]]
        self.coverage = np.full((20, 20), 255, np.uint8)

    def test_paint_colors_and_unpainted_plot(self):
        for hsv, expected in [([30, 240, 240], "booked"), ([60, 240, 240], "sold"), ([0, 0, 240], "available")]:
            image = np.full((20, 20, 3), hsv, np.uint8)
            self.assertEqual(inference.classify_polygon(self.polygon, image, self.coverage, self.config)["status"], expected)

    def test_outside_crop_is_not_available(self):
        coverage = self.coverage.copy()
        coverage[:, 10:] = 0
        image = np.zeros((20, 20, 3), np.uint8)
        self.assertIsNone(inference.classify_polygon(self.polygon, image, coverage, self.config)["status"])

    def test_failed_alignment_and_low_confidence_are_unknown(self):
        clean = np.zeros((20, 20, 3), np.uint8)
        shapes = {"1": {"polygon": self.polygon, "confidence": 0.9}, "2": {"polygon": self.polygon, "confidence": 0.2}}
        with patch.object(inference, "align_marked", return_value=(None, "failed")):
            results, _, accepted = inference.infer(shapes, {"1", "2", "3"}, clean, clean, self.config)
        self.assertFalse(accepted)
        self.assertTrue(all(result["status"] is None for result in results.values()))
        self.assertIn("alignment", results["1"]["reason"])
        self.assertIn("confidence", results["2"]["reason"])
        self.assertIn("polygon", results["3"]["reason"])

    def test_featureless_images_do_not_align(self):
        blank = np.zeros((100, 100, 3), np.uint8)
        matrix, _ = inference.align_marked(blank, blank)
        self.assertIsNone(matrix)


if __name__ == "__main__":
    unittest.main()
