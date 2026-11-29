(() => {
  const slider = document.querySelector("[data-hero-slider]");
  if (!slider) return;
  const slides = [...slider.querySelectorAll("[data-hero-slide]")];
  const dots = [...slider.querySelectorAll("[data-hero-dot]")];
  if (slides.length < 2) return;

  const duration = 5000;
  let index = 0;
  let timer = null;
  let remaining = duration;
  let startedAt = 0;
  let hovered = false;
  const canHover = window.matchMedia("(hover: hover)").matches;

  function show(next) {
    index = (next + slides.length) % slides.length;
    slides.forEach((slide, i) => {
      slide.classList.toggle("is-active", i === index);
      slide.setAttribute("aria-hidden", String(i !== index));
    });
    dots.forEach((dot, i) => dot.setAttribute("aria-pressed", String(i === index)));
  }

  function schedule() {
    if (hovered) return;
    startedAt = performance.now();
    timer = setTimeout(() => {
      timer = null;
      show(index + 1);
      remaining = duration;
      schedule();
    }, remaining);
  }

  function navigate(next) {
    clearTimeout(timer);
    timer = null;
    show(next);
    remaining = duration;
    schedule();
  }

  slider.querySelector("[data-hero-previous]").addEventListener("click", () => navigate(index - 1));
  slider.querySelector("[data-hero-next]").addEventListener("click", () => navigate(index + 1));
  dots.forEach((dot, i) => dot.addEventListener("click", () => navigate(i)));
  slider.addEventListener("mouseenter", () => {
    if (!canHover || hovered) return;
    hovered = true;
    if (timer !== null) {
      clearTimeout(timer);
      timer = null;
      remaining = Math.max(0, remaining - (performance.now() - startedAt));
    }
  });
  slider.addEventListener("mouseleave", () => {
    if (!hovered) return;
    hovered = false;
    schedule();
  });
  schedule();
})();
