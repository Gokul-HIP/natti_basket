/**
 * Basket: guests use sessionStorage; authenticated customers use Laravel cart APIs.
 *
 * Quantity math matches the React shop store: add never goes below zero.
 * setQty and remove delete the key at zero, which is what the cart page does.
 */

import { cataloguePayload, packsFor, productsFromCatalogue } from "./data/products.js";
import { KEYS, notifyStore, readJson, writeJson } from "./store.js";
import { NaatiUI } from "./ui-dialog.js";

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

let cachedQtyMap = null;
let cachedLineIdMap = null;
let cachedCount = null;
let serverQtyMap = {};
let serverCount = 0;
let cachedBasketQtyMap = null;
let cachedBasketLineIdMap = null;
let serverBasketQtyMap = {};
let mergePromise = null;
let statusPromise = null;

const productTimers = new Map();
const productInFlight = new Map();
const basketTimers = new Map();
const basketInFlight = new Map();
const STEPPER_DEBOUNCE_MS = 250;

function cartMeta() {
  return cataloguePayload().cart || {
    authenticated: false,
    count: 0,
    qtyMap: {},
    lineIdMap: {},
    basketQtyMap: {},
    basketLineIdMap: {},
    minOrderRupees: 1000,
    loginUrl: "/login",
    statusUrl: "/cart/status",
    addUrl: "/cart/items",
    mergeUrl: "/cart/merge",
    updateUrlTemplate: "/cart/items/__ID__",
    removeUrlTemplate: "/cart/items/__ID__",
    addBasketUrl: "/cart/baskets",
    updateBasketUrlTemplate: "/cart/baskets/__ID__",
    removeBasketUrlTemplate: "/cart/baskets/__ID__",
  };
}

export function minimumOrderRupees() {
  const meta = cartMeta();
  if (typeof meta.minOrderRupees === "number" && meta.minOrderRupees > 0) {
    return meta.minOrderRupees;
  }
  if (typeof meta.minOrderPaise === "number" && meta.minOrderPaise > 0) {
    return Math.round(meta.minOrderPaise / 100);
  }
  return 1000;
}

/** @deprecated Use minimumOrderRupees(); kept numeric for older imports. */
export const MIN_ORDER = 1000;

function csrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
}

export function isAuthenticatedCart() {
  return Boolean(cartMeta().authenticated || document.getElementById("site-header")?.dataset.authenticated === "1");
}

function ensureAuthCache() {
  if (cachedQtyMap !== null) return;
  const payloadCart = cataloguePayload().cart;
  if (payloadCart && typeof payloadCart === "object") {
    cachedQtyMap = payloadCart.qtyMap && typeof payloadCart.qtyMap === "object" ? { ...payloadCart.qtyMap } : {};
    cachedLineIdMap = payloadCart.lineIdMap && typeof payloadCart.lineIdMap === "object" ? { ...payloadCart.lineIdMap } : {};
    cachedBasketQtyMap = payloadCart.basketQtyMap && typeof payloadCart.basketQtyMap === "object" ? { ...payloadCart.basketQtyMap } : {};
    cachedBasketLineIdMap = payloadCart.basketLineIdMap && typeof payloadCart.basketLineIdMap === "object" ? { ...payloadCart.basketLineIdMap } : {};
    cachedCount = typeof payloadCart.count === "number" ? payloadCart.count : Object.values(cachedQtyMap).reduce((sum, qty) => sum + qty, 0);
    serverQtyMap = { ...cachedQtyMap };
    serverBasketQtyMap = { ...cachedBasketQtyMap };
    serverCount = cachedCount;
    return;
  }
  const headerCount = document.getElementById("site-header")?.dataset.cartCount;
  cachedQtyMap = {};
  cachedLineIdMap = {};
  cachedBasketQtyMap = {};
  cachedBasketLineIdMap = {};
  cachedCount = headerCount !== undefined && headerCount !== "" ? Math.max(0, Number(headerCount) || 0) : 0;
  serverQtyMap = {};
  serverBasketQtyMap = {};
  serverCount = cachedCount;
}

