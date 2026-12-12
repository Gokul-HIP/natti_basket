/**
 * Saved delivery addresses. Same localStorage key and shape as the React address store.
 * Nothing is sent to a server. The header chip reads the default address.
 */

import { KEYS, notifyStore, readJson, writeJson } from "./store.js";
import {
  hasErrors,
  isValidIndianMobile,
  isValidIndianPin,
  mobileDigits,
  normalizeMobile,
  squash,
} from "./validate.js";

export const LANDMARK_MAX = 100;
export const INSTRUCTIONS_MAX = 200;
export const addressTypes = [
  { id: "home", label: "Home" },
  { id: "work", label: "Work" },
  { id: "other", label: "Other" },
];

const TYPES = new Set(addressTypes.map((item) => item.id));
const REQUIRED = ["id", "fullName", "mobile", "houseFlat", "building", "street", "area", "city", "state", "pin"];

function text(value) {
  return typeof value === "string" ? value : "";
}

function toAddress(value) {
  if (!value || typeof value !== "object") return null;
  if (!TYPES.has(value.type)) return null;
  if (!REQUIRED.every((key) => typeof value[key] === "string" && value[key] !== "")) return null;
  return {
    id: value.id,
    type: value.type,
    fullName: value.fullName,
    mobile: value.mobile,
    houseFlat: value.houseFlat,
    building: value.building,
    street: value.street,
    area: value.area,
    landmark: text(value.landmark),
    city: value.city,
    state: value.state,
    pin: value.pin,
    instructions: text(value.instructions),
    isDefault: value.isDefault === true,
  };
}

function normalize(list) {
  const defaultId = (list.find((item) => item.isDefault) ?? list[0])?.id;
  return list.map((item) => ({ ...item, isDefault: item.id === defaultId }));
}

function readList() {
  const data = readJson(KEYS.addresses);
  if (!data || data.version !== 1 || !Array.isArray(data.addresses)) return [];
  const seen = new Set();
  const valid = [];
  for (const item of data.addresses) {
    const address = toAddress(item);
    if (address && !seen.has(address.id)) {
      seen.add(address.id);
      valid.push(address);
    }
  }
  return normalize(valid);
}

function saveList(list) {
  const addresses = normalize(list);
  writeJson(KEYS.addresses, { version: 1, addresses });
  notifyStore();
  return addresses;
}

export function getAddresses() {
  return readList();
}

export function getDefaultAddress() {
  return getAddresses().find((address) => address.isDefault) ?? null;
}

export function addressTypeLabel(type) {
  return addressTypes.find((item) => item.id === type)?.label ?? "Other";
}

export function emptyAddressInput() {
  return {
    type: "home",
    fullName: "",
    mobile: "",
    houseFlat: "",
    building: "",
    street: "",
    area: "",
    landmark: "",
    city: "",
    state: "",
    pin: "",
    instructions: "",
  };
}

export function cleanAddressInput(input) {
  return {
    type: TYPES.has(input.type) ? input.type : "home",
    fullName: squash(input.fullName),
    mobile: normalizeMobile(input.mobile),
    houseFlat: squash(input.houseFlat),
    building: squash(input.building),
    street: squash(input.street),
    area: squash(input.area),
    landmark: squash(input.landmark),
    city: squash(input.city),
    state: squash(input.state),
    pin: String(input.pin ?? "").trim(),
    instructions: String(input.instructions ?? "").trim(),
  };
}

export function validateAddressInput(input) {
  const address = cleanAddressInput(input);
  const errors = {};
  if (address.fullName.length < 2) errors.fullName = "Enter the customer's full name.";
  if (!isValidIndianMobile(address.mobile)) errors.mobile = "Enter a valid 10-digit Indian mobile number.";
  if (address.houseFlat.length < 1) errors.houseFlat = "Enter the house, flat or unit number.";
  if (address.building.length < 2) errors.building = "Enter the building or apartment name.";
  if (address.street.length < 3) errors.street = "Enter the street, road or cross.";
  if (address.area.length < 2) errors.area = "Enter the area or locality.";
  if (address.landmark.length > LANDMARK_MAX) errors.landmark = `Landmark can be at most ${LANDMARK_MAX} characters.`;
  if (address.city.length < 2) errors.city = "Enter the city.";
  if (address.state.length < 2) errors.state = "Enter the state.";
  if (!isValidIndianPin(address.pin)) errors.pin = "Enter a valid 6-digit PIN code.";
  if (address.instructions.length > INSTRUCTIONS_MAX) {
    errors.instructions = `Instructions can be at most ${INSTRUCTIONS_MAX} characters.`;
  }
  return errors;
}

export function addressLines(address) {
  return [
    [address.houseFlat, address.building].filter(Boolean).join(", "),
    [address.street, address.area].filter(Boolean).join(", "),
    `${[address.city, address.state].filter(Boolean).join(", ")} – ${address.pin}`,
  ];
}

export function sortAddresses(list) {
  return [...list.filter((item) => item.isDefault), ...list.filter((item) => !item.isDefault)];
}

export function resolveSelectedAddress(list, selectedId) {
  return list.find((item) => item.id === selectedId) ?? list.find((item) => item.isDefault) ?? list[0] ?? null;
}

export function toCheckoutAddress(address) {
  return {
    fullName: address.fullName,
    mobile: address.mobile,
    houseFlat: [address.houseFlat, address.building].filter(Boolean).join(", "),
    street: address.street,
    area: address.landmark ? `${address.area} (Landmark: ${address.landmark})` : address.area,
    city: address.city,
    state: address.state,
    pin: address.pin,
  };
}

function newId() {
  if (typeof crypto !== "undefined" && "randomUUID" in crypto) return `addr-${crypto.randomUUID()}`;
  return `addr-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

export function addAddress(input, makeDefault = false) {
  if (hasErrors(validateAddressInput(input))) return null;
  const existing = getAddresses();
  const isDefault = makeDefault || existing.length === 0;
  const created = { ...cleanAddressInput(input), id: newId(), isDefault };
  const next = [...existing.map((item) => (isDefault ? { ...item, isDefault: false } : item)), created];
  saveList(next);
  return created;
}

export function updateAddress(id, input, makeDefault = false) {
  if (hasErrors(validateAddressInput(input))) return null;
  const existing = getAddresses();
  const current = existing.find((item) => item.id === id);
  if (!current) return null;
  const isDefault = current.isDefault || makeDefault;
  const updated = { ...cleanAddressInput(input), id, isDefault };
  saveList(existing.map((item) => (item.id === id ? updated : isDefault ? { ...item, isDefault: false } : item)));
  return updated;
}

export function deleteAddress(id) {
  const existing = getAddresses();
  if (!existing.some((item) => item.id === id)) return false;
  saveList(existing.filter((item) => item.id !== id));
  return true;
}

export function setDefaultAddress(id) {
  const existing = getAddresses();
  if (!existing.some((item) => item.id === id)) return false;
  saveList(existing.map((item) => ({ ...item, isDefault: item.id === id })));
  return true;
}

export { mobileDigits };
