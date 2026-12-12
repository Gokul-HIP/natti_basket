import { cataloguePayload, productsFromCatalogue } from "../data/products.js";
import { addToCart, getCart } from "../cart.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { renderProductCard } from "../product-card.js";
import { subscribeStore } from "../store.js";
import { isInWishlist, toggleWishlist } from "../wishlist.js";

function paintProducts() {
  const grid = document.getElementById("product-grid");
  if (!grid) return;

  const products = productsFromCatalogue();
  const cart = getCart();
  const empty = document.querySelector("[data-testid='catalogue-empty']");

  if (products.length === 0) {
    grid.innerHTML = "";
    if (empty) empty.hidden = false;
    return;
  }

  if (empty) empty.hidden = true;
  grid.innerHTML = products
    .map((product) => renderProductCard(product, cart, isInWishlist(product.id)))
    .join("");
}

function paintBaskets() {
  const cart = getCart();
  document.querySelectorAll("[data-basket]").forEach((button) => {
    const qty = cart[button.dataset.basket] ?? 0;
    button.textContent = qty > 0 ? `Added (${qty})` : "Add Basket";
  });
}

function paintFilters() {
  const meta = cataloguePayload().meta || {};
  const active = meta.filter || "all";
  document.querySelectorAll("[data-filter]").forEach((button) => {
    const on = button.dataset.filter === active && !meta.category;
    button.setAttribute("aria-pressed", on ? "true" : "false");
  });
  const heading = document.getElementById("product-heading");
  if (heading) {
    heading.textContent = active === "leafy" ? "Leafy Greens" : "Popular Products";
  }
}

function paint() {
  paintFilters();
  paintProducts();
  paintBaskets();
}

function watchCataloguePayload() {
  const node = document.getElementById("naati-catalogue-data");
  if (!node || typeof MutationObserver === "undefined") return;

  const observer = new MutationObserver(() => {
    paint();
    fillIcons(document);
  });
  observer.observe(node, { characterData: true, childList: true, subtree: true });
}

function bindLivewireRepaint() {
  const repaint = () => {
    paint();
    fillIcons(document);
  };

  document.addEventListener("livewire:morph.updated", repaint);
  document.addEventListener("livewire:commit", repaint);
  document.addEventListener("livewire:init", () => {
    if (window.Livewire?.hook) {
      window.Livewire.hook("morph.updated", repaint);
      window.Livewire.hook("commit", ({ succeed }) => {
        succeed(() => repaint());
      });
    }
  });
}

function initHome() {
  mountChrome({ home: true });
  fillIcons(document);

  const grid = document.getElementById("product-grid");
  grid?.addEventListener("click", (event) => {
    const wish = event.target.closest("[data-wish]");
    if (wish) {
      event.preventDefault();
      void toggleWishlist(wish.dataset.wish).then(() => paint());
      return;
    }
    const add = event.target.closest("[data-add]");
    if (!add || add.disabled) return;
    event.preventDefault();
    addToCart(add.dataset.add, Number(add.dataset.delta || "1"));
  });

  document.querySelectorAll("[data-basket]").forEach((button) => {
    button.addEventListener("click", () => addToCart(button.dataset.basket, 1));
  });

  watchCataloguePayload();
  bindLivewireRepaint();
  subscribeStore(paint);
  paint();
}

initHome();