function setAuthCache(qtyMap, count, lineIdMap = null, basketQtyMap = null, basketLineIdMap = null) {
  cachedQtyMap = { ...qtyMap };
  if (lineIdMap !== null) {
    cachedLineIdMap = { ...lineIdMap };
  }
  if (basketQtyMap !== null) {
    cachedBasketQtyMap = { ...basketQtyMap };
    serverBasketQtyMap = { ...basketQtyMap };
  }
  if (basketLineIdMap !== null) {
    cachedBasketLineIdMap = { ...basketLineIdMap };
  }
  cachedCount = count;
  serverQtyMap = { ...cachedQtyMap };
  serverCount = count;
  notifyStore();
  dispatchCartUpdated(count);
}

export function getBasketCart() {
  if (!isAuthenticatedCart()) {
    return {};
  }
  ensureAuthCache();
  return { ...cachedBasketQtyMap };
}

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
  if (isAuthenticatedCart()) {
    ensureAuthCache();
    return { ...cachedQtyMap };
  }
  return readCart();
}

export function cartCount() {
  if (isAuthenticatedCart()) {
    ensureAuthCache();
    return cachedCount ?? Object.values(cachedQtyMap || {}).reduce((sum, qty) => sum + qty, 0);
  }
  return Object.values(readCart()).reduce((sum, qty) => sum + qty, 0);
}

export function resolveCartTarget(key) {
  if (!key || String(key).startsWith(GIFT_PREFIX)) {
    return null;
  }
  const catalogue = productsFromCatalogue();
  for (const product of catalogue) {
    const packs = packsFor(product);
    const productId = Number(product.productId || product.product_id || 0);
    if (!productId) continue;

    if (key === product.name) {
      const pack =
        packs.find((item) => item.isDefault || item.id === product.defaultPackId) ||
        packs.find((item) => item.price === product.price) ||
        packs[0];
      const packageId = Number(pack?.id || 0);
      if (!packageId) return null;
      return { productId, productPackageId: packageId, key, product, pack };
    }

    const sized = packs.find((item) => key === `${product.name} (${item.label})`);
    if (sized) {
      const packageId = Number(sized.id || 0);
      if (!packageId) return null;
      return { productId, productPackageId: packageId, key, product, pack: sized };
    }
  }
  return null;
}

export function guestLinesForMerge(cart = readCart()) {
  return Object.entries(cart).flatMap(([key, qty]) => {
    if (!qty || String(key).startsWith(GIFT_PREFIX)) return [];
    const target = resolveCartTarget(key);
    if (!target) {
      return [{ key, quantity: qty, product_id: null, product_package_id: null, unresolvable: true }];
    }
    return [
      {
        key,
        quantity: qty,
        product_id: target.productId,
        product_package_id: target.productPackageId,
      },
    ];
  });
}

async function apiJson(url, options = {}) {
  const response = await fetch(url, {
    ...options,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-CSRF-TOKEN": csrfToken(),
      "X-Requested-With": "XMLHttpRequest",
      ...(options.headers || {}),
    },
    credentials: "same-origin",
  });

  if (response.status === 401 || response.status === 403) {
    window.location.href = cartMeta().loginUrl || "/login";
    return null;
  }

  const payload = await response.json().catch(() => ({}));
  if (!response.ok) {
    const message =
      payload?.message ||
      Object.values(payload?.errors || {})
        .flat()
        .find(Boolean) ||
      "Unable to update cart";
    throw new Error(message);
  }
  return payload;
}

function notifyOptimisticCount() {
  notifyStore();
  dispatchCartUpdated(cachedCount ?? 0);
}

