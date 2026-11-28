#!/usr/bin/env python3
"""Extract unverified plot candidates from a layout image for manual review."""

import argparse
import csv
import json
import sys
from collections import Counter
from pathlib import Path

import cv2
import numpy as np
import pymupdf
import pytesseract

ROOT = Path(__file__).resolve().parent.parent


def path_from_root(value):
    return ROOT / value


def read_inventory(path):
    with path.open(newline="", encoding="utf-8-sig") as file:
        reader = csv.DictReader(file)
        if not reader.fieldnames or "plot_number" not in reader.fieldnames:
            raise ValueError("CSV must have a plot_number column")
        numbers = [row["plot_number"].strip() for row in reader]
    if not numbers or any(not number.isdigit() for number in numbers):
        raise ValueError("CSV must contain numeric plot numbers without blanks")
    if len(set(numbers)) != len(numbers):
        raise ValueError("CSV contains duplicate plot numbers")
    return set(numbers)


def detect_contours(image, config):
    hsv = cv2.cvtColor(image, cv2.COLOR_BGR2HSV)
    lower = np.array(config["hsv_lower"], dtype=np.uint8)
    upper = np.array(config["hsv_upper"], dtype=np.uint8)
    mask = cv2.inRange(hsv, lower, upper)
    regions = config["regions"]
    if not regions:
        raise ValueError("At least one image region is required")
    region_mask = np.zeros(mask.shape, dtype=np.uint8)
    for x1, y1, x2, y2 in regions:
        if not (0 <= x1 < x2 <= image.shape[1] and 0 <= y1 < y2 <= image.shape[0]):
            raise ValueError("Each image region must be inside the original image")
        region_mask[y1:y2, x1:x2] = 255
    mask = cv2.bitwise_and(mask, region_mask)
    kernel_size = int(config["close_kernel"])
    if kernel_size < 1:
        raise ValueError("close_kernel must be at least 1")
    kernel = cv2.getStructuringElement(cv2.MORPH_RECT, (kernel_size, kernel_size))
    mask = cv2.morphologyEx(mask, cv2.MORPH_CLOSE, kernel)
    erode_size = int(config["erode_kernel"])
    if erode_size < 1:
        raise ValueError("erode_kernel must be at least 1")
    mask = cv2.erode(mask, np.ones((erode_size, erode_size), dtype=np.uint8))
    contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    candidates = []
    for contour in contours:
        area = cv2.contourArea(contour)
        if not config["min_area"] <= area <= config["max_area"]:
            continue
        perimeter = cv2.arcLength(contour, True)
        polygon = cv2.approxPolyDP(contour, config["approx_epsilon"] * perimeter, True)
        if not 4 <= len(polygon) <= 6 or not cv2.isContourConvex(polygon):
            continue
        moments = cv2.moments(contour)
        if not moments["m00"]:
            continue
        candidates.append({
            "polygon": polygon.reshape(-1, 2).tolist(),
            "centroid": [round(moments["m10"] / moments["m00"], 2),
                         round(moments["m01"] / moments["m00"], 2)],
            "bbox": list(cv2.boundingRect(contour)),
        })
    return sorted(candidates, key=lambda item: (item["centroid"][1], item["centroid"][0]))


