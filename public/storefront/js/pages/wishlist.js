/**
 * Wishlist page chrome only. Livewire owns the saved-item list, remove actions, and header count.
 */
import { addToCart, getCart } from "../cart.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { renderProductAction } from "../product-card.js";
import { subscribeStore } from "../store.js";
import { applyWishlistSnapshot, hydrateWishlistFromPayload } from "../wishlist.js";

function refreshIcons() {
  // Prefer Blade-inlined SVGs; still hydrate any leftover data-icon placeholders (header/chrome).
  fillIcons(document);
}

function paintWishlistActions() {
  const cart = getCart();
  document.querySelectorAll("[data-cart-action]").forEach((slot) => {
    const key = slot.dataset.cartAction;
    if (!key) return;
    const inStock = slot.dataset.inStock !== "0";
    slot.innerHTML = renderProductAction(key, cart[key] ?? 0, inStock);
    fillIcons(slot);
  });
}

function syncJsCacheFromPayload() {
  hydrateWishlistFromPayload();
}

function init() {
  mountChrome({ home: false });
  refreshIcons();
  syncJsCacheFromPayload();
  paintWishlistActions();

  document.getElementById("main")?.addEventListener("click", (event) => {
    const add = event.target.closest("[data-add]");
    if (!add || add.disabled) {
      return;
    }
    addToCart(add.dataset.add, Number(add.dataset.delta || 1));
  });

  subscribeStore(paintWishlistActions);

  document.addEventListener("livewire:morph.updated", () => {
    syncJsCacheFromPayload();
    paintWishlistActions();
    refreshIcons();
  });

  window.addEventListener("naati:wishlist-updated", (event) => {
    const detail = event.detail || {};
    if (Array.isArray(detail.slugs)) {
      applyWishlistSnapshot(detail.slugs, detail.count);
    }
  });
}

init();
