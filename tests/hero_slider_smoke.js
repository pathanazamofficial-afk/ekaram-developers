const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const script = fs.readFileSync(path.join(__dirname, "..", "public", "assets", "js", "hero-slider.js"), "utf8");

function setup(count, canHover = true) {
  let now = 0;
  let nextId = 0;
  const timers = new Map();
  const element = () => ({
    events: {}, attrs: {}, active: false,
    addEventListener(name, callback) { this.events[name] = callback; },
    setAttribute(name, value) { this.attrs[name] = value; },
    classList: { toggle(name, value) { this.owner.active = value; } },
    fire(name) { this.events[name](); },
  });
  const slides = Array.from({ length: count }, element);
  slides.forEach((slide) => { slide.classList.owner = slide; });
  slides[0] && (slides[0].active = true);
  const dots = Array.from({ length: count }, element);
  const previous = element();
  const next = element();
  const slider = element();
  slider.querySelectorAll = (selector) => selector === "[data-hero-slide]" ? slides : dots;
  slider.querySelector = (selector) => selector === "[data-hero-previous]" ? previous : next;
  const context = {
    document: { querySelector: () => count ? slider : null },
    window: { matchMedia: () => ({ matches: canHover }) },
    performance: { now: () => now },
    setTimeout: (callback, delay) => { const id = ++nextId; timers.set(id, { callback, at: now + delay }); return id; },
    clearTimeout: (id) => timers.delete(id),
  };
  vm.runInNewContext(script, context);
  function advance(ms) {
    const target = now + ms;
    for (;;) {
      const due = [...timers.entries()].sort((a, b) => a[1].at - b[1].at)[0];
      if (!due || due[1].at > target) break;
      timers.delete(due[0]);
      now = due[1].at;
      due[1].callback();
    }
    now = target;
  }
  return { slides, dots, previous, next, slider, timers, advance };
}

assert.equal(setup(0).timers.size, 0);
assert.equal(setup(1).timers.size, 0);
const test = setup(3);
const active = () => test.slides.findIndex((slide) => slide.active);
test.advance(4999);
assert.equal(active(), 0);
test.advance(1);
assert.equal(active(), 1);
test.advance(5000);
assert.equal(active(), 2);
test.advance(5000);
assert.equal(active(), 0);
test.advance(2000);
test.slider.fire("mouseenter");
test.advance(20000);
assert.equal(active(), 0);
test.slider.fire("mouseleave");
test.advance(2999);
assert.equal(active(), 0);
test.advance(1);
assert.equal(active(), 1);
test.previous.fire("click");
assert.equal(active(), 0);
test.dots[2].fire("click");
assert.equal(active(), 2);
assert.equal(test.dots[2].attrs["aria-pressed"], "true");
assert.equal(test.slides[0].attrs["aria-hidden"], "true");
test.advance(5000);
assert.equal(active(), 0);
test.slider.fire("mouseenter");
test.next.fire("click");
test.advance(6000);
assert.equal(active(), 1);
test.slider.fire("mouseleave");
test.advance(5000);
assert.equal(active(), 2);
const touch = setup(2, false);
touch.slider.fire("mouseenter");
touch.advance(5000);
assert.equal(touch.slides[1].active, true);
console.log("Hero slider timing, controls, looping, and hover checks passed.");
