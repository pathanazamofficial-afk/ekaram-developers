const livePlotRoot = document.querySelector("[data-live-plot-sync]");

if (livePlotRoot) {
  const livePlotNotice = document.createElement("p");
  livePlotNotice.setAttribute("role", "status");
  livePlotNotice.setAttribute("aria-live", "polite");
  livePlotNotice.hidden = true;
  livePlotRoot.insertAdjacentElement("beforebegin", livePlotNotice);
  let livePlotRequest = false;

  async function refreshLivePlotStatus() {
    if (document.hidden || livePlotRequest) return;
    livePlotRequest = true;
    try {
      const scope = livePlotRoot.dataset.livePlotSync;
      const response = await fetch(`/api/plot-status-feed.php?scope=${encodeURIComponent(scope)}`, { cache: "no-store" });
      if (!response.ok) throw new Error(`Status feed returned HTTP ${response.status}`);
      const result = await response.json();
      if (!result.success || !Array.isArray(result.plots) || !result.counts) {
        throw new Error("Status feed returned invalid data");
      }
      const byId = new Map(result.plots.map((plot) => [String(plot.id), plot]));
      const displayed = [...livePlotRoot.querySelectorAll("[data-map-plot]")];
      if (displayed.some((plot) => !byId.has(plot.dataset.plotId))) {
        throw new Error("Displayed plots no longer match the inventory");
      }
      displayed.forEach((element) => {
        const plot = byId.get(element.dataset.plotId);
        const oldStatus = element.dataset.status;
        if (oldStatus === plot.status && element.dataset.statusLabel === plot.label) return;
        const oldColor = oldStatus === "recent_agreement" ? "agreement-completed" : oldStatus;
        element.classList.remove(`plot-${oldStatus}`, `status-${oldStatus}`, `map-color-${oldColor}`);
        element.classList.add(`plot-${plot.status}`, `status-${plot.status}`, `map-color-${plot.color}`);
        element.dataset.status = plot.status;
        element.dataset.statusLabel = plot.label;
        element.dataset.agreementCompleted = plot.status === "recent_agreement" ? "1" : "0";
        element.dataset.search = [element.dataset.plot, plot.label, element.dataset.dimensions, element.dataset.area, element.dataset.facingLabel].join(" ");
        element.setAttribute("aria-label", `Plot ${element.dataset.plot}, ${plot.label}, ${element.dataset.area}, position ${element.dataset.position}`);
      });
      const heroCount = document.querySelector("[data-hero-available-count]");
      if (heroCount) {
        heroCount.textContent = String(displayed.filter((plot) => byId.get(plot.dataset.plotId).status === "available").length);
      }
      document.querySelectorAll("[data-plot-count]").forEach((element) => {
        const count = result.counts[element.dataset.plotCount];
        if (!Number.isInteger(count) || count < 0) throw new Error("Status feed returned invalid counts");
        element.textContent = String(count);
      });
      const total = document.querySelector("[data-plot-total]");
      if (total) total.textContent = String(result.plots.length);
      livePlotNotice.hidden = true;
      livePlotNotice.textContent = "";
      const heroNotice = document.querySelector("[data-hero-live-notice]");
      if (heroNotice) heroNotice.hidden = true;
      window.dispatchEvent(new CustomEvent("plot-status-updated"));
    } catch (error) {
      console.error("Live plot status update failed:", error);
      livePlotNotice.textContent = "Live plot updates are unavailable. Refresh the page or try again later.";
      livePlotNotice.hidden = false;
      const heroNotice = document.querySelector("[data-hero-live-notice]");
      if (heroNotice) heroNotice.hidden = false;
    } finally {
      livePlotRequest = false;
    }
  }

  refreshLivePlotStatus();
  window.setInterval(refreshLivePlotStatus, 15000);
  document.addEventListener("visibilitychange", refreshLivePlotStatus);
}
