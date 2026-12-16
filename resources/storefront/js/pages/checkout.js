import { openAddressSheet, closeAddressSheet } from "../address-sheet.js";
import {
  addressTypeLabel,
  getAddresses,
  resolveSelectedAddress,
  toCheckoutAddress,
} from "../addresses.js";
import { cartLines, clearCart, getCart, minimumOrderRupees, summarize } from "../cart.js";
import {
  claimedGiftsInCart,
  createOrderFromCheckout,
  deliverySlots,
  getCheckoutDraft,
  getUpcomingDeliveryDates,
  initiatePayment,
  resetCheckoutDraftAfterOrder,
  saveCheckoutDraft,
  syncCheckoutSlotFromProfile,
} from "../checkout.js";
import { escapeHtml } from "../data/products.js";
import { rupee } from "../format.js";
import { icon } from "../icons.js";
import { mountChrome } from "../layout.js";
import { addOrder, getOrders } from "../orders.js";

let submitting = false;
let submitError = "";
let dateError = "";
let previewOpen = false;

function state() {
  syncCheckoutSlotFromProfile();
  const draft = getCheckoutDraft();
  const dates = getUpcomingDeliveryDates();
  const selectedDate = dates.some((date) => date.iso === draft.deliveryDate) ? draft.deliveryDate : dates[0]?.iso ?? "";
  const addresses = getAddresses();
  const selected = resolveSelectedAddress(addresses, draft.selectedAddressId);
  const cart = getCart();
  const lines = cartLines(cart);
  const summary = summarize(lines);
  const gifts = claimedGiftsInCart(cart, summary.subtotal);
  const instructions = [selected?.instructions, draft.instructions].map((part) => part?.trim()).filter(Boolean).join(" • ");
  return { draft, dates, selectedDate, addresses, selected, cart, lines, summary, gifts, instructions };
}

function render() {
  const view = state();
  const place = [view.selected?.city, view.selected?.pin].filter(Boolean).join(" ");
  const main = document.getElementById("main");
  // Re-rendering replaces the controls, so remember which one had keyboard focus.
  const active = main.contains(document.activeElement) ? document.activeElement : null;
  const key = ["data-date", "data-slot", "data-preview", "data-sheet"].find((name) => active?.hasAttribute(name));
  const selector = key ? `[${key}="${active.getAttribute(key)}"]` : null;
  main.innerHTML = `<div class="wrap page-pad">
    <div class="page-head">
      <div>
        <nav class="eyebrow" aria-label="Breadcrumb"><a href="/cart">01</a> / <span aria-current="page">Checkout${place ? ` • ${escapeHtml(place)}` : ""}</span></nav>
        <h1 class="display-title">Complete Your Basket</h1>
      </div>
      <div class="head-pills">
        <span class="fresh-pill">${icon("check-circle-2", "icon-4 icon-fill")} Farm-to-Kitchen Freshness Guaranteed</span>
        ${view.lines.length > 0 ? `<button type="button" class="preview-pill" data-preview>Preview Confirmation</button>` : ""}
      </div>
    </div>
    ${view.lines.length === 0 ? emptyCheckout() : body(view)}
  </div>
  ${previewOpen ? previewDialog(view) : ""}`;
  document.body.classList.toggle("modal-open", previewOpen);
  if (previewOpen) main.querySelector(".dialog__close")?.focus();
  else if (selector) main.querySelector(selector)?.focus({ preventScroll: true });
}

function emptyCheckout() {
  return `<section class="empty"><span class="empty-icon">${icon("shopping-bag", "icon-5")}</span><h2>Your basket is empty</h2><p>Add farm-fresh vegetables to your basket before proceeding to checkout.</p><div class="empty__actions"><a class="btn btn-primary" href="/">Browse Fresh Produce</a><a class="btn btn-outline" href="/cart">View Basket</a></div></section>`;
}

function body(view) {
  return `<div class="checkout-layout">
    <div class="stack">
      ${addressCard(view.selected)}
      ${detailsCard(view)}
    </div>
    ${reviewCard(view)}
  </div>`;
}

function stepHead(number, title, lede, tag) {
  return `<div class="step-head"><span class="step-num" aria-hidden="true">${number}</span><div><h2>${title}</h2><p>${lede}</p></div><span class="step-tag">${tag}</span></div>`;
}

