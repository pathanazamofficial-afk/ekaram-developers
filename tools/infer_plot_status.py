#!/usr/bin/env python3
"""Generate review-only plot status suggestions from clean and marked images."""

import argparse
import json
import sys
from pathlib import Path

import cv2
import numpy as np
import pytesseract

sys.path.insert(0, str(Path(__file__).resolve().parent))
import extract_plots


def align_marked(clean, marked):
    detector = cv2.SIFT_create(nfeatures=10000, contrastThreshold=0.015)
    clean_keypoints, clean_descriptors = detector.detectAndCompute(
        cv2.cvtColor(clean, cv2.COLOR_BGR2GRAY), None)
    marked_keypoints, marked_descriptors = detector.detectAndCompute(
        cv2.cvtColor(marked, cv2.COLOR_BGR2GRAY), None)
    if clean_descriptors is None or marked_descriptors is None:
        return None, "Insufficient image features for alignment."
    matches = cv2.BFMatcher().knnMatch(marked_descriptors, clean_descriptors, k=2)
    good = [pair[0] for pair in matches if len(pair) == 2 and pair[0].distance < 0.7 * pair[1].distance]
    if len(good) < 12:
        return None, f"Only {len(good)} feature matches; at least 12 are required."
    source = np.float32([marked_keypoints[match.queryIdx].pt for match in good])
    target = np.float32([clean_keypoints[match.trainIdx].pt for match in good])
    matrix, mask = cv2.findHomography(source, target, cv2.RANSAC, 4)
    if matrix is None or mask is None:
        return None, "A homography could not be estimated."
    inliers = mask.ravel().astype(bool)
    source_inliers = source[inliers]
    unique = np.unique(np.round(source_inliers, 1), axis=0)
    target_unique = np.unique(np.round(target[inliers], 1), axis=0)
    spread = cv2.contourArea(cv2.convexHull(unique)) / (marked.shape[0] * marked.shape[1]) if len(unique) >= 3 else 0
    target_area = cv2.contourArea(cv2.convexHull(target_unique)) if len(target_unique) >= 3 else 0
    if len(unique) < 12 or len(target_unique) < 12 or target_area < 100 or inliers.mean() < 0.5 or spread < 0.08:
        return None, f"Alignment rejected: {len(unique)} distinct inliers, {inliers.mean():.0%} inliers, {spread:.0%} spatial coverage."
    height, width = marked.shape[:2]
    corners = cv2.perspectiveTransform(np.float32([[[0, 0], [width, 0], [width, height], [0, height]]]), matrix)[0]
    if (not np.isfinite(corners).all() or not cv2.isContourConvex(corners)
            or abs(cv2.contourArea(corners)) < 100
            or np.any(corners[:, 0] < -clean.shape[1]) or np.any(corners[:, 0] > clean.shape[1] * 2)
            or np.any(corners[:, 1] < -clean.shape[0]) or np.any(corners[:, 1] > clean.shape[0] * 2)):
        return None, "Alignment rejected: implausible projected crop."
    return matrix, f"Alignment accepted: {len(unique)} distinct inliers, {inliers.mean():.0%} inliers, {spread:.0%} spatial coverage."


def classify_polygon(polygon, marked_hsv, coverage, config):
    mask = np.zeros(coverage.shape, dtype=np.uint8)
    cv2.fillPoly(mask, [np.asarray(polygon, dtype=np.int32)], 255)
    total = cv2.countNonZero(mask)
    if not total:
        return {"status": None, "reason": "Empty polygon."}
    observed = cv2.bitwise_and(mask, coverage)
    count = cv2.countNonZero(observed)
    fraction = count / total
    if fraction < config["minimum_coverage"]:
        return {"status": None, "reason": "Marked image does not cover enough of this plot.", "coverage": round(fraction, 3)}
    yellow = cv2.inRange(marked_hsv, np.array(config["yellow_lower"], np.uint8), np.array(config["yellow_upper"], np.uint8))
    green = cv2.inRange(marked_hsv, np.array(config["green_lower"], np.uint8), np.array(config["green_upper"], np.uint8))
    yellow_fraction = cv2.countNonZero(cv2.bitwise_and(yellow, observed)) / count
    green_fraction = cv2.countNonZero(cv2.bitwise_and(green, observed)) / count
    status = "available"
    if yellow_fraction > config["paint_fraction"]:
        status = "booked"
    elif green_fraction > config["paint_fraction"]:
        status = "sold"
    return {
        "status": status, "reason": "Inferred from marked image; confirmation required.",
        "coverage": round(fraction, 3), "yellow_fraction": round(yellow_fraction, 3),
        "green_fraction": round(green_fraction, 3),
    }


