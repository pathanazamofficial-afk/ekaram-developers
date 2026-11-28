#!/usr/bin/env python3
"""Extract unverified plot boundaries from the project PDF vector linework."""

import argparse
import csv
import json
import re
import statistics
import sys
from collections import Counter
from pathlib import Path
from xml.sax.saxutils import escape

import cv2
import numpy as np
import pymupdf
import pytesseract
from shapely import set_precision, unary_union
from shapely.geometry import LineString, Point, box
from shapely.ops import polygonize

sys.path.insert(0, str(Path(__file__).resolve().parent))
import extract_plots

ROOT = Path(__file__).resolve().parent.parent


def vector_polygons(page):
    lines = []
    for drawing in page.get_drawings():
        color = drawing.get("color")
        if color is None or not (
            abs(color[0] - 0.498) < 0.03 and color[1] < 0.03 and color[2] > 0.97
            or color[0] > 0.97 and color[1] < 0.03 and color[2] < 0.03
        ):
            continue
        for item in drawing["items"]:
            if item[0] != "l":
                continue
            a, b = item[1] * page.rotation_matrix, item[2] * page.rotation_matrix
            if a != b:
                lines.append(set_precision(LineString([(a.x, a.y), (b.x, b.y)]), 0.1))
    if not lines:
        raise ValueError("No matching PDF boundary lines found.")
    polygons = []
    for polygon in polygonize(unary_union(lines)):
        x1, y1, x2, y2 = polygon.bounds
        x, y = polygon.centroid.x, polygon.centroid.y
        if not (56 <= polygon.area <= 11342 and 7 <= x2 - x1 <= 135
                and 5 <= y2 - y1 <= 135 and 0 <= x < 1482 and 269 <= y < 1010):
            continue
        if 720 < x < 1130 and y > 550:
            continue
        simplified = polygon.simplify(0.3, preserve_topology=True)
        if simplified.is_valid and not simplified.interiors and 3 <= len(simplified.exterior.coords) - 1 <= 12:
            polygons.append(simplified)
    return sorted(polygons, key=lambda p: (p.centroid.y, p.centroid.x))


def ocr_polygon(image, polygon, sx, sy):
    cx, cy = round(polygon.centroid.x * sx), round(polygon.centroid.y * sy)
    left, top = max(0, cx - 45), max(0, cy - 24)
    right, bottom = min(image.shape[1], cx + 45), min(image.shape[0], cy + 24)
    crop = image[top:bottom, left:right]
    if not crop.size:
        return "", 0.0, None
    gray = 255 - cv2.inRange(crop, np.array([0, 0, 175], np.uint8), np.array([125, 125, 255], np.uint8))
    gray = cv2.resize(gray, None, fx=3, fy=3, interpolation=cv2.INTER_CUBIC)
    gray = cv2.copyMakeBorder(gray, 12, 12, 12, 12, cv2.BORDER_CONSTANT, value=255)
    result = pytesseract.image_to_data(gray, config="--psm 7 -c tessedit_char_whitelist=0123456789",
                                       output_type=pytesseract.Output.DICT, timeout=15)
    matches = []
    for i, text in enumerate(result["text"]):
        text = text.strip()
        conf = float(result["conf"][i])
        if not text.isdigit() or conf < 0:
            continue
        x = (left + (result["left"][i] + result["width"][i] / 2 - 12) / 3) / sx
        y = (top + (result["top"][i] + result["height"][i] / 2 - 12) / 3) / sy
        if polygon.covers(Point(x, y)):
            matches.append((conf, text, (x, y)))
    if not matches:
        return "", 0.0, None
    confidence, number, point = max(matches)
    return number, round(confidence / 100, 3), point


def count_possible_fills(page, polygons, drawings):
    fill_bounds = [drawing["rect"] * page.rotation_matrix for drawing in drawings if drawing.get("fill") is not None]
    return sum(any(rect.width * rect.height >= polygon.area * 0.8
                   and box(rect.x0, rect.y0, rect.x1, rect.y1).intersection(polygon).area >= polygon.area * 0.8
                   for rect in fill_bounds) for polygon in polygons)


def render_debug(records):
    svg = ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1684 1191">', '<rect width="1684" height="1191" fill="white"/>']
    counts = Counter(item["number"] for item in records if item["number"])
    for item in records:
        points = " ".join(f"{x*1684:.2f},{y*1191:.2f}" for x, y in item["polygon"])
        color = "#c62828" if not item["number"] or counts[item["number"]] != 1 else "#bd7100" if item["confidence"] < 0.7 else "#285bb0"
        svg.append(f'<polygon points="{points}" fill="none" stroke="{color}" stroke-width="1"/>')
        x, y = item["centroid"]
        svg.append(f'<text x="{x*1684:.2f}" y="{y*1191:.2f}" font-size="7" text-anchor="middle">{escape(item["number"] or "?")}</text>')
    svg.append("</svg>")
    return "\n".join(svg) + "\n"


