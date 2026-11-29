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
const root = {
  dataset: { livePlotSync: "public" },
  querySelectorAll: () => [plot],
  insertAdjacentElement: (_, notice) => { root.notice = notice; },
};
const document = {
  hidden: false,
  querySelector: (selector) => selector === "[data-live-plot-sync]" ? root : total,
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
  plots: [{ id: 1, status: "sold", label: "Sold", color: "sold" }],
  counts: { available: 0, sold: 1 },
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
  assert.equal(counts[0].textContent, "0");
  assert.equal(counts[1].textContent, "1");
  assert.equal(events, 1);
  assert.equal(root.notice.hidden, true);

  payload = { success: true, plots: [], counts: { available: 0, sold: 0 } };
  await interval();
  assert.equal(plot.dataset.status, "sold");
  assert.equal(root.notice.hidden, false);
  assert.equal(errors.length, 1);

  payload = { success: true, plots: [{ id: 1, status: "booked", label: "Booked", color: "booked" }], counts: { available: 0, sold: 0 } };
  await interval();
  assert.equal(plot.dataset.status, "booked");
  assert.equal(root.notice.hidden, true);
  console.log("Live plot status synchronization checks passed.");
}

main().catch((error) => { console.error(error); process.exitCode = 1; });