def infer(shapes, inventory, clean, marked, config):
    matrix, alignment = align_marked(clean, marked)
    warped_hsv = coverage = None
    if matrix is not None:
        size = (clean.shape[1], clean.shape[0])
        warped = cv2.warpPerspective(marked, matrix, size)
        coverage = cv2.warpPerspective(np.full(marked.shape[:2], 255, np.uint8), matrix, size, flags=cv2.INTER_NEAREST)
        warped_hsv = cv2.cvtColor(warped, cv2.COLOR_BGR2HSV)
    results = {}
    for number in sorted(inventory, key=int):
        shape = shapes.get(number)
        if shape is None:
            results[number] = {"status": None, "reason": "No uniquely identified clean-image polygon; manual review required."}
        elif shape["confidence"] < config["low_confidence"]:
            results[number] = {"status": None, "reason": "Low OCR confidence; manual review required."}
        elif matrix is None:
            results[number] = {"status": None, "reason": "Image alignment could not be verified."}
        else:
            results[number] = classify_polygon(shape["polygon"], warped_hsv, coverage, config)
    return results, alignment, matrix is not None


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--config", type=Path, default=extract_plots.ROOT / "tools/clean-status-config.json")
    parser.add_argument("--tesseract", help="Path to Tesseract executable")
    parser.add_argument("--force", action="store_true", help="Overwrite previous review outputs")
    args = parser.parse_args()
    config = json.loads(args.config.read_text(encoding="utf-8"))
    if args.tesseract:
        pytesseract.pytesseract.tesseract_cmd = args.tesseract
    outputs = [extract_plots.path_from_root(config[key]) for key in ("status_output", "report_output", "shapes_output", "debug_image")]
    if not args.force and any(path.exists() for path in outputs):
        raise FileExistsError("Review output already exists; back it up or use --force.")
    clean = cv2.imread(str(extract_plots.path_from_root(config["image"])))
    marked = cv2.imread(str(extract_plots.path_from_root(config["marked_image"])))
    if clean is None or marked is None:
        raise ValueError("Both clean and marked images are required.")
    inventory = extract_plots.read_inventory(extract_plots.path_from_root(config["plots_csv"]))
    shapes, report = extract_plots.extract(clean, config, inventory)
    results, alignment, accepted = infer(shapes, inventory, clean, marked, config)
    report["alignment"] = alignment
    report["alignment_accepted"] = accepted
    report["source_image"] = config["image"]
    report["review_required"] = [number for number, result in results.items() if result["status"] is None]
    reliable_shapes = {number: shape for number, shape in shapes.items()
                       if shape["confidence"] >= config["low_confidence"]}
    report["high_confidence_matches"] = len(reliable_shapes)
    for path in outputs:
        path.parent.mkdir(parents=True, exist_ok=True)
    outputs[0].write_text(json.dumps(results, indent=2) + "\n", encoding="utf-8")
    outputs[1].write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    outputs[2].write_text(json.dumps(reliable_shapes, indent=2) + "\n", encoding="utf-8")
    debug = clean.copy()
    overlay = clean.copy()
    colors = {"booked": (0, 220, 255), "sold": (0, 180, 0), "available": (220, 180, 0), None: (128, 128, 128)}
    for candidate in report["candidates"]:
        number = candidate["number"]
        result = results.get(number)
        color = ((0, 140, 255) if number in shapes and candidate["confidence"] < config["low_confidence"]
                 else colors[result["status"]] if number in shapes and result else (0, 0, 255))
        polygon = np.asarray(candidate["polygon"], np.int32)
        cv2.fillPoly(overlay, [polygon], color)
    debug = cv2.addWeighted(overlay, 0.35, debug, 0.65, 0)
    for candidate in report["candidates"]:
        number = candidate["number"]
        result = results.get(number)
        color = ((0, 140, 255) if number in shapes and candidate["confidence"] < config["low_confidence"]
                 else colors[result["status"]] if number in shapes and result else (0, 0, 255))
        polygon = np.asarray(candidate["polygon"], np.int32)
        cv2.polylines(debug, [polygon], True, color, 1)
        cv2.putText(debug, number or "?", tuple(map(int, candidate["centroid"])), cv2.FONT_HERSHEY_SIMPLEX, 0.3, color, 1)
    cv2.rectangle(debug, (0, 0), (min(debug.shape[1] - 1, 750), 26), (255, 255, 255), -1)
    cv2.putText(debug, f"High-confidence matches: {len(reliable_shapes)}/{len(inventory)}; alignment: {'accepted' if accepted else 'REJECTED'}",
                (5, 18), cv2.FONT_HERSHEY_SIMPLEX, 0.45, (0, 0, 0), 1)
    if not cv2.imwrite(str(outputs[3]), debug):
        raise OSError("Unable to write the status debug image.")
    print(f"Clean-image OCR guesses: {len(shapes)}, high-confidence: {len(reliable_shapes)}/{len(inventory)}. {alignment}")
    print(f"Manual review required: {len(report['review_required'])}. No database statuses were changed.")
    return 0 if accepted and len(reliable_shapes) else 2


if __name__ == "__main__":
    try:
        sys.exit(main())
    except (OSError, ValueError, KeyError, json.JSONDecodeError, cv2.error, pytesseract.TesseractError) as error:
        print(f"Analysis failed: {error}", file=sys.stderr)
        sys.exit(1)
