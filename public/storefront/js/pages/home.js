import { cataloguePayload, productsFromCatalogue } from "../data/products.js";
import { addToCart, getCart } from "../cart.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { renderProductCard } from "../product-card.js";
import { subscribeStore } from "../store.js";
import { isInWishlist, toggleWishlist } from "../wishlist.js";

const SORT_LABELS = {
  featured: "Featured",
  name_asc: "Name A–Z",
  name_desc: "Name Z–A",
  price_asc: "Price low–high",
  price_desc: "Price high–low",
};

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
  const category = meta.category || "";
  const search = meta.search || "";
  const allClear = active === "all" && !category && !search;
  document.querySelectorAll("[data-filter]").forEach((button) => {
    const key = button.dataset.filter;
    const on = key === "all" ? allClear : key === active;
    button.setAttribute("aria-pressed", on ? "true" : "false");
  });
  const heading = document.getElementById("product-heading");
  if (heading) {
    heading.textContent = active === "leafy" ? "Leafy Greens" : "Popular Products";
  }
  syncCategoryAccordionFromDom();
}

function paint() {
  paintFilters();
  paintProducts();
  paintBaskets();
  fillIcons(document);
  syncSortDropdown();
}

function watchCataloguePayload() {
  const node = document.getElementById("naati-catalogue-data");
  if (!node || typeof MutationObserver === "undefined") return;

  const observer = new MutationObserver(() => {
    paint();
  });
  observer.observe(node, { characterData: true, childList: true, subtree: true });
}

