/**
 * Wishlist page chrome only. Livewire owns the saved-item list and remove actions.
 */
import { addToCart } from "../cart.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { hydrateWishlistFromPayload, wishlistCount } from "../wishlist.js";

function syncHeaderWishlistCount() {
  hydrateWishlistFromPayload();
  const link = document.querySelector('[data-count-link="wishlist"]');
  if (!link) {
    return;
  }

  const count = wishlistCount();
  let badge = link.querySelector(".icon-count");
  if (count > 0) {
    if (!badge) {
      badge = document.createElement("span");
      badge.className = "icon-count";
      link.append(badge);
    }
    badge.textContent = String(count);
  } else if (badge) {
    badge.remove();
  }
}

function refreshIcons() {
  const main = document.getElementById("main");
  if (main) {
    fillIcons(main);
  }
}

function init() {
  mountChrome({ home: false });
  refreshIcons();
  syncHeaderWishlistCount();

  document.getElementById("main")?.addEventListener("click", (event) => {
    const add = event.target.closest("[data-add]");
    if (!add) {
      return;
    }
    addToCart(add.dataset.add, Number(add.dataset.delta || 1));
  });

  document.addEventListener("livewire:morph.updated", () => {
    syncHeaderWishlistCount();
    refreshIcons();
  });
}

init();
