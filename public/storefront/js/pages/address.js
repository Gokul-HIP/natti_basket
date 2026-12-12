import {
  INSTRUCTIONS_MAX,
  addAddress,
  addressLines,
  addressTypeLabel,
  addressTypes,
  deleteAddress,
  emptyAddressInput,
  getAddresses,
  mobileDigits,
  setDefaultAddress,
  sortAddresses,
  updateAddress,
  validateAddressInput,
} from "../addresses.js";
import { saveCheckoutDraft } from "../checkout.js";
import { escapeHtml } from "../data/products.js";
import { icon } from "../icons.js";
import { mountChrome } from "../layout.js";
import { hasErrors } from "../validate.js";

const params = new URLSearchParams(window.location.search);
const fromCheckout = params.get("from") === "checkout";
let chosen = null;
let notice = "";
let toDelete = null;
let submitted = false;
let draft = null;

function target() {
  const addresses = getAddresses();
  const byId = (id) => addresses.find((item) => item.id === id) ?? null;
  const urlTarget = params.get("mode") === "new"
    ? { kind: "new" }
    : params.get("edit") && byId(params.get("edit"))
      ? { kind: "edit", id: params.get("edit") }
      : addresses.find((item) => item.isDefault)
        ? { kind: "edit", id: addresses.find((item) => item.isDefault).id }
        : { kind: "new" };
  const wanted = chosen ?? urlTarget;
  return wanted.kind === "edit" && !byId(wanted.id) ? { kind: "new" } : wanted;
}

function editingAddress() {
  const current = target();
  if (current.kind !== "edit") return null;
  return getAddresses().find((item) => item.id === current.id) ?? null;
}

function ensureDraft() {
  const editing = editingAddress();
  const addresses = getAddresses();
  if (!draft) {
    draft = editing
      ? { ...editing, mobile: mobileDigits(editing.mobile) }
      : emptyAddressInput();
    draft.makeDefault = editing ? editing.isDefault : addresses.length === 0;
    submitted = false;
  }
}

function showForm(next) {
  notice = "";
  chosen = next;
  draft = null;
  render();
  document.getElementById("address-form")?.scrollIntoView({ behavior: "smooth", block: "start" });
}

