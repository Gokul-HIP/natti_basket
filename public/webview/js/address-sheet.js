/**
 * Checkout bottom sheet UI behaviour for the server-rendered #address-sheet markup.
 * Address choices and selection live on the server through Livewire; no browser storage is used.
 */

const CLOSE_MS = 240;
let closeTimer = null;
// Only release the scroll lock this sheet took, so another dialog's lock is never stolen.
let holdsScrollLock = false;

function sheetRoot() {
  return document.getElementById("address-sheet");
}

function releaseScrollLock() {
  if (holdsScrollLock) {
    document.body.classList.remove("modal-open");
    holdsScrollLock = false;
  }
}

function clearCloseTimer() {
  if (closeTimer) {
    window.clearTimeout(closeTimer);
    closeTimer = null;
  }
}

export function openAddressSheet() {
  const sheet = sheetRoot();
  if (!sheet) return;
  clearCloseTimer();
  sheet.classList.remove("is-closing");
  const panel = sheet.querySelector(".bsheet__panel");
  if (panel) panel.style.translate = "";
  sheet.hidden = false;
  if (!document.body.classList.contains("modal-open")) {
    document.body.classList.add("modal-open");
    holdsScrollLock = true;
  }
  const target = sheet.querySelector('[aria-checked="true"]') ?? panel;
  target?.focus({ preventScroll: true });
}

export function closeAddressSheet({ instant = false } = {}) {
  const sheet = sheetRoot();
  releaseScrollLock();

  if (!sheet || sheet.hidden) {
    clearCloseTimer();
    return;
  }

  const panel = sheet.querySelector(".bsheet__panel");
  if (panel) panel.style.translate = "";

  if (instant) {
    clearCloseTimer();
    sheet.classList.remove("is-closing");
    sheet.hidden = true;
    return;
  }

  clearCloseTimer();
  sheet.classList.add("is-closing");
  document.querySelector("[data-sheet]")?.focus({ preventScroll: true });
  closeTimer = window.setTimeout(() => {
    const current = sheetRoot();
    if (current) {
      current.classList.remove("is-closing");
      current.hidden = true;
    }
    closeTimer = null;
  }, CLOSE_MS);
}

export function bindAddressSheet(signal) {
  const opts = signal ? { signal } : undefined;
  let startY = null;
  let distance = 0;

  document.addEventListener(
    "click",
    (event) => {
      if (event.target.closest("[data-sheet]") && sheetRoot()) {
        // The header pill is a link to /w/address everywhere except checkout, where it opens the sheet.
        event.preventDefault();
        openAddressSheet();
        return;
      }
      const sheet = sheetRoot();
      if (!sheet || sheet.hidden) return;
      if (event.target.closest("[data-close-sheet]") || event.target.closest("[data-pick]")) {
        closeAddressSheet();
      }
    },
    opts,
  );

  // The server confirms a selection (Checkout::selectAddress dispatches this): close even if the tap
  // that triggered it was handled elsewhere, and after any Livewire re-render.
  window.addEventListener("webview-address-selected", () => closeAddressSheet(), opts);

  document.addEventListener(
    "keydown",
    (event) => {
      const sheet = sheetRoot();
      if (!sheet || sheet.hidden) return;
      if (event.key === "Escape") {
        closeAddressSheet();
        return;
      }
      const items = [...sheet.querySelectorAll("button, a[href]")];
      if (event.key === "Tab" && items.length > 0) {
        const first = items[0];
        const last = items[items.length - 1];
        const inside = items.includes(document.activeElement);
        if (event.shiftKey && (!inside || document.activeElement === first)) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && (!inside || document.activeElement === last)) {
          event.preventDefault();
          first.focus();
        }
        return;
      }
      const radios = items.filter((item) => item.getAttribute("role") === "radio");
      const index = radios.indexOf(document.activeElement);
      const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
      if (index >= 0 && step) {
        event.preventDefault();
        radios[(index + step + radios.length) % radios.length].focus();
      }
    },
    opts,
  );

  document.addEventListener(
    "pointerdown",
    (event) => {
      const sheet = sheetRoot();
      if (!sheet || sheet.hidden) return;
      const handle = event.target.closest(".bsheet__head");
      if (!handle || event.target.closest("button")) return;
      startY = event.clientY;
      distance = 0;
      handle.setPointerCapture?.(event.pointerId);
    },
    opts,
  );

  document.addEventListener(
    "pointermove",
    (event) => {
      if (startY === null) return;
      const panel = sheetRoot()?.querySelector(".bsheet__panel");
      if (!panel) return;
      distance = Math.max(0, event.clientY - startY);
      panel.style.translate = `0 ${distance}px`;
    },
    opts,
  );

  const finishDrag = () => {
    if (startY === null) return;
    startY = null;
    const panel = sheetRoot()?.querySelector(".bsheet__panel");
    if (distance > 90) closeAddressSheet();
    else if (panel) panel.style.translate = "";
  };

  document.addEventListener("pointerup", finishDrag, opts);
  document.addEventListener("pointercancel", finishDrag, opts);
}