def detect_image_line_regions(image, config):
    gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
    hsv = cv2.cvtColor(image, cv2.COLOR_BGR2HSV)
    horizontal = cv2.morphologyEx(gray, cv2.MORPH_BLACKHAT, np.ones((7, 1), np.uint8))
    vertical = cv2.morphologyEx(gray, cv2.MORPH_BLACKHAT, np.ones((1, 9), np.uint8))
    horizontal = cv2.morphologyEx(np.uint8(horizontal > config["line_threshold"]) * 255,
                                  cv2.MORPH_OPEN, np.ones((1, 7), np.uint8))
    vertical = cv2.morphologyEx(np.uint8(vertical > config["line_threshold"]) * 255,
                                cv2.MORPH_OPEN, np.ones((7, 1), np.uint8))
    gap = config["line_gap"]
    horizontal = cv2.morphologyEx(horizontal, cv2.MORPH_CLOSE, np.ones((1, gap), np.uint8))
    vertical = cv2.morphologyEx(vertical, cv2.MORPH_CLOSE, np.ones((gap, 1), np.uint8))
    _, labels, stats, centroids = cv2.connectedComponentsWithStats(255 - cv2.bitwise_or(horizontal, vertical))
    candidates = []
    for label, (x, y, width, height, area) in enumerate(stats[1:], 1):
        cx, cy = centroids[label]
        if not (config["min_area"] <= area <= config["max_area"]
                and config["min_width"] <= width <= config["max_width"]
                and config["min_height"] <= height <= config["max_height"]
                and any(x1 <= cx < x2 and y1 <= cy < y2 for x1, y1, x2, y2 in config["regions"])):
            continue
        crop = hsv[y:y + height, x:x + width]
        cream = cv2.inRange(crop, np.array(config["hsv_lower"], np.uint8), np.array(config["hsv_upper"], np.uint8))
        if cv2.countNonZero(cream) / (width * height) < config["minimum_fill"]:
            continue
        component = np.uint8(labels[y:y + height, x:x + width] == label) * 255
        contours, _ = cv2.findContours(component, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        if not contours:
            continue
        contour = max(contours, key=cv2.contourArea)
        polygon = cv2.approxPolyDP(contour, config["approx_epsilon"] * cv2.arcLength(contour, True), True)
        if not 4 <= len(polygon) <= 6 or not cv2.isContourConvex(polygon):
            continue
        points = polygon.reshape(-1, 2) + np.array([x, y])
        candidates.append({
            "polygon": points.tolist(), "centroid": [round(float(cx), 2), round(float(cy), 2)],
            "bbox": [int(x), int(y), int(width), int(height)],
        })
    return sorted(candidates, key=lambda item: (item["centroid"][1], item["centroid"][0]))


def detect_pdf_regions(image, config):
    with pymupdf.open(path_from_root(config["pdf"])) as document:
        if len(document) != 1:
            raise ValueError("The PDF vector extractor requires a single-page layout")
        page = document[0]
        scale_x = image.shape[1] / page.rect.width
        scale_y = image.shape[0] / page.rect.height
        if abs(scale_x - scale_y) > 0.002:
            raise ValueError("Reference image dimensions do not match the PDF page")
        boundaries = np.zeros(image.shape[:2], dtype=np.uint8)
        for drawing in page.get_drawings():
            color = drawing.get("color")
            if color is None or not any(
                all(abs(value - wanted) <= config["vector_color_tolerance"]
                    for value, wanted in zip(color, target))
                for target in config["vector_colors"]
            ):
                continue
            for item in drawing["items"]:
                if item[0] != "l":
                    continue
                points = []
                for point in item[1:3]:
                    rotated = point * page.rotation_matrix
                    points.append((round(rotated.x * scale_x), round(rotated.y * scale_y)))
                cv2.line(boundaries, points[0], points[1], 255, config["boundary_width"])
    size = int(config["boundary_dilate"])
    if size < 1:
        raise ValueError("boundary_dilate must be at least 1")
    boundaries = cv2.dilate(boundaries, np.ones((size, size), dtype=np.uint8))
    count, labels, stats, centroids = cv2.connectedComponentsWithStats(255 - boundaries, 8)
    candidates = []
    for label in range(1, count):
        x, y, width, height, area = (int(value) for value in stats[label])
        cx, cy = centroids[label]
        if not (config["min_area"] <= area <= config["max_area"]
                and config["min_width"] <= width <= config["max_width"]
                and config["min_height"] <= height <= config["max_height"]
                and any(x1 <= cx < x2 and y1 <= cy < y2
                        for x1, y1, x2, y2 in config["regions"])):
            continue
        component = np.uint8(labels[y:y + height, x:x + width] == label) * 255
        contours, _ = cv2.findContours(component, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        if not contours:
            continue
        contour = max(contours, key=cv2.contourArea)
        polygon = cv2.approxPolyDP(contour, config["approx_epsilon"] * cv2.arcLength(contour, True), True)
        if not 4 <= len(polygon) <= 6 or not cv2.isContourConvex(polygon):
            continue
        points = polygon.reshape(-1, 2) + np.array([x, y])
        candidates.append({
            "polygon": points.tolist(),
            "centroid": [round(float(cx), 2), round(float(cy), 2)],
            "bbox": [x, y, width, height],
        })
    return sorted(candidates, key=lambda item: (item["centroid"][1], item["centroid"][0]))


def recognize(image, candidate, config):
    x, y, width, height = candidate["bbox"]
    if config.get("method") == "pdf_vectors":
        cx, cy = (round(value) for value in candidate["centroid"])
        half_width = int(config["ocr_half_width"])
        half_height = int(config["ocr_half_height"])
        x1, x2 = max(x, cx - half_width), min(x + width, cx + half_width)
        y1, y2 = max(y, cy - half_height), min(y + height, cy + half_height)
        crop = image[y1:y2, x1:x2]
        crop = 255 - cv2.inRange(
            crop, np.array(config["ocr_red_lower"], dtype=np.uint8),
            np.array(config["ocr_red_upper"], dtype=np.uint8))
    elif config.get("method") == "image_lines":
        crop = image[y:y + height, x:x + width]
        blue, green, red = [channel.astype(np.int16) for channel in cv2.split(crop)]
        crop = np.where((red - green > 12) & (red - blue > 12), 0, 255).astype(np.uint8)
    else:
        crop = cv2.cvtColor(image[y:y + height, x:x + width], cv2.COLOR_BGR2GRAY)
    scale = float(config["ocr_scale"])
    if scale <= 0:
        raise ValueError("ocr_scale must be positive")
    gray = cv2.resize(crop, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)
    gray = cv2.copyMakeBorder(gray, 12, 12, 12, 12, cv2.BORDER_CONSTANT, value=255)
    results = pytesseract.image_to_data(
        gray,
        config=f'--psm {int(config["ocr_psm"])} -c tessedit_char_whitelist=0123456789',
        output_type=pytesseract.Output.DICT,
        timeout=15,
    )
    readings = []
    for text, confidence in zip(results["text"], results["conf"]):
        text = text.strip()
        if text.isdigit() and float(confidence) >= 0:
            readings.append((float(confidence), text))
    if not readings:
        return "", 0.0
    confidence, number = max(readings)
    return number, round(min(1.0, confidence / 100), 3)


def extract(image, config, inventory):
    method = config.get("method", "color")
    if method == "pdf_vectors":
        candidates = detect_pdf_regions(image, config)
    elif method == "color":
        candidates = detect_contours(image, config)
    elif method == "image_lines":
        candidates = detect_image_line_regions(image, config)
    else:
        raise ValueError(f"Unknown extraction method: {method}")
    for candidate in candidates:
        candidate["number"], candidate["confidence"] = recognize(image, candidate, config)
        candidate.pop("bbox")
    counts = Counter(item["number"] for item in candidates if item["number"])
    duplicates = sorted((number for number, count in counts.items() if count > 1), key=int)
    shapes = {}
    for item in candidates:
        number = item["number"]
        if number in inventory and counts[number] == 1:
            shapes[number] = {key: item[key] for key in ("polygon", "centroid", "confidence")}
    detected = set(counts)
    report = {
        "image_width": image.shape[1],
        "image_height": image.shape[0],
        "total_inventory": len(inventory),
        "unique_matches": len(shapes),
        "missing": sorted(inventory - set(shapes), key=int),
        "unexpected": sorted(detected - inventory, key=int),
        "duplicates": duplicates,
        "low_confidence": sorted(
            (number for number, item in shapes.items()
             if item["confidence"] < config["low_confidence"]), key=int),
        "unreadable_count": sum(not item["number"] for item in candidates),
        "candidates": candidates,
    }
    return shapes, report


def draw_debug(image, report, config):
    debug = image.copy()
    for x1, y1, x2, y2 in config["regions"]:
        cv2.rectangle(debug, (x1, y1), (x2 - 1, y2 - 1), (255, 180, 0), 1)
    summary = f'Matches: {report["unique_matches"]}/{report["total_inventory"]}; regions: {len(report["candidates"])}'
    cv2.rectangle(debug, (0, 0), (min(debug.shape[1] - 1, 420), 25), (255, 255, 255), -1)
    cv2.putText(debug, summary, (5, 17), cv2.FONT_HERSHEY_SIMPLEX, 0.45, (0, 0, 0), 1)
    duplicates = set(report["duplicates"])
    inventory_extras = set(report["unexpected"])
    for item in report["candidates"]:
        number = item["number"]
        if not number or number in duplicates or number in inventory_extras:
            color = (0, 0, 255)
        elif item["confidence"] < config["low_confidence"]:
            color = (0, 165, 255)
        else:
            color = (0, 180, 0)
        polygon = np.asarray(item["polygon"], dtype=np.int32)
        cv2.polylines(debug, [polygon], True, color, 1)
        x, y = map(int, item["centroid"])
        cv2.putText(debug, number or "?", (x, y), cv2.FONT_HERSHEY_SIMPLEX, 0.3, color, 1)
    return debug


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--config", type=Path, default=ROOT / "tools/extraction-config.json")
    parser.add_argument("--tesseract", help="Path to tesseract.exe")
    parser.add_argument("--force", action="store_true", help="Replace existing extraction outputs")
    args = parser.parse_args()
    config = json.loads(args.config.read_text(encoding="utf-8"))
    executable = args.tesseract or config.get("tesseract_cmd")
    if executable:
        pytesseract.pytesseract.tesseract_cmd = executable
    output = path_from_root(config["output"])
    report_path = path_from_root(config["report"])
    debug_path = path_from_root(config["debug_image"])
    if not args.force and any(path.exists() for path in (output, report_path, debug_path)):
        raise FileExistsError("Output already exists; back it up or use --force to replace it")
    image = cv2.imread(str(path_from_root(config["image"])))
    if image is None:
        raise ValueError(f'Cannot read image: {config["image"]}')
    inventory = read_inventory(path_from_root(config["plots_csv"]))
    shapes, report = extract(image, config, inventory)
    for path in (output, report_path, debug_path):
        path.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(shapes, indent=2) + "\n", encoding="utf-8")
    report_path.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    if not cv2.imwrite(str(debug_path), draw_debug(image, report, config)):
        raise OSError(f"Could not write debug image: {debug_path}")
    print(f'Detected {len(shapes)} of {len(inventory)} plots; {len(report["candidates"])} regions.')
    print("Missing:", ", ".join(report["missing"]) or "none")
    print("Unexpected:", ", ".join(report["unexpected"]) or "none")
    print("Duplicates:", ", ".join(report["duplicates"]) or "none")
    print("Low-confidence:", ", ".join(report["low_confidence"]) or "none")
    print(f'Unreadable regions: {report["unreadable_count"]}. Manual verification is required.')


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, json.JSONDecodeError,
            pytesseract.TesseractNotFoundError, pytesseract.TesseractError,
            RuntimeError) as error:
        print(f"Extraction failed: {error}", file=sys.stderr)
        sys.exit(1)
