const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

function control(required = false) {
  return {
    disabled: true, required: false, value: "",
    hasAttribute: (name) => name === "data-visit-required" && required,
  };
}
function field(...controls) {
  return { hidden: true, querySelectorAll: () => controls };
}
const address = control(true);
const date = control(true);
const time = control(true);
const visitors = control(true);
const reference = control(false);
const fields = [field(address), field(date), field(time), field(visitors), field(reference)];
const requestType = {
  value: "enquiry",
  handlers: {},
  addEventListener(name, callback) { this.handlers[name] = callback; },
  querySelector: () => ({}),
};
const button = { disabled: false };
const status = { textContent: "" };
const form = {
  handlers: {},
  querySelector: (selector) => ({
    "[name='form_type']": requestType,
    "button[type='submit']": button,
    ".form-status": status,
  })[selector] || null,
  querySelectorAll: () => fields,
  addEventListener(name, callback) { this.handlers[name] = callback; },
  getAttribute: () => "/api/leads.php",
  reset() { requestType.value = "enquiry"; },
};
const visitLink = {
  addEventListener(name, callback) { this.handler = callback; },
};
const message = { value: "" };
const interest = { value: "general" };
const plotLink = {
  dataset: { enquirePlot: "105" },
  addEventListener(name, callback) { this.handler = callback; },
};
const close = { addEventListener(name, callback) { this.handler = callback; } };
const dialog = { open: true, close() { this.open = false; } };
const contact = { scrollIntoView() { this.scrolled = true; } };
const document = {
  querySelector: (selector) => ({
    "[data-homepage-request]": form, "[data-plot-dialog]": dialog,
    "[data-plot-dialog-close]": close, "#interest": interest, "#message": message,
    "#request-type": requestType, "#contact": contact,
  })[selector] || null,
  querySelectorAll: (selector) => ({
    "form[data-lead-form]": [form], "[data-site-visit-link]": [visitLink],
    "[data-enquire-plot]": [plotLink], "#visit-date": [date],
  })[selector] || [],
};
let resolveFetch;
let calls = 0;
const context = {
  document, window: { location: { hash: "" }, addEventListener() {} },
  FormData: class { constructor(value) { assert.equal(value, form); } },
  fetch: () => { calls++; return new Promise((resolve) => { resolveFetch = resolve; }); },
  Date,
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, "..", "public", "assets", "js", "main.js"), "utf8"), context);

async function main() {
  assert.ok(fields.every((item) => item.hidden));
  assert.equal(address.disabled, true);
  visitLink.handler();
  assert.equal(requestType.value, "site_visit");
  assert.ok(fields.every((item) => !item.hidden));
  assert.equal(address.required, true);
  assert.equal(reference.required, false);
  assert.equal(reference.disabled, false);
  assert.match(date.min, /^\d{4}-\d{2}-\d{2}$/);

  const pending = form.handlers.submit({ preventDefault() {} });
  assert.equal(button.disabled, true);
  assert.equal(calls, 1);
  resolveFetch({ ok: true, json: async () => ({ success: true, message: "Request received" }) });
  await pending;
  assert.equal(status.textContent, "Request received");
  assert.equal(button.disabled, false);
  assert.equal(requestType.value, "enquiry");
  assert.ok(fields.every((item) => item.hidden));
  assert.equal(address.required, false);
  assert.equal(reference.disabled, true);

  visitLink.handler();
  plotLink.handler({ preventDefault() {} });
  assert.equal(requestType.value, "enquiry");
  assert.equal(interest.value, "plot");
  assert.match(message.value, /105/);
  assert.equal(dialog.open, false);
  assert.equal(contact.scrolled, true);
  dialog.open = true;
  close.handler();
  assert.equal(dialog.open, false);
  console.log("Homepage request form and plot enquiry checks passed.");
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
