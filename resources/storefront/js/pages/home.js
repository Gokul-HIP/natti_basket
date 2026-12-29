import { cataloguePayload, productsFromCatalogue } from "../data/products.js";
import { addBasketToCart, addToCart, getBasketCart, getCart } from "../cart.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { renderProductAction, renderProductCard } from "../product-card.js";
import { subscribeStore } from "../store.js";
import { isInWishlist, toggleWishlist } from "../wishlist.js";
import { attachSheetDrag } from "../sheet-drag.js";

const SORT_LABELS = {
  featured: "Featured",
  name_asc: "Name A–Z",
  name_desc: "Name Z–A",
  price_asc: "Price low–high",
  price_desc: "Price high–low",
  discount_desc: "Biggest discount",
};

const pageCache = new Map();
let sf1State = null;
let sf1Products = null;
let sf1Meta = null;
let sf1Controller = null;
let sf1SearchTimer = null;

function ensureSf1State() {
  if (sf1State) return sf1State;
  const payload = cataloguePayload();
  const meta = payload.meta || {};
  const pg = meta.pagination || {
    page: 1,
    per_page: 12,
    total: Array.isArray(payload.products) ? payload.products.length : 0,
    last_page: 1,
    from: Array.isArray(payload.products) && payload.products.length ? 1 : 0,
    to: Array.isArray(payload.products) ? payload.products.length : 0,
  };
  sf1State = {
    filter: meta.filter || "all",
    category: meta.category || "",
    q: meta.search || "",
    sort: meta.sort || "featured",
    page: Number(pg.page || 1),
  };
  sf1Products = Array.isArray(payload.products) ? payload.products : [];
  sf1Meta = pg;
  pageCache.set(sf1CacheKey(sf1State), { data: sf1Products, meta: sf1Meta });
  return sf1State;
}

function sf1CacheKey(s) {
  const params = sf1QueryParams(s);
  return params.toString();
}

function sf1QueryParams(s) {
  const params = new URLSearchParams();
  if (s.filter && s.filter !== "all") params.set("filter", s.filter);
  if (s.category) params.set("category", s.category);
  if (s.q) params.set("q", s.q);
  if (s.sort && s.sort !== "featured") params.set("sort", s.sort);
  if (s.page > 1) params.set("page", String(s.page));
  return params;
}

function sf1PageHref(targetPage) {
  const qs = sf1QueryParams({ ...ensureSf1State(), page: targetPage }).toString();
  return qs ? `/?${qs}` : "/";
}

function hasActiveFilters(s) {
  return (s.filter && s.filter !== "all")
    || Boolean(s.category)
    || Boolean(s.q)
    || (s.sort && s.sort !== "featured");
}

function paintProducts() {
  const grid = document.getElementById("product-grid");
  if (!grid) return;

  const s = ensureSf1State();
  const products = sf1Products || productsFromCatalogue();
  const cart = getCart();
  const empty = document.querySelector("[data-testid='catalogue-empty']");
  const emptyTitle = empty?.querySelector("[data-empty-title]");
  const emptyDesc = empty?.querySelector("[data-empty-desc]");
  const emptyClear = empty?.querySelector("[data-empty-clear]");
  const filtersActive = hasActiveFilters(s);

  if (products.length === 0) {
    grid.replaceChildren();
    grid.hidden = true;
    if (emptyTitle) {
      emptyTitle.textContent = filtersActive
        ? "No products match your filters"
        : "No products available right now. Please check back soon.";
    }
    if (emptyDesc) emptyDesc.hidden = !filtersActive;
    if (emptyClear) emptyClear.hidden = !filtersActive;
    if (empty) empty.hidden = false;
    return;
  }

  grid.hidden = false;
  if (empty) empty.hidden = true;
  if (emptyClear) emptyClear.hidden = true;

  // SF6: Keyed reconciliation — reuse existing card nodes & <img> elements so overlapping products never flash
  const existingMap = new Map();
  Array.from(grid.children).forEach((el) => {
    const id = el.getAttribute("data-testid");
    if (id) existingMap.set(id, el);
  });

  const desiredNodes = [];
  const nextIds = new Set();
  const tpl = document.createElement("template");

  products.forEach((product) => {
    const tid = `product-card-${product.id}`;
    nextIds.add(tid);
    const existing = existingMap.get(tid);
    if (existing) {
      // Update dynamic action slot in place without touching the <img> element
      const slot = existing.querySelector("[data-card-action]");
      if (slot) {
        const qty = cart[product.name] ?? 0;
        const inStock = product.inStock !== false;
        const stateKey = `${inStock ? 1 : 0}:${qty}`;
        if (slot.getAttribute("data-action-state") !== stateKey) {
          slot.setAttribute("data-action-state", stateKey);
          slot.innerHTML = renderProductAction(product.name, qty, inStock);
          fillIcons(slot);
        }
      }
      desiredNodes.push(existing);
      return;
    }

    tpl.innerHTML = renderProductCard(product, cart, isInWishlist(product.id));
    const node = tpl.content.firstElementChild;
    if (node) {
      node.classList.add("product-card--enter");
      desiredNodes.push(node);
    }
  });

  // Remove dropped cards
  existingMap.forEach((el, id) => {
    if (!nextIds.has(id)) el.remove();
  });

  // Insert / reorder only where positions differ
  desiredNodes.forEach((node, index) => {
    const currentAtIndex = grid.children[index];
    if (currentAtIndex === node) return;
    grid.insertBefore(node, currentAtIndex || null);
  });

  fillIcons(grid);
  updateCardHearts();
  if (window.storefrontParallaxRefresh) window.storefrontParallaxRefresh();
}

