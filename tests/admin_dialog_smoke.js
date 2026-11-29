const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

class Element {
  constructor() {
    this.handlers = {};
    this.dataset = {};
    this.textContent = "";
    this.hidden = false;
    this.disabled = false;
  }
  addEventListener(name, callback) { this.handlers[name] = callback; }
  click() { this.handlers.click(); }
  focus() { this.focused = true; }
}

class Form {
  constructor(action, values = {}, dataset = {}) {
    this.action = { value: values.action };
    this.actionUrl = action;
    this.values = values;
    this.dataset = dataset;
    this.button = new Element();
  }
  matches(selector) { return selector === "[data-admin-form]"; }
  getAttribute(name) { return name === "action" ? this.actionUrl : null; }
  hasAttribute(name) { return name === "data-admin-stay" && this.stay === true; }
  querySelector(selector) {
    if (selector === "button[type='submit']") return this.button;
    if (selector === "[name='status']" && this.values.status) {
      return { selectedOptions: [{ textContent: this.values.status }] };
    }
    if (selector === "[name='plot_id']" && this.plotLabel) {
      return { selectedOptions: [{ textContent: this.plotLabel }] };
    }
    return null;
  }
}

class FormDataStub {
  constructor(form) { this.values = form.values; }
  get(key) { return this.values[key] ?? null; }
  has(key) { return Object.hasOwn(this.values, key); }
}

const title = new Element();
const description = new Element();
const icon = new Element();
const ok = new Element();
const cancel = new Element();
const dialog = new Element();
dialog.querySelector = (selector) => ({
  "#admin-dialog-title": title,
  "#admin-dialog-description": description,
  ".admin-dialog-icon": icon,
  "[data-dialog-ok]": ok,
  "[data-dialog-cancel]": cancel,
})[selector];
dialog.showModal = () => { assert.equal(dialog.open, false); dialog.open = true; };
dialog.close = () => { dialog.open = false; };
dialog.open = false;
const message = new Element();
let submit;
let reloads = 0;
let calls = 0;
let resolveFetch;
const document = {
  querySelector: (selector) => selector === ".admin-dialog" ? dialog : message,
  addEventListener: (name, callback) => { if (name === "submit") submit = callback; },
};
const window = { location: { origin: "http://localhost", reload: () => { reloads++; }, assign: () => { reloads++; } } };
const context = {
  document, window, HTMLFormElement: Form, FormData: FormDataStub, URL, WeakSet,
  fetch: (url) => {
    assert.ok(url.startsWith("/api/admin/"));
    calls++;
    return new Promise((resolve) => { resolveFetch = resolve; });
  },
};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(__dirname, "..", "public", "assets", "js", "admin-dialog.js"), "utf8"), context);
context.AdminDialogs = window.AdminDialogs;
vm.runInContext(fs.readFileSync(path.join(__dirname, "..", "public", "assets", "js", "admin.js"), "utf8"), context);
const tick = () => new Promise(setImmediate);
const send = (form) => submit({ target: form, submitter: form.button, preventDefault() {} });