function showCartToast(message, tone = "warning") {
  if (typeof NaatiUI?.toast === "function") {
    NaatiUI.toast({ message, tone });
    return;
  }
  NaatiUI.alert({
    title: tone === "error" ? "Could not update cart" : "Notice",
    message,
    tone,
    confirmText: "Got it",
  });
}

async function resolveLineIdForKey(key) {
  if (cachedLineIdMap?.[key]) {
    return cachedLineIdMap[key];
  }
  const summary = await apiJson(cartMeta().statusUrl);
  const line = (summary?.summary?.lines || []).find((row) => row.storefront_key === key);
  if (line?.id) {
    cachedLineIdMap[key] = Number(line.id);
    return cachedLineIdMap[key];
  }
  return null;
}

async function syncProductToServer(key, target) {
  const prevInFlight = productInFlight.get(key);
  if (prevInFlight) {
    try {
      await prevInFlight;
    } catch {
      // Previous request already handled its own revert.
    }
  }

  const run = (async () => {
    const desiredQty = cachedQtyMap[key] ?? 0;
    const meta = cartMeta();
    let payload = null;

    if (desiredQty <= 0) {
      const lineId = await resolveLineIdForKey(key);
      if (!lineId) {
        delete serverQtyMap[key];
        delete cachedLineIdMap[key];
        if (!productTimers.has(key)) {
          delete cachedQtyMap[key];
          notifyOptimisticCount();
        }
        return;
      }
      payload = await apiJson(String(meta.removeUrlTemplate).replace("__ID__", String(lineId)), {
        method: "DELETE",
      });
      delete cachedLineIdMap[key];
      delete serverQtyMap[key];
      serverCount = Number(payload?.count ?? 0);
      if (!productTimers.has(key)) {
        delete cachedQtyMap[key];
        cachedCount = serverCount;
        notifyOptimisticCount();
      }
      return;
    }

    const existingLineId = cachedLineIdMap?.[key] || null;
    if (existingLineId) {
      payload = await apiJson(String(meta.updateUrlTemplate).replace("__ID__", String(existingLineId)), {
        method: "PATCH",
        body: JSON.stringify({ quantity: desiredQty }),
      });
    } else {
      payload = await apiJson(meta.addUrl, {
        method: "POST",
        body: JSON.stringify({
          product_id: target.productId,
          product_package_id: target.productPackageId,
          quantity: desiredQty,
        }),
      });
    }

    const serverQty = Number(payload?.item?.quantity ?? desiredQty);
    if (payload?.item?.id) {
      cachedLineIdMap[key] = Number(payload.item.id);
    }
    serverQtyMap[key] = serverQty;
    serverCount = Number(payload?.count ?? serverCount);

    if (!productTimers.has(key)) {
      if (serverQty <= 0) {
        delete cachedQtyMap[key];
      } else {
        cachedQtyMap[key] = serverQty;
      }
      cachedCount = serverCount;
      notifyOptimisticCount();
    }

    if (payload?.limit_message) {
      showCartToast(payload.limit_message, "warning");
    }
  })()
    .catch((error) => {
      const prevQty = serverQtyMap[key] ?? 0;
      if (prevQty <= 0) {
        delete cachedQtyMap[key];
      } else {
        cachedQtyMap[key] = prevQty;
      }
      cachedCount = serverCount;
      notifyOptimisticCount();

      const rawMessage = String(error?.message || "Unable to update cart");
      const isLimit = /out of stock|only /i.test(rawMessage);
      const productName = target?.product?.name;
      const friendly = /out of stock/i.test(rawMessage) && productName
        ? `${productName} is out of stock right now.`
        : rawMessage;
      showCartToast(friendly, isLimit ? "warning" : "error");
    })
    .finally(() => {
      if (productInFlight.get(key) === run) {
        productInFlight.delete(key);
      }
    });

  productInFlight.set(key, run);
  return run;
}

