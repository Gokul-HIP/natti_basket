const EASE = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
const CLAMP = (v, min, max) => Math.max(min, Math.min(max, v));

function gridColumnCount(container) {
  if (!container) return 1;
  const cols = window.getComputedStyle(container).gridTemplateColumns;
  if (!cols || cols === "none") return 1;
  return Math.max(1, cols.trim().split(/\s+/).filter(Boolean).length);
}

function collectTargets() {
  const targets = [];

  const addGridCards = (grid, isCard) => {
    if (!grid) return;
    const cols = gridColumnCount(grid);
    const items = Array.from(grid.children).filter(
      (el) => el.nodeType === 1 && !el.hidden && !el.classList.contains("sr-only")
    );
    items.forEach((el, idx) => {
      targets.push({
        el,
        col: idx % cols,
        cols,
        maxY: isCard ? 70 : 40,
        tilt: isCard,
      });
    });
  };

  // Tilted product & weekly basket cards
  addGridCards(document.getElementById("product-grid"), true);
  document.querySelectorAll("#baskets .basket-grid").forEach((grid) => {
    addGridCards(grid, true);
  });

  // Non-tilted blocks & section headings (excluding hero, header, filter bar, intro, footer)
  document.querySelectorAll("main#main .section-head > div:first-child").forEach((el) => {
    targets.push({ el, col: 0, cols: 1, maxY: 40, tilt: false });
  });

  const catRow = document.querySelector("[data-cat-row]");
  if (catRow) {
    targets.push({ el: catRow, col: 0, cols: 1, maxY: 40, tilt: false });
  }

  const seasonal = document.getElementById("seasonal");
  if (seasonal) {
    targets.push({ el: seasonal, col: 0, cols: 1, maxY: 40, tilt: false });
  }

  const reasonsHead = document.querySelector("#reasons .wrap > div:first-child, #reasons-heading");
  if (reasonsHead) {
    targets.push({ el: reasonsHead, col: 0, cols: 1, maxY: 40, tilt: false });
  }
  addGridCards(document.querySelector("#reasons .reason-grid"), false);

  const reviewsHead = document.getElementById("reviews-heading");
  if (reviewsHead) {
    targets.push({ el: reviewsHead, col: 0, cols: 1, maxY: 40, tilt: false });
  }
  addGridCards(document.querySelector("#reviews .review-grid"), false);

  return targets;
}

function collectParallaxCards() {
  const cards = [];
  const selectors = [
    "#product-grid .product-card",
    "[data-cat-row] .category-card",
    "#baskets .basket-card",
  ];
  document.querySelectorAll(selectors.join(", ")).forEach((card) => {
    const img = card.querySelector(".product-card__media img, .cat-card__media img, .basket-card__media img");
    if (!img) return;
    if (img.style.scale !== "1.15") {
      img.style.scale = "1.15";
    }
    cards.push({ card, img });
  });
  return cards;
}

function cardTiltDeg(col, cols) {
  if (cols <= 1) return 0;
  const mid = (cols - 1) / 2;
  return ((col - mid) / Math.max(mid, 1)) * 4;
}

function clearStyles(el, tilt) {
  if (el._srState === "settled") return;
  el.style.translate = "";
  if (tilt) el.style.rotate = "";
  el.style.opacity = "";
  el.style.willChange = "";
  el._srState = "settled";
}

function initScrollRise() {
  if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
    return;
  }

  let targets = collectTargets();
  let parallaxCards = collectParallaxCards();
  let rafId = 0;
  let settleTimer = 0;

  const update = () => {
    rafId = 0;
    const vh = window.innerHeight || 800;
    const startY = vh * 0.98;
    const spanY = Math.max(1, vh * 0.30);
    const atBottom = window.scrollY + vh >= document.documentElement.scrollHeight - 4;

    // 1. Read phase: batch all getBoundingClientRect() calls before any style writes
    const reads = targets.map((item) => {
      const rect = item.el.getBoundingClientRect();
      return { item, top: rect.top, bottom: rect.bottom };
    });

    const parallaxReads = parallaxCards.map(({ card, img }) => {
      const rect = card.getBoundingClientRect();
      return { img, top: rect.top, bottom: rect.bottom, height: rect.height };
    });

    // 2. Compute & Write phase (card rise)
    for (let i = 0; i < reads.length; i += 1) {
      const { item, top, bottom } = reads[i];
      const { el, col, cols, maxY, tilt } = item;

      // Skip elements far above viewport (already settled)
      if (bottom < -vh * 0.35) {
        clearStyles(el, tilt);
        continue;
      }

      // Bottom guard & fully-in-viewport guard: settle immediately when page is at bottom or card bottom is inside viewport
      if (atBottom || (top < vh && bottom <= vh)) {
        clearStyles(el, tilt);
        continue;
      }

      // Elements far below viewport stay at initial q = 0 without repeated writes
      if (top > vh * 1.35) {
        if (el._srState !== "waiting") {
          el.style.translate = `0px ${maxY}px`;
          if (tilt) el.style.rotate = `${cardTiltDeg(col, cols).toFixed(2)}deg`;
          el.style.opacity = "0.15";
          el.style.willChange = "";
          el._srState = "waiting";
        }
        continue;
      }

      const raw = (startY - top - col * 24) / spanY;
      const t = CLAMP(raw, 0, 1);

      if (t >= 0.999) {
        clearStyles(el, tilt);
        continue;
      }

      const q = EASE(t);
      const ty = (1 - q) * maxY;
      const rot = tilt ? (1 - q) * cardTiltDeg(col, cols) : 0;
      const op = 0.15 + 0.85 * q;

      el.style.willChange = tilt ? "translate, rotate, opacity" : "translate, opacity";
      el.style.translate = `0px ${ty.toFixed(2)}px`;
      if (tilt) {
        el.style.rotate = `${rot.toFixed(2)}deg`;
      }
      el.style.opacity = op.toFixed(3);
      el._srState = "animating";
    }

    // 3. Compute & Write phase (live image parallax within viewport + 100px)
    for (let i = 0; i < parallaxReads.length; i += 1) {
      const { img, top, bottom, height } = parallaxReads[i];
      if (bottom < -100 || top > vh + 100) {
        continue;
      }
      const p = CLAMP((top + height / 2) / vh, 0, 1);
      img.style.translate = `0 ${((p - 0.5) * -28).toFixed(2)}px`;
    }
  };

  const scheduleUpdate = () => {
    if (rafId) return;
    rafId = window.requestAnimationFrame(update);
  };

  const refreshTargets = () => {
    targets = collectTargets();
    parallaxCards = collectParallaxCards();
    scheduleUpdate();
  };

  const scheduleSettlePass = () => {
    refreshTargets();
    if (settleTimer) window.clearTimeout(settleTimer);
    settleTimer = window.setTimeout(() => {
      settleTimer = 0;
      refreshTargets();
    }, 150);
  };

  window.addEventListener("scroll", scheduleUpdate, { passive: true });
  window.addEventListener("resize", refreshTargets, { passive: true });

  // Watch for dynamic product-grid / Livewire re-renders
  const mainEl = document.getElementById("main");
  if (mainEl && typeof MutationObserver !== "undefined") {
    const observer = new MutationObserver(() => {
      scheduleSettlePass();
    });
    observer.observe(mainEl, { childList: true, subtree: true });
  }

  document.addEventListener("livewire:navigated", scheduleSettlePass);

  // Initial pass
  update();
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", initScrollRise, { once: true });
} else {
  initScrollRise();
}
