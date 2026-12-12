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

export function isProductInStock() {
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

/**
 * Toggle wishlist for an authenticated customer. Guests are redirected to login.
 * Returns a Promise<boolean|null> — saved state, or null when redirected.
 */
export async function toggleWishlist(productId) {
  if (!productId) return false;

  if (!isAuthenticatedForWishlist()) {
    promptWishlistLogin();
    return null;
  }

  ensureCache();
  const meta = wishlistMeta();
  const url = String(meta.toggleUrlTemplate || "/wishlist/__SLUG__").replace("__SLUG__", encodeURIComponent(productId));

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
    promptWishlistLogin();
    return null;
  }

  if (!response.ok) {
    throw new Error("Unable to update wishlist");
  }

  const payload = await response.json();
  const next = new Set(cachedSlugs);
  if (payload.saved) next.add(String(productId));
  else next.delete(String(productId));
  setCache([...next], payload.count ?? next.size);
  return Boolean(payload.saved);
}

export function hydrateWishlistFromPayload() {
  cachedSlugs = null;
  cachedCount = null;
  ensureCache();
  notifyStore();
}
