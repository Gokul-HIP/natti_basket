/**
 * Basket kept for this tab only.
 * sessionStorage lets the other PHP pages see items added here.
 * Closing the tab clears it. A refresh in the same tab keeps it (see README).
 *
 * Quantity math matches the React shop store: add never goes below zero.
 * setQty and remove delete the key at zero, which is what the cart page does.
 */

import { KEYS, notifyStore, readJson, writeJson } from "./store.js";
import { packsFor, productsFromCatalogue } from "./data/products.js";

export const MIN_ORDER = 200;
export const FARM_DISCOUNT = 15;
export const GIFT_PREFIX = "gift:";

const HERO = "/storefront/assets/images/hero-basket.jpg";
const SEASONAL = "/storefront/assets/images/seasonal.jpg";
const SPINACH = "/storefront/assets/images/spinach.jpg";

export const gifts = [
  {
    id: "herbs",
    threshold: 100,
    step: "First Gift",
    name: "Free Fresh Herbs Pack",
    desc: "Crisp coriander leaves & aromatic organic curry leaves bunch.",
    mrp: 25,
    img: SPINACH,
  },
  {
    id: "seasonal",
    threshold: 500,
    step: "Second Gift",
    name: "Free Seasonal Veggie Pack",
    desc: "Crispy baby corn, tender French beans & sweet bell peppers (500g).",
    mrp: 65,
    img: SEASONAL,
  },
  {
    id: "deluxe",
    threshold: 1000,
    step: "Deluxe Basket",
    name: "Deluxe Harvest Basket",
    desc: "Assorted exotic heirloom greens, microgreens & raw wild honey jar.",
    mrp: 140,
    img: HERO,
  },
];

const basketPrices = {
  "Family Naati Basket": 399,
  "Couple's Greens Basket": 249,
  "Naati Wellness Basket": 319,
};

function readCart() {
  const data = readJson(KEYS.cart);
  if (!data || data.version !== 1 || !data.cart || typeof data.cart !== "object") return {};
  const cart = {};
  for (const [key, qty] of Object.entries(data.cart)) {
    if (typeof qty === "number" && Number.isFinite(qty) && qty >= 0) cart[key] = qty;
  }
  return cart;
}

function saveCart(cart) {
  writeJson(KEYS.cart, { version: 1, cart });
  notifyStore();
}

export function getCart() {
  return readCart();
}

export function cartCount() {
  return Object.values(readCart()).reduce((sum, qty) => sum + qty, 0);
}

/** Same rule as the React shop store: add a delta, and never go below zero. */
export function addToCart(key, delta = 1) {
  if (!key) {
    return;
  }
  const cart = readCart();
  const next = Math.max(0, (cart[key] ?? 0) + Number(delta || 0));
  if (next <= 0) {
    delete cart[key];
  } else {
    cart[key] = next;
  }
  saveCart(cart);
}

export function setQty(key, qty) {
  const cart = readCart();
  if (qty <= 0) delete cart[key];
  else cart[key] = qty;
  saveCart(cart);
}

export function removeFromCart(key) {
  const cart = readCart();
  delete cart[key];
  saveCart(cart);
}

export function clearCart() {
  saveCart({});
}

export function resolveLine(key, qty) {
  if (key.startsWith(GIFT_PREFIX)) return null;
  const catalogue = productsFromCatalogue();
  for (const product of catalogue) {
    const packs = packsFor(product);
    if (key === product.name) {
      const pack =
        packs.find((item) => item.isDefault || item.id === product.defaultPackId) ||
        packs.find((item) => item.price === product.price) ||
        packs[0];
      return {
        key,
        qty,
        name: product.name,
        pack: pack?.label ?? product.unitLabel ?? `1 ${product.unit}`,
        unitPrice: product.price,
        product,
      };
    }
    const sized = packs.find((item) => key === `${product.name} (${item.label})`);
    if (sized) {
      return { key, qty, name: product.name, pack: sized.label, unitPrice: sized.price, product };
    }
  }
  const basket = basketPrices[key];
  return basket === undefined
    ? null
    : { key, qty, name: key, pack: "Weekly basket", unitPrice: basket };
}

export function cartLines(cart = readCart()) {
  return Object.entries(cart).flatMap(([key, qty]) => {
    const line = qty > 0 ? resolveLine(key, qty) : null;
    return line ? [line] : [];
  });
}

export function isProductInCart(cart, productName) {
  return Object.entries(cart).some(([key, qty]) => {
    if (qty <= 0 || key.startsWith(GIFT_PREFIX)) return false;
    return key === productName || key.startsWith(`${productName} (`);
  });
}

export function lastMinuteProducts(cart, limit = 8) {
  return productsFromCatalogue()
    .filter((product) => !isProductInCart(cart, product.name))
    .slice(0, limit);
}

export function summarize(lines) {
  const subtotal = lines.reduce((sum, line) => sum + line.unitPrice * line.qty, 0);
  const discount = subtotal > 0 ? Math.min(FARM_DISCOUNT, subtotal) : 0;
  return {
    subtotal,
    delivery: 0,
    discount,
    total: subtotal - discount,
    belowMinimum: subtotal < MIN_ORDER,
    remaining: Math.max(0, MIN_ORDER - subtotal),
  };
}

export function isUnlocked(gift, subtotal) {
  return subtotal >= gift.threshold;
}

export function nextGift(subtotal) {
  return gifts.find((gift) => subtotal < gift.threshold) ?? null;
}

export function giftProgress(subtotal) {
  const segment = 100 / (gifts.length - 1);
  if (subtotal <= gifts[0].threshold) return 0;
  for (let index = 1; index < gifts.length; index += 1) {
    const start = gifts[index - 1].threshold;
    const end = gifts[index].threshold;
    if (subtotal < end) return segment * (index - 1) + ((subtotal - start) / (end - start)) * segment;
  }
  return 100;
}

/** Drop claimed gifts whose spend milestone is no longer met. */
export function pruneLockedGifts() {
  const cart = readCart();
  const subtotal = summarize(cartLines(cart)).subtotal;
  let changed = false;
  for (const gift of gifts) {
    const key = GIFT_PREFIX + gift.id;
    if (cart[key] && !isUnlocked(gift, subtotal)) {
      delete cart[key];
      changed = true;
    }
  }
  if (changed) saveCart(cart);
}