function addressCard(address) {
  const head = stepHead(1, "Delivery Address", "Where should we drop your morning harvest?", "Step 1 of 2");
  if (!address) {
    return `<section class="plain-card" aria-label="Delivery Address">${head}<div class="no-address"><span class="empty-icon">${icon("map-pin", "icon-5")}</span><h3>No delivery address yet</h3><p>Add an address to continue with your order. Your basket stays as it is.</p><div class="no-address__actions"><a class="btn btn-primary" href="/address?mode=new&from=checkout">Add Address</a><button type="button" class="change-btn" data-sheet aria-haspopup="dialog">Choose Address</button></div></div></section>`;
  }
  const fields = [
    ["Customer Full Name", address.fullName],
    ["Mobile Number", address.mobile],
    ["House / Flat Number", [address.houseFlat, address.building].filter(Boolean).join(", ")],
    ["Street Address", address.street],
    ["Area / Locality", address.area],
    ["City", address.city],
    ["State", address.state],
    ["PIN Code", address.pin],
  ];
  const [, , house, street, area, city, stateName, pin] = fields.map(([, value]) => value);
  return `<section class="plain-card" aria-label="Delivery Address">
    ${head}
    <div data-testid="checkout-address">
      <dl class="address-fields">${fields.map(([label, value]) => `<div><dt>${label}</dt><dd>${escapeHtml(value)}</dd></div>`).join("")}</dl>
      <div class="address-compact">
        <p><b>${escapeHtml(address.fullName)}</b> • ${escapeHtml(address.mobile)}</p>
        <p>${escapeHtml(house)}, ${escapeHtml(street)}</p>
        <p>${escapeHtml(area)}</p>
        <p>${escapeHtml(city)}, ${escapeHtml(stateName)} – ${escapeHtml(pin)}</p>
      </div>
      ${address.landmark ? `<p class="address-extra">Landmark: ${escapeHtml(address.landmark)}</p>` : ""}
      ${address.instructions ? `<p class="address-extra">Drop-off note: ${escapeHtml(address.instructions)}</p>` : ""}
      <div class="address-foot">
        <span class="chips"><span class="chip">${escapeHtml(addressTypeLabel(address.type))}</span>${address.isDefault ? `<span class="chip chip--solid">Default</span>` : ""}</span>
        <button type="button" class="change-btn" data-sheet aria-haspopup="dialog">Change Address</button>
      </div>
    </div>
  </section>`;
}

function detailsCard(view) {
  return `<section class="plain-card" aria-label="Delivery Details">
    ${stepHead(2, "Delivery Details", "Choose a harvest window that suits your kitchen", "Step 2 of 2")}
    <p class="group-label">Delivery Date</p>
    <div class="date-grid" role="group" aria-label="Delivery Date">${view.dates.map((date, index) => {
      const active = view.selectedDate === date.iso;
      const day = index === 0 ? `${date.weekdayShort}, ${date.dayNumber}` : date.dayNumber;
      return `<button type="button" data-date="${date.iso}" aria-pressed="${active}" aria-label="${escapeHtml(date.fullLabel)}" class="date-btn${active ? " is-active" : ""}"><span>${escapeHtml(date.eyebrow)}</span><b>${escapeHtml(day)}</b><b>${escapeHtml(date.monthShort)}</b></button>`;
    }).join("")}</div>
    ${dateError ? `<p class="field-error" role="alert">${escapeHtml(dateError)}</p>` : ""}
    <p class="group-label">Available Time Slots</p>
    <div class="slot-grid" role="radiogroup" aria-label="Available Time Slots">${deliverySlots.map((slot) => {
      const active = view.draft.slotId === slot.id;
      return `<button type="button" role="radio" data-slot="${slot.id}" aria-checked="${active}" class="slot-btn${active ? " is-active" : ""}">${icon(slot.id === "morning" ? "sun" : "moon", "icon-5")}<span class="slot-btn__text"><b>${escapeHtml(slot.label)}</b><small>${escapeHtml(slot.timeRange)}</small></span><span class="radio-dot" aria-hidden="true">${active ? icon("check", "icon-3") : ""}</span></button>`;
    }).join("")}</div>
    <label class="group-label" for="instructions">Delivery Instructions <span>(Optional)</span></label>
    <textarea id="instructions" rows="2" placeholder="e.g. Leave the basket with the security guard or ring the bell once.">${escapeHtml(view.draft.instructions)}</textarea>
  </section>`;
}

