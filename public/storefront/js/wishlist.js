/**
 * Authenticated wishlist against server records.
 * Guests are sent to login instead of treating localStorage as authoritative.
 */

import { cataloguePayload } from "./data/products.js";
import { notifyStore } from "./store.js";

let cachedSlugs = null;
let cachedCount = null;

function csrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
}

function wishlistMeta() {
  return cataloguePayload().wishlist || {
    authenticated: false,
    slugs: [],
    count: 0,
    loginUrl: "/login",
    toggleUrlTemplate: "/wishlist/__SLUG__",
  };
}

function ensureCache() {
  if (cachedSlugs !== null) return;
  const meta = wishlistMeta();
  cachedSlugs = Array.isArray(meta.slugs) ? [...meta.slugs] : [];
  cachedCount = typeof meta.count === "number" ? meta.count : cachedSlugs.length;
}

export function isAuthenticatedForWishlist() {
  return Boolean(wishlistMeta().authenticated || document.getElementById("site-header")?.dataset.authenticated === "1");
}

export function getWishlistItems() {
  ensureCache();
  return cachedSlugs.map((productId) => ({ productId, addedAt: Date.now() }));
}

export function wishlistCount() {
  ensureCache();
  return cachedCount ?? cachedSlugs.length;
}

export function isInWishlist(productId) {
  ensureCache();
  return cachedSlugs.includes(String(productId));
}

export function isProductInStock(product) {
  if (product && typeof product === "object" && "inStock" in product) {
    return product.inStock !== false;
  }
  return true;
}

export function resolveWishlistProducts(items = getWishlistItems()) {
  const products = cataloguePayload().products || [];
  return items
    .map((entry) => {
      const product = products.find((row) => row.id === entry.productId || row.slug === entry.productId);
      return product ? { ...product, addedAt: entry.addedAt } : null;
    })
    .filter(Boolean);
}

export function filterAndSortWishlist(items, filter, sort) {
  const filtered = items.filter((product) => {
    const inStock = isProductInStock(product);
    if (filter === "in_stock") return inStock;
    if (filter === "out_of_stock") return !inStock;
    return true;
  });
  const sorted = [...filtered];
  if (sort === "price_asc") sorted.sort((a, b) => a.price - b.price || a.name.localeCompare(b.name));
  else if (sort === "price_desc") sorted.sort((a, b) => b.price - a.price || a.name.localeCompare(b.name));
  else if (sort === "name") sorted.sort((a, b) => a.name.localeCompare(b.name));
  else sorted.sort((a, b) => b.addedAt - a.addedAt || a.name.localeCompare(b.name));
  return sorted;
}

function setCache(slugs, count) {
  cachedSlugs = slugs.map(String);
  cachedCount = count;
  notifyStore();
}

export function promptWishlistLogin() {
  const meta = wishlistMeta();
  window.location.href = meta.loginUrl || "/login";
}

const wishlistRequestSeq = new Map();

function showWishlistToast(message) {
  let root = document.querySelector(".toast-root");
  if (!root) {
    root = document.createElement("div");
    root.className = "toast-root";
    root.setAttribute("aria-live", "polite");
    document.body.appendChild(root);
  }
  const el = document.createElement("div");
  el.className = "toast";
  el.textContent = message;
  root.appendChild(el);
  window.setTimeout(() => el.remove(), 2600);
}

/**
 * Optimistic wishlist toggle for an authenticated customer. Guests are redirected to login.
 * Updates the client store immediately, syncs in the background, and rolls back on failure.
 */
