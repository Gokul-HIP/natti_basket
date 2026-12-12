/**
 * Orders stay in localStorage under the same key as the React site.
 * The eight demo orders always remain. New checkout orders are prepended.
 * The profile "active orders" badge uses the static demo list, not this live list.
 */

import { demoOrders } from "./data/demo-orders.js";
import { getProduct, packsFor } from "./data/products.js";
import { addToCart } from "./cart.js";
import { KEYS, notifyStore, readJson, writeJson } from "./store.js";

const FALLBACK_IMG = "/storefront/assets/images/greens-beans.jpg";

export const orderFilters = [
  { id: "all", label: "All Orders" },
  { id: "active", label: "Active & Out for Delivery" },
  { id: "delivered", label: "Delivered" },
  { id: "cancelled", label: "Cancelled" },
];

function isOrder(value) {
  if (!value || typeof value !== "object") return false;
  if (typeof value.id !== "string" || !value.id.trim()) return false;
  if (typeof value.placedDate !== "string" || typeof value.placedTime !== "string") return false;
  if (!["active", "delivered", "cancelled"].includes(value.status)) return false;
  if (!Array.isArray(value.items)) return false;
  if (!value.delivery || typeof value.delivery.recipient !== "string" || typeof value.delivery.address !== "string") return false;
  if (!value.payment || typeof value.payment.method !== "string" || typeof value.payment.total !== "number") return false;
  return true;
}

export function mergeWithDemoOrders(stored) {
  const seen = new Set();
  const merged = [];
  for (const item of stored) {
    if (!seen.has(item.id)) {
      seen.add(item.id);
      merged.push(item);
    }
  }
  for (const demo of demoOrders) {
    if (!seen.has(demo.id)) {
      seen.add(demo.id);
      merged.push(demo);
    }
  }
  return merged;
}

export function getOrders() {
  const data = readJson(KEYS.orders);
  const list = data && data.version === 1 && Array.isArray(data.orders) ? data.orders.filter(isOrder) : null;
  if (!list) return demoOrders.map((order) => ({ ...order }));
  return mergeWithDemoOrders(list);
}

export function staticDemoOrders() {
  return demoOrders;
}

export function addOrder(order) {
  const base = getOrders().filter((existing) => existing.id !== order.id);
  const next = [order, ...base];
  writeJson(KEYS.orders, { version: 1, orders: next });
  notifyStore();
  return order;
}

export function findOrderById(id) {
  return getOrders().find((order) => order.id === id) ?? null;
}

export function sortNewestFirst(list) {
  return [...list].sort((a, b) => `${b.placedDate}T${b.placedTime}`.localeCompare(`${a.placedDate}T${a.placedTime}`));
}

export function countByFilter(list) {
  const count = (status) => list.filter((order) => order.status === status).length;
  return { all: list.length, active: count("active"), delivered: count("delivered"), cancelled: count("cancelled") };
}

export function matchesQuery(order, query) {
  const q = query.trim().toLowerCase().replace(/^#/, "");
  if (!q) return true;
  if (order.id.toLowerCase().includes(q)) return true;
  return order.items.some((item) => {
    if (item.name.toLowerCase().includes(q)) return true;
    const product = item.productId ? getProduct(item.productId) : null;
    return Boolean(product && product.name.toLowerCase().includes(q));
  });
}

export function filterOrders(list, filter, query = "") {
  return sortNewestFirst(list).filter((order) => (filter === "all" || order.status === filter) && matchesQuery(order, query));
}

export function itemImage(item) {
  const product = item.productId ? getProduct(item.productId) : null;
  return product?.img ?? FALLBACK_IMG;
}

export function reorderPlan(order) {
  const lines = [];
  const skipped = [];
  for (const item of order.items) {
    const product = item.productId ? getProduct(item.productId) : null;
    const pack = product && packsFor(product).find((option) => option.label === item.pack);
    if (item.complimentary) continue;
    if (!product || !pack) {
      skipped.push(item.name);
      continue;
    }
    const key = pack.price === product.price ? product.name : `${product.name} (${pack.label})`;
    lines.push({ key, qty: item.packs ?? 1, name: item.name });
  }
  return { lines, skipped };
}

export function reorder(order) {
  const plan = reorderPlan(order);
  for (const line of plan.lines) addToCart(line.key, line.qty);
  return plan;
}

export function receiptTotal(payment) {
  return payment.subtotal - payment.farmDiscount + payment.slotFee + payment.bagDeposit;
}