/** Same rule as the React shop store: add a delta, and never go below zero. */
export function addToCart(key, delta = 1) {
  if (!key) {
    return Promise.resolve();
  }

  if (isAuthenticatedCart()) {
    ensureAuthCache();
    const target = resolveCartTarget(key);
    if (!target) {
      showCartToast("This item cannot be added to your account cart.", "error");
      return Promise.resolve();
    }

    const current = cachedQtyMap[key] ?? 0;
    const step = Number(delta || 0);
    if (current === 0 && step > 0 && productInFlight.has(key)) {
      return productInFlight.get(key);
    }

    const next = Math.max(0, current + step);
    if (next === current) {
      return Promise.resolve();
    }

    if (next <= 0) {
      delete cachedQtyMap[key];
    } else {
      cachedQtyMap[key] = next;
    }
    cachedCount = Math.max(0, (cachedCount ?? 0) + (next - current));
    notifyOptimisticCount();

    const pendingTimer = productTimers.get(key);
    if (pendingTimer) {
      window.clearTimeout(pendingTimer);
      productTimers.delete(key);
    }

    if (current === 0 && next > 0 && !cachedLineIdMap?.[key]) {
      return syncProductToServer(key, target);
    }

    return new Promise((resolve) => {
      const timer = window.setTimeout(() => {
        productTimers.delete(key);
        void syncProductToServer(key, target).finally(resolve);
      }, STEPPER_DEBOUNCE_MS);
      productTimers.set(key, timer);
    });
  }

  const cart = readCart();
  const next = Math.max(0, (cart[key] ?? 0) + Number(delta || 0));
  if (next <= 0) {
    delete cart[key];
  } else {
    cart[key] = next;
  }
  saveCart(cart);
  return Promise.resolve();
}

async function syncBasketToServer(basketId) {
  const prevInFlight = basketInFlight.get(basketId);
  if (prevInFlight) {
    try {
      await prevInFlight;
    } catch {
      // Previous request already handled revert.
    }
  }

  const run = (async () => {
    const desiredQty = cachedBasketQtyMap[basketId] ?? 0;
    const meta = cartMeta();
    let payload = null;

    if (desiredQty <= 0) {
      const lineId = cachedBasketLineIdMap?.[basketId] || null;
      if (!lineId) {
        delete serverBasketQtyMap[basketId];
        if (!basketTimers.has(basketId)) {
          delete cachedBasketQtyMap[basketId];
          notifyOptimisticCount();
        }
        return;
      }
      payload = await apiJson(String(meta.removeBasketUrlTemplate).replace("__ID__", String(lineId)), {
        method: "DELETE",
      });
      delete cachedBasketLineIdMap[basketId];
      delete serverBasketQtyMap[basketId];
      serverCount = Number(payload?.count ?? 0);
      if (!basketTimers.has(basketId)) {
        delete cachedBasketQtyMap[basketId];
        cachedCount = serverCount;
        notifyOptimisticCount();
      }
      return;
    }

    const existingLineId = cachedBasketLineIdMap?.[basketId] || null;
    if (existingLineId) {
      payload = await apiJson(String(meta.updateBasketUrlTemplate).replace("__ID__", String(existingLineId)), {
        method: "PATCH",
        body: JSON.stringify({ quantity: desiredQty }),
      });
    } else {
      payload = await apiJson(meta.addBasketUrl, {
        method: "POST",
        body: JSON.stringify({
          weekly_basket_id: Number(basketId),
          quantity: desiredQty,
        }),
      });
    }

    const serverQty = Number(payload?.basket?.quantity ?? desiredQty);
    if (payload?.basket?.id) {
      cachedBasketLineIdMap[basketId] = Number(payload.basket.id);
    }
    serverBasketQtyMap[basketId] = serverQty;
    serverCount = Number(payload?.count ?? serverCount);

    if (!basketTimers.has(basketId)) {
      if (serverQty <= 0) {
        delete cachedBasketQtyMap[basketId];
      } else {
        cachedBasketQtyMap[basketId] = serverQty;
      }
      cachedCount = serverCount;
      notifyOptimisticCount();
    }
  })()
    .catch((error) => {
      const prevQty = serverBasketQtyMap[basketId] ?? 0;
      if (prevQty <= 0) {
        delete cachedBasketQtyMap[basketId];
      } else {
        cachedBasketQtyMap[basketId] = prevQty;
      }
      cachedCount = serverCount;
      notifyOptimisticCount();

      const rawMessage = String(error?.message || "Unable to update weekly basket.");
      showCartToast(rawMessage, /only |stock|available/i.test(rawMessage) ? "warning" : "error");
    })
    .finally(() => {
      if (basketInFlight.get(basketId) === run) {
        basketInFlight.delete(basketId);
      }
    });

  basketInFlight.set(basketId, run);
  return run;
}