function reviewCard(view) {
  const totalQty = view.lines.reduce((sum, line) => sum + line.qty, 0);
  const addressMissing = !view.selected;
  const disabled = view.summary.belowMinimum || view.lines.length === 0 || submitting || addressMissing;
  return `<aside class="summary-card" aria-label="Order Review">
    <div class="review-head"><span class="step-num" aria-hidden="true">3</span><h2>Order Review</h2><span>${totalQty} ${totalQty === 1 ? "Item" : "Items"}</span></div>
    <ul class="review-lines">${view.lines.map((line) => `<li><img src="${escapeHtml(line.product?.img || "/storefront/assets/images/hero-basket.jpg")}" alt="" width="46" height="46"><div><b>${escapeHtml(line.name)}</b><span>${line.qty} × ${escapeHtml(line.pack)} • ${rupee(line.unitPrice)}</span></div><strong>${rupee(line.unitPrice * line.qty)}</strong></li>`).join("")}${view.gifts.map((gift) => `<li><span class="gift-mini">${icon("gift", "icon-5")}</span><div><b>${escapeHtml(gift.name)}</b><span>Unlocked milestone reward</span></div><strong class="text-primary">FREE</strong></li>`).join("")}</ul>
    <dl class="totals">
      <div><dt>Item Subtotal</dt><dd>${rupee(view.summary.subtotal)}</dd></div>
      <div><dt>Farm-Direct Discount</dt><dd class="is-good">-${rupee(view.summary.discount)}</dd></div>
      <div><dt>Farm Packaging</dt><dd class="is-good">Free</dd></div>
      <div><dt>Delivery Fee</dt><dd class="${view.summary.delivery === 0 ? "is-good" : ""}">${view.summary.delivery === 0 ? "Free" : rupee(view.summary.delivery)}</dd></div>
      <div class="totals__grand"><dt>Grand Total</dt><dd data-testid="checkout-grand-total">${rupee(view.summary.total)}</dd></div>
    </dl>
    ${view.summary.belowMinimum ? `<div class="min-note" role="status">${icon("alert-triangle", "icon-4")}<div><p><b>Minimum order value is ${rupee(minimumOrderRupees())}</b></p><p>Add <b>${rupee(view.summary.remaining)}</b> more to proceed with checkout.</p><a href="/">Browse fresh produce</a></div></div>` : ""}
    ${addressMissing && !view.summary.belowMinimum ? `<p class="review-hint" role="status">Add a delivery address to continue.</p>` : ""}
    ${submitError ? `<p class="submit-error" role="alert">${escapeHtml(submitError)}</p>` : ""}
    <button type="button" class="place-btn" data-place ${disabled ? "disabled" : ""}>${submitting ? "Placing order…" : `Place Order ${icon("arrow-right", "icon-4")}`}</button>
    <p class="terms-note">By placing this order, you agree to ${(window.NAATI_BRAND?.name || "Naati Fresh")}'s fresh-delivery terms. No payment is collected now; your order is saved as Awaiting Payment.</p>
    <a class="continue-link" href="/cart">${icon("arrow-left", "icon-3")} Back to Basket</a>
  </aside>`;
}