export async function toggleWishlist(productId) {
  if (!productId) return false;

  if (!isAuthenticatedForWishlist()) {
    promptWishlistLogin();
    return null;
  }

  ensureCache();
  const id = String(productId);
  const prevSlugs = [...cachedSlugs];
  const prevCount = cachedCount ?? prevSlugs.length;
  const wasSaved = prevSlugs.includes(id);
  const optimisticSaved = !wasSaved;

  const optSet = new Set(prevSlugs);
  if (optimisticSaved) optSet.add(id);
  else optSet.delete(id);
  const optSlugs = [...optSet];
  const optCount = Math.max(0, prevCount + (optimisticSaved ? 1 : -1));

  // Optimistic visual update immediately (zero round-trip delay)
  setCache(optSlugs, optCount);
  dispatchWishlistUpdated({
    count: optCount,
    slugs: optSlugs,
    slug: id,
    saved: optimisticSaved,
  });

  const seq = (wishlistRequestSeq.get(id) || 0) + 1;
  wishlistRequestSeq.set(id, seq);

  const meta = wishlistMeta();
  const url = String(meta.toggleUrlTemplate || "/wishlist/__SLUG__").replace("__SLUG__", encodeURIComponent(id));

  try {
    const response = await fetch(url, {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": csrfToken(),
        "X-Requested-With": "XMLHttpRequest",
      },
      credentials: "same-origin",
    });

    if (response.status === 401 || response.status === 403) {
      if (wishlistRequestSeq.get(id) === seq) {
        setCache(prevSlugs, prevCount);
        dispatchWishlistUpdated({ count: prevCount, slugs: prevSlugs, slug: id, saved: wasSaved });
      }
      promptWishlistLogin();
      return null;
    }

    if (!response.ok) {
      throw new Error("Unable to update wishlist");
    }

    const payload = await response.json();
    if (wishlistRequestSeq.get(id) !== seq) {
      return Boolean(payload.saved);
    }

    const next = new Set(cachedSlugs);
    if (payload.saved) next.add(id);
    else next.delete(id);
    const slugs = [...next];
    const count = payload.count ?? slugs.length;
    setCache(slugs, count);
    dispatchWishlistUpdated({
      count,
      slugs,
      slug: String(payload.slug || id),
      saved: Boolean(payload.saved),
    });
    return Boolean(payload.saved);
  } catch {
    if (wishlistRequestSeq.get(id) === seq) {
      setCache(prevSlugs, prevCount);
      dispatchWishlistUpdated({ count: prevCount, slugs: prevSlugs, slug: id, saved: wasSaved });
      showWishlistToast("Couldn't update wishlist");
    }
    return wasSaved;
  }
}

function dispatchWishlistUpdated({ count, slugs, slug, saved }) {
  if (window.Livewire?.dispatch) {
    window.Livewire.dispatch("wishlist-updated", {
      count,
      slugs,
      slug,
      saved,
    });
  }
  window.dispatchEvent(
    new CustomEvent("naati:wishlist-updated", {
      detail: { count, slugs, slug, saved },
    }),
  );
  window.dispatchEvent(
    new CustomEvent("wishlist:changed", {
      detail: { productId: slug, saved, count, slugs },
    }),
  );
}

export function applyWishlistSnapshot(slugs, count = slugs.length) {
  setCache(slugs.map(String), count);
}

export function hydrateWishlistFromPayload() {
  cachedSlugs = null;
  cachedCount = null;
  ensureCache();
  notifyStore();
}

function bindLivewireWishlistBridge() {
  if (window.__naatiWishlistLivewireBound) {
    return;
  }
  window.__naatiWishlistLivewireBound = true;

  const syncFromLivewire = (...args) => {
    const payload = args.length === 1 ? args[0] : Object.assign({}, ...args.filter((arg) => arg && typeof arg === "object"));
    const detail = Array.isArray(payload) ? payload[0] || {} : payload || {};
    if (!Array.isArray(detail.slugs)) {
      return;
    }
    applyWishlistSnapshot(detail.slugs, detail.count ?? detail.slugs.length);
  };

  const attach = () => {
    if (window.__naatiWishlistLivewireAttached || !window.Livewire?.on) {
      return;
    }
    window.__naatiWishlistLivewireAttached = true;
    window.Livewire.on("wishlist-updated", syncFromLivewire);
  };

  document.addEventListener("livewire:init", attach);
  attach();
}

bindLivewireWishlistBridge();
