import { products } from "../data/products.js";
import { addToCart, getCart } from "../cart.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { renderProductCard } from "../product-card.js";
import { subscribeStore } from "../store.js";
import { isInWishlist, toggleWishlist } from "../wishlist.js";

let filter = "all";

function hashFilter() {
  const clean = window.location.hash.replace(/^#/, "");
  if (clean === "leafy") return "leafy";
  if (clean === "products") return "all";
  return null;
}

function visibleProducts() {
  if (filter === "all") return products;
  return products.filter((product) => product.group.includes(filter));
}

function paintFilters() {
  document.querySelectorAll("[data-filter]").forEach((button) => {
    const on = button.dataset.filter === filter;
    button.setAttribute("aria-pressed", on ? "true" : "false");
  });
  const heading = document.getElementById("product-heading");
  if (heading) heading.textContent = filter === "leafy" ? "Leafy Greens" : "Popular Products";
}

function paintProducts() {
  const grid = document.getElementById("product-grid");
  if (!grid) return;
  const cart = getCart();
  grid.innerHTML = visibleProducts()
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

function paint() {
  paintFilters();
  paintProducts();
  paintBaskets();
}

function applyHashFilter() {
  const next = hashFilter();
  if (!next || next === filter) return;
  filter = next;
  paint();
}

function initHome() {
  mountChrome({ home: true });
  fillIcons(document);

  const fromHash = hashFilter();
  if (fromHash) filter = fromHash;

  document.querySelectorAll("[data-filter]").forEach((button) => {
    button.addEventListener("click", () => {
      filter = button.dataset.filter || "all";
      paint();
    });
  });

  const grid = document.getElementById("product-grid");
  grid?.addEventListener("click", (event) => {
    const wish = event.target.closest("[data-wish]");
    if (wish) {
      toggleWishlist(wish.dataset.wish);
      return;
    }
    const add = event.target.closest("[data-add]");
    if (!add) return;
    addToCart(add.dataset.add, Number(add.dataset.delta || "1"));
  });

  document.querySelectorAll("[data-basket]").forEach((button) => {
    button.addEventListener("click", () => addToCart(button.dataset.basket, 1));
  });

  window.addEventListener("hashchange", applyHashFilter);
  window.addEventListener("naati:hash", applyHashFilter);
  subscribeStore(paint);
  paint();
}

initHome();