function paintPagination() {
  const wrap = document.getElementById("catalogue-pagination-wrap");
  const summary = document.getElementById("catalogue-results-summary");
  const nav = document.getElementById("catalogue-pagination");
  if (!wrap || !nav || !sf1Meta) return;

  const total = Number(sf1Meta.total || 0);
  const page = Number(sf1Meta.page || 1);
  const lastPage = Number(sf1Meta.last_page || 1);
  const from = Number(sf1Meta.from || 0);
  const to = Number(sf1Meta.to || 0);

  if (summary) {
    summary.textContent = total > 0
      ? `Showing ${from}–${to} of ${total} products`
      : "Showing 0 products";
  }

  const fuzzyNote = document.getElementById("catalogue-fuzzy-note");
  if (fuzzyNote) {
    if (sf1Meta.fuzzy && sf1Meta.suggestion) {
      fuzzyNote.textContent = `Showing results for ‘${sf1Meta.suggestion}’`;
      fuzzyNote.hidden = false;
    } else {
      fuzzyNote.hidden = true;
    }
  }

  wrap.hidden = lastPage <= 1;
  if (lastPage <= 1) {
    nav.replaceChildren();
    return;
  }

  const pages = [];
  const push = (n) => {
    if (n >= 1 && n <= lastPage && !pages.includes(n)) pages.push(n);
  };
  push(1);
  for (let i = page - 1; i <= page + 1; i += 1) push(i);
  push(lastPage);
  pages.sort((a, b) => a - b);

  const prevDisabled = page <= 1;
  const nextDisabled = page >= lastPage;
  let numHtml = "";
  let prevNum = 0;
  pages.forEach((n) => {
    if (prevNum > 0 && n - prevNum > 1) {
      numHtml += `<span class="pg-ellipsis" aria-hidden="true">…</span>`;
    }
    const active = n === page;
    numHtml += `<a class="pg-btn${active ? " is-active" : ""}" href="${sf1PageHref(n)}" data-pg-page="${n}"${active ? ' aria-current="page"' : ""}>${n}</a>`;
    prevNum = n;
  });

  const tpl = document.createElement("template");
  tpl.innerHTML = `<a class="pg-btn pg-btn--nav${prevDisabled ? " is-disabled" : ""}" href="${sf1PageHref(Math.max(1, page - 1))}" data-pg-page="${Math.max(1, page - 1)}"${prevDisabled ? ' aria-disabled="true" tabindex="-1"' : ""} aria-label="Previous page"><span data-icon="chevron-left" data-icon-class="icon-4"></span><span>Prev</span></a><span class="pg-numbers">${numHtml}</span><span class="pg-mobile-status">Page ${page} of ${lastPage}</span><a class="pg-btn pg-btn--nav${nextDisabled ? " is-disabled" : ""}" href="${sf1PageHref(Math.min(lastPage, page + 1))}" data-pg-page="${Math.min(lastPage, page + 1)}"${nextDisabled ? ' aria-disabled="true" tabindex="-1"' : ""} aria-label="Next page"><span>Next</span><span data-icon="chevron-right" data-icon-class="icon-4"></span></a>`;
  nav.replaceChildren(tpl.content);
  fillIcons(nav);
}

function fetchSf1Products({ push = true, scroll = false } = {}) {
  const s = ensureSf1State();
  const qs = sf1QueryParams(s).toString();
  if (push && window.history?.pushState) {
    window.history.pushState(s, "", qs ? `/?${qs}` : "/");
  }

  paintFilters();

  const key = sf1CacheKey(s);
  const grid = document.getElementById("product-grid");
  const finalize = () => {
    paintProducts();
    paintPagination();
    if (scroll) {
      const heading = document.getElementById("product-heading");
      if (heading) {
        const reduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        heading.scrollIntoView({ block: "start", behavior: reduced ? "auto" : "smooth" });
        heading.setAttribute("tabindex", "-1");
        heading.focus({ preventScroll: true });
      }
    }
  };

  if (pageCache.has(key)) {
    const cached = pageCache.get(key);
    sf1Products = cached.data;
    sf1Meta = cached.meta;
    finalize();
    return;
  }

  if (sf1Controller) sf1Controller.abort();
  sf1Controller = typeof AbortController === "function" ? new AbortController() : null;
  if (grid) {
    grid.classList.add("is-loading");
    grid.setAttribute("aria-busy", "true");
  }

  const apiParams = sf1QueryParams(s);
  apiParams.set("per_page", "12");
  fetch(`/api/storefront/products?${apiParams.toString()}`, {
    headers: { Accept: "application/json" },
    signal: sf1Controller ? sf1Controller.signal : undefined,
  })
    .then((res) => {
      if (!res.ok) throw new Error("Failed to load products");
      return res.json();
    })
    .then((json) => {
      sf1Products = Array.isArray(json.data) ? json.data : [];
      sf1Meta = json.meta || sf1Meta;
      sf1State.page = Number(sf1Meta?.page || s.page);
      pageCache.set(key, { data: sf1Products, meta: sf1Meta });
      finalize();
    })
    .catch((err) => {
      if (err && err.name === "AbortError") return;
      const errNote = document.getElementById("catalogue-error-note");
      if (errNote) errNote.hidden = false;
    })
    .finally(() => {
      if (grid) {
        grid.classList.remove("is-loading");
        grid.setAttribute("aria-busy", "false");
      }
    });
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
  const s = ensureSf1State();
  const active = s.filter || "all";
  const category = s.category || "";
  const search = s.q || "";
  const allClear = active === "all" && !category && !search;
  document.querySelectorAll("[data-filter]").forEach((button) => {
    const key = button.dataset.filter;
    const on = key === "all" ? allClear : key === active;
    button.setAttribute("aria-pressed", on ? "true" : "false");
  });

  let activeCatName = "";
  document.querySelectorAll("[data-cat-link]").forEach((link) => {
    const isMatch = link.getAttribute("data-cat-link") === category && category !== "";
    link.classList.toggle("is-active", isMatch);
    if (isMatch) {
      link.setAttribute("aria-current", "true");
      activeCatName = link.getAttribute("data-cat-name") || category;
    } else {
      link.removeAttribute("aria-current");
    }
  });

  const heading = document.getElementById("product-heading");
  if (heading) {
    if (category && activeCatName) {
      heading.textContent = activeCatName;
    } else if (active === "leafy") {
      heading.textContent = "Leafy Greens";
    } else if (active === "offers") {
      heading.textContent = "Offers";
    } else {
      heading.textContent = "Popular Products";
    }
  }

  // SF7/SF8: Derive filter dots (desktop + mobile), shared applied pills row, search inputs + clear buttons, and sort state purely from state
  const hasAnyPillFilter = (active !== "all") || (category !== "");
  document.querySelectorAll("[data-sf-filter-dot], [data-m-filter-dot]").forEach((dot) => {
    dot.hidden = !hasAnyPillFilter;
  });

  const dSearch = document.querySelector("[data-sf-desktop-search]");
  const dSearchClear = document.querySelector("[data-sf-desktop-clear]");
  if (dSearch && document.activeElement !== dSearch && dSearch.value !== search) {
    dSearch.value = search;
  }
  if (dSearchClear) dSearchClear.hidden = search === "";

  const mSearch = document.querySelector("[data-m-cat-search]");
  const mSearchClear = document.querySelector("[data-m-cat-search-clear]");
  if (mSearch && document.activeElement !== mSearch && mSearch.value !== search) {
    mSearch.value = search;
  }
  if (mSearchClear) mSearchClear.hidden = search === "";

  const mApplied = document.getElementById("mobile-applied-filters");
  if (mApplied) {
    const chipNames = { naati: "Naati Specials", under50: "Under ₹50", offers: "Offers", leafy: "Leafy Greens" };
    const parts = [];
    if (active !== "all" && chipNames[active]) {
      const safe = chipNames[active].replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;");
      parts.push(`<span class="mobile-applied-pill" data-m-pill-chip="${active}"><span>${safe}</span><button type="button" data-m-clear-chip aria-label="Remove ${safe} filter">×</button></span>`);
    }
    if (category) {
      const catText = (activeCatName || category).replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;");
      parts.push(`<span class="mobile-applied-pill" data-m-pill-cat="${category.replaceAll('"', "&quot;")}"><span>${catText}</span><button type="button" data-m-clear-cat aria-label="Remove ${catText} filter">×</button></span>`);
    }
    mApplied.innerHTML = parts.join("");
    mApplied.hidden = parts.length === 0;
  }

  document.querySelectorAll("[data-sf-sort-pick]").forEach((btn) => {
    btn.setAttribute("aria-checked", btn.getAttribute("data-sf-sort-pick") === (s.sort || "featured") ? "true" : "false");
  });

  syncCategoryAccordionFromDom();
}

