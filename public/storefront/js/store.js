/**
 * Browser storage for the PHP pages.
 *
 * Confirmed decision: cart, checkout draft, and profile edits use sessionStorage.
 * In the React app those three live in memory. They survive client-side route
 * changes and are cleared on a full refresh. Each PHP page is its own document,
 * so memory alone would also clear them on every link. sessionStorage keeps them
 * across page loads in the same tab, including a refresh, and clears them when
 * the tab closes.
 *
 * Wishlist, addresses, orders, wallet, and referral keep the React localStorage
 * keys and survive a new visit, matching the React stores.
 */

export const KEYS = {
  cart: "naati_basket_cart_v1",
  checkoutDraft: "naati_basket_checkout_draft_v1",
  profile: "naati_basket_profile_v1",
  wishlist: "naati_basket_wishlist_v1",
  addresses: "naati_basket_addresses_v1",
  orders: "naati_basket_orders_v1",
  wallet: "naati_basket_wallet_v1",
  referral: "naati_basket_referrals_v1",
};

const SESSION_KEYS = new Set([KEYS.cart, KEYS.checkoutDraft, KEYS.profile]);

function areaFor(key) {
  return SESSION_KEYS.has(key) ? window.sessionStorage : window.localStorage;
}

export function readJson(key) {
  try {
    const raw = areaFor(key).getItem(key);
    if (!raw) return null;
    return JSON.parse(raw);
  } catch {
    return null;
  }
}

export function writeJson(key, value) {
  try {
    areaFor(key).setItem(key, JSON.stringify(value));
  } catch {
    /* Private mode or a full quota should not break the page. */
  }
}

export function removeKey(key) {
  try {
    areaFor(key).removeItem(key);
  } catch {
    /* Ignore storage failures. */
  }
}

const listeners = new Set();

export function subscribeStore(listener) {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

export function notifyStore() {
  listeners.forEach((listener) => listener());
}

if (typeof window !== "undefined") {
  window.addEventListener("storage", (event) => {
    if (!event.key || !SESSION_KEYS.has(event.key)) notifyStore();
  });
}
