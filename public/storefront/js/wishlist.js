/**
 * Demo wishlist. Same localStorage key and { version, items } shape as the React site.
 * Every catalogue product is treated as in stock. There is no stock feed.
 */

import { getProduct } from "./data/products.js";
import { KEYS, notifyStore, readJson, writeJson } from "./store.js";

function normalize(entries) {
  const seen = new Set();
  const out = [];
  for (const entry of entries) {
    if (!entry || typeof entry.productId !== "string" || seen.has(entry.productId)) continue;
    if (!getProduct(entry.productId)) continue;
    seen.add(entry.productId);
    const addedAt =
      typeof entry.addedAt === "number" && Number.isFinite(entry.addedAt) ? entry.addedAt : Date.now();
    out.push({ productId: entry.productId, addedAt });
  }
  return out;
}

function readItems() {
  const data = readJson(KEYS.wishlist);
  if (!data || data.version !== 1 || !Array.isArray(data.items)) return [];
  return normalize(data.items);
}

function saveItems(items) {
  writeJson(KEYS.wishlist, { version: 1, items });
  notifyStore();
}

export function getWishlistItems() {
  return readItems();
}

export function wishlistCount() {
  return readItems().length;
}

export function isInWishlist(productId) {
  return readItems().some((entry) => entry.productId === productId);
}

export function isProductInStock() {
  return true;
}

export function resolveWishlistProducts(items = readItems()) {
  return items
    .map((entry) => {
      const product = getProduct(entry.productId);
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

/** Returns whether the product is saved after the toggle. Unknown ids are ignored. */
export function toggleWishlist(productId) {
  const items = readItems();
  if (!getProduct(productId)) return false;
  if (items.some((entry) => entry.productId === productId)) {
    saveItems(items.filter((entry) => entry.productId !== productId));
    return false;
  }
  saveItems([{ productId, addedAt: Date.now() }, ...items]);
  return true;
}