function previewDialog(view) {
  const date = view.dates.find((item) => item.iso === view.selectedDate);
  const slot = deliverySlots.find((item) => item.id === view.draft.slotId);
  const address = view.selected ? toCheckoutAddress(view.selected) : null;
  return `<div class="dialog" id="preview-dialog"><div class="dialog__overlay" data-close-preview></div><div class="dialog__panel" role="dialog" aria-modal="true" aria-labelledby="preview-title"><button type="button" class="dialog__close" data-close-preview aria-label="Close">${icon("x", "icon-4")}</button><div><h2 class="dialog__title" id="preview-title">Order Preview</h2><p class="dialog__desc">This is a preview only. Nothing is placed until you press Place Order.</p></div>
    <div class="preview-box is-tinted"><h3>${icon("map-pin", "icon-4")} Delivery Address</h3><p>${address ? `<b>${escapeHtml(address.fullName)}</b> • ${escapeHtml(address.mobile)}<br>${escapeHtml(`${[address.houseFlat, address.street, address.area, address.city, address.state].join(", ")} - ${address.pin}`)}` : "No delivery address selected"}</p></div>
    <div class="preview-box"><h3>${icon("calendar-clock", "icon-4")} Delivery Slot</h3><p>${escapeHtml(date?.fullLabel || "—")}<br><b>${escapeHtml(slot ? `${slot.label} (${slot.timeRange})` : "—")}</b>${view.instructions ? `<br>Note: ${escapeHtml(view.instructions)}` : ""}</p></div>
    <div class="preview-box"><h3>Items (${view.lines.reduce((sum, line) => sum + line.qty, 0)})</h3><ul>${view.lines.map((line) => `<li><span>${escapeHtml(line.name)} (${line.qty} × ${escapeHtml(line.pack)})</span><b>${rupee(line.unitPrice * line.qty)}</b></li>`).join("")}</ul><p class="preview-total"><span>Grand Total</span><b>${rupee(view.summary.total)}</b></p></div>
    <button type="button" class="btn btn-primary" data-close-preview>Close Preview</button></div></div>`;
}

async function placeOrder() {
  if (submitting) return;
  const view = state();
  submitError = "";
  dateError = "";
  if (!view.selected) {
    submitError = "Please add a delivery address to continue.";
    render();
    return;
  }
  const existing = new Set(getOrders().map((order) => order.id));
  const input = {
    address: toCheckoutAddress(view.selected),
    deliveryDate: view.selectedDate,
    slotId: view.draft.slotId,
    instructions: view.instructions,
    cart: view.cart,
    existingOrderIds: existing,
  };
  const first = createOrderFromCheckout(input);
  if (!first.ok) {
    if (first.error.includes("date")) dateError = first.error;
    submitError = first.error;
    render();
    return;
  }
  submitting = true;
  render();
  await new Promise((resolve) => setTimeout(resolve, 150));
  const finalResult = createOrderFromCheckout(input);
  if (!finalResult.ok) {
    submitting = false;
    submitError = finalResult.error;
    render();
    return;
  }
  const created = addOrder(finalResult.order);
  let session = { kind: "not_configured" };
  try {
    session = await initiatePayment(created);
  } catch (error) {
    console.error("Could not start payment", error);
  }
  clearCart();
  resetCheckoutDraftAfterOrder();
  if (session.kind === "redirect" && session.url) {
    window.location.assign(session.url);
    return;
  }
  window.location.href = `/order-confirmation?id=${encodeURIComponent(created.id)}`;
}

function closePreview() {
  previewOpen = false;
  render();
  document.querySelector("[data-preview]")?.focus();
}

function init() {
  mountChrome({ home: false });
  render();
  const main = document.getElementById("main");
  main.addEventListener("click", (event) => {
    const date = event.target.closest("[data-date]");
    const slot = event.target.closest("[data-slot]");
    if (date) {
      saveCheckoutDraft({ deliveryDate: date.dataset.date });
      dateError = "";
      render();
      return;
    }
    if (slot) {
      saveCheckoutDraft({ slotId: slot.dataset.slot, slotTouched: true });
      render();
      return;
    }
    if (event.target.closest("[data-sheet]")) {
      openAddressSheet(() => {
        submitError = "";
        render();
      });
      return;
    }
    if (event.target.closest("[data-preview]")) {
      previewOpen = true;
      render();
      return;
    }
    if (event.target.closest("[data-close-preview]")) {
      closePreview();
      return;
    }
    if (event.target.closest("[data-place]")) placeOrder();
  });
  main.addEventListener("input", (event) => {
    if (event.target.id === "instructions") saveCheckoutDraft({ instructions: event.target.value });
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && previewOpen) closePreview();
  });
  // The browser's Back button can restore this page from memory with stale details.
  window.addEventListener("pageshow", (event) => {
    if (!event.persisted) return;
    submitting = false;
    submitError = "";
    previewOpen = false;
    closeAddressSheet({ instant: true });
    render();
  });
  window.addEventListener("storage", (event) => {
    if (event.key === "naati_basket_addresses_v1") render();
  });
}

init();
