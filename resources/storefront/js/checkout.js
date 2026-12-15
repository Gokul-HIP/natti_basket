/**
 * Checkout draft and order creation.
 *
 * The draft lives in sessionStorage so it survives moving between these PHP pages
 * in the same tab. The React app kept it in memory.
 *
 * No payment gateway is connected. Every new order is saved as awaiting_payment.
 * A later PHP integration should create the order on the server, start payment there,
 * and only mark it paid after verifying the gateway response. Do not trust the browser.
 */

import { cartLines, gifts, GIFT_PREFIX, isUnlocked, minimumOrderRupees, summarize } from "./cart.js";
import { KEYS, notifyStore, readJson, removeKey, writeJson } from "./store.js";
import { addDays, clockNow, monthShort, startOfDay, toIsoDate, weekdayShort } from "./format.js";
import { formatIndianMobile, hasErrors, isValidIndianMobile, isValidIndianPin, squash } from "./validate.js";
import { getProfile } from "./profile.js";

export const PAYMENT_METHOD_PENDING_LABEL = "Online payment (to be selected)";

export const deliverySlots = [
  { id: "morning", label: "Morning Harvest", timeRange: "7:00 AM – 10:00 AM", eta24h: "10:00" },
  { id: "evening", label: "Evening Drop", timeRange: "4:00 PM – 7:00 PM", eta24h: "19:00" },
];

export function getUpcomingDeliveryDates(referenceDate = new Date()) {
  const base = startOfDay(referenceDate);
  return [1, 2, 3].map((offset) => {
    const date = addDays(base, offset);
    const iso = toIsoDate(date);
    const short = weekdayShort(date);
    const dayNumber = String(date.getDate());
    const month = monthShort(date);
    const eyebrow = offset === 1 ? "TOMORROW" : short.toUpperCase();
    const fullLabel =
      offset === 1 ? `Tomorrow, ${short} ${dayNumber} ${month}` : `${short}, ${dayNumber} ${month}`;
    return { iso, eyebrow, weekdayShort: short, dayNumber, monthShort: month, fullLabel };
  });
}

export function isValidDeliveryDate(isoDate, referenceDate = new Date()) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return false;
  const parsed = new Date(`${isoDate}T00:00:00`);
  if (Number.isNaN(parsed.getTime())) return false;
  return startOfDay(parsed).getTime() > startOfDay(referenceDate).getTime();
}

function defaultDraft() {
  const dates = getUpcomingDeliveryDates();
  return {
    selectedAddressId: null,
    deliveryDate: dates[0]?.iso ?? "",
    slotId: "morning",
    instructions: "",
    slotTouched: false,
  };
}

export function getCheckoutDraft() {
  const data = readJson(KEYS.checkoutDraft);
  const fallback = defaultDraft();
  if (!data || data.version !== 1) return fallback;
  const slotId = data.slotId === "evening" ? "evening" : "morning";
  return {
    selectedAddressId: typeof data.selectedAddressId === "string" ? data.selectedAddressId : null,
    deliveryDate: typeof data.deliveryDate === "string" && data.deliveryDate ? data.deliveryDate : fallback.deliveryDate,
    slotId,
    instructions: typeof data.instructions === "string" ? data.instructions : "",
    slotTouched: data.slotTouched === true,
  };
}

export function saveCheckoutDraft(patch) {
  const next = { ...getCheckoutDraft(), ...patch };
  writeJson(KEYS.checkoutDraft, { version: 1, ...next });
  notifyStore();
  return next;
}

/** Applies the profile window unless the customer already chose a slot. */
export function syncCheckoutSlotFromProfile() {
  const draft = getCheckoutDraft();
  if (draft.slotTouched) return draft;
  const preferred = getProfile().info.deliveryWindow === "evening" ? "evening" : "morning";
  if (draft.slotId === preferred) return draft;
  return saveCheckoutDraft({ slotId: preferred });
}

export function resetCheckoutDraftAfterOrder() {
  const dates = getUpcomingDeliveryDates();
  const current = getCheckoutDraft();
  return saveCheckoutDraft({
    selectedAddressId: null,
    deliveryDate: dates[0]?.iso ?? "",
    instructions: "",
    slotTouched: false,
    slotId: current.slotId,
  });
}

export function clearCheckoutDraft() {
  removeKey(KEYS.checkoutDraft);
  notifyStore();
}