function updateCardHearts() {
  document.querySelectorAll("#product-grid [data-wish]").forEach((btn) => {
    const id = btn.dataset.wish;
    if (!id) return;
    const saved = isInWishlist(id);
    const prev = btn.getAttribute("aria-pressed") === "true";
    if (prev === saved) return;
    btn.setAttribute("aria-pressed", saved ? "true" : "false");
    btn.classList.toggle("is-saved", saved);
    const svg = btn.querySelector("svg");
    if (svg) {
      svg.classList.toggle("icon-fill", saved);
      svg.setAttribute("fill", saved ? "currentColor" : "none");
    }
    btn.classList.remove("is-pop");
    void btn.offsetWidth;
    btn.classList.add("is-pop");
  });
}

function updateCardActions() {
  const cart = getCart();
  document.querySelectorAll("#product-grid .product-card[data-product-key]").forEach((card) => {
    const slot = card.querySelector("[data-card-action]");
    if (!slot) return;
    const key = card.getAttribute("data-product-key") || "";
    const inStock = card.getAttribute("data-product-instock") !== "0";
    const qty = cart[key] ?? 0;
    const prevKey = slot.getAttribute("data-action-state") || "";
    const nextKey = `${inStock ? 1 : 0}:${qty}`;
    if (prevKey === nextKey) return;
    slot.setAttribute("data-action-state", nextKey);
    slot.innerHTML = renderProductAction(key, qty, inStock);
    fillIcons(slot);
  });
  updateCardHearts();
  paintBaskets();
}

function paint() {
  paintFilters();
  paintProducts();
  paintPagination();
  paintBaskets();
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
  const value = ensureSf1State().sort || "featured";
  const native = root.querySelector("[data-sort-native]");
  if (native) native.value = value;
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
  const filterSheet = document.getElementById("sf-filter-sheet");
  if (filterSheet && !filterSheet.hidden) {
    filterSheet.hidden = true;
    filterSheet.classList.remove("is-closing", "sf-sheet--popover", "is-flipped");
    document.querySelectorAll("[data-sf-open-filter]").forEach((b) => b.setAttribute("aria-expanded", "false"));
  }
  const trigger = root.querySelector("[data-sort-trigger]");
  const menu = root.querySelector("[data-sort-menu]");
  if (trigger) trigger.setAttribute("aria-expanded", "true");
  if (menu) {
    menu.hidden = false;
    const selected = menu.querySelector('[aria-selected="true"]') || menu.querySelector("[data-sort-option]");
    selected?.focus();
  }
}

