/**
 * Orders page chrome, modal scroll lock, Esc close, and focus restoration.
 * Livewire owns order history and detail.
 */
import { mountChrome } from "../layout.js";

let lastTrigger = null;

function syncModalState() {
  const dialogWrap = document.querySelector('[data-testid="order-detail-dialog"]');
  if (dialogWrap) {
    document.body.classList.add("modal-open");
    const panel = dialogWrap.querySelector('[role="dialog"]');
    if (panel && !dialogWrap.contains(document.activeElement)) {
      panel.focus({ preventScroll: true });
    }
  } else {
    if (document.body.classList.contains("modal-open")) {
      document.body.classList.remove("modal-open");
      if (lastTrigger && document.body.contains(lastTrigger)) {
        lastTrigger.focus({ preventScroll: true });
        lastTrigger = null;
      }
    }
  }
}

function init() {
  mountChrome({ home: false });

  document.addEventListener("click", (event) => {
    const trigger = event.target.closest("[data-order-trigger]");
    if (trigger) {
      lastTrigger = trigger;
    }
  });

  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    const closeBtn = document.querySelector('[data-testid="order-detail-dialog"] [data-testid="order-detail-close"]');
    if (closeBtn) {
      event.preventDefault();
      closeBtn.click();
    }
  });

  if (typeof MutationObserver !== "undefined") {
    const observer = new MutationObserver(syncModalState);
    observer.observe(document.body, { childList: true, subtree: true });
  }

  document.addEventListener("livewire:morph.updated", syncModalState);
  syncModalState();
}

init();
