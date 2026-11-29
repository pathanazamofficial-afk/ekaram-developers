const calibration = document.querySelector("[data-calibration]");

if (calibration) {
  const initial = JSON.parse(calibration.dataset.initial);
  const numbers = new Set(initial.numbers.map(String));
  const svg = calibration.querySelector("[data-calibration-svg]");
  const shapes = calibration.querySelector("[data-calibration-shapes]");
  const drawing = calibration.querySelector("[data-calibration-drawing]");
  const numberInput = calibration.querySelector("[data-calibration-number]");
  const status = calibration.querySelector("[data-calibration-status]");
  const unmatched = calibration.querySelector("[data-calibration-unmatched]");
  const count = calibration.querySelector("[data-calibration-count]");
  const namespace = "http://www.w3.org/2000/svg";
  let candidates = initial.candidates.map((item) => ({
    number: String(item.number || ""),
    polygon: item.polygon.map((point) => [...point]),
    confidence: Number(item.confidence),
  }));
  let revision = initial.revision;
  let selection = -1;
  let mode = "select";
  let draft = [];
  let history = [];
  let future = [];
  let dragging = null;

  function snapshot() {
    return JSON.stringify(candidates);
  }

  function remember() {
    history.push(snapshot());
    if (history.length > 100) history.shift();
    future = [];
  }

  function svgElement(name, attributes) {
    const element = document.createElementNS(namespace, name);
    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, String(value)));
    return element;
  }

  function counts() {
    const result = new Map();
    candidates.forEach(({ number }) => {
      if (number) result.set(number, (result.get(number) || 0) + 1);
    });
    return result;
  }

  function render() {
    shapes.replaceChildren();
    drawing.replaceChildren();
    unmatched.replaceChildren();
    const numberCounts = counts();
    candidates.forEach((candidate, index) => {
      const state = !numbers.has(candidate.number) || numberCounts.get(candidate.number) !== 1
        ? "invalid"
        : candidate.confidence < 0.7 ? "low" : "high";
      const polygon = svgElement("polygon", {
        points: candidate.polygon.map((point) => point.join(",")).join(" "),
        class: `calibration-region calibration-${state}${selection === index ? " is-selected" : ""}`,
        "data-region-index": index,
      });
      shapes.appendChild(polygon);
      const xs = candidate.polygon.map((point) => point[0]);
      const ys = candidate.polygon.map((point) => point[1]);
      const label = svgElement("text", {
        x: (Math.min(...xs) + Math.max(...xs)) / 2,
        y: (Math.min(...ys) + Math.max(...ys)) / 2,
        class: "calibration-label",
        "text-anchor": "middle",
        "dominant-baseline": "central",
      });
      label.textContent = candidate.number || "?";
      shapes.appendChild(label);
      if (selection === index) {
        candidate.polygon.forEach((point, vertex) => {
          shapes.appendChild(svgElement("circle", {
            cx: point[0], cy: point[1], r: 15,
            class: "calibration-handle", "data-vertex-index": vertex,
          }));
        });
      }
    });
    draft.forEach((point) => drawing.appendChild(svgElement("circle", {
      cx: point[0], cy: point[1], r: 14, class: "calibration-draft-point",
    })));
    if (draft.length > 1) {
      drawing.appendChild(svgElement("polyline", {
        points: draft.map((point) => point.join(",")).join(" "),
        class: "calibration-draft-line",
      }));
    }
    let remaining = 0;
    numbers.forEach((number) => {
      if (numberCounts.get(number) === 1) return;
      remaining += 1;
      const button = document.createElement("button");
      button.type = "button";
      button.textContent = number;
      button.addEventListener("click", () => {
        numberInput.value = number;
        selection = -1;
        draft = [];
        mode = "rectangle";
        status.textContent = `Plot ${number}: click two opposite corners to draw a rectangle.`;
        render();
      });
      unmatched.appendChild(button);
    });
    count.textContent = `(${remaining} of ${numbers.size})`;
  }

  function pointFor(event) {
    const matrix = svg.getScreenCTM();
    if (!matrix) throw new Error("Cannot determine map coordinates.");
    const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(matrix.inverse());
    return [Math.max(0, Math.min(5000, point.x)), Math.max(0, Math.min(3537, point.y))];
  }

  function finishDrawing(points) {
    if (!numbers.has(numberInput.value.trim())) {
      status.textContent = "Choose an existing plot number before drawing.";
      return;
    }
    if (points.length < 3 || points.length > 12) {
      status.textContent = "A polygon needs between 3 and 12 corners.";
      return;
    }
    remember();
    candidates.push({ number: numberInput.value.trim(), polygon: points, confidence: 0 });
    selection = candidates.length - 1;
    mode = "select";
    draft = [];
    status.textContent = "Region added. Review its corners and save your changes.";
    render();
  }

  svg.addEventListener("pointerdown", (event) => {
    const handle = event.target.closest("[data-vertex-index]");
    if (mode === "select" && handle && selection >= 0) {
      event.preventDefault();
      remember();
      dragging = { pointer: event.pointerId, vertex: Number(handle.dataset.vertexIndex) };
      svg.setPointerCapture(event.pointerId);
      return;
    }
    const region = event.target.closest("[data-region-index]");
    if (mode === "select" && region) {
      selection = Number(region.dataset.regionIndex);
      numberInput.value = candidates[selection].number;
      status.textContent = "Drag a corner, change the plot number, or delete this region.";
      render();
    }
  });
  svg.addEventListener("pointermove", (event) => {
    if (!dragging || dragging.pointer !== event.pointerId) return;
    candidates[selection].polygon[dragging.vertex] = pointFor(event);
    render();
  });
  const endDrag = (event) => {
    if (dragging && dragging.pointer === event.pointerId) dragging = null;
  };
  svg.addEventListener("pointerup", endDrag);
  svg.addEventListener("pointercancel", endDrag);
  svg.addEventListener("click", (event) => {
    if (mode === "select") return;
    draft.push(pointFor(event));
    if (mode === "rectangle" && draft.length === 2) {
      const [[x1, y1], [x2, y2]] = draft;
      if (Math.abs(x1 - x2) < 1 || Math.abs(y1 - y2) < 1) {
        draft = [];
        status.textContent = "The rectangle needs two distinct corners.";
      } else {
        finishDrawing([[x1, y1], [x2, y1], [x2, y2], [x1, y2]]);
      }
    } else {
      status.textContent = mode === "rectangle"
        ? "Click the opposite corner."
        : `${draft.length} corners selected. Choose Finish polygon when done.`;
    }
    render();
  });
  calibration.querySelectorAll("[data-calibration-mode]").forEach((button) => {
    button.addEventListener("click", () => {
      mode = button.dataset.calibrationMode;
      draft = [];
      status.textContent = mode === "select" ? "Select a region to edit it." : `Drawing mode: ${mode}.`;
      render();
    });
  });
  calibration.querySelector("[data-calibration-finish]").addEventListener("click", () => {
    if (mode === "polygon") finishDrawing(draft);
  });
  calibration.querySelector("[data-calibration-assign]").addEventListener("click", () => {
    if (selection < 0) {
      status.textContent = "Select a region first.";
      return;
    }
    const number = numberInput.value.trim();
    if (number && !/^\d{1,8}$/.test(number)) {
      status.textContent = "Enter a numeric plot number or leave it blank.";
      return;
    }
    remember();
    candidates[selection].number = number;
    status.textContent = "Plot number updated. Save to apply changes.";
    render();
  });
  calibration.querySelector("[data-calibration-delete]").addEventListener("click", () => {
    if (selection < 0) {
      status.textContent = "Select a region first.";
      return;
    }
    remember();
    candidates.splice(selection, 1);
    selection = -1;
    status.textContent = "Region removed. Save to apply changes.";
    render();
  });
  calibration.querySelector("[data-calibration-undo]").addEventListener("click", () => {
    if (!history.length) return;
    future.push(snapshot());
    candidates = JSON.parse(history.pop());
    selection = -1;
    draft = [];
    render();
  });
  calibration.querySelector("[data-calibration-redo]").addEventListener("click", () => {
    if (!future.length) return;
    history.push(snapshot());
    candidates = JSON.parse(future.pop());
    selection = -1;
    draft = [];
    render();
  });
  calibration.querySelector("[data-calibration-save]").addEventListener("click", async (event) => {
    const button = event.currentTarget;
    if (button.disabled) return;
    button.disabled = true;
    try {
      if (!await AdminDialogs.confirm("Please confirm", "Save the current map calibration and replace the saved map shapes?")) return;
      status.textContent = "Saving map calibration...";
      const submitted = snapshot();
      const body = new URLSearchParams({
        csrf_token: calibration.dataset.csrf,
        revision,
        candidates: submitted,
      });
      const response = await fetch("/api/admin/calibrate-map.php", { method: "POST", body });
      const result = await response.json();
      if (!response.ok || !result.success) {
        status.textContent = `Calibration not saved: ${result.message || "Save failed."}`;
        await AdminDialogs.error("Calibration not saved", status.textContent);
        return;
      }
      revision = result.revision;
      status.textContent = submitted === snapshot()
        ? result.message
        : "The earlier version was saved; current changes still need saving.";
      await AdminDialogs.success("Map calibration saved", status.textContent);
    } catch (error) {
      status.textContent = "The result could not be confirmed. Reload and check the map calibration before retrying.";
      await AdminDialogs.error("Unable to confirm the result", status.textContent);
    } finally {
      button.disabled = false;
    }
  });
  calibration.querySelector("[data-calibration-export]").addEventListener("click", () => {
    const numberCounts = counts();
    const output = {};
    candidates.forEach((candidate) => {
      if (!numbers.has(candidate.number) || numberCounts.get(candidate.number) !== 1) return;
      const xs = candidate.polygon.map((point) => point[0]);
      const ys = candidate.polygon.map((point) => point[1]);
      output[candidate.number] = {
        polygon: candidate.polygon.map(([x, y]) => [x / 5000, y / 3537]),
        centroid: [(Math.min(...xs) + Math.max(...xs)) / 10000, (Math.min(...ys) + Math.max(...ys)) / 7074],
        confidence: candidate.confidence,
        coordinate_space: "normalized",
      };
    });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob([JSON.stringify(output, null, 2)], { type: "application/json" }));
    link.download = "plot-shapes.json";
    link.click();
    URL.revokeObjectURL(link.href);
  });
  calibration.querySelector("[data-calibration-import]").addEventListener("change", async (event) => {
    const file = event.target.files[0];
    if (!file) return;
    try {
      if (file.size > 1000000) throw new Error("File is too large.");
      const input = JSON.parse(await file.text());
      if (!input || Array.isArray(input) || typeof input !== "object") throw new Error("Expected a plot-number object.");
      const imported = Object.entries(input).map(([number, shape]) => {
        if (!/^\d{1,8}$/.test(number) || !shape || !Array.isArray(shape.polygon)
            || shape.polygon.length < 3 || shape.polygon.length > 12
            || !shape.polygon.every((point) => Array.isArray(point) && point.length === 2
              && point.every((coordinate) => typeof coordinate === "number" && Number.isFinite(coordinate)))
            || typeof shape.confidence !== "number" || shape.confidence < 0 || shape.confidence > 1) {
          throw new Error(`Invalid region for plot ${number}.`);
        }
        if (shape.coordinate_space && shape.coordinate_space !== "normalized") {
          throw new Error(`Unsupported coordinate space for plot ${number}.`);
        }
        const polygon = shape.coordinate_space === "normalized"
          ? shape.polygon.map(([x, y]) => [x * 5000, y * 3537])
          : shape.polygon;
        if (!polygon.every(([x, y]) => x >= 0 && x <= 5000 && y >= 0 && y <= 3537)) {
          throw new Error(`Out-of-bounds region for plot ${number}.`);
        }
        return { number, polygon, confidence: shape.confidence };
      });
      remember();
      candidates = imported;
      selection = -1;
      draft = [];
      status.textContent = "JSON imported. Review it and save to apply; Undo restores the previous regions.";
      render();
    } catch (error) {
      status.textContent = `Import failed: ${error.message}`;
    } finally {
      event.target.value = "";
    }
  });
  render();
}