export function validateCheckoutAddress(address) {
  const errors = {};
  if (squash(address.fullName).length < 2) errors.fullName = "Enter customer's full name.";
  if (!isValidIndianMobile(address.mobile)) errors.mobile = "Enter a valid 10-digit Indian mobile number.";
  if (squash(address.houseFlat).length < 2) errors.houseFlat = "Enter house or flat number.";
  if (squash(address.street).length < 3) errors.street = "Enter street address.";
  if (squash(address.area).length < 2) errors.area = "Enter area or locality.";
  if (squash(address.city).length < 2) errors.city = "Enter city.";
  if (squash(address.state).length < 2) errors.state = "Enter state.";
  if (!isValidIndianPin(address.pin)) errors.pin = "Enter a valid 6-digit PIN code.";
  return errors;
}

export function generateOrderId(existingIds) {
  for (let attempt = 0; attempt < 25; attempt += 1) {
    const num = Math.floor(100000 + Math.random() * 900000);
    const candidate = `NB-${num}`;
    if (!existingIds.has(candidate)) return candidate;
  }
  return `NB-${Date.now().toString().slice(-6)}`;
}

export function claimedGiftsInCart(cart, subtotal) {
  return gifts.filter((gift) => Boolean(cart[GIFT_PREFIX + gift.id]) && isUnlocked(gift, subtotal));
}

/**
 * Builds an order object. Does not charge anyone and does not talk to a gateway.
 * PHP later: persist this on the server before calling initiatePayment.
 */
export function createOrderFromCheckout(input) {
  const now = input.now ?? new Date();
  const addressErrors = validateCheckoutAddress(input.address);
  if (hasErrors(addressErrors)) {
    return { ok: false, error: "Please fix the highlighted delivery address fields.", addressErrors };
  }
  if (!isValidDeliveryDate(input.deliveryDate, now)) {
    return { ok: false, error: "Please select a valid upcoming delivery date." };
  }
  const slot = deliverySlots.find((item) => item.id === input.slotId);
  if (!slot) return { ok: false, error: "Please select a delivery time slot." };

  const lines = cartLines(input.cart);
  if (lines.length === 0) {
    return { ok: false, error: "Your basket is empty. Add fresh produce before placing an order." };
  }
  const summary = summarize(lines);
  if (summary.belowMinimum) {
    return {
      ok: false,
      error: `Minimum order value is ₹${minimumOrderRupees()}. Add ₹${summary.remaining} more to proceed.`,
    };
  }

  const orderItems = lines.map((line) => {
    const item = {
      name: line.name,
      pack: line.pack,
      packs: line.qty,
      quantityLabel: line.qty > 1 ? `${line.qty} × ${line.pack}` : line.pack,
      price: line.unitPrice * line.qty,
    };
    if (line.product) {
      item.productId = line.product.id;
      item.origin = line.product.farm;
      if (line.product.mrp !== undefined) item.mrp = line.product.mrp * line.qty;
    }
    return item;
  });

  for (const gift of claimedGiftsInCart(input.cart, summary.subtotal)) {
    orderItems.push({
      name: gift.name,
      quantityLabel: "1 pack",
      price: 0,
      mrp: gift.mrp,
      harvestNote: "Complimentary Farm Gift",
      complimentary: true,
    });
  }

  const formattedAddress = [input.address.houseFlat, input.address.street, input.address.area, input.address.city, input.address.state]
    .map((part) => part.trim())
    .filter(Boolean)
    .join(", ");
  const trimmedInstructions = input.instructions?.trim();

  const order = {
    id: generateOrderId(input.existingOrderIds),
    placedDate: toIsoDate(now),
    placedTime: clockNow(now),
    status: "active",
    presentation: "active",
    items: orderItems,
    delivery: {
      recipient: squash(input.address.fullName),
      mobile: formatIndianMobile(input.address.mobile),
      address: formattedAddress,
      pin: input.address.pin.trim(),
      deliveryDate: input.deliveryDate,
      deliverySlot: `${slot.label} (${slot.timeRange})`,
      estimatedTime: slot.eta24h,
      ...(trimmedInstructions ? { instructions: trimmedInstructions } : {}),
    },
    payment: {
      method: PAYMENT_METHOD_PENDING_LABEL,
      subtotal: summary.subtotal,
      farmDiscount: summary.discount,
      slotFee: summary.delivery,
      bagDeposit: 0,
      total: summary.total,
      status: "awaiting_payment",
      statusLabel: "Awaiting payment",
      reference: "Payment pending • No amount has been collected",
    },
    tracking: [
      { id: "placed", label: "Placed", time: clockNow(now), state: "done" },
      { id: "harvest-confirmed", label: "Harvest Confirmed", state: "current" },
      { id: "mandi-hub", label: "Mandi Hub", state: "upcoming" },
      { id: "on-the-way", label: "On the Way", state: "upcoming" },
    ],
  };
  return { ok: true, order };
}

/** Starts nothing until a real gateway exists. */
export async function initiatePayment() {
  return { kind: "not_configured" };
}
