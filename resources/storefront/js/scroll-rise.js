/*
 * SF4: Live image-only parallax inside overflow:hidden frames.
 * Tunable via :root CSS variables --fx-image-scale (default 1.12) and --fx-image-shift (default 6).
 * Independent of any removed reveal classes. Unobserves detached nodes on refresh.
 */
(function () {
  "use strict";

  var prefersReduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var observed = new Set();
  var visible = new Set();
  var observer = null;
  var rafId = 0;
  var imgScale = 1.12;
  var imgShift = 6;

  var SELECTORS = [
    ".product-card .product-card__media",
    ".related-card .related-card__media",
    "[data-cat-row] .cat-card__media",
    "#baskets .basket-card__media",
  ].join(", ");

  function readTunables() {
    var cs = window.getComputedStyle(document.documentElement);
    var s = parseFloat(cs.getPropertyValue("--fx-image-scale"));
    var d = parseFloat(cs.getPropertyValue("--fx-image-shift"));
    imgScale = Number.isFinite(s) && s >= 1 ? s : 1.12;
    imgShift = Number.isFinite(d) && d >= 0 ? d : 6;
  }

  function isEnabled() {
    if (prefersReduced) return false;
    if (document.hidden) return false;
    return (window.innerHeight || document.documentElement.clientHeight || 0) >= 420;
  }

  function update() {
    rafId = 0;
    if (!isEnabled()) {
      visible.forEach(function (frame) {
        var img = frame.querySelector("img");
        if (img) img.style.transform = "";
      });
      return;
    }

    var vh = window.innerHeight || document.documentElement.clientHeight || 1;
    var frames = Array.from(visible).filter(function (f) { return f.isConnected; });
    if (!frames.length) return;

    // Read phase
    var rects = new Array(frames.length);
    for (var i = 0; i < frames.length; i += 1) {
      rects[i] = frames[i].getBoundingClientRect();
    }

    // Write phase: update only the --fx-py CSS variable so static CSS base scale never flashes
    for (var j = 0; j < frames.length; j += 1) {
      var img = frames[j].querySelector("img");
      if (!img) continue;
      var rect = rects[j];
      var center = rect.top + rect.height / 2;
      var progress = (center - vh / 2) / (vh / 2 + rect.height / 2);
      if (progress < -1) progress = -1;
      if (progress > 1) progress = 1;
      var py = (progress * imgShift).toFixed(3);
      img.style.setProperty("--fx-py", py);
    }
  }

  function schedule() {
    if (rafId || !isEnabled()) return;
    rafId = window.requestAnimationFrame(update);
  }

  function ensureObserver() {
    if (observer || typeof window.IntersectionObserver !== "function") return;
    observer = new window.IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        var frame = entry.target;
        var img = frame.querySelector("img");
        if (entry.isIntersecting) {
          visible.add(frame);
          if (img && !prefersReduced) img.style.willChange = "transform";
        } else {
          visible.delete(frame);
          if (img) img.style.willChange = "";
        }
      });
      schedule();
    }, { threshold: 0, rootMargin: "120px 0px 120px 0px" });
  }

  function scan() {
    if (prefersReduced) return;
    readTunables();
    ensureObserver();
    if (!observer) return;

    // Clean up detached nodes
    observed.forEach(function (frame) {
      if (!frame.isConnected) {
        observer.unobserve(frame);
        observed.delete(frame);
        visible.delete(frame);
      }
    });

    document.querySelectorAll(SELECTORS).forEach(function (frame) {
      if (observed.has(frame)) return;
      observed.add(frame);
      frame.style.overflow = "hidden";
      observer.observe(frame);
    });
    schedule();
  }

  function init() {
    if (prefersReduced) return;
    window.addEventListener("scroll", schedule, { passive: true });
    window.addEventListener("resize", function () {
      readTunables();
      schedule();
    }, { passive: true });
    document.addEventListener("visibilitychange", function () {
      if (!document.hidden) schedule();
    });
    scan();
  }

  window.storefrontParallaxRefresh = scan;

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
