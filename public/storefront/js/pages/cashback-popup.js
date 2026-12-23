/*
 * Cashback confirmation popup: a small self-written confetti burst (no library) and a card that is shown once
 * per order. The order reference is kept in localStorage; any storage failure simply means "show it".
 * Identical copies live in resources/storefront/js/pages, public/storefront/js/pages and public/webview/js.
 */
(function () {
  "use strict";

  var STORAGE_PREFIX = "nb_cashback_popup:";
  var CONFETTI_MS = 3000;
  var COLORS = ["#f5b82e", "#2f7d4f", "#e8553d", "#4aa3df", "#f08fb0", "#8bc34a"];

  function alreadySeen(key) {
    try {
      return window.localStorage.getItem(key) === "1";
    } catch (e) {
      return false;
    }
  }

  function markSeen(key) {
    try {
      window.localStorage.setItem(key, "1");
    } catch (e) {
      /* storage blocked: the popup may show again, which is acceptable */
    }
  }

  function prefersReducedMotion() {
    return !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  }

  function startConfetti(canvas) {
    var context = canvas.getContext ? canvas.getContext("2d") : null;
    if (!context) {
      return function () {};
    }

    var ratio = window.devicePixelRatio || 1;
    var width = window.innerWidth;
    var height = window.innerHeight;
    canvas.width = Math.floor(width * ratio);
    canvas.height = Math.floor(height * ratio);
    context.setTransform(ratio, 0, 0, ratio, 0, 0);

    var pieces = [];
    for (var i = 0; i < 120; i += 1) {
      var angle = -Math.PI / 2 + (Math.random() - 0.5) * Math.PI * 0.9;
      var speed = 6 + Math.random() * 9;
      pieces.push({
        x: width / 2,
        y: height * 0.45,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed,
        size: 5 + Math.random() * 6,
        rotation: Math.random() * Math.PI,
        spin: (Math.random() - 0.5) * 0.3,
        color: COLORS[i % COLORS.length],
      });
    }

    var startedAt = null;
    var frame = 0;
    var stopped = false;

    function stop() {
      stopped = true;
      if (frame) {
        window.cancelAnimationFrame(frame);
      }
      context.clearRect(0, 0, width, height);
    }

    function tick(now) {
      if (stopped) {
        return;
      }
      if (startedAt === null) {
        startedAt = now;
      }
      var elapsed = now - startedAt;
      if (elapsed >= CONFETTI_MS) {
        stop();
        return;
      }

      context.clearRect(0, 0, width, height);
      context.globalAlpha = Math.max(0, Math.min(1, (CONFETTI_MS - elapsed) / 800));
      for (var n = 0; n < pieces.length; n += 1) {
        var piece = pieces[n];
        piece.vy += 0.28;
        piece.vx *= 0.99;
        piece.x += piece.vx;
        piece.y += piece.vy;
        piece.rotation += piece.spin;
        context.save();
        context.translate(piece.x, piece.y);
        context.rotate(piece.rotation);
        context.fillStyle = piece.color;
        context.fillRect(-piece.size / 2, -piece.size / 4, piece.size, piece.size / 2);
        context.restore();
      }
      frame = window.requestAnimationFrame(tick);
    }

    frame = window.requestAnimationFrame(tick);

    return stop;
  }

  function open(root) {
    var reference = root.getAttribute("data-reference") || "";
    if (reference === "" || alreadySeen(STORAGE_PREFIX + reference)) {
      root.remove();
      return;
    }
    markSeen(STORAGE_PREFIX + reference);

    var previousFocus = document.activeElement;
    var stopConfetti = function () {};
    var canvas = root.querySelector(".cashback-popup__confetti");
    var closeButton = root.querySelector(".cashback-popup__close");

    function close() {
      stopConfetti();
      document.removeEventListener("keydown", onKeydown);
      root.remove();
      if (previousFocus && typeof previousFocus.focus === "function") {
        previousFocus.focus();
      }
    }

    function onKeydown(event) {
      if (event.key === "Escape") {
        close();
      }
    }

    root.hidden = false;
    document.addEventListener("keydown", onKeydown);
    root.addEventListener("click", function (event) {
      if (event.target === root || event.target.closest("[data-cashback-close]")) {
        close();
      }
    });

    if (canvas && !prefersReducedMotion()) {
      stopConfetti = startConfetti(canvas);
    } else if (canvas) {
      canvas.hidden = true;
    }

    if (closeButton) {
      closeButton.focus();
    }
  }

  function scan() {
    var roots = document.querySelectorAll("[data-cashback-popup]:not([data-cashback-ready])");
    for (var i = 0; i < roots.length; i += 1) {
      roots[i].setAttribute("data-cashback-ready", "1");
      open(roots[i]);
    }
  }

  function boot() {
    scan();
    if (window.MutationObserver && document.body) {
      new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