def table_values(image):
    # Cell boundaries are measured from the cyan lines in the PDF rendering.
    crop = image[1600:3250, 2100:3400]
    hsv = cv2.cvtColor(crop, cv2.COLOR_BGR2HSV)
    mask = cv2.inRange(hsv, (80, 80, 150), (105, 255, 255))
    def centers(values, threshold):
        indices = np.flatnonzero(np.diff(np.r_[False, values > threshold, False]))
        return [int((start + end - 1) / 2) for start, end in zip(indices[::2], indices[1::2])]
    xs = centers(np.count_nonzero(mask, axis=0), 250)
    ys = centers(np.count_nonzero(mask, axis=1), 150)
    if len(xs) != 9 or len(ys) < 25:
        raise ValueError("Could not locate PDF extent-table cell boundaries.")
    readings = {}
    for col in range(3):
        row_count = 23 if col == 2 else 28
        for row in range(row_count):
            top, bottom = ys[row + 1] + 2, ys[row + 2] - 2
            values = []
            for left, right, whitelist in [(xs[col * 3] + 2, xs[col * 3 + 1] - 2, "0123456789-"),
                                            (xs[col * 3 + 1] + 2, xs[col * 3 + 2] - 2, "0123456789.")]:
                cell = crop[top:bottom, left:right]
                b, g, r = cv2.split(cell)
                ink = np.where((r > 150) & (g < 150), 0, 255).astype(np.uint8)
                data = pytesseract.image_to_data(ink, config=f"--psm 7 -c tessedit_char_whitelist={whitelist}",
                                                  output_type=pytesseract.Output.DICT, timeout=15)
                words = [(text.strip(), float(conf)) for text, conf in zip(data["text"], data["conf"])
                         if text.strip() and float(conf) >= 70]
                values.append(words[0][0] if len(words) == 1 else "")
            match = re.fullmatch(r"([1-9]\d{0,2})(?:-([1-9]\d{0,2}))?", values[0])
            if not match or not re.fullmatch(r"\d{2,4}\.\d{2}", values[1]):
                continue
            first, last = int(match[1]), int(match[2] or match[1])
            if not 1 <= first <= last <= 235:
                continue
            for number in range(first, last + 1):
                readings.setdefault(str(number), []).append(float(values[1]))
    return {number: values[0] for number, values in readings.items() if len(set(values)) == 1}


