const mapSection = document.querySelector("[data-interactive-plot-map]");

if (mapSection) {
  const plots = [...mapSection.querySelectorAll("[data-map-plot]")];
  const search = mapSection.querySelector("[data-map-search]");
  const statusFilter = mapSection.querySelector("[data-map-status]");
  const count = mapSection.querySelector("[data-map-count]");
  const feedback = mapSection.querySelector("[data-map-feedback]");
  const form = mapSection.querySelector("[data-map-position-form]");
  const svg = mapSection.querySelector("[data-project-layout-map]");
  let selectedPlot = null;
  let dragState = null;

  function filterPlots() {
    const query = search?.value.trim().toLocaleLowerCase() || "";
    const status = statusFilter?.value || "";
    let visible = 0;
    plots.forEach((plot) => {
      const statusMatches = !status || plot.dataset.status === status;
      const matches = (!query || plot.dataset.search.toLocaleLowerCase().includes(query))
        && statusMatches;
      plot.toggleAttribute("hidden", !matches);
      if (matches) visible += 1;
    });
    if (count) count.textContent = `${visible} of ${plots.length} plots`;
  }

  function setText(selector, value) {
    const element = mapSection.querySelector(selector);
    if (element) element.textContent = value || "Not recorded";
  }

  function setField(name, value) {
    const input = form?.elements.namedItem(name);
    if (input) input.value = value;
  }

  function updateSelectedStatus(plot) {
    const status = mapSection.querySelector("[data-map-detail-status]");
    if (!status) return;
    status.textContent = plot.dataset.statusLabel;
    status.dataset.plotStatusColor = plot.dataset.status;
  }

  function updatePreview() {
    if (!selectedPlot || !form) return;
    const x = Number(form.elements.namedItem("x").value);
    const y = Number(form.elements.namedItem("y").value);
    const width = Number(form.elements.namedItem("width").value);
    const height = Number(form.elements.namedItem("height").value);
    if (![x, y, width, height].every(Number.isFinite) || width <= 0 || height <= 0) return;
    const left = x - width / 2;
    const top = y - height / 2;
    const points = [
      [left, top],
      [left + width, top],
      [left + width, top + height],
      [left, top + height],
    ];
    const pointsText = points.map((point) => point.map((coordinate) => coordinate.toFixed(2)).join(",")).join(" ");
    const polygon = selectedPlot.querySelector(".map-plot-shape");
    const label = selectedPlot.querySelector(".map-plot-number");
    const handle = selectedPlot.querySelector(".map-plot-resize-handle");
    polygon?.setAttribute("points", pointsText);
    if (label) {
      label.setAttribute("x", String(x));
      label.setAttribute("y", String(y));
    }
    if (handle) {
      handle.setAttribute("x", String(x + width / 2 - 20));
      handle.setAttribute("y", String(y + height / 2 - 20));
    }
    selectedPlot.dataset.x = String(x);
    selectedPlot.dataset.y = String(y);
    selectedPlot.dataset.width = String(width);
    selectedPlot.dataset.height = String(height);
    selectedPlot.dataset.points = pointsText;
  }

  function selectPlot(plot) {
    mapSection.querySelectorAll(".map-plot.is-selected").forEach((item) => item.classList.remove("is-selected"));
    selectedPlot = plot;
    plot.classList.add("is-selected");
    setText("[data-map-detail-title]", `Plot ${plot.dataset.plot}`);
    setText("[data-map-detail-project]", plot.dataset.projectName);
    updateSelectedStatus(plot);
    setText("[data-map-detail-dimensions]", plot.dataset.dimensions);
    setText("[data-map-detail-area]", plot.dataset.area);
    setText("[data-map-detail-facing]", plot.dataset.facingLabel);
    setText("[data-map-detail-rate]", plot.dataset.rate);
    setText("[data-map-detail-price]", plot.dataset.price);
    setText("[data-map-detail-position]", plot.dataset.position === "verified"
      ? "Verified"
      : `Position Pending Verification (${plot.dataset.positionSource})`);

    const adminDetails = mapSection.querySelector("[data-map-admin-details]");
    if (adminDetails) {
      let details = {};
      try {
        details = JSON.parse(plot.dataset.adminDetails || "{}");
      } catch {
        if (feedback) feedback.textContent = "The selected plot's admin details could not be read.";
      }
      setText("[data-map-detail-customer]", details.customer);
      setText("[data-map-detail-phone]", details.phone);
      setText("[data-map-detail-associate]", details.associate);
      setText("[data-map-detail-booking]", [details.booking_reference, details.booking_status].filter(Boolean).join(" · "));
      setText("[data-map-detail-agreement]", details.agreement_status);
      setText("[data-map-detail-registration]", details.registration_status);
      setText("[data-map-detail-paid]", details.paid_amount);
      setText("[data-map-detail-payment]", details.latest_payment);
      setText("[data-map-detail-remarks]", details.remarks);
      setText("[data-map-detail-visit]", details.site_visit);

      const customerLink = mapSection.querySelector("[data-map-customer-link]");
      if (customerLink) {
        customerLink.hidden = !details.customer_id;
        if (details.customer_id) customerLink.href = `/admin/customer.php?id=${encodeURIComponent(details.customer_id)}`;
      }
      const bookingLink = mapSection.querySelector("[data-map-booking-link]");
      if (bookingLink) {
        bookingLink.hidden = !details.booking_id;
        if (details.booking_id) bookingLink.href = `/admin/booking.php?id=${encodeURIComponent(details.booking_id)}`;
      }
      const plotLink = mapSection.querySelector("[data-map-plot-link]");
      if (plotLink) plotLink.href = `/admin/plot.php?id=${encodeURIComponent(plot.dataset.plotId)}&return=%2Fadmin%2Finteractive-map.php`;

      if (form) {
        setField("id", plot.dataset.plotId);
        setField("x", plot.dataset.x);
        setField("y", plot.dataset.y);
        setField("width", plot.dataset.width);
        setField("height", plot.dataset.height);
        setField("position", plot.dataset.position);
      }
    }
    if (feedback) feedback.textContent = "";
  }

  window.addEventListener("plot-status-updated", () => {
    filterPlots();
    if (selectedPlot) updateSelectedStatus(selectedPlot);
  });

  mapSection.addEventListener("click", (event) => {
    const plot = event.target.closest("[data-map-plot]");
    if (plot) selectPlot(plot);
  });
  mapSection.addEventListener("keydown", (event) => {
    const plot = event.target.closest("[data-map-plot]");
    if (plot && (event.key === "Enter" || event.key === " ")) {
      event.preventDefault();
      selectPlot(plot);
    }
  });

  function pointerMapPoint(event) {
    if (!svg) return null;
    const bounds = svg.getBoundingClientRect();
    if (bounds.width <= 0 || bounds.height <= 0) return null;
    return {
      x: ((event.clientX - bounds.left) / bounds.width) * 6650,
      y: ((event.clientY - bounds.top) / bounds.height) * 3537,
    };
  }

  svg?.addEventListener("pointerdown", (event) => {
    const plot = event.target.closest("[data-map-plot]");
    if (!form || !plot || event.button !== 0) return;
    selectPlot(plot);
    const point = pointerMapPoint(event);
    if (!point) return;
    dragState = {
      pointerId: event.pointerId,
      mode: event.target.closest("[data-map-resize-handle]") ? "resize" : "move",
      start: point,
      x: Number(plot.dataset.x),
      y: Number(plot.dataset.y),
      width: Number(plot.dataset.width),
      height: Number(plot.dataset.height),
    };
    svg.setPointerCapture(event.pointerId);
  });
  svg?.addEventListener("pointermove", (event) => {
    if (!dragState || event.pointerId !== dragState.pointerId) return;
    const point = pointerMapPoint(event);
    if (!point) return;
    const deltaX = point.x - dragState.start.x;
    const deltaY = point.y - dragState.start.y;
    let width = dragState.width;
    let height = dragState.height;
    let x = dragState.x + deltaX;
    let y = dragState.y + deltaY;
    if (dragState.mode === "resize") {
      width = Math.max(48, dragState.width + deltaX);
      height = Math.max(36, dragState.height + deltaY);
      x = dragState.x + (width - dragState.width) / 2;
      y = dragState.y + (height - dragState.height) / 2;
    }
    x = Math.max(width / 2, Math.min(6650 - width / 2, x));
    y = Math.max(height / 2, Math.min(3537 - height / 2, y));
    setField("x", x.toFixed(1));
    setField("y", y.toFixed(1));
    setField("width", width.toFixed(1));
    setField("height", height.toFixed(1));
    updatePreview();
    event.preventDefault();
  });
  const endPlotDrag = (event) => {
    if (dragState && event.pointerId === dragState.pointerId) dragState = null;
  };
  svg?.addEventListener("pointerup", endPlotDrag);
  svg?.addEventListener("pointercancel", endPlotDrag);

  search?.addEventListener("input", filterPlots);
  statusFilter?.addEventListener("change", filterPlots);
  mapSection.querySelector("[data-map-reset]")?.addEventListener("click", () => {
    if (search) search.value = "";
    if (statusFilter) statusFilter.value = "";
    filterPlots();
  });
  mapSection.querySelectorAll("[data-map-zoom]").forEach((button) => {
    button.addEventListener("click", () => {
      const viewport = mapSection.querySelector("[data-map-viewport]");
      if (!svg) return;
      const current = Number(svg.dataset.zoom || "1");
      const next = button.dataset.mapZoom === "reset"
        ? 1
        : Math.min(2, Math.max(0.4, current + (button.dataset.mapZoom === "in" ? 0.1 : -0.1)));
      svg.dataset.zoom = String(next);
      svg.style.width = `${Math.round(Math.max(viewport?.clientWidth || 1450, 1450) * next)}px`;
      const output = mapSection.querySelector("[data-map-zoom-level]");
      if (output) output.value = `${Math.round(next * 100)}%`;
      if (button.dataset.mapZoom === "reset") {
        mapSection.querySelector(".plot-map-wrap")?.scrollTo({ left: 0, top: 0, behavior: "smooth" });
      }
    });
  });
  mapSection.querySelectorAll("[data-map-fullscreen]").forEach((button) => {
    button.addEventListener("click", async () => {
      const viewport = mapSection.querySelector("[data-map-viewport]");
      if (!viewport) return;
      try {
        if (document.fullscreenElement) {
          await document.exitFullscreen();
        } else {
          await viewport.requestFullscreen();
        }
      } catch {
        if (feedback) feedback.textContent = "Full screen is unavailable in this browser.";
      }
    });
  });

  form?.addEventListener("input", updatePreview);
  form?.addEventListener("change", updatePreview);
  form?.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!selectedPlot || !feedback) return;
    const button = form.querySelector("button[type='submit']");
    if (!button || button.disabled) return;
    button.disabled = true;
    try {
      if (!await AdminDialogs.confirm("Please confirm", "Save changes to this plot's map position and boundary?")) return;
      feedback.textContent = "Saving map placement...";
      const response = await fetch(form.getAttribute("action"), {
        method: "POST",
        body: new URLSearchParams(new FormData(form)),
        headers: { Accept: "application/json" },
        credentials: "same-origin",
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        feedback.textContent = result.message || "The map placement could not be saved.";
        await AdminDialogs.error("Map placement not saved", feedback.textContent);
        return;
      }
      selectedPlot.dataset.position = form.elements.namedItem("position").value;
      selectedPlot.dataset.positionSource = "Admin-saved map geometry";
      selectedPlot.classList.toggle("map-position-verified", selectedPlot.dataset.position === "verified");
      selectedPlot.classList.toggle("map-position-pending", selectedPlot.dataset.position !== "verified");
      selectPlot(selectedPlot);
      feedback.textContent = "Map placement saved. Plot and booking records were not changed.";
      await AdminDialogs.success("Map placement saved", feedback.textContent);
    } catch (error) {
      feedback.textContent = "The result could not be confirmed. Check the map placement before retrying.";
      await AdminDialogs.error("Unable to confirm the result", feedback.textContent);
    } finally {
      button.disabled = false;
    }
  });

  const viewport = mapSection.querySelector(".plot-map-wrap");
  let panStart = null;
  viewport?.addEventListener("pointerdown", (event) => {
    if (event.pointerType !== "mouse" || event.button !== 0 || event.target.closest("[data-map-plot]")) return;
    panStart = {
      pointerId: event.pointerId,
      x: event.clientX,
      y: event.clientY,
      left: viewport.scrollLeft,
      top: viewport.scrollTop,
    };
    viewport.setPointerCapture(event.pointerId);
  });
  viewport?.addEventListener("pointermove", (event) => {
    if (!panStart || event.pointerId !== panStart.pointerId) return;
    viewport.scrollLeft = panStart.left - (event.clientX - panStart.x);
    viewport.scrollTop = panStart.top - (event.clientY - panStart.y);
  });
  const endPan = (event) => {
    if (panStart && event.pointerId === panStart.pointerId) panStart = null;
  };
  viewport?.addEventListener("pointerup", endPan);
  viewport?.addEventListener("pointercancel", endPan);

  filterPlots();
}