function render() {
  ensureDraft();
  const addresses = getAddresses();
  const sorted = sortAddresses(addresses);
  const current = target();
  const editing = editingAddress();
  const others = sorted.filter((item) => !item.isDefault);
  const defaultCard = sorted.find((item) => item.isDefault);
  const errors = submitted ? validateAddressInput({ ...draft, mobile: draft.mobile }) : {};
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap page-pad">
    ${fromCheckout ? `<a class="back-link" href="/checkout">${icon("arrow-left", "icon-4")} Back to checkout</a>` : ""}
    <div class="page-head">
      <div>
        <p class="eyebrow">01 / <a href="/profile">Account</a> • Address Book • <span>Default Address</span></p>
        <h1 class="display-title">Default Delivery Address</h1>
        <p class="lede">Manage where your morning farm-fresh harvest is delivered across Bengaluru. All slots are packed fresh from local growers at 5:00 AM daily.</p>
      </div>
      <span class="dispatch-pill">${icon("badge-check", "icon-4")} Daily 7:00 AM Morning Dispatch Active</span>
    </div>
    ${notice ? `<p class="status-note" role="status">${icon("check-circle-2", "icon-4")} ${escapeHtml(notice)}</p>` : ""}
    <div class="address-layout">
      <section aria-label="Saved Addresses" class="stack">
        ${addresses.length === 0 ? emptyAddresses() : `${defaultCard ? defaultAddressCard(defaultCard, current) : ""}<div class="plain-card other-addresses"><div class="other-addresses__head"><div><h2>Other Saved Locations</h2><p>Switch delivery destinations with a single tap</p></div><span>${others.length} ${others.length === 1 ? "address" : "addresses"}</span></div>${others.length === 0 ? `<p class="no-others">No other saved addresses.</p>` : others.map((item) => otherAddressCard(item, current)).join("")}<button type="button" class="add-btn" data-new>${icon("circle-plus", "icon-4")} Add New Delivery Address</button></div>`}
        <div class="courier-card"><span>${icon("truck", "icon-5")}</span><div><h2>Bengaluru Harvest Courier</h2><p>Greens and root crops sourced from Kolar, Ramanagara, and Malur farms are brought directly to central hub nodes between 3:00 AM – 6:00 AM.</p></div></div>
      </section>
      <section id="address-form" class="plain-card address-form" aria-label="Address form">${formHtml(editing, addresses, errors)}</section>
    </div>
    <ul class="promise-strip">
      <li>${icon("sprout", "icon-5")}<div><b>Regional Soil Purity</b><p>Traceable native heirloom seeds from certified growers.</p></div></li>
      <li>${icon("clock", "icon-5")}<div><b>5:00 AM Daily Harvest</b><p>Harvested only after midnight, delivered crisp by breakfast.</p></div></li>
      <li>${icon("box", "icon-5")}<div><b>Zero-Plastic Packing</b><p>Breathing banana leaf wraps and ventilated wicker baskets.</p></div></li>
    </ul>
  </div>
  ${toDelete ? confirmDialog(toDelete, addresses.length) : ""}`;
  document.body.classList.toggle("modal-open", Boolean(toDelete));
  if (toDelete) main.querySelector(".dialog__footer [data-close]")?.focus();
}

function emptyAddresses() {
  return `<div class="plain-card no-address">
    <span class="empty-icon">${icon("map-pin", "icon-5")}</span>
    <h2>No saved addresses yet</h2>
    <p>Add your first delivery address using the form to get started.</p>
    <button type="button" class="btn btn-primary" data-new>${icon("plus", "icon-4")} Add Your First Address</button>
  </div>`;
}

function cardAttrs(address, current, className) {
  const editing = current.kind === "edit" && current.id === address.id;
  const label = `${addressTypeLabel(address.type)} address, ${address.fullName}`;
  return `class="${className}${editing ? " is-editing" : ""}" aria-label="${escapeHtml(label)}" data-is-default="${address.isDefault}"`;
}

function noteHtml(address) {
  return address.instructions
    ? `<p class="drop-note">${icon("notebook-text", "icon-4")}<span><b>Harvest Delivery Note:</b> “${escapeHtml(address.instructions)}”</span></p>`
    : "";
}

function defaultAddressCard(address, current) {
  return `<article ${cardAttrs(address, current, "default-card")}>
    <span class="default-badge">Default • ${escapeHtml(addressTypeLabel(address.type))}</span>
    <h2><b>${escapeHtml(address.fullName)}</b><span>${escapeHtml(address.mobile)}</span></h2>
    <address>${escapeHtml([address.houseFlat, address.building].join(", "))},<br>${escapeHtml([address.street, address.area].join(", "))},<br>${escapeHtml([address.city, address.state].join(", "))} – <b>${escapeHtml(address.pin)}</b>${address.landmark ? `<br>Landmark: ${escapeHtml(address.landmark)}` : ""}</address>
    ${noteHtml(address)}
    <div class="default-card__actions">
      <button type="button" class="edit-btn" data-edit="${escapeHtml(address.id)}">${icon("pencil", "icon-4")} Edit Address</button>
      <button type="button" class="icon-action" data-delete="${escapeHtml(address.id)}" aria-label="Delete address">${icon("trash-2", "icon-4")}</button>
    </div>
  </article>`;
}

function otherAddressCard(address, current) {
  const street = [address.street, address.area].join(", ");
  return `<article ${cardAttrs(address, current, "other-card")}>
    <h3><span class="chip">${escapeHtml(addressTypeLabel(address.type))}</span>${escapeHtml(address.building)}</h3>
    <p class="other-card__who">${escapeHtml(address.fullName)} • ${escapeHtml(address.mobile)}</p>
    <p>${escapeHtml(`${address.houseFlat}, ${street}`)}, ${escapeHtml(address.city)} – ${escapeHtml(address.pin)}</p>
    ${address.landmark ? `<p>Landmark: ${escapeHtml(address.landmark)}</p>` : ""}
    ${noteHtml(address)}
    <div class="other-card__actions">
      <button type="button" class="default-link" data-default="${escapeHtml(address.id)}">Set as Default ${icon("arrow-right", "icon-4")}</button>
      <button type="button" class="icon-action" data-edit="${escapeHtml(address.id)}" aria-label="Edit address">${icon("pencil", "icon-4")}</button>
      <button type="button" class="icon-action" data-delete="${escapeHtml(address.id)}" aria-label="Delete address">${icon("trash-2", "icon-4")}</button>
    </div>
  </article>`;
}

function fieldError(name) {
  return submitted ? validateAddressInput(draft)[name] : "";
}

function errorHtml(name) {
  const error = fieldError(name);
  return error ? `<p class="field-error" id="addr-${name}-error" role="alert">${escapeHtml(error)}</p>` : "";
}

function field(name, label, { extra = "", placeholder = "", attrs = "", before = "", after = "" } = {}) {
  const invalid = fieldError(name) ? ` aria-invalid="true" aria-describedby="addr-${name}-error"` : "";
  return `<div class="field ${extra}"><label for="addr-${name}">${label}</label><div class="control">${before}<input id="addr-${name}" name="${name}" value="${escapeHtml(draft[name] ?? "")}" placeholder="${placeholder}" ${attrs}${invalid}>${after}</div>${errorHtml(name)}</div>`;
}

/** Tick shown once a value passes the same rule the Save button uses. */
function validMark(name) {
  return validateAddressInput(draft)[name] ? "" : icon("check-circle-2", "icon-4 valid-mark");
}

function formHtml(editing, addresses, errors) {
  const locked = editing ? editing.isDefault : addresses.length === 0;
  return `<form novalidate>
    <p class="step-kicker"><span>1</span> Address specification</p>
    <h2>${editing ? "Edit Delivery Address" : "Add Delivery Address"}</h2>
    <fieldset class="type-switch"><legend>Address Type</legend><div role="radiogroup" aria-label="Address Type">${addressTypes.map((type) => `<button type="button" role="radio" aria-checked="${draft.type === type.id}" data-type="${type.id}">${icon(type.id === "home" ? "house" : type.id === "work" ? "building-2" : "map-pin", "icon-4")} ${type.label}</button>`).join("")}</div></fieldset>
    <div class="form-grid">
      ${field("fullName", "Customer Full Name *", { placeholder: "Full name", attrs: 'autocomplete="name"', after: validMark("fullName") })}
      ${field("mobile", "Mobile Number *", { placeholder: "10-digit mobile number", attrs: 'inputmode="numeric" maxlength="10" autocomplete="tel-national"', before: `<span class="control__prefix">+91</span>`, after: validMark("mobile") })}
      ${field("houseFlat", "House / Flat / Unit Number *", { placeholder: "e.g. Flat 402" })}
      ${field("building", "Building / Apartment Name *", { placeholder: "Building or apartment name" })}
      ${field("street", "Street / Road / Cross *", { placeholder: "Street, road or cross" })}
      ${field("area", "Area / Locality / Sub-division *", { placeholder: "Area or locality" })}
      ${field("landmark", "Landmark (Optional, for morning drivers)", { extra: "span-2", placeholder: "e.g. Near the temple or park gate", before: icon("compass", "icon-4") })}
    </div>
    <div class="form-grid--3">${field("city", "City *", { placeholder: "City" })}${field("state", "State *", { placeholder: "State" })}${field("pin", "PIN Code *", { placeholder: "6-digit PIN", attrs: 'inputmode="numeric" maxlength="6" autocomplete="postal-code"' })}</div>
    <div class="field"><label for="addr-instructions">Specific Drop-off Instructions (Optional)</label><textarea id="addr-instructions" name="instructions" rows="3" maxlength="${INSTRUCTIONS_MAX}" placeholder="e.g. Leave at the security desk or ring the bell once">${escapeHtml(draft.instructions)}</textarea>${errors.instructions ? `<p class="field-error" role="alert">${escapeHtml(errors.instructions)}</p>` : ""}</div>
    <label class="check-row"><input type="checkbox" name="makeDefault" ${locked || draft.makeDefault ? "checked" : ""} ${locked ? "disabled" : ""}> <span>Keep this as my default delivery address for all vegetable baskets${locked ? `<small>This is already your default. Set another address as default to change it.</small>` : ""}</span></label>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Save Address ${icon("arrow-right", "icon-4")}</button>
      <button type="button" class="btn cancel-btn" data-cancel>Cancel</button>
      ${editing ? `<button type="button" class="remove-link" data-delete="${escapeHtml(editing.id)}">${icon("trash-2", "icon-4")} Remove This Address</button>` : ""}
    </div>
  </form>`;
}

function confirmDialog(address, count) {
  const extra = address.isDefault && count > 1 ? " Another saved address will become your default." : "";
  return `<div class="dialog" id="delete-dialog"><div class="dialog__overlay" data-close></div><div class="dialog__panel" role="alertdialog" aria-modal="true" aria-labelledby="delete-title" aria-describedby="delete-desc"><h2 class="dialog__title" id="delete-title">Remove this address?</h2><p class="dialog__desc" id="delete-desc">${escapeHtml(addressTypeLabel(address.type))} address for ${escapeHtml(address.fullName)} will be removed from this browser.${extra}</p><div class="dialog__footer"><button type="button" class="btn btn-outline" data-close>Keep Address</button><button type="button" class="btn btn-primary" data-confirm-delete>Remove Address</button></div></div></div>`;
}

function readForm(form) {
  const data = new FormData(form);
  draft = {
    ...draft,
    type: draft.type,
    fullName: data.get("fullName") || "",
    mobile: String(data.get("mobile") || "").replace(/\D/g, "").slice(0, 10),
    houseFlat: data.get("houseFlat") || "",
    building: data.get("building") || "",
    street: data.get("street") || "",
    area: data.get("area") || "",
    landmark: data.get("landmark") || "",
    city: data.get("city") || "",
    state: data.get("state") || "",
    pin: String(data.get("pin") || "").replace(/\D/g, "").slice(0, 6),
    instructions: data.get("instructions") || "",
    makeDefault: form.elements.makeDefault.checked,
  };
}

function saveForm(form) {
  readForm(form);
  submitted = true;
  const input = { ...draft, mobile: draft.mobile };
  if (hasErrors(validateAddressInput(input))) {
    render();
    return;
  }
  const editing = editingAddress();
  const locked = editing ? editing.isDefault : getAddresses().length === 0;
  const saved = editing
    ? updateAddress(editing.id, input, locked || draft.makeDefault)
    : addAddress(input, locked || draft.makeDefault);
  if (!saved) return;
  if (fromCheckout) {
    if (!editing) saveCheckoutDraft({ selectedAddressId: saved.id });
    window.location.replace("/checkout");
    return;
  }
  notice = editing ? "Address updated." : "Address saved.";
  chosen = { kind: "edit", id: saved.id };
  draft = null;
  const url = new URL(window.location.href);
  url.search = "";
  window.history.replaceState(null, "", url);
  render();
}

function init() {
  mountChrome({ home: false });
  render();
  const main = document.getElementById("main");
  main.addEventListener("click", (event) => {
    const form = main.querySelector("form");
    if (form && event.target.closest("form") && !event.target.closest("[data-type], [data-cancel], [data-delete]")) readForm(form);
    if (event.target.closest("[data-new]")) {
      showForm({ kind: "new" });
      return;
    }
    const edit = event.target.closest("[data-edit]");
    if (edit) {
      showForm({ kind: "edit", id: edit.dataset.edit });
      return;
    }
    const makeDefault = event.target.closest("[data-default]");
    if (makeDefault) {
      const address = getAddresses().find((item) => item.id === makeDefault.dataset.default);
      setDefaultAddress(makeDefault.dataset.default);
      notice = `${addressTypeLabel(address?.type)} address is now your default.`;
      draft = null;
      render();
      return;
    }
    const type = event.target.closest("[data-type]");
    if (type) {
      draft.type = type.dataset.type;
      render();
      return;
    }
    if (event.target.closest("[data-cancel]")) {
      if (fromCheckout) {
        window.location.replace("/checkout");
        return;
      }
      notice = "";
      chosen = null;
      draft = null;
      window.history.replaceState(null, "", "/address");
      render();
      return;
    }
    const remove = event.target.closest("[data-delete]");
    if (remove) {
      if (form) readForm(form);
      toDelete = getAddresses().find((item) => item.id === remove.dataset.delete) ?? null;
      render();
      return;
    }
    if (event.target.closest("[data-close]")) {
      toDelete = null;
      render();
      return;
    }
    if (event.target.closest("[data-confirm-delete]") && toDelete) {
      deleteAddress(toDelete.id);
      toDelete = null;
      notice = "Address removed.";
      draft = null;
      chosen = null;
      render();
    }
  });
  main.addEventListener("submit", (event) => {
    event.preventDefault();
    saveForm(event.target);
  });
  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape" || !toDelete) return;
    toDelete = null;
    render();
  });
  main.addEventListener("input", (event) => {
    if (event.target.name === "mobile") event.target.value = event.target.value.replace(/\D/g, "").slice(0, 10);
    if (event.target.name === "pin") event.target.value = event.target.value.replace(/\D/g, "").slice(0, 6);
  });
}

init();