function bindLivewireRepaint() {
  const repaint = () => {
    paint();
    bindCategoryAccordion();
    bindSortDropdown();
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

function syncCategoryAccordionFromDom() {
  const row = document.querySelector("[data-cat-row]");
  if (!row) return;
  const openId = row.dataset.openId || "";
  row.querySelectorAll("[data-cat-group]").forEach((group) => {
    const open = openId !== "" && String(group.dataset.catId) === String(openId);
    const toggle = group.querySelector("[data-cat-toggle]");
    const subs = group.querySelector("[data-cat-subs]");
    group.classList.toggle("is-open", open);
    if (toggle) toggle.setAttribute("aria-expanded", open ? "true" : "false");
    if (subs) {
      if (open) subs.removeAttribute("inert");
      else subs.setAttribute("inert", "");
    }
  });
}

function clearCategoryViaLivewire() {
  const host = document.querySelector("[data-cat-row]")?.closest("[wire\\:id]");
  const wireId = host?.getAttribute("wire:id");
  if (wireId && window.Livewire?.find) {
    window.Livewire.find(wireId)?.call("clearCategoryFilter");
  }
}

function bindCategoryAccordion() {
  syncCategoryAccordionFromDom();

  if (document.documentElement.dataset.catAccordionBound === "1") return;
  document.documentElement.dataset.catAccordionBound = "1";

  document.addEventListener("keydown", (event) => {
    const current = document.querySelector("[data-cat-row]");
    if (!current) return;

    if (event.key === "Escape" && (current.dataset.openId || current.dataset.category)) {
      event.preventDefault();
      clearCategoryViaLivewire();
      return;
    }

    const mains = [...current.querySelectorAll("[data-cat-group] > .category-card[data-cat-toggle], [data-cat-group] > .category-card[wire\\:click]")];
    const focused = document.activeElement;
    const index = mains.indexOf(focused);
    if (index < 0) return;

    if (event.key === "ArrowRight" || event.key === "ArrowDown") {
      event.preventDefault();
      mains[(index + 1) % mains.length]?.focus();
    } else if (event.key === "ArrowLeft" || event.key === "ArrowUp") {
      event.preventDefault();
      mains[(index - 1 + mains.length) % mains.length]?.focus();
    }
  });
}

function syncSortDropdown() {
  const root = document.querySelector("[data-sort-dropdown]");
  if (!root) return;
  const native = root.querySelector("[data-sort-native]");
  const value = native?.value || root.dataset.currentSort || "featured";
  root.dataset.currentSort = value;
  const label = root.querySelector("[data-sort-value]");
  if (label) label.textContent = SORT_LABELS[value] || "Featured";
  root.querySelectorAll("[data-sort-option]").forEach((option) => {
    const selected = option.dataset.sortOption === value;
    option.setAttribute("aria-selected", selected ? "true" : "false");
  });
}

function closeSortDropdown(root) {
  const trigger = root.querySelector("[data-sort-trigger]");
  const menu = root.querySelector("[data-sort-menu]");
  if (trigger) trigger.setAttribute("aria-expanded", "false");
  if (menu) menu.hidden = true;
}

function openSortDropdown(root) {
  const trigger = root.querySelector("[data-sort-trigger]");
  const menu = root.querySelector("[data-sort-menu]");
  if (trigger) trigger.setAttribute("aria-expanded", "true");
  if (menu) {
    menu.hidden = false;
    const selected = menu.querySelector('[aria-selected="true"]') || menu.querySelector("[data-sort-option]");
    selected?.focus();
  }
}

function setLivewireSort(value) {
  const native = document.querySelector("[data-sort-native]");
  if (native) {
    native.value = value;
    native.dispatchEvent(new Event("input", { bubbles: true }));
    native.dispatchEvent(new Event("change", { bubbles: true }));
  }

  const wireHost = document.querySelector("[data-sort-dropdown]")?.closest("[wire\\:id]");
  const wireId = wireHost?.getAttribute("wire:id");
  if (wireId && window.Livewire?.find) {
    window.Livewire.find(wireId)?.set("sort", value);
  }
}

function chooseSort(root, value) {
  setLivewireSort(value);
  root.dataset.currentSort = value;
  syncSortDropdown();
  closeSortDropdown(root);
  root.querySelector("[data-sort-trigger]")?.focus();
}

function bindSortDropdown() {
  const root = document.querySelector("[data-sort-dropdown]");
  if (!root) return;
  syncSortDropdown();

  if (document.documentElement.dataset.sortDropdownBound === "1") return;
  document.documentElement.dataset.sortDropdownBound = "1";

  document.addEventListener("click", (event) => {
    const current = document.querySelector("[data-sort-dropdown]");
    if (!current) return;

    const trigger = event.target.closest("[data-sort-trigger]");
    const option = event.target.closest("[data-sort-option]");

    if (trigger && current.contains(trigger)) {
      event.preventDefault();
      const expanded = trigger.getAttribute("aria-expanded") === "true";
      if (expanded) closeSortDropdown(current);
      else openSortDropdown(current);
      return;
    }

    if (option && current.contains(option)) {
      event.preventDefault();
      chooseSort(current, option.dataset.sortOption);
      return;
    }

    if (!current.contains(event.target)) closeSortDropdown(current);
  });

  document.addEventListener("keydown", (event) => {
    const current = document.querySelector("[data-sort-dropdown]");
    if (!current) return;
    const menu = current.querySelector("[data-sort-menu]");
    const options = [...(menu?.querySelectorAll("[data-sort-option]") || [])];
    const trigger = current.querySelector("[data-sort-trigger]");
    const open = trigger?.getAttribute("aria-expanded") === "true";

    if (event.key === "Escape" && open) {
      event.preventDefault();
      closeSortDropdown(current);
      trigger?.focus();
      return;
    }

    if (!open && (event.key === "ArrowDown" || event.key === "Enter" || event.key === " ") && event.target === trigger) {
      event.preventDefault();
      openSortDropdown(current);
      return;
    }

    if (!open) return;
    const focused = document.activeElement;
    const index = options.indexOf(focused);

    if (event.key === "ArrowDown") {
      event.preventDefault();
      options[(index + 1) % options.length]?.focus();
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      options[(index - 1 + options.length) % options.length]?.focus();
    } else if (event.key === "Home") {
      event.preventDefault();
      options[0]?.focus();
    } else if (event.key === "End") {
      event.preventDefault();
      options[options.length - 1]?.focus();
    } else if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      if (focused?.dataset?.sortOption) chooseSort(current, focused.dataset.sortOption);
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

  bindCategoryAccordion();
  bindSortDropdown();
  watchCataloguePayload();
  bindLivewireRepaint();
  subscribeStore(paint);
  paint();
}

initHome();
