/**
 * Shared WebView UI bootstrap. Idempotent across initial load and Livewire navigation;
 * all state (catalogue, cart, addresses, checkout) lives on the server.
 */

import { bindAddressSheet, closeAddressSheet } from "./address-sheet.js";
import { fillIcons } from "./icons.js";
import { toast } from "./ui.js";

let lifecycleController = null;
let searchTimer = null;

function setCartCount(count) {
  const link = document.querySelector('[data-count-link="cart"]');
  if (!link) return;
  const numeric = Number(count) || 0;
  let badge = link.querySelector(".icon-count");
  if (numeric > 0) {
    if (!badge) {
      badge = document.createElement("span");
      badge.className = "icon-count";
      link.append(badge);
    }
    badge.textContent = String(numeric);
  } else if (badge) {
    badge.remove();
  }
}

export function teardownWebview() {
  if (searchTimer) {
    window.clearTimeout(searchTimer);
    searchTimer = null;
  }
  if (lifecycleController) {
    lifecycleController.abort();
    lifecycleController = null;
  }
  closeAddressSheet({ instant: true });
}

export function initWebview() {
  teardownWebview();
  lifecycleController = new AbortController();
  const { signal } = lifecycleController;

  fillIcons(document);
  bindAddressSheet(signal);

  const searchInput = document.getElementById("product-search");
  if (searchInput instanceof HTMLInputElement) {
    searchInput.addEventListener(
      "input",
      () => {
        if (searchTimer) window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => {
          window.Livewire?.dispatch("webview-search-updated", { query: searchInput.value });
        }, 180);
      },
      { signal },
    );
    searchInput.addEventListener(
      "keydown",
      (event) => {
        if (event.key === "Enter") {
          event.preventDefault();
          if (searchTimer) window.clearTimeout(searchTimer);
          window.Livewire?.dispatch("webview-search-updated", { query: searchInput.value });
        }
      },
      { signal },
    );
  }

  document.addEventListener(
    "click",
    (event) => {
      if (event.target.closest('a.is-disabled, a[aria-disabled="true"]')) {
        event.preventDefault();
      }
    },
    { signal },
  );

  document.addEventListener(
    "input",
    (event) => {
      const target = event.target;
      if (!(target instanceof HTMLInputElement)) return;
      const maxDigits = Number(target.dataset.digitsOnly || "0");
      if (maxDigits > 0) {
        const cleaned = target.value.replace(/\D+/g, "").slice(0, maxDigits);
        if (cleaned !== target.value) target.value = cleaned;
      }
    },
    { signal },
  );

  window.addEventListener(
    "webview-toast",
    (event) => {
      const detail = event.detail;
      const message = typeof detail === "string" ? detail : detail?.message ?? detail?.[0]?.message;
      if (message) toast(message);
    },
    { signal },
  );

  window.addEventListener(
    "cart-updated",
    (event) => {
      const detail = event.detail;
      const count = typeof detail === "number" ? detail : detail?.count ?? detail?.[0]?.count;
      if (count !== undefined) setCartCount(count);
    },
    { signal },
  );
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", initWebview, { once: true });
} else {
  initWebview();
}

document.addEventListener("livewire:navigated", initWebview);
document.addEventListener("livewire:navigating", teardownWebview);
