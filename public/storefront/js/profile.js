/**
 * Profile edits for this tab. sessionStorage stands in for the React in-memory store
 * so the details survive a link to another PHP page. Closing the tab clears them.
 * Sign-out removes this key and returns to the demo defaults. No account is stored.
 */

import { KEYS, notifyStore, readJson, removeKey, writeJson } from "./store.js";
import { hasErrors, isValidEmail, isValidMobile, squash } from "./validate.js";

export const deliveryWindows = [
  { value: "morning", label: "Morning Harvest (7:00 AM - 10:00 AM)" },
  { value: "late-morning", label: "Late Morning (10:00 AM - 1:00 PM)" },
  { value: "evening", label: "Evening Dispatch (5:00 PM - 8:00 PM)" },
];

export const languages = [
  { value: "en", label: "English (ಕನ್ನಡ Available)" },
  { value: "kn", label: "ಕನ್ನಡ (English Available)" },
];

export const notificationOptions = [
  {
    key: "whatsapp",
    title: "WhatsApp Morning Dispatch Alert",
    desc: "Receive live dispatch alerts and dawn harvest photo proofs when your delivery leaves Ramanagara hub.",
  },
  {
    key: "rareDrops",
    title: "Seasonal Rare Variety Drops",
    desc: "Early notice for limited availability items like Tender Avarekalu, Guntur heirloom chilies, and Ooty carrots.",
  },
  {
    key: "customization",
    title: "Weekly Basket Customization Window",
    desc: "Gentle reminder 12 hours before harvest locks so you can swap greens, potatoes, or add desi herbs.",
  },
  {
    key: "pickup",
    title: "Cloth Bag & Basket Pickup Alert",
    desc: "Notify me the evening prior so I can set previous cotton crates outside for zero-waste exchange.",
  },
];

export const defaultPersonalInfo = {
  fullName: "Ananya Rao",
  mobile: "+91 98450 12345",
  email: "ananya.rao@example.com",
  dob: "1992-08-18",
  deliveryWindow: "morning",
  language: "en",
};

export const defaultNotifications = {
  whatsapp: true,
  rareDrops: true,
  customization: true,
  pickup: false,
};

/** Static demo figures. They are not calculated from orders or payments. */
export const demoAccountStats = {
  localFarmSpent: 4280,
  nativeProduceKg: 38,
  activeOrders: 2,
  freshDispatchesDelivered: 14,
  memberSince: "March 2024",
};

export const windowShortName = {
  morning: "Morning",
  "late-morning": "Late Morning",
  evening: "Evening",
};

function freshState() {
  return {
    info: { ...defaultPersonalInfo },
    gateInstruction: "",
    notifications: { ...defaultNotifications },
    verified: { mobile: defaultPersonalInfo.mobile, email: defaultPersonalInfo.email },
  };
}

export function getProfile() {
  const data = readJson(KEYS.profile);
  const base = freshState();
  if (!data || data.version !== 1 || !data.info) return base;
  const info = { ...base.info, ...data.info };
  if (!deliveryWindows.some((item) => item.value === info.deliveryWindow)) info.deliveryWindow = "morning";
  if (!languages.some((item) => item.value === info.language)) info.language = "en";
  return {
    info,
    gateInstruction: typeof data.gateInstruction === "string" ? data.gateInstruction : "",
    notifications: { ...base.notifications, ...(data.notifications || {}) },
    verified: {
      mobile: data.verified?.mobile || base.verified.mobile,
      email: data.verified?.email || base.verified.email,
    },
  };
}

function save(state) {
  writeJson(KEYS.profile, { version: 1, ...state });
  notifyStore();
}

export function saveInfo(info) {
  const state = getProfile();
  state.info = info;
  save(state);
}

export function saveGateInstruction(gateInstruction) {
  const state = getProfile();
  state.gateInstruction = gateInstruction;
  save(state);
}

export function setNotification(key, on) {
  const state = getProfile();
  state.notifications = { ...state.notifications, [key]: on };
  save(state);
}

export function resetProfile() {
  removeKey(KEYS.profile);
  notifyStore();
}

export function validatePersonalInfo(value, today = new Date()) {
  const errors = {};
  if (squash(value.fullName).length < 2) errors.fullName = "Enter your full name.";
  if (!isValidMobile(value.mobile)) errors.mobile = "Enter a valid 10-digit Indian mobile number.";
  if (!isValidEmail(value.email)) errors.email = "Enter a valid email address.";
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value.dob)) errors.dob = "Enter a valid date of birth.";
  else {
    const dob = new Date(`${value.dob}T00:00:00`);
    const end = new Date(today);
    end.setHours(23, 59, 59, 999);
    if (Number.isNaN(dob.getTime())) errors.dob = "Enter a valid date of birth.";
    else if (dob > end) errors.dob = "Date of birth can't be in the future.";
  }
  return errors;
}

export function isPersonalInfoValid(value) {
  return !hasErrors(validatePersonalInfo(value));
}

export function initialsOf(name) {
  const letters = String(name)
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase());
  return letters.join("") || "?";
}

export function windowLabel(value) {
  return deliveryWindows.find((item) => item.value === value)?.label ?? value;
}

export function languageLabel(value) {
  return languages.find((item) => item.value === value)?.label ?? value;
}