def extract(pdf_path, image, inventory):
    with pymupdf.open(pdf_path) as document:
        if len(document) != 1:
            raise ValueError("Expected the single-page project layout PDF.")
        page = document[0]
        drawings, words = page.get_drawings(), page.get_text("words")
        if not drawings:
            raise ValueError("PDF has no vector drawings; scanned layouts are not supported.")
        polygons = vector_polygons(page)
        possible_fills = count_possible_fills(page, polygons, drawings)
        sx, sy = image.shape[1] / page.rect.width, image.shape[0] / page.rect.height
        records = []
        for polygon in polygons:
            number, confidence, position = ocr_polygon(image, polygon, sx, sy)
            points = [[round(x / page.rect.width, 7), round(y / page.rect.height, 7)]
                      for x, y in list(polygon.exterior.coords)[:-1]]
            centroid = [round(polygon.centroid.x / page.rect.width, 7), round(polygon.centroid.y / page.rect.height, 7)]
            records.append({"number": number, "polygon": points, "centroid": centroid,
                            "confidence": confidence, "text_position": position, "pdf_area": polygon.area})
        counts = Counter(item["number"] for item in records if item["number"])
        matched = {item["number"]: item for item in records if item["number"] in inventory and counts[item["number"]] == 1}
        extents = table_values(image)
        shapes = {number: {"polygon": item["polygon"], "centroid": item["centroid"], "confidence": item["confidence"],
                           "coordinate_space": "normalized"} for number, item in matched.items()}
        candidates = []
        for item in records:
            candidates.append({"number": item["number"],
                               "polygon": [[round(x * 5000, 2), round(y * 3537, 2)] for x, y in item["polygon"]],
                               "centroid": [round(item["centroid"][0] * 5000, 2), round(item["centroid"][1] * 3537, 2)],
                               "confidence": item["confidence"]})
        report = {"pages": 1, "vector_drawings": len(drawings), "real_text_words": len(words),
                  "real_numeric_words": [word[4] for word in words if word[4].isdigit()],
                  "regions": len(records), "unique_matches": len(shapes),
                  "missing": sorted(inventory - set(shapes), key=int),
                  "duplicates": sorted((n for n, count in counts.items() if count > 1), key=int),
                  "unexpected": sorted(set(counts) - inventory, key=int),
                  "low_confidence": sorted((n for n, item in matched.items() if item["confidence"] < 0.7), key=int),
                  "unreadable_count": sum(not item["number"] for item in records),
                  "fill_colors": {"no_plot_sized_fill_candidate": len(records) - possible_fills,
                                  "fill_requires_review": possible_fills},
                  "pdf_table_ocr_extents": extents, "candidates": candidates}
        return shapes, report, records


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--tesseract", required=True)
    parser.add_argument("--output-dir", type=Path, required=True, help="Empty directory for review outputs")
    args = parser.parse_args()
    pytesseract.pytesseract.tesseract_cmd = args.tesseract
    args.output_dir.mkdir(parents=True, exist_ok=True)
    paths = [args.output_dir / name for name in ("plot-shapes.json", "plot-extraction-report.json", "plot-debug.svg")]
    if any(path.exists() for path in paths):
        raise FileExistsError("Output already exists; choose an empty output directory.")
    pdf = ROOT / "public/assets/project-layout-plan.pdf"
    with pymupdf.open(pdf) as doc:
        page = doc[0]
        pixmap = page.get_pixmap(matrix=pymupdf.Matrix(5000 / page.rect.width, 3537 / page.rect.height), alpha=False)
        image = cv2.cvtColor(np.frombuffer(pixmap.samples, np.uint8).reshape(pixmap.height, pixmap.width, 3), cv2.COLOR_RGB2BGR)
    inventory = extract_plots.read_inventory(ROOT / "data/plots.csv")
    shapes, report, records = extract(pdf, image, inventory)
    csv_areas = {}
    with (ROOT / "database/quantum_city_235_plot_prices.csv").open(encoding="utf-8-sig", newline="") as file:
        for row in csv.DictReader(file):
            if re.fullmatch(r"\d+(?:\.\d+)?", row["Area (Sq. Yards)"]):
                csv_areas[row["Plot No."]] = float(row["Area (Sq. Yards)"])
    report["area_mismatches"] = [
        {"plot_number": n, "pdf_ocr_sqyd": area, "inventory_sqyd": csv_areas[n]}
        for n, area in report["pdf_table_ocr_extents"].items()
        if n in csv_areas and abs(area - csv_areas[n]) > 0.02
    ]
    report["area_unverified"] = sorted(inventory - (set(report["pdf_table_ocr_extents"]) & set(csv_areas)), key=int)
    comparable = [(item, report["pdf_table_ocr_extents"][item["number"]])
                  for item in records
                  if item["number"] in shapes and item["number"] in report["pdf_table_ocr_extents"]
                  and item["confidence"] >= 0.7]
    scale = statistics.median(extent / item["pdf_area"] for item, extent in comparable) if comparable else None
    report["geometry_scale_sqyd_per_pdf_unit_squared"] = scale
    report["geometry_area_mismatches"] = [
        {"plot_number": item["number"], "estimated_sqyd": round(item["pdf_area"] * scale, 2),
         "pdf_ocr_sqyd": extent}
        for item, extent in comparable if abs(item["pdf_area"] * scale - extent) / extent > 0.1
    ] if scale else []
    report["geometry_area_unverified"] = sorted(inventory - {item["number"] for item, _ in comparable}, key=int)
    paths[0].write_text(json.dumps(shapes, indent=2) + "\n", encoding="utf-8")
    paths[1].write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    paths[2].write_text(render_debug(records), encoding="utf-8")
    print(f"Vector regions: {len(records)}, unique OCR matches: {len(shapes)}/{len(inventory)}; missing: {len(report['missing'])}.")
    print(f"Duplicates: {report['duplicates']}; extent OCR values: {len(report['pdf_table_ocr_extents'])}; inventory mismatches: {len(report['area_mismatches'])}; geometry mismatches: {len(report['geometry_area_mismatches'])}.")
    print(f"Plot-sized fill candidates requiring review: {report['fill_colors']['fill_requires_review']}. All boundaries and OCR require review.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, cv2.error, pytesseract.TesseractError) as error:
        print(f"PDF extraction failed: {error}", file=sys.stderr)
        sys.exit(1)