function chooseSort(root, value) {
  const next = SORT_LABELS[value] ? value : "featured";
  sf1State = { ...ensureSf1State(), sort: next, page: 1 };
  root.dataset.currentSort = next;
  syncSortDropdown();
  closeSortDropdown(root);
  fetchSf1Products({ push: true, scroll: false });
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
      void toggleWishlist(wish.dataset.wish);
      return;
    }
    const add = event.target.closest("[data-add]");
    if (!add || add.disabled) return;
    event.preventDefault();
    addToCart(add.dataset.add, Number(add.dataset.delta || "1"));
  });

  document.getElementById("main")?.addEventListener("click", (event) => {
    const catLink = event.target.closest("[data-cat-link]");
    if (catLink) {
      event.preventDefault();
      event.stopPropagation();
      const slug = catLink.getAttribute("data-cat-link") || "";
      sf1State = { ...ensureSf1State(), category: slug, page: 1 };
      fetchSf1Products({ push: true, scroll: true });
      return;
    }

    const catClear = event.target.closest("[data-active-cat-clear]");
    if (catClear) {
      event.preventDefault();
      sf1State = { ...ensureSf1State(), category: "", page: 1 };
      fetchSf1Products({ push: true, scroll: false });
      return;
    }

    const retryBtn = event.target.closest("[data-cat-retry]");
    if (retryBtn) {
      event.preventDefault();
      const errNote = document.getElementById("catalogue-error-note");
      if (errNote) errNote.hidden = true;
      fetchSf1Products({ push: false, scroll: false });
      return;
    }

    const pgLink = event.target.closest("[data-pg-page]");
    if (pgLink) {
      event.preventDefault();
      if (pgLink.classList.contains("is-disabled") || pgLink.getAttribute("aria-disabled") === "true") return;
      const nextPage = Number(pgLink.getAttribute("data-pg-page") || 1);
      if (nextPage === ensureSf1State().page) return;
      sf1State = { ...ensureSf1State(), page: nextPage };
      fetchSf1Products({ push: true, scroll: true });
      return;
    }

    const filterBtn = event.target.closest("[data-filter]");
    if (filterBtn) {
      event.preventDefault();
      event.stopPropagation();
      const next = filterBtn.dataset.filter || "all";
      const cur = ensureSf1State();
      if (next === "all" && cur.filter === "all" && !cur.category && !cur.q && cur.page === 1) return;
      if (next !== "all" && cur.filter === next && cur.page === 1) return;
      sf1State = next === "all"
        ? { ...cur, filter: "all", category: "", q: "", page: 1 }
        : { ...cur, filter: next, page: 1 };
      fetchSf1Products({ push: true, scroll: false });
      return;
    }

    const clearBtn = event.target.closest("[data-cat-clear-filters]");
    if (clearBtn) {
      event.preventDefault();
      sf1State = { filter: "all", category: "", q: "", sort: "featured", page: 1 };
      const searchInput = document.querySelector("[data-testid='catalogue-search']");
      if (searchInput) searchInput.value = "";
      fetchSf1Products({ push: true, scroll: false });
      return;
    }

    const basketAdd = event.target.closest("[data-basket-add]");
    if (!basketAdd || basketAdd.disabled) return;
    event.preventDefault();
    addBasketToCart(basketAdd.dataset.basketAdd, Number(basketAdd.dataset.delta || "1"));
  }, true);

  const searchEl = document.querySelector("[data-testid='catalogue-search']");
  const dSearchClearEl = document.querySelector("[data-sf-desktop-clear]");
  const mSearchEl = document.querySelector("[data-m-cat-search]");
  const mSearchClearEl = document.querySelector("[data-m-cat-search-clear]");

  if (searchEl) {
    searchEl.addEventListener("input", (event) => {
      event.stopPropagation();
      const raw = String(event.target.value || "");
      const nextQ = raw.trim();
      if (dSearchClearEl) dSearchClearEl.hidden = nextQ === "";
      if (mSearchEl) mSearchEl.value = raw;
      if (mSearchClearEl) mSearchClearEl.hidden = nextQ === "";
      window.dispatchEvent(new CustomEvent("naati:search-sync", { detail: { q: nextQ } }));
      if (sf1SearchTimer) window.clearTimeout(sf1SearchTimer);
      sf1SearchTimer = window.setTimeout(() => {
        if (nextQ === ensureSf1State().q) return;
        sf1State = { ...ensureSf1State(), q: nextQ, page: 1 };
        fetchSf1Products({ push: true, scroll: false });
      }, 220);
    }, true);
  }

  // SF7/SF8: Mobile filter row search + shared Filter/Sort dialog (bottom sheet <=640px, popover >=641px)
  if (mSearchEl) {
    mSearchEl.addEventListener("input", (event) => {
      const val = String(event.target.value || "");
      const nextQ = val.trim();
      if (mSearchClearEl) mSearchClearEl.hidden = nextQ === "";
      if (dSearchClearEl) dSearchClearEl.hidden = nextQ === "";
      if (searchEl) searchEl.value = val;
      window.dispatchEvent(new CustomEvent("naati:search-sync", { detail: { q: nextQ } }));
      if (sf1SearchTimer) window.clearTimeout(sf1SearchTimer);
      sf1SearchTimer = window.setTimeout(() => {
        if (nextQ === ensureSf1State().q) return;
        sf1State = { ...ensureSf1State(), q: nextQ, page: 1 };
        fetchSf1Products({ push: true, scroll: false });
      }, 220);
    });
  }

  const sfDesktopMedia = window.matchMedia ? window.matchMedia("(min-width: 641px)") : null;
  let sfDraft = { filter: "all", category: "" };
  let sfSheetOpener = null;
  let sfActiveKind = null;
  let sfPopoverRaf = 0;
  let sfPopoverListenersBound = false;
  let sfDragCleanup = { filter: null, sort: null };

  function setFilterOpenAria(kind, isOpen) {
    const sel = kind === "sort" ? "[data-sf-open-sort]" : "[data-sf-open-filter]";
    document.querySelectorAll(sel).forEach((btn) => {
      btn.setAttribute("aria-expanded", isOpen ? "true" : "false");
    });
  }

  function getStickyHeaderBottom() {
    const header = document.getElementById("site-header");
    if (!header) return 0;
    const pos = window.getComputedStyle(header).position;
    if (pos !== "sticky" && pos !== "fixed") return 0;
    return Math.max(0, header.getBoundingClientRect().bottom);
  }

  function positionSfPopover() {
    const sheet = document.getElementById("sf-filter-sheet");
    if (!sheet || sheet.hidden || !sheet.classList.contains("sf-sheet--popover")) return;
    const panel = sheet.querySelector(".sf-sheet__panel");
    const opener = sfSheetOpener;
    if (!panel || !opener) return;

    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const rect = opener.getBoundingClientRect();
    const stickyBottom = getStickyHeaderBottom();

    // If the Filter button scrolled behind the sticky header or past the bottom of the viewport, close without stealing focus
    if (rect.bottom < stickyBottom || rect.top > vh) {
      closeSfSheet("filter", { immediate: true, returnFocus: false });
      return;
    }

    const margin = 8;
    const popWidth = Math.min(380, vw - margin * 2);
    panel.style.width = `${popWidth}px`;
    const left = Math.max(margin, Math.min(rect.right - popWidth, vw - popWidth - margin));
    panel.style.left = `${Math.round(left)}px`;

    // Align arrow horizontally to the Filter button's centre via CSS variable
    const arrowX = Math.max(18, Math.min(popWidth - 18, rect.left + rect.width / 2 - left));
    panel.style.setProperty("--sf-arrow-x", `${Math.round(arrowX)}px`);

    const popHeight = panel.offsetHeight || 340;
    const spaceBelow = vh - rect.bottom - margin;
    const spaceAbove = rect.top - margin;
    let top;
    if (spaceBelow < Math.min(popHeight, 260) && spaceAbove > spaceBelow) {
      sheet.classList.add("is-flipped");
      top = Math.max(margin, Math.round(rect.top - popHeight - margin));
    } else {
      sheet.classList.remove("is-flipped");
      top = Math.min(Math.max(margin, vh - popHeight - margin), Math.round(rect.bottom + margin));
    }
    panel.style.top = `${Math.max(margin, top)}px`;
  }

  function scheduleSfPopoverPosition() {
    if (sfPopoverRaf) return;
    sfPopoverRaf = window.requestAnimationFrame(() => {
      sfPopoverRaf = 0;
      positionSfPopover();
    });
  }

  function bindSfPopoverListeners() {
    if (sfPopoverListenersBound) return;
    sfPopoverListenersBound = true;
    window.addEventListener("scroll", scheduleSfPopoverPosition, { capture: true, passive: true });
    window.addEventListener("resize", scheduleSfPopoverPosition, { passive: true });
  }

  function unbindSfPopoverListeners() {
    if (sfPopoverRaf) {
      window.cancelAnimationFrame(sfPopoverRaf);
      sfPopoverRaf = 0;
    }
    if (!sfPopoverListenersBound) return;
    sfPopoverListenersBound = false;
    window.removeEventListener("scroll", scheduleSfPopoverPosition, { capture: true });
    window.removeEventListener("resize", scheduleSfPopoverPosition);
  }

  function clearPopoverInlineStyle(sheet) {
    const panel = sheet.querySelector(".sf-sheet__panel");
    if (panel) {
      panel.style.width = "";
      panel.style.left = "";
      panel.style.top = "";
      panel.style.removeProperty("--sf-arrow-x");
    }
    sheet.classList.remove("sf-sheet--popover", "is-flipped");
  }

  function syncDraftPills() {
    document.querySelectorAll("[data-draft-filter]").forEach((b) => {
      b.setAttribute("aria-pressed", (b.getAttribute("data-draft-filter") || "all") === sfDraft.filter ? "true" : "false");
    });
    document.querySelectorAll("[data-draft-category]").forEach((b) => {
      b.setAttribute("aria-pressed", (b.getAttribute("data-draft-category") || "") === sfDraft.category ? "true" : "false");
    });
  }

  function getFocusableIn(container) {
    return [...container.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])')]
      .filter((el) => el.offsetParent !== null);
  }

  function openSfSheet(kind, opener) {
    const id = kind === "sort" ? "sf-sort-sheet" : "sf-filter-sheet";
    const sheet = document.getElementById(id);
    if (!sheet) return;

    // Mutual exclusion: close Sort dropdown if open
    const sortRoot = document.querySelector("[data-sort-dropdown]");
    if (sortRoot) closeSortDropdown(sortRoot);

    const isPopover = kind === "filter" && Boolean(sfDesktopMedia?.matches);
    sfSheetOpener = opener || null;
    sfActiveKind = kind;
    if (kind === "filter") {
      const cur = ensureSf1State();
      sfDraft = { filter: cur.filter || "all", category: cur.category || "" };
      syncDraftPills();
    }
    sheet.classList.toggle("sf-sheet--popover", isPopover);
    sheet.classList.remove("is-closing");
    sheet.hidden = false;
    setFilterOpenAria(kind, true);

    if (isPopover) {
      if (sfDragCleanup[kind]) {
        sfDragCleanup[kind]();
        sfDragCleanup[kind] = null;
      }
      positionSfPopover();
      bindSfPopoverListeners();
    } else {
      unbindSfPopoverListeners();
      clearPopoverInlineStyle(sheet);
      document.body.style.overflow = "hidden";
      if (sfDragCleanup[kind]) sfDragCleanup[kind]();
      sfDragCleanup[kind] = attachSheetDrag({
        sheet,
        panel: sheet.querySelector(".sf-sheet__panel"),
        backdrop: sheet.querySelector(".sf-sheet__backdrop"),
        handle: sheet.querySelector(".sf-sheet__head"),
        scrollEl: sheet.querySelector(".sf-sheet__body"),
        onClose: (opts) => closeSfSheet(kind, opts),
        isEnabled: () => !sheet.classList.contains("sf-sheet--popover") && (!sfDesktopMedia || !sfDesktopMedia.matches),
      });
    }

    const panel = sheet.querySelector(".sf-sheet__panel");
    const isKb = document.documentElement.dataset.input === "keyboard";
    if (isKb) {
      const firstFocusable = panel ? getFocusableIn(panel)[0] : null;
      (firstFocusable || panel)?.focus();
    } else {
      panel?.focus?.({ preventScroll: true });
    }
  }

  function closeSfSheet(kind, { immediate = false, returnFocus = true } = {}) {
    const id = kind === "sort" ? "sf-sort-sheet" : "sf-filter-sheet";
    const sheet = document.getElementById(id);
    if (!sheet || sheet.hidden || (sheet.classList.contains("is-closing") && !immediate)) return;
    const isPopover = sheet.classList.contains("sf-sheet--popover");
    if (kind === "filter") {
      unbindSfPopoverListeners();
    }
    if (sfDragCleanup[kind]) {
      sfDragCleanup[kind]();
      sfDragCleanup[kind] = null;
    }
    const finish = () => {
      if (document.activeElement && sheet.contains(document.activeElement)) {
        document.activeElement.blur?.();
      }
      sheet.hidden = true;
      sheet.classList.remove("is-closing");
      clearPopoverInlineStyle(sheet);
      setFilterOpenAria(kind, false);
      if (sfActiveKind === kind) sfActiveKind = null;
      if (!isPopover) document.body.style.overflow = "";
      if (returnFocus && document.documentElement.dataset.input === "keyboard") {
        sfSheetOpener?.focus?.();
      }
    };
    const reduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (immediate || reduced) {
      finish();
      return;
    }
    sheet.classList.add("is-closing");
    window.setTimeout(finish, isPopover ? 110 : 230);
  }

  // Close open overlays when crossing the 640px/641px breakpoint
  if (sfDesktopMedia) {
    const onBreakpoint = () => {
      unbindSfPopoverListeners();
      closeSfSheet("filter", { immediate: true, returnFocus: false });
      closeSfSheet("sort", { immediate: true, returnFocus: false });
      const sortRoot = document.querySelector("[data-sort-dropdown]");
      if (sortRoot) closeSortDropdown(sortRoot);
    };
    if (typeof sfDesktopMedia.addEventListener === "function") {
      sfDesktopMedia.addEventListener("change", onBreakpoint);
    } else if (typeof sfDesktopMedia.addListener === "function") {
      sfDesktopMedia.addListener(onBreakpoint);
    }
  }

  document.addEventListener("click", (event) => {
    if (event.target.closest("[data-sf-open-filter]")) {
      event.preventDefault();
      const opener = event.target.closest("[data-sf-open-filter]");
      const sheet = document.getElementById("sf-filter-sheet");
      if (sheet && !sheet.hidden && sheet.classList.contains("sf-sheet--popover")) {
        closeSfSheet("filter");
        return;
      }
      openSfSheet("filter", opener);
      return;
    }
    if (event.target.closest("[data-sf-open-sort]")) {
      event.preventDefault();
      openSfSheet("sort", event.target.closest("[data-sf-open-sort]"));
      return;
    }
    const closer = event.target.closest("[data-sf-close-sheet]");
    if (closer) {
      event.preventDefault();
      closeSfSheet(closer.getAttribute("data-sf-close-sheet"));
      return;
    }
    const df = event.target.closest("[data-draft-filter]");
    if (df) {
      event.preventDefault();
      sfDraft = { ...sfDraft, filter: df.getAttribute("data-draft-filter") || "all" };
      syncDraftPills();
      return;
    }
    const dc = event.target.closest("[data-draft-category]");
    if (dc) {
      event.preventDefault();
      sfDraft = { ...sfDraft, category: dc.getAttribute("data-draft-category") || "" };
      syncDraftPills();
      return;
    }
    if (event.target.closest("[data-sf-draft-clear]")) {
      event.preventDefault();
      sfDraft = { filter: "all", category: "" };
      syncDraftPills();
      return;
    }
    if (event.target.closest("[data-sf-draft-apply]")) {
      event.preventDefault();
      sf1State = { ...ensureSf1State(), filter: sfDraft.filter, category: sfDraft.category, page: 1 };
      closeSfSheet("filter");
      fetchSf1Products({ push: true, scroll: true });
      return;
    }
    const sp = event.target.closest("[data-sf-sort-pick]");
    if (sp) {
      event.preventDefault();
      const val = sp.getAttribute("data-sf-sort-pick") || "featured";
      sf1State = { ...ensureSf1State(), sort: SORT_LABELS[val] ? val : "featured", page: 1 };
      closeSfSheet("sort");
      fetchSf1Products({ push: true, scroll: false });
      return;
    }
    if (event.target.closest("[data-sf-desktop-clear]")) {
      event.preventDefault();
      if (searchEl) searchEl.value = "";
      if (dSearchClearEl) dSearchClearEl.hidden = true;
      if (mSearchEl) mSearchEl.value = "";
      if (mSearchClearEl) mSearchClearEl.hidden = true;
      window.dispatchEvent(new CustomEvent("naati:search-sync", { detail: { q: "" } }));
      sf1State = { ...ensureSf1State(), q: "", page: 1 };
      fetchSf1Products({ push: true, scroll: false });
      searchEl?.focus();
      return;
    }
    if (event.target.closest("[data-m-cat-search-clear]")) {
      event.preventDefault();
      if (mSearchEl) mSearchEl.value = "";
      if (mSearchClearEl) mSearchClearEl.hidden = true;
      if (searchEl) searchEl.value = "";
      if (dSearchClearEl) dSearchClearEl.hidden = true;
      window.dispatchEvent(new CustomEvent("naati:search-sync", { detail: { q: "" } }));
      sf1State = { ...ensureSf1State(), q: "", page: 1 };
      fetchSf1Products({ push: true, scroll: false });
      mSearchEl?.focus();
      return;
    }
    if (event.target.closest("[data-m-clear-chip]")) {
      event.preventDefault();
      sf1State = { ...ensureSf1State(), filter: "all", page: 1 };
      fetchSf1Products({ push: true, scroll: false });
      return;
    }
    if (event.target.closest("[data-m-clear-cat]")) {
      event.preventDefault();
      sf1State = { ...ensureSf1State(), category: "", page: 1 };
      fetchSf1Products({ push: true, scroll: false });
    }
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
      closeSfSheet("filter");
      closeSfSheet("sort");
      return;
    }
    if (event.key === "Tab" && sfActiveKind) {
      const sheet = document.getElementById(sfActiveKind === "sort" ? "sf-sort-sheet" : "sf-filter-sheet");
      if (!sheet || sheet.hidden) return;
      const focusable = getFocusableIn(sheet.querySelector(".sf-sheet__panel") || sheet);
      if (focusable.length === 0) return;
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && (document.activeElement === first || !sheet.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (document.activeElement === last || !sheet.contains(document.activeElement))) {
        event.preventDefault();
        first.focus();
      }
    }
  });

  window.addEventListener("naati:search", (event) => {
    const nextQ = String(event.detail?.q || "").trim();
    if (searchEl) searchEl.value = nextQ;
    if (dSearchClearEl) dSearchClearEl.hidden = nextQ === "";
    if (mSearchEl) mSearchEl.value = nextQ;
    if (mSearchClearEl) mSearchClearEl.hidden = nextQ === "";
    sf1State = { ...ensureSf1State(), q: nextQ, page: 1 };
    fetchSf1Products({ push: true, scroll: true });
  });

  window.addEventListener("popstate", () => {
    const params = new URLSearchParams(window.location.search);
    sf1State = {
      filter: params.get("filter") || "all",
      category: params.get("category") || "",
      q: params.get("q") || "",
      sort: params.get("sort") || "featured",
      page: Math.max(1, Number(params.get("page") || 1)),
    };
    fetchSf1Products({ push: false, scroll: false });
  });

  bindCategoryAccordion();
  bindCategoryCarousel();
  bindSortDropdown();
  bindWeeklyBasketSheet();
  watchCataloguePayload();
  bindLivewireRepaint();
  subscribeStore(updateCardActions);
  paint();
}

