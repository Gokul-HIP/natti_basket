/**
 * Checkout bottom sheet for choosing the delivery address of the current order.
 * Reads the shared address book; it never writes to it, so the saved default is untouched.
 */

import { addressLines, addressTypeLabel, getAddresses, resolveSelectedAddress, sortAddresses } from "./addresses.js";
import { getCheckoutDraft, saveCheckoutDraft } from "./checkout.js";
import { escapeHtml } from "./data/products.js";
import { icon } from "./icons.js";

const CLOSE_MS = 260;
let sheet = null;
let onChange = () => {};

function selectedAddress() {
  return resolveSelectedAddress(getAddresses(), getCheckoutDraft().selectedAddressId);
}

/** Keeps the current choice while the customer is away in the address book. */
function holdSelection() {
  saveCheckoutDraft({ selectedAddressId: selectedAddress()?.id ?? null });
}

function option(address, selected) {
  const label = addressTypeLabel(address.type);
  return `<button type="button" role="radio" aria-checked="${selected}" aria-label="${escapeHtml(`${label} address, ${address.fullName}`)}" class="sheet-option" data-pick="${escapeHtml(address.id)}">
    <span class="sheet-option__body">
      <span class="chips"><span class="chip">${escapeHtml(label)}</span>${address.isDefault ? `<span class="chip chip--solid">Default</span>` : ""}</span>
      <span class="sheet-option__name"><b>${escapeHtml(address.fullName)}</b><span>${escapeHtml(address.mobile)}</span></span>
      ${addressLines(address).map((line) => `<span class="sheet-option__line">${escapeHtml(line)}</span>`).join("")}
      ${address.landmark ? `<span class="sheet-option__line">Landmark: ${escapeHtml(address.landmark)}</span>` : ""}
    </span>
    <span class="radio-dot" aria-hidden="true">${selected ? icon("check", "icon-3") : ""}</span>
  </button>`;
}

function content() {
  const list = sortAddresses(getAddresses());
  const selectedId = selectedAddress()?.id;
  const body = list.length
    ? `<div role="radiogroup" aria-label="Saved addresses" class="sheet-options">${list.map((address) => option(address, address.id === selectedId)).join("")}</div>`
    : `<div class="sheet-empty"><span class="empty-icon">${icon("map-pin", "icon-5")}</span><h3>No saved addresses yet</h3><p>Add an address to continue with your order. Your basket stays as it is.</p></div>`;
  return `<div class="bsheet__list">${body}</div>
    <div class="bsheet__foot">
      <a class="sheet-add" href="/address?mode=new&from=checkout" data-hold>${icon("plus", "icon-4")} Add New Address</a>
      ${list.length ? `<a class="sheet-manage" href="/address?from=checkout" data-hold>Manage saved addresses</a>` : ""}
    </div>`;
}

export function openAddressSheet(changed) {
  if (sheet) return;
  onChange = changed;
  sheet = document.createElement("div");
  sheet.className = "bsheet";
  sheet.id = "address-sheet";
  sheet.innerHTML = `<div class="bsheet__backdrop" data-close-sheet></div>
    <div class="bsheet__panel" role="dialog" aria-modal="true" aria-labelledby="sheet-title" aria-describedby="sheet-desc" tabindex="-1">
      <div class="bsheet__head">
        <span class="bsheet__grab" aria-hidden="true"></span>
        <h2 id="sheet-title">Select Delivery Address</h2>
        <p id="sheet-desc">This only changes the address for this order.</p>
        <button type="button" class="bsheet__close" data-close-sheet aria-label="Close">${icon("x", "icon-4")}</button>
      </div>
      <div class="bsheet__content">${content()}</div>
    </div>`;
  document.body.append(sheet);
  document.body.classList.add("modal-open");
  sheet.addEventListener("click", handleClick);
  bindSwipe(sheet.querySelector(".bsheet__head"), sheet.querySelector(".bsheet__panel"));
  document.addEventListener("keydown", handleKey);
  window.addEventListener("storage", refresh);
  (sheet.querySelector('[aria-checked="true"]') ?? sheet.querySelector(".bsheet__panel")).focus();
}

export function closeAddressSheet({ instant = false } = {}) {
  if (!sheet) return;
  const closing = sheet;
  sheet = null;
  document.removeEventListener("keydown", handleKey);
  window.removeEventListener("storage", refresh);
  document.body.classList.remove("modal-open");
  closing.removeAttribute("id");
  closing.classList.add("is-closing");
  document.querySelector("[data-sheet]")?.focus({ preventScroll: true });
  if (instant) closing.remove();
  else setTimeout(() => closing.remove(), CLOSE_MS);
}

function refresh() {
  if (!sheet) return;
  sheet.querySelector(".bsheet__content").innerHTML = content();
  onChange();
}

function handleClick(event) {
  if (event.target.closest("[data-close-sheet]")) {
    closeAddressSheet();
    return;
  }
  const pick = event.target.closest("[data-pick]");
  if (pick) {
    saveCheckoutDraft({ selectedAddressId: pick.dataset.pick });
    onChange();
    closeAddressSheet();
    return;
  }
  if (event.target.closest("[data-hold]")) holdSelection();
}

function handleKey(event) {
  if (event.key === "Escape") {
    closeAddressSheet();
    return;
  }
  const items = [...sheet.querySelectorAll("button, a[href]")];
  if (event.key === "Tab") {
    const first = items[0];
    const last = items[items.length - 1];
    const inside = items.includes(document.activeElement);
    if (event.shiftKey && (!inside || document.activeElement === first)) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && (!inside || document.activeElement === last)) {
      event.preventDefault();
      first.focus();
    }
    return;
  }
  // Arrow keys move between addresses without choosing one.
  const radios = items.filter((item) => item.getAttribute("role") === "radio");
  const index = radios.indexOf(document.activeElement);
  const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
  if (index >= 0 && step) {
    event.preventDefault();
    radios[(index + step + radios.length) % radios.length].focus();
  }
}

/** Drag the header down to dismiss. */
function bindSwipe(handle, panel) {
  let startY = null;
  let distance = 0;
  handle.addEventListener("pointerdown", (event) => {
    if (event.target.closest("button")) return;
    startY = event.clientY;
    distance = 0;
    handle.setPointerCapture(event.pointerId);
  });
  handle.addEventListener("pointermove", (event) => {
    if (startY === null) return;
    distance = Math.max(0, event.clientY - startY);
    panel.style.translate = `0 ${distance}px`;
  });
  const end = () => {
    if (startY === null) return;
    startY = null;
    if (distance > 90) closeAddressSheet();
    else panel.style.translate = "";
  };
  handle.addEventListener("pointerup", end);
  handle.addEventListener("pointercancel", end);
}
