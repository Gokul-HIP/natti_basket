import { getCart } from "../cart.js";
import { renderProductCard } from "../product-card.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { subscribeStore } from "../store.js";
import { filterAndSortWishlist, getWishlistItems, resolveWishlistProducts, wishlistCount } from "../wishlist.js";

let filter = "all";
let sort = "recent";

const filters = [
  { id: "all", label: "All Products" },
  { id: "in_stock", label: "In Stock" },
  { id: "out_of_stock", label: "Out of Stock" },
];

function tools(shown) {
  const pills = filters
    .map(
      (item) =>
        `<button type="button" aria-pressed="${filter === item.id}" data-filter="${item.id}">${item.label}</button>`,
    )
    .join("");
  const options = [
    ["recent", "Recently Added"],
    ["price_asc", "Price – Low to High"],
    ["price_desc", "Price – High to Low"],
    ["name", "Name"],
  ]
    .map(([id, label]) => `<option value="${id}" ${sort === id ? "selected" : ""}>${label}</option>`)
    .join("");
  const grid =
    shown.length === 0
      ? `<p class="muted center filter-empty">No saved products match this filter.</p>`
      : `<div class="product-grid" id="product-grid">${shown
          .map((product) => renderProductCard(product, getCart(), true))
          .join("")}</div>`;
  return `<div class="tool-row">
      <div role="group" aria-label="Availability filter" class="filter-pills">${pills}</div>
      <label class="sort-label"><span>Sort by:</span> <select aria-label="Sort wishlist">${options}</select></label>
    </div>${grid}`;
}

function render() {
  const items = getWishlistItems();
  const count = wishlistCount();
  const shown = filterAndSortWishlist(resolveWishlistProducts(items), filter, sort);
  const body =
    count === 0
      ? `<div class="empty empty--wishlist" data-testid="wishlist-empty">
          <span class="empty-icon">${icon("heart", "icon-5")}</span>
          <h2>Your wishlist is waiting!</h2>
          <p>Save your favourite farm-fresh products here and find them whenever you need them.</p>
          <a class="btn btn-primary" href="/#products">Explore Products</a>
        </div>`
      : tools(shown);
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap page-pad">
    <nav class="crumbs" aria-label="Breadcrumb">
      <a href="/">Home</a>${icon("chevron-right", "icon-3")}
      <a href="/profile">My Account</a>${icon("chevron-right", "icon-3")}
      <span>Wishlist</span>
    </nav>
    <div class="page-head">
      <div>
        <div class="title-row">
          <h1 class="display-title">My Wishlist</h1>
          <span class="count-chip">${icon("heart", "icon-sm icon-fill count-chip__heart")} ${count} Saved ${
            count === 1 ? "Item" : "Items"
          }</span>
        </div>
        <p class="lede">Your favourite farm-fresh picks, all in one place.</p>
      </div>
    </div>
    ${body}
  </div>`;
  fillIcons(main);
}

function init() {
  mountChrome({ home: false });
  render();
  const main = document.getElementById("main");
  main.addEventListener("click", (event) => {
    const next = event.target.closest("[data-filter]");
    const wish = event.target.closest("[data-wish]");
    const add = event.target.closest("[data-add]");
    if (next) filter = next.dataset.filter;
    if (wish) {
      import("../wishlist.js").then(({ toggleWishlist }) => {
        toggleWishlist(wish.dataset.wish);
        render();
      });
      return;
    }
    if (add) {
      import("../cart.js").then(({ addToCart }) => {
        addToCart(add.dataset.add, Number(add.dataset.delta));
      });
    }
    if (next) render();
  });
  main.addEventListener("change", (event) => {
    if (event.target.matches("select")) {
      sort = event.target.value;
      render();
    }
  });
  subscribeStore(render);
}

init();