export function addBasketToCart(basketId, delta = 1) {
  const id = Number(basketId || 0);
  if (id < 1) {
    return Promise.resolve();
  }

  if (!isAuthenticatedCart()) {
    window.location.href = cartMeta().loginUrl || "/login";
    return Promise.resolve();
  }

  ensureAuthCache();
  const current = cachedBasketQtyMap[id] ?? 0;
  const step = Number(delta || 0);
  if (current === 0 && step > 0 && basketInFlight.has(id)) {
    return basketInFlight.get(id);
  }

  const next = Math.max(0, current + step);
  if (next === current) {
    return Promise.resolve();
  }

  if (next <= 0) {
    delete cachedBasketQtyMap[id];
  } else {
    cachedBasketQtyMap[id] = next;
  }
  cachedCount = Math.max(0, (cachedCount ?? 0) + (next - current));
  notifyOptimisticCount();

  const pendingTimer = basketTimers.get(id);
  if (pendingTimer) {
    window.clearTimeout(pendingTimer);
    basketTimers.delete(id);
  }

  if (current === 0 && next > 0 && !cachedBasketLineIdMap?.[id]) {
    return syncBasketToServer(id);
  }

  return new Promise((resolve) => {
    const timer = window.setTimeout(() => {
      basketTimers.delete(id);
      void syncBasketToServer(id).finally(resolve);
    }, STEPPER_DEBOUNCE_MS);
    basketTimers.set(id, timer);
  });
}

export function setQty(key, qty) {
  if (isAuthenticatedCart()) {
    ensureAuthCache();
    const current = cachedQtyMap[key] ?? 0;
    return addToCart(key, qty - current);
  }
  const cart = readCart();
  if (qty <= 0) delete cart[key];
  else cart[key] = qty;
  saveCart(cart);
  return Promise.resolve();
}

export function removeFromCart(key) {
  if (isAuthenticatedCart()) {
    ensureAuthCache();
    return addToCart(key, -(cachedQtyMap[key] ?? 0));
  }
  const cart = readCart();
  delete cart[key];
  saveCart(cart);
  return Promise.resolve();
}

