const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
const path = require("node:path");

const classes = new Set(["plot-available", "status-available", "map-color-available"]);
const plot = {
  dataset: {
    plotId: "1", plot: "10", status: "available", statusLabel: "Available",
    dimensions: "30 x 50", area: "100 sq. yds.", facingLabel: "North facing", position: "pending",
  },
  classList: {
    add: (...values) => values.forEach((value) => classes.add(value)),
    remove: (...values) => values.forEach((value) => classes.delete(value)),
  },
  setAttribute: (name, value) => { plot[name] = value; },
};
const counts = [
  { dataset: { plotCount: "available" }, textContent: "1" },
  { dataset: { plotCount: "sold" }, textContent: "0" },
];
const total = { textContent: "1" };
const heroCount = { textContent: "1" };
const heroNotice = { hidden: true };
const root = {
  dataset: { livePlotSync: "public" },
  querySelectorAll: () => [plot],
  insertAdjacentElement: (_, notice) => { root.notice = notice; },
};
const document = {
  hidden: false,
  querySelector: (selector) => ({
    "[data-live-plot-sync]": root,
    "[data-plot-total]": total,
    "[data-hero-available-count]": heroCount,
    "[data-hero-live-notice]": heroNotice,
  })[selector] || null,
  querySelectorAll: () => counts,
  createElement: () => ({ setAttribute() {}, hidden: false, textContent: "" }),
  addEventListener() {},
};
let interval;
let events = 0;
const errors = [];
const window = {
  setInterval: (callback, delay) => { assert.equal(delay, 15000); interval = callback; },
  dispatchEvent: () => { events++; },
};
let payload = {
  success: true,
  plots: [{ id: 1, status: "sold", label: "Sold", color: "sold" }, { id: 2, status: "available", label: "Available", color: "available" }],
  counts: { available: 1, sold: 1 },
};
const context = {
  document, window, Map, Number, String,
  CustomEvent: class { constructor(type) { this.type = type; } },
  fetch: async () => ({ ok: true, json: async () => payload }),
  console: { error: (...args) => errors.push(args) },
};

async function main() {
  const source = fs.readFileSync(path.join(__dirname, "..", "public", "assets", "js", "live-plot-status.js"), "utf8");
  vm.runInNewContext(source, context);
  await new Promise(setImmediate);
  assert.equal(plot.dataset.status, "sold");
  assert.equal(plot.dataset.statusLabel, "Sold");
  assert.equal(classes.has("status-available"), false);
  assert.equal(classes.has("status-sold"), true);
  assert.match(plot["aria-label"], /Sold/);
  assert.equal(counts[0].textContent, "1");
  assert.equal(counts[1].textContent, "1");
  assert.equal(heroCount.textContent, "0");
  assert.equal(events, 1);
  assert.equal(root.notice.hidden, true);

  payload = { success: true, plots: [], counts: { available: 0, sold: 0 } };
  await interval();
  assert.equal(plot.dataset.status, "sold");
  assert.equal(root.notice.hidden, false);
  assert.equal(heroNotice.hidden, false);
  assert.equal(errors.length, 1);

  payload = { success: true, plots: [{ id: 1, status: "mortgage", label: "Mortgage", color: "mortgage" }], counts: { available: 0, sold: 0 } };
  await interval();
  assert.equal(plot.dataset.status, "mortgage");
  assert.equal(classes.has("status-mortgage"), true);
  assert.equal(classes.has("status-sold"), false);
  assert.equal(root.notice.hidden, true);
  assert.equal(heroNotice.hidden, true);
  payload = { success: true, plots: [{ id: 1, status: "available", label: "Available", color: "available" }], counts: { available: 1, sold: 0 } };
  await interval();
  assert.equal(heroCount.textContent, "1");
  console.log("Live plot status synchronization checks passed.");
}

main().catch((error) => { console.error(error); process.exitCode = 1; });