function bindWeeklyBasketSheet() {
  const sheet = document.getElementById("weekly-basket-sheet");
  const panel = sheet?.querySelector(".wb-sheet__panel");
  const backdrop = sheet?.querySelector(".dialog__overlay");
  const handle = sheet?.querySelector("[data-wb-handle]");
  const scrollEl = sheet?.querySelector("[data-wb-scroll]");
  const closeBtn = sheet?.querySelector("[data-testid='wb-sheet-close']");
  const dataEl = document.getElementById("naati-weekly-baskets-data");
  if (!sheet || !panel || !dataEl) return;

  let wbList = [];
  try {
    const parsed = JSON.parse(dataEl.textContent || "[]");
    wbList = Array.isArray(parsed) ? parsed : [];
  } catch {
    wbList = [];
  }
  const wbMap = new Map(wbList.map((b) => [Number(b.id), b]));

  let state = "closed";
  let closeTimer = 0;
  let touchUnlockTimer = 0;
  let ghostClickCleanup = null;
  let openedAt = 0;
  let lastOpener = null;
  let dragCtrl = null;
  let tapStart = null;
  let lastTouchOpenAt = 0;

  const esc = (s) => String(s ?? "").replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;").replaceAll('"', "&quot;");
  const isKb = () => document.documentElement.dataset.input === "keyboard";
  const reduced = () => Boolean(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  const setLock = (on) => {
    document.documentElement.classList.toggle("modal-open", on);
    document.body.classList.toggle("modal-open", on);
  };
  const clearStyles = () => {
    panel.style.transform = "";
    panel.style.transition = "";
    panel.style.willChange = "";
    panel.style.pointerEvents = "";
    if (backdrop) {
      backdrop.style.opacity = "";
      backdrop.style.transition = "";
      backdrop.style.pointerEvents = "";
    }
    handle?.classList.remove("is-grabbing");
  };

  function finishClose({ returnFocus = true } = {}) {
    if (closeTimer) {
      window.clearTimeout(closeTimer);
      closeTimer = 0;
    }
    if (touchUnlockTimer) {
      window.clearTimeout(touchUnlockTimer);
      touchUnlockTimer = 0;
    }
    if (ghostClickCleanup) {
      ghostClickCleanup();
      ghostClickCleanup = null;
    }
    if (dragCtrl) {
      dragCtrl.reset?.();
      dragCtrl.destroy?.();
      dragCtrl = null;
    }
    clearStyles();
    if (document.activeElement && sheet.contains(document.activeElement)) {
      document.activeElement.blur?.();
    }
    sheet.classList.remove("is-closing");
    sheet.style.pointerEvents = "none";
    sheet.setAttribute("inert", "");
    sheet.hidden = true;
    setLock(false);
    state = "closed";
    const opener = lastOpener;
    lastOpener = null;
    if (returnFocus && isKb()) opener?.focus?.();
  }

  function closeSheet({ immediate = false } = {}) {
    if (state === "closed" && sheet.hidden) return;
    sheet.style.pointerEvents = "none";
    sheet.setAttribute("inert", "");
    if (immediate || reduced()) {
      finishClose({ returnFocus: true });
      return;
    }
    if (state === "closing") return;
    state = "closing";
    if (dragCtrl) {
      dragCtrl.reset?.();
      dragCtrl.destroy?.();
      dragCtrl = null;
    }
    sheet.classList.add("is-closing");
    closeTimer = window.setTimeout(() => {
      closeTimer = 0;
      finishClose({ returnFocus: true });
    }, 260);
  }

  function installGhostClick(x, y) {
    if (ghostClickCleanup) {
      ghostClickCleanup();
      ghostClickCleanup = null;
    }
    const at = performance.now();
    let t = 0;
    const onGhost = (ev) => {
      if (performance.now() - at <= 600 && Math.hypot((ev.clientX || 0) - x, (ev.clientY || 0) - y) <= 24) {
        ev.preventDefault();
        ev.stopImmediatePropagation();
      }
      cleanup();
    };
    const cleanup = () => {
      if (t) {
        window.clearTimeout(t);
        t = 0;
      }
      document.removeEventListener("click", onGhost, true);
      if (ghostClickCleanup === cleanup) ghostClickCleanup = null;
    };
    document.addEventListener("click", onGhost, true);
    t = window.setTimeout(cleanup, 600);
    ghostClickCleanup = cleanup;
  }

  function openSheet(id, opener, { fromTouch = false } = {}) {
    const basket = wbMap.get(Number(id));
    if (!basket) return;
    if (state === "closing") finishClose({ returnFocus: false });
    if (closeTimer) {
      window.clearTimeout(closeTimer);
      closeTimer = 0;
    }
    if (touchUnlockTimer) {
      window.clearTimeout(touchUnlockTimer);
      touchUnlockTimer = 0;
    }
    if (dragCtrl) {
      dragCtrl.reset?.();
      dragCtrl.destroy?.();
      dragCtrl = null;
    }
    clearStyles();
    openedAt = performance.now();
    state = "opening";
    lastOpener = opener || null;

    const imgEl = sheet.querySelector("[data-wb-img]");
    if (imgEl) {
      imgEl.src = basket.img || "";
      imgEl.alt = basket.name || "";
    }
    const titleEl = sheet.querySelector("[data-wb-title]");
    if (titleEl) titleEl.textContent = basket.name || "";

    const descWrap = sheet.querySelector("[data-wb-desc-wrap]");
    const descEl = sheet.querySelector("[data-wb-desc]");
    const moreBtn = sheet.querySelector("[data-wb-more]");
    const desc = String(basket.description || "").trim();
    if (descWrap && descEl) {
      descEl.textContent = desc;
      descEl.classList.remove("is-expanded");
      descWrap.hidden = desc === "";
      if (moreBtn) {
        moreBtn.textContent = "Read more";
        moreBtn.hidden = desc.length <= 130;
      }
    }

    const price = Number(basket.price || 0);
    const mrp = Number(basket.mrp || 0);
    const save = mrp > price ? Math.round(mrp - price) : 0;
    const pEl = sheet.querySelector("[data-wb-price]");
    const fpEl = sheet.querySelector("[data-wb-foot-price]");
    const mEl = sheet.querySelector("[data-wb-mrp]");
    const fmEl = sheet.querySelector("[data-wb-foot-mrp]");
    const sEl = sheet.querySelector("[data-wb-save]");
    if (pEl) pEl.textContent = `₹${price}`;
    if (fpEl) fpEl.textContent = `₹${price}`;
    if (mEl) {
      mEl.textContent = mrp > price ? `₹${mrp}` : "";
      mEl.hidden = mrp <= price;
    }
    if (fmEl) {
      fmEl.textContent = mrp > price ? `₹${mrp}` : "";
      fmEl.hidden = mrp <= price;
    }
    if (sEl) {
      sEl.textContent = save > 0 ? `Save ₹${save}` : "";
      sEl.hidden = save <= 0;
    }

    const components = Array.isArray(basket.components) ? basket.components : [];
    const countLabel = sheet.querySelector("[data-wb-count-label]");
    if (countLabel) countLabel.textContent = `Included products (${components.length})`;
    const listEl = sheet.querySelector("[data-wb-components]");
    if (listEl) {
      listEl.innerHTML = components.map((c) => `<li><img src="${esc(c.image_url || "")}" alt="" width="56" height="56" loading="lazy"><div><b>${esc(c.name)}</b><span>${esc(c.package_label)} × ${esc(c.quantity)}</span></div></li>`).join("");
    }

    const slot = sheet.querySelector("[data-wb-action-slot]");
    if (slot) {
      if (sheet.dataset.authenticated === "1") {
        slot.setAttribute("data-basket-action", String(basket.id));
        const qty = getBasketCart()[Number(basket.id)] ?? 0;
        slot.innerHTML = renderProductAction(
          Number(basket.id),
          qty,
          true,
          "Add Basket",
          "data-basket-add",
          `data-testid="wb-sheet-add-${basket.id}"`,
        );
        fillIcons(slot);
      } else {
        slot.removeAttribute("data-basket-action");
        slot.innerHTML = `<a class="btn btn-primary" href="${esc(sheet.dataset.loginUrl || "/login")}">Sign in to add</a>`;
      }
    }

    if (scrollEl) scrollEl.scrollTop = 0;
    sheet.style.pointerEvents = "";
    sheet.removeAttribute("inert");
    sheet.classList.remove("is-closing");
    sheet.hidden = false;
    setLock(true);

    if (fromTouch) {
      if (backdrop) backdrop.style.pointerEvents = "none";
      if (panel) panel.style.pointerEvents = "none";
      touchUnlockTimer = window.setTimeout(() => {
        touchUnlockTimer = 0;
        if (backdrop) backdrop.style.pointerEvents = "";
        if (panel) panel.style.pointerEvents = "";
      }, 350);
    }

    dragCtrl = attachSheetDrag({
      sheet,
      panel,
      backdrop,
      handle,
      scrollEl,
      onClose: () => finishClose({ returnFocus: true }),
    });

    if (isKb()) closeBtn?.focus?.();
    else panel.focus({ preventScroll: true });
    state = "open";
  }

  document.addEventListener("pointerdown", (event) => {
    if (event.pointerType === "mouse") return;
    const btn = event.target.closest?.("[data-wb-open]");
    if (!btn) return;
    tapStart = { x: event.clientX, y: event.clientY, t: performance.now(), btn };
  }, { passive: true });

  document.addEventListener("pointerup", (event) => {
    if (!tapStart) return;
    const s = tapStart;
    tapStart = null;
    if (event.pointerType === "mouse") return;
    if (Math.hypot(event.clientX - s.x, event.clientY - s.y) < 10 && performance.now() - s.t < 600) {
      lastTouchOpenAt = performance.now();
      installGhostClick(event.clientX, event.clientY);
      openSheet(s.btn.getAttribute("data-wb-open"), s.btn, { fromTouch: true });
    }
  }, { passive: true });

  document.addEventListener("pointercancel", () => { tapStart = null; }, { passive: true });
  window.addEventListener("pagehide", () => finishClose({ returnFocus: false }));

  document.addEventListener("click", (event) => {
    const opener = event.target.closest("[data-wb-open]");
    if (opener) {
      event.preventDefault();
      if (performance.now() - lastTouchOpenAt < 500) return;
      openSheet(opener.getAttribute("data-wb-open"), opener, { fromTouch: false });
      return;
    }
    if (event.target.closest("[data-wb-close]")) {
      event.preventDefault();
      if (performance.now() - openedAt < 400) return;
      closeSheet();
      return;
    }
    if (!sheet.hidden && event.target.closest("[data-wb-more]")) {
      const descEl = sheet.querySelector("[data-wb-desc]");
      const moreBtn = sheet.querySelector("[data-wb-more]");
      if (descEl && moreBtn) {
        const exp = descEl.classList.toggle("is-expanded");
        moreBtn.textContent = exp ? "Show less" : "Read more";
      }
      return;
    }
    if (!sheet.hidden && event.target.closest("[data-wb-action-slot] [data-basket-add]")) {
      const btn = event.target.closest("[data-basket-add]");
      if (btn && !btn.disabled) {
        event.preventDefault();
        addBasketToCart(btn.dataset.basketAdd, Number(btn.dataset.delta || "1"));
      }
    }
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !sheet.hidden) {
      event.preventDefault();
      closeSheet();
    }
  });
}

initHome();