export function clearCart() {
  if (isAuthenticatedCart()) {
    return Promise.resolve();
  }
  saveCart({});
  return Promise.resolve();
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

export function cartLines(cart = getCart()) {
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
  const payload = cataloguePayload();
  const configured = Array.isArray(payload.lastMinuteAdditions) ? payload.lastMinuteAdditions : [];
  const source = configured.length > 0 ? configured : productsFromCatalogue();
  return source.filter((product) => !isProductInCart(cart, product.name)).slice(0, limit);
}

export function summarize(lines) {
  const subtotal = lines.reduce((sum, line) => sum + line.unitPrice * line.qty, 0);
  const discount = subtotal > 0 ? Math.min(FARM_DISCOUNT, subtotal) : 0;
  const minimum = minimumOrderRupees();
  const meta = cartMeta();
  const deliveryConfigured = Boolean(meta.deliveryIsConfigured);
  const deliveryIsFree = Boolean(meta.deliveryIsFree);
  const deliveryPaise = typeof meta.deliveryChargePaise === "number" ? meta.deliveryChargePaise : null;
  const deliveryRupees = deliveryConfigured && deliveryPaise !== null ? Math.round(deliveryPaise / 100) : 0;
  return {
    subtotal,
    delivery: deliveryRupees,
    deliveryConfigured,
    deliveryIsFree,
    deliveryLabel: typeof meta.deliveryLabel === "string" ? meta.deliveryLabel : "At checkout",
    discount,
    total: subtotal - discount + (deliveryConfigured ? deliveryRupees : 0),
    belowMinimum: subtotal < minimum,
    remaining: Math.max(0, minimum - subtotal),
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
  if (isAuthenticatedCart()) return;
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

function dispatchCartUpdated(count) {
  if (window.Livewire?.dispatch) {
    window.Livewire.dispatch("cart-updated", { count });
  }
  window.dispatchEvent(new CustomEvent("naati:cart-updated", { detail: { count } }));
}

export function applyCartSnapshot(qtyMap, count) {
  setAuthCache(qtyMap || {}, count ?? Object.values(qtyMap || {}).reduce((sum, qty) => sum + qty, 0));
}

export function refreshAuthCartStatus() {
  if (!isAuthenticatedCart() || cataloguePayload().cart) {
    return Promise.resolve(null);
  }
  if (statusPromise) {
    return statusPromise;
  }
  statusPromise = apiJson(cartMeta().statusUrl)
    .then((payload) => {
      if (!payload) return null;
      setAuthCache(payload.qty_map || {}, payload.count ?? 0);
      return payload;
    })
    .finally(() => {
      statusPromise = null;
    });
  return statusPromise;
}

export async function maybeMergeGuestCart() {
  if (!isAuthenticatedCart()) {
    return null;
  }
  if (mergePromise) {
    return mergePromise;
  }

  const guestCart = readCart();
  const lines = guestLinesForMerge(guestCart).filter((line) => line.quantity > 0);
  if (lines.length === 0) {
    ensureAuthCache();
    return null;
  }

  mergePromise = (async () => {
    const payload = await apiJson(cartMeta().mergeUrl, {
      method: "POST",
      body: JSON.stringify({
        lines: lines.map((line) => ({
          product_id: line.product_id,
          product_package_id: line.product_package_id,
          quantity: line.quantity,
          key: line.key,
        })),
      }),
    });
    if (!payload) return null;

    const mergedKeys = new Set((payload.merged || []).map((row) => row.key).filter(Boolean));
    const nextGuest = { ...guestCart };
    for (const key of mergedKeys) {
      delete nextGuest[key];
    }
    // Unresolvable / skipped keys remain in sessionStorage so they are not silently discarded.
    saveCart(nextGuest);
    setAuthCache(payload.qty_map || {}, payload.count ?? 0);

    if (payload.message) {
      NaatiUI.alert({
        title: "Basket update",
        message: payload.message,
        tone: "warning",
        confirmText: "Got it",
      });
    }
    return payload;
  })().finally(() => {
    mergePromise = null;
  });

  return mergePromise;
}

function bindLivewireCartBridge() {
  if (window.__naatiCartLivewireBound) {
    return;
  }
  window.__naatiCartLivewireBound = true;

  const syncCount = (...args) => {
    const payload = args.length === 1 ? args[0] : Object.assign({}, ...args.filter((arg) => arg && typeof arg === "object"));
    const detail = Array.isArray(payload) ? payload[0] || {} : payload || {};
    if (typeof detail.count !== "number") {
      return;
    }
    ensureAuthCache();
    cachedCount = detail.count;
    notifyStore();
  };

  const attach = () => {
    if (window.__naatiCartLivewireAttached || !window.Livewire?.on) {
      return;
    }
    window.__naatiCartLivewireAttached = true;
    window.Livewire.on("cart-updated", syncCount);
  };

  document.addEventListener("livewire:init", attach);
  attach();
}

bindLivewireCartBridge();
