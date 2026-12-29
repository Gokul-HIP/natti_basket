/*
 * Shared mobile bottom-sheet drag-to-dismiss controller (<=640px only).
 * Uses Pointer Events with setPointerCapture, 1:1 translate3d tracking,
 * upward rubber-band resistance (0.25x, max 24px), proportional backdrop fade,
 * and release thresholds: >35% panel height OR >0.6 px/ms downward velocity.
 */

const CLOSE_RATIO = 0.35;
const CLOSE_VELOCITY = 0.6;
const UP_RESISTANCE = 0.25;
const UP_MAX_PX = 24;
const SPRING_MS = 220;
const INTERACTIVE_SELECTOR = 'button, a, input, select, textarea, [role="button"], .sf-pill, .cart-pack';

function isReducedMotion() {
  return Boolean(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
}

/**
 * Attach drag-to-dismiss behaviour to a bottom-sheet element.
 * Returns a cleanup function that removes every listener and resets inline styles.
 */
export function attachSheetDrag({
  sheet,
  panel,
  backdrop,
  handle,
  scrollEl = null,
  onClose,
  isEnabled = () => !window.matchMedia || window.matchMedia("(max-width: 640px)").matches,
}) {
  if (!sheet || !panel || !handle || typeof onClose !== "function") {
    return () => {};
  }

  let activePointerId = null;
  let capturedEl = null;
  let startY = 0;
  let lastY = 0;
  let lastTime = 0;
  let velocityY = 0;
  let currentY = 0;
  let dragging = false;
  let startedFromScroll = false;
  let snapTimer = 0;
  let destroyed = false;

  function resetStyles() {
    panel.style.transform = "";
    panel.style.transition = "";
    panel.style.willChange = "";
    panel.classList.remove("is-dragging");
    if (backdrop) {
      backdrop.style.opacity = "";
      backdrop.style.transition = "";
    }
    handle.classList.remove("is-grabbing");
  }

  function reset() {
    if (snapTimer) {
      window.clearTimeout(snapTimer);
      snapTimer = 0;
    }
    if (activePointerId !== null && capturedEl) {
      try {
        capturedEl.releasePointerCapture(activePointerId);
      } catch {
        // Ignore
      }
    }
    activePointerId = null;
    capturedEl = null;
    startY = 0;
    lastY = 0;
    lastTime = 0;
    velocityY = 0;
    currentY = 0;
    dragging = false;
    startedFromScroll = false;
    resetStyles();
  }

  function applyOffset(y) {
    currentY = y;
    panel.style.transform = `translate3d(0, ${Math.round(y)}px, 0)`;
    if (backdrop) {
      const h = panel.offsetHeight || 400;
      const ratio = Math.max(0, Math.min(1, y / h));
      backdrop.style.opacity = String(Math.max(0, 1 - ratio * 0.9));
    }
  }

  function startDrag(event, fromScroll) {
    if (!isEnabled()) return false;
    if (event.button !== undefined && event.button !== 0 && event.pointerType === "mouse") return false;
    if (event.target.closest(INTERACTIVE_SELECTOR)) return false;

    if (snapTimer) {
      window.clearTimeout(snapTimer);
      snapTimer = 0;
    }

    activePointerId = event.pointerId;
    startY = event.clientY;
    lastY = event.clientY;
    lastTime = performance.now();
    velocityY = 0;
    currentY = 0;
    startedFromScroll = fromScroll;
    dragging = !fromScroll;

    if (dragging) {
      panel.style.transition = "none";
      panel.style.willChange = "transform";
      panel.classList.add("is-dragging");
      if (backdrop) backdrop.style.transition = "none";
      handle.classList.add("is-grabbing");
      try {
        event.currentTarget.setPointerCapture(event.pointerId);
        capturedEl = event.currentTarget;
      } catch {
        // Ignore browsers that reject capture on synthetic pointers
      }
    }
    return true;
  }

  function onHandlePointerDown(event) {
    startDrag(event, false);
  }

  function onScrollPointerDown(event) {
    if (!scrollEl || scrollEl.scrollTop > 0) return;
    startDrag(event, true);
  }

  function onPointerMove(event) {
    if (activePointerId === null || event.pointerId !== activePointerId) return;
    const rawDelta = event.clientY - startY;

    if (!dragging && startedFromScroll) {
      if (rawDelta <= 4 || (scrollEl && scrollEl.scrollTop > 0)) {
        if (rawDelta < -4) activePointerId = null;
        return;
      }
      dragging = true;
      panel.style.transition = "none";
      panel.style.willChange = "transform";
      panel.classList.add("is-dragging");
      if (backdrop) backdrop.style.transition = "none";
      try {
        const cap = scrollEl || panel;
        cap.setPointerCapture(event.pointerId);
        capturedEl = cap;
      } catch {
        // Ignore
      }
    }

    if (!dragging) return;
    const now = performance.now();
    const dt = Math.max(1, now - lastTime);
    velocityY = (event.clientY - lastY) / dt;
    lastY = event.clientY;
    lastTime = now;

    const clampedY = rawDelta < 0
      ? -Math.min(UP_MAX_PX, Math.abs(rawDelta) * UP_RESISTANCE)
      : rawDelta;
    applyOffset(clampedY);
    event.preventDefault();
  }

  function finishDrag(event) {
    if (activePointerId === null || (event && event.pointerId !== activePointerId)) return;
    const wasDragging = dragging;
    const dy = currentY;
    const vel = velocityY;
    activePointerId = null;
    dragging = false;
    startedFromScroll = false;
    handle.classList.remove("is-grabbing");
    panel.classList.remove("is-dragging");

    if (!wasDragging) return;

    const h = panel.offsetHeight || 400;
    const shouldClose = dy > h * CLOSE_RATIO || vel > CLOSE_VELOCITY || dy >= h - 8;

    if (shouldClose) {
      if (isReducedMotion()) {
        resetStyles();
        onClose({ fromDrag: true, immediate: true });
        return;
      }
      panel.style.transition = "transform 200ms cubic-bezier(.2,.8,.2,1)";
      panel.style.transform = "translate3d(0, 100%, 0)";
      if (backdrop) {
        backdrop.style.transition = "opacity 200ms ease";
        backdrop.style.opacity = "0";
      }
      snapTimer = window.setTimeout(() => {
        snapTimer = 0;
        resetStyles();
        onClose({ fromDrag: true, immediate: true });
      }, 200);
      return;
    }

    if (isReducedMotion()) {
      resetStyles();
      return;
    }

    panel.style.transition = `transform ${SPRING_MS}ms cubic-bezier(.2,.8,.2,1)`;
    panel.style.transform = "translate3d(0, 0, 0)";
    if (backdrop) {
      backdrop.style.transition = `opacity ${SPRING_MS}ms ease`;
      backdrop.style.opacity = "";
    }
    snapTimer = window.setTimeout(() => {
      snapTimer = 0;
      resetStyles();
    }, SPRING_MS);
  }

  function onCancelDrag(event) {
    if (activePointerId === null || (event && event.pointerId !== undefined && event.pointerId !== activePointerId)) return;
    const wasDragging = dragging;
    if (capturedEl && activePointerId !== null) {
      try {
        capturedEl.releasePointerCapture(activePointerId);
      } catch {
        // Ignore
      }
    }
    activePointerId = null;
    capturedEl = null;
    dragging = false;
    startedFromScroll = false;
    handle.classList.remove("is-grabbing");
    panel.classList.remove("is-dragging");

    if (!wasDragging) return;
    if (isReducedMotion()) {
      resetStyles();
      return;
    }
    panel.style.transition = `transform ${SPRING_MS}ms cubic-bezier(.2,.8,.2,1)`;
    panel.style.transform = "translate3d(0, 0, 0)";
    if (backdrop) {
      backdrop.style.transition = `opacity ${SPRING_MS}ms ease`;
      backdrop.style.opacity = "";
    }
    snapTimer = window.setTimeout(() => {
      snapTimer = 0;
      resetStyles();
    }, SPRING_MS);
  }

  handle.addEventListener("pointerdown", onHandlePointerDown, { passive: true });
  handle.addEventListener("pointermove", onPointerMove);
  handle.addEventListener("pointerup", finishDrag);
  handle.addEventListener("pointercancel", onCancelDrag);
  handle.addEventListener("lostpointercapture", onCancelDrag);

  if (scrollEl) {
    scrollEl.addEventListener("pointerdown", onScrollPointerDown, { passive: true });
    scrollEl.addEventListener("pointermove", onPointerMove);
    scrollEl.addEventListener("pointerup", finishDrag);
    scrollEl.addEventListener("pointercancel", onCancelDrag);
    scrollEl.addEventListener("lostpointercapture", onCancelDrag);
  }

  function destroy() {
    if (destroyed) return;
    destroyed = true;
    reset();
    handle.removeEventListener("pointerdown", onHandlePointerDown);
    handle.removeEventListener("pointermove", onPointerMove);
    handle.removeEventListener("pointerup", finishDrag);
    handle.removeEventListener("pointercancel", onCancelDrag);
    handle.removeEventListener("lostpointercapture", onCancelDrag);
    if (scrollEl) {
      scrollEl.removeEventListener("pointerdown", onScrollPointerDown);
      scrollEl.removeEventListener("pointermove", onPointerMove);
      scrollEl.removeEventListener("pointerup", finishDrag);
      scrollEl.removeEventListener("pointercancel", onCancelDrag);
      scrollEl.removeEventListener("lostpointercapture", onCancelDrag);
    }
  }

  destroy.reset = reset;
  destroy.destroy = destroy;
  return destroy;
}
