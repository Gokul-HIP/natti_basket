import { cataloguePayload, productsFromCatalogue } from "../data/products.js";
import { addBasketToCart, addToCart, getBasketCart, getCart } from "../cart.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { renderProductAction, renderProductCard } from "../product-card.js";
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
  const basketCart = getBasketCart();
  document.querySelectorAll("[data-basket-action]").forEach((slot) => {
    const id = Number(slot.dataset.basketAction || 0);
    if (id < 1) return;
    const qty = basketCart[id] ?? 0;
    slot.innerHTML = renderProductAction(
      id,
      qty,
      true,
      "Add Basket",
      "data-basket-add",
      `data-testid="weekly-basket-add-${id}"`,
    );
    fillIcons(slot);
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
    updateCategoryCarouselButtons();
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

function updateCategoryCarouselButtons() {
  const row = document.querySelector("[data-cat-row]");
  const prev = document.querySelector("[data-cat-prev]");
  const next = document.querySelector("[data-cat-next]");
  if (!row || !prev || !next) return;

  const maxScroll = Math.max(0, row.scrollWidth - row.clientWidth);
  if (maxScroll <= 2) {
    prev.hidden = true;
    next.hidden = true;
    return;
  }

  prev.hidden = false;
  next.hidden = false;
  prev.disabled = row.scrollLeft <= 2;
  next.disabled = row.scrollLeft >= maxScroll - 2;
}

/*
 * Binding state lives in JS memory (WeakSet / module flags), not in data-* attributes. Livewire's
 * Back/Forward cache restores page HTML including attributes but never listeners, so a DOM flag would
 * claim "already bound" for an element that has no handlers.
 */
const boundCarouselNodes = new WeakSet();
let categoryCarouselResizeBound = false;
let categoryAccordionBound = false;
let sortDropdownBound = false;

function bindCategoryCarousel() {
  const row = document.querySelector("[data-cat-row]");
  const prev = document.querySelector("[data-cat-prev]");
  const next = document.querySelector("[data-cat-next]");
  if (!row || !prev || !next) return;

  if (!boundCarouselNodes.has(row)) {
    boundCarouselNodes.add(row);
    row.addEventListener("scroll", updateCategoryCarouselButtons, { passive: true });
    row.addEventListener("keydown", (event) => {
      if (document.activeElement !== row) return;
      if (event.key === "ArrowLeft") {
        event.preventDefault();
        row.scrollBy({ left: -Math.round(row.clientWidth * 0.8), behavior: "smooth" });
      } else if (event.key === "ArrowRight") {
        event.preventDefault();
        row.scrollBy({ left: Math.round(row.clientWidth * 0.8), behavior: "smooth" });
      }
    });
  }

  if (!boundCarouselNodes.has(prev)) {
    boundCarouselNodes.add(prev);
    prev.addEventListener("click", () => {
      row.scrollBy({ left: -Math.round(row.clientWidth * 0.8), behavior: "smooth" });
    });
  }

  if (!boundCarouselNodes.has(next)) {
    boundCarouselNodes.add(next);
    next.addEventListener("click", () => {
      row.scrollBy({ left: Math.round(row.clientWidth * 0.8), behavior: "smooth" });
    });
  }

  if (!categoryCarouselResizeBound) {
    categoryCarouselResizeBound = true;
    window.addEventListener("resize", updateCategoryCarouselButtons, { passive: true });
  }

  updateCategoryCarouselButtons();
}

const openGroupIds = new Set();
let openGroupIdsSeeded = false;

function syncCategoryAccordionFromDom() {
  const row = document.querySelector("[data-cat-row]");
  if (!row) return;
  const openId = row.dataset.openId || "";
  if (!openGroupIdsSeeded) {
    openGroupIdsSeeded = true;
    if (openId !== "") {
      openGroupIds.add(String(openId));
    }
  }

  const reducedMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  let openedGroup = null;

  row.querySelectorAll("[data-cat-group]").forEach((group) => {
    const catId = String(group.dataset.catId || "");
    const shouldOpen = openId !== "" && catId === String(openId);
    const wasOpen = openGroupIds.has(catId);
    const toggle = group.querySelector("[data-cat-toggle]");
    const subsWrap = group.querySelector("[data-cat-subs-wrap]");
    const subs = group.querySelector("[data-cat-subs]");

    if (group._closeTimer) {
      window.clearTimeout(group._closeTimer);
      group._closeTimer = 0;
    }

    if (toggle) toggle.setAttribute("aria-expanded", shouldOpen ? "true" : "false");

    if (reducedMotion) {
      if (shouldOpen) openGroupIds.add(catId);
      else openGroupIds.delete(catId);
      group.classList.remove("is-closing");
      group.classList.toggle("is-open", shouldOpen);
      if (subs) {
        if (shouldOpen) {
          subs.removeAttribute("inert");
          subs.removeAttribute("aria-hidden");
        } else {
          subs.setAttribute("inert", "");
          subs.setAttribute("aria-hidden", "true");
        }
      }
      if (shouldOpen) openedGroup = group;
      return;
    }

    if (shouldOpen && !wasOpen) {
      openGroupIds.add(catId);
      group.classList.remove("is-closing");
      if (subs) {
        subs.removeAttribute("inert");
        subs.removeAttribute("aria-hidden");
      }
      // Reset to 0fr synchronously if Livewire morph already added .is-open, then animate 0fr -> 1fr
      if (subsWrap) subsWrap.style.transition = "none";
      group.classList.remove("is-open");
      void group.offsetWidth;
      if (subsWrap) subsWrap.style.transition = "";
      group.classList.add("is-open");
      openedGroup = group;
    } else if (shouldOpen && wasOpen) {
      group.classList.remove("is-closing");
      group.classList.add("is-open");
      if (subs) {
        subs.removeAttribute("inert");
        subs.removeAttribute("aria-hidden");
      }
    } else if (!shouldOpen && wasOpen) {
      openGroupIds.delete(catId);
      if (subs) {
        subs.removeAttribute("inert");
        subs.removeAttribute("aria-hidden");
      }
      // Hold 1fr synchronously if Livewire morph already removed .is-open, then trigger .is-closing
      if (subsWrap) subsWrap.style.transition = "none";
      group.classList.add("is-open");
      void group.offsetWidth;
      if (subsWrap) subsWrap.style.transition = "";
      group.classList.remove("is-open");
      group.classList.add("is-closing");
      group._closeTimer = window.setTimeout(() => {
        group._closeTimer = 0;
        group.classList.remove("is-closing");
        if (subs) {
          subs.setAttribute("inert", "");
          subs.setAttribute("aria-hidden", "true");
        }
        updateCategoryCarouselButtons();
      }, 560);
    } else if (!group.classList.contains("is-closing")) {
      group.classList.remove("is-open");
      if (subs) {
        subs.setAttribute("inert", "");
        subs.setAttribute("aria-hidden", "true");
      }
    }
  });

  if (openedGroup) {
    window.setTimeout(() => {
      openedGroup.scrollIntoView({ behavior: "smooth", block: "nearest", inline: "nearest" });
      updateCategoryCarouselButtons();
    }, 60);
    window.setTimeout(() => {
      updateCategoryCarouselButtons();
    }, 260);
    window.setTimeout(() => {
      openedGroup.scrollIntoView({ behavior: "smooth", block: "nearest", inline: "nearest" });
      updateCategoryCarouselButtons();
    }, 470);
  }
  updateCategoryCarouselButtons();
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

  if (categoryAccordionBound) return;
  categoryAccordionBound = true;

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

  if (sortDropdownBound) return;
  sortDropdownBound = true;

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

  document.getElementById("main")?.addEventListener("click", (event) => {
    const basketAdd = event.target.closest("[data-basket-add]");
    if (!basketAdd || basketAdd.disabled) return;
    event.preventDefault();
    addBasketToCart(basketAdd.dataset.basketAdd, Number(basketAdd.dataset.delta || "1"));
  });

  bindCategoryAccordion();
  bindCategoryCarousel();
  bindSortDropdown();
  watchCataloguePayload();
  bindLivewireRepaint();
  subscribeStore(paint);
  paint();
}

initHome();