async function main() {
  const form = new Form("/api/admin/plots.php", { action: "update", status: "sold" }, { currentStatus: "available" });
  let pending = send(form);
  assert.equal(title.textContent, "Please confirm");
  assert.match(description.textContent, /sold/);
  assert.equal(cancel.hidden, false);
  cancel.click();
  await pending;
  assert.equal(calls, 0);
  assert.equal(form.button.disabled, false);

  pending = send(form);
  ok.click();
  await tick();
  assert.equal(calls, 1);
  assert.equal(dialog.open, false);
  assert.equal(form.button.disabled, true);
  await send(form);
  assert.equal(calls, 1);
  resolveFetch({ ok: true, json: async () => ({ success: true, message: "Plot saved" }) });
  await tick();
  assert.equal(title.textContent, "Plot marked as sold");
  assert.equal(description.textContent, "Plot saved");
  assert.equal(cancel.hidden, true);
  assert.equal(reloads, 0);
  let prevented = false;
  dialog.handlers.cancel({ preventDefault: () => { prevented = true; } });
  assert.equal(prevented, true);
  assert.equal(dialog.open, true);
  ok.click();
  await pending;
  assert.equal(reloads, 1);
  assert.equal(form.button.disabled, true);

  const customer = new Form("/api/admin/customers.php");
  pending = send(customer);
  resolveFetch({ ok: false, json: async () => ({ success: false, message: "Customer not found" }) });
  await tick();
  assert.equal(title.textContent, "Action not completed");
  assert.equal(description.textContent, "Customer not found");
  assert.equal(dialog.dataset.kind, "error");
  ok.click();
  await pending;
  assert.equal(reloads, 1);
  assert.equal(customer.button.disabled, false);

  const uncertain = new Form("/api/admin/customers.php");
  pending = send(uncertain);
  resolveFetch({ ok: true, json: async () => { throw new Error("Connection interrupted"); } });
  await tick();
  assert.equal(title.textContent, "Unable to confirm the result");
  assert.match(description.textContent, /check the current records/i);
  ok.click();
  await pending;
  assert.equal(reloads, 1);

  const cases = [
    ["/api/admin/bookings-create.php", {}, {}, "Plot booked successfully", /booking/i],
    ["/api/admin/bookings.php", { action: "confirm" }, {}, "Booking confirmed", /confirm/i],
    ["/api/admin/bookings.php", { action: "cancel" }, { confirm: "Cancel this booking?" }, "Booking cancelled", /cancel/i],
    ["/api/admin/commission-workflow.php", { action: "complete_milestone", stage: "agreement" }, {}, "Agreement milestone recorded", /milestone/i],
    ["/api/admin/commission-workflow.php", { action: "record_collection" }, {}, "Payment recorded", /payment/i],
    ["/api/admin/commission-workflow.php", { action: "review_collection", status: "verified" }, {}, "Payment confirmed", /payment/i],
    ["/api/admin/marketing-associate-wallet.php", { action: "credit" }, {}, "Wallet credit recorded", /credit/i],
    ["/api/admin/settings.php", { new_password: "1234" }, {}, "Password updated", /credentials/i],
  ];
  for (const [action, values, dataset, expectedTitle, expectedConfirmation] of cases) {
    const candidate = new Form(action, values, dataset);
    const details = context.adminActionDetails(candidate, new FormDataStub(candidate));
    assert.equal(details.title, expectedTitle);
    assert.match(details.confirmation, expectedConfirmation);
  }
  for (const status of ["available", "recent_agreement", "booked", "sold", "reserved", "blocked"]) {
    const candidate = new Form("/api/admin/plots.php", { action: "update", status }, { currentStatus: status === "available" ? "blocked" : "available" });
    const details = context.adminActionDetails(candidate, new FormDataStub(candidate));
    assert.match(details.confirmation, /status/i);
    assert.match(details.title, /plot/i);
  }

  const booking = new Form("/api/admin/bookings-create.php");
  booking.plotLabel = "105 · 30 x 50 · ₹100";
  pending = send(booking);
  ok.click();
  await tick();
  resolveFetch({ ok: true, json: async () => ({ success: true, message: "Booking created.", redirect_url: "/admin/booking.php?id=1" }) });
  await tick();
  assert.equal(title.textContent, "Plot booked successfully");
  assert.match(description.textContent, /Plot 105: Booking created/);
  assert.equal(reloads, 1);
  ok.click();
  await pending;
  assert.equal(reloads, 2);

  const first = window.AdminDialogs.success("First", "One");
  const second = window.AdminDialogs.error("Second", "Two");
  assert.equal(title.textContent, "First");
  ok.click();
  assert.equal(await first, true);
  assert.equal(title.textContent, "Second");
  ok.click();
  assert.equal(await second, true);

  const accountButton = new Element();
  const accountMessage = new Element();
  const accountForm = new Form("/api/admin/associate-login-management.php", { action: "update_account" }, { currentStatus: "active" });
  accountForm.addEventListener = (name, callback) => { accountForm[name] = callback; };
  accountForm.querySelector = (selector) => ({
    "[data-form-message]": accountMessage,
    "button[type='submit']": accountButton,
    "[name='action']": { value: "update_account" },
    "[name='login_id']": { value: "new-id", defaultValue: "old-id" },
    "[name='account_status']": { value: "active" },
  })[selector] || null;
  const resetButton = new Element();
  const resetDate = new Element();
  const resetBy = new Element();
  const mustChange = new Element();
  const resetForm = new Form("/api/admin/associate-login-management.php", { action: "reset_password" }, {
    confirm: "Apply this temporary password?", adminName: "Administrator",
  });
  resetForm.addEventListener = (name, callback) => { resetForm[name] = callback; };
  resetForm.querySelector = (selector) => ({
    "[data-form-message]": new Element(), "button[type='submit']": resetButton,
    "[name='action']": { value: "reset_password" },
  })[selector] || null;
  resetForm.closest = () => ({
    querySelector: (selector) => ({
      "[data-last-password-reset]": resetDate,
      "[data-password-reset-by]": resetBy,
      "[data-must-change-password]": mustChange,
    })[selector] || null,
  });
  let accountFetches = 0;
  let accountReloads = 0;
  let closeSuccess;
  const accountContext = {
    document: { querySelectorAll: (selector) => selector === "form[data-associate-management-form]" ? [accountForm, resetForm] : [] },
    window: { location: { reload: () => { accountReloads++; } } },
    FormData: FormDataStub, WeakSet,
    AdminDialogs: {
      confirm: async (_, text) => { assert.match(text, /login ID|temporary password/); return true; },
      success: () => new Promise((resolve) => { closeSuccess = resolve; }),
      error: () => { throw new Error("Unexpected account error"); },
    },
    fetch: async (url) => {
      assert.equal(url, "/api/admin/associate-login-management.php");
      accountFetches++;
      return { ok: true, json: async () => ({ success: true, message: "Account updated" }) };
    },
  };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, "..", "public", "assets", "js", "associate-account-management.js"), "utf8"), accountContext);
  const accountEvent = { preventDefault() {}, submitter: accountButton };
  const accountPending = accountForm.submit(accountEvent);
  await tick();
  await accountForm.submit(accountEvent);
  assert.equal(accountFetches, 1);
  assert.equal(accountButton.disabled, true);
  assert.equal(accountReloads, 0);
  closeSuccess();
  await accountPending;
  assert.equal(accountReloads, 1);
  assert.equal(accountButton.disabled, true);

  const resetPending = resetForm.submit({ preventDefault() {}, submitter: resetButton });
  await tick();
  assert.equal(accountFetches, 2);
  assert.equal(resetButton.disabled, true);
  closeSuccess();
  await resetPending;
  assert.equal(resetDate.textContent, "Just now (UTC)");
  assert.equal(mustChange.textContent, "Yes");
  assert.equal(resetButton.disabled, false);
  console.log("Admin dialog and submission checks passed.");
}

main().catch((error) => { console.error(error); process.exitCode = 1; });
