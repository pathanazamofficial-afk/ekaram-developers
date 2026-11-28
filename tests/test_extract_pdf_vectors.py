import sys
import unittest
from pathlib import Path
from unittest.mock import patch

import numpy as np
import pymupdf
from shapely.geometry import Polygon

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "tools"))
import extract_pdf_vectors as extractor


class PdfVectorTests(unittest.TestCase):
    def test_closed_segments_form_one_polygon(self):
        class Page:
            rotation_matrix = pymupdf.Matrix(1, 1)

            def get_drawings(self):
                points = [(100, 300), (140, 300), (140, 320), (100, 320), (100, 300)]
                return [{"color": (0.498, 0, 1), "items": [
                    ("l", pymupdf.Point(a), pymupdf.Point(b)) for a, b in zip(points, points[1:])
                ]}]

        polygons = extractor.vector_polygons(Page())
        self.assertEqual(len(polygons), 1)
        self.assertAlmostEqual(polygons[0].area, 800)

    def test_ocr_number_must_lie_inside_polygon(self):
        image = np.full((400, 200, 3), 255, np.uint8)
        polygon = Polygon([(100, 300), (140, 300), (140, 320), (100, 320)])
        data = {"text": ["42", "99"], "conf": [85, 99], "left": [142, 0],
                "top": [79, 0], "width": [10, 4], "height": [10, 4]}
        with patch.object(extractor.pytesseract, "image_to_data", return_value=data):
            number, confidence, point = extractor.ocr_polygon(image, polygon, 1, 1)
        self.assertEqual(number, "42")
        self.assertEqual(confidence, 0.85)
        self.assertTrue(polygon.covers(extractor.Point(*point)))


if __name__ == "__main__":
    unittest.main()
