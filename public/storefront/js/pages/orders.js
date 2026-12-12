import { escapeHtml } from "../data/products.js";
import { formatDate, formatDayMonth, formatDelivered, formatEta, formatPlaced, formatTime, rupee } from "../format.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import {
  countByFilter,
  filterOrders,
  getOrders,
  itemImage,
  orderFilters,
  receiptTotal,
  reorder,
} from "../orders.js";

let filter = "all";
let query = "";
let notice = null;
let dialog = null;
let ratingOrder = null;
const ratings = {};

const breakdownIcons = ["apple", "leaf", "sprout"];

function render() {
  const orders = getOrders();
  const counts = countByFilter(orders);
  const visible = filterOrders(orders, filter, query);
  const main = document.getElementById("main");
  let body;
  if (orders.length === 0) {
    body = emptyState("none");
  } else {
    body = `<div class="orders-tools">
      <div role="group" aria-label="Order filter" class="filter-pills">
        ${orderFilters
          .map(
            (item) =>
              `<button type="button" aria-pressed="${filter === item.id}" data-filter="${item.id}">${item.label} <small>(${counts[item.id]})</small></button>`,
          )
          .join("")}
      </div>
      <label class="search-orders">${icon("search", "icon-4")}<input type="search" value="${escapeHtml(query)}" placeholder="Search order id or produce" aria-label="Search orders"></label>
    </div>
    ${
      visible.length === 0
        ? emptyState("no-match")
        : `<div class="stack orders-stack">${visible.map(card).join("")}</div>`
    }`;
  }
  main.innerHTML = `<div class="wrap page-pad">
    <div class="page-head">
      <div>
        <nav class="eyebrow" aria-label="Breadcrumb"><a href="/profile">Account</a> • <span aria-current="page">My Orders</span></nav>
        <h1 class="display-title">My Orders</h1>
        <p class="lede">Track and manage your recent farm-to-kitchen harvest orders.</p>
      </div>
      <span class="count-chip member-chip">${icon("shield-check", "icon-4")} 100% Traceable Harvest • Direct from Karnataka Partner Farms</span>
    </div>
    ${
      notice
        ? `<div class="status-banner status-banner--${notice.tone === "info" ? "info" : "success"}" role="status"><span><b>${escapeHtml(notice.title)}</b> <span class="muted">${escapeHtml(notice.body)}</span></span><button type="button" data-dismiss aria-label="Dismiss">${icon("x", "icon-4")}</button></div>`
        : ""
    }
    ${body}
  </div>${dialog ? orderDialog(dialog.order, dialog.view) : ""}${ratingOrder ? rateDialog(ratingOrder) : ""}`;
  fillIcons(main);
}

function emptyState(kind) {
  const none = kind === "none";
  return `<section class="empty empty--orders">
    <span class="empty-icon empty-icon--lg">${icon(none ? "shopping-basket" : "search-x", "icon-5")}</span>
    <h2>${none ? "No previous orders?" : "No matching orders"}</h2>
    <p>${
      none
        ? "Your farm-fresh basket awaits with today's morning harvest straight from our partner farms."
        : "We couldn't find any orders for this filter or search. Try a different order ID or item name."
    }</p>
    ${
      none
        ? `<a class="btn btn-primary" href="/">${icon("shopping-basket", "icon-4")} Browse Fresh Produce</a>`
        : `<button type="button" class="btn btn-secondary" data-clear>Clear filters</button>`
    }
  </section>`;
}

function card(order) {
  if (order.presentation === "active") return activeCard(order);
  if (order.presentation === "breakdown") return breakdownCard(order);
  return compactCard(order);
}

function statusBadge(order) {
  if (order.status === "active") {
    const eta = order.delivery.estimatedTime;
    return `<span class="status-pill status-pill--active">${icon("truck", "icon-sm")} Out for Delivery${eta ? ` • Estimated by ${escapeHtml(formatEta(eta))}` : ""}</span>`;
  }
  if (order.status === "cancelled") {
    const when =
      order.cancelledDate && order.cancelledTime
        ? ` on ${escapeHtml(formatDayMonth(order.cancelledDate))} • ${escapeHtml(formatTime(order.cancelledTime))}`
        : "";
    return `<span class="status-pill status-pill--cancelled">${icon("x-circle", "icon-sm")} Cancelled${when}</span>`;
  }
  const d = order.delivery;
  const when =
    d.deliveredDate && d.deliveredTime
      ? ` on ${escapeHtml(formatDayMonth(d.deliveredDate))} • ${escapeHtml(formatTime(d.deliveredTime))}`
      : "";
  return `<span class="status-pill status-pill--delivered">${icon("check-circle-2", "icon-sm")} Delivered${when}</span>`;
}

function orderHeader(order) {
  return `<header class="order-head">
    <div class="order-head__meta">
      <div>
        <p class="eyebrow">Order Number</p>
        <p class="order-head__id">#${escapeHtml(order.id)}</p>
      </div>
      <span class="order-head__rule" aria-hidden="true"></span>
      <div>
        <p class="eyebrow">Placed On</p>
        <p class="order-head__placed">${escapeHtml(formatPlaced(order))}</p>
      </div>
    </div>
    ${statusBadge(order)}
  </header>`;
}

function tiles(items, origin = false) {
  return items
    .map(
      (item) => `<article class="order-tile">
      <img src="${escapeHtml(itemImage(item))}" alt="">
      <div>
        <b>${escapeHtml(item.name)}</b>
        <p class="muted">${escapeHtml(item.quantityLabel)}${origin && item.origin ? ` • ${escapeHtml(item.origin)}` : ""}</p>
        ${item.complimentary ? `<p class="text-primary">Complimentary</p>` : `<p>${rupee(item.price)}</p>`}
      </div>
    </article>`,
    )
    .join("");
}

function activeCard(order) {
  const delivery = order.delivery;
  return `<article class="order-card" aria-label="Order ${escapeHtml(order.id)}">
    ${orderHeader(order)}
    <div class="order-body">
      ${
        order.tracking
          ? `<section class="tracker" aria-label="Live freshness tracker">
        <div class="card-head">
          <h3 class="tracker__title">Live Freshness Tracker</h3>
          <span class="tracker__live"><span class="route-dot" aria-hidden="true"></span> Real-time Hub Dispatch</span>
        </div>
        <ol class="timeline">${order.tracking
          .map(
            (stage) =>
              `<li class="is-${stage.state}"><b>${escapeHtml(stage.label)}</b>${stage.time ? `<span>${escapeHtml(formatEta(stage.time))}</span>` : ""}</li>`,
          )
          .join("")}</ol>
      </section>`
          : ""
      }
      <section>
        <div class="card-head basket-head">
          <h3>Harvest Basket (${order.items.length} Items)</h3>
          <span class="muted">Packed in zero-plastic ventilated crates</span>
        </div>
        <div class="tile-grid">${tiles(order.items, true)}</div>
      </section>
      <div class="order-foot">
        <div class="order-foot__info">
          <p>${icon("map-pin", "icon-4 text-primary")}<span><small>Deliver to:</small><b>${escapeHtml(delivery.recipient)} • ${escapeHtml(delivery.address)}, ${escapeHtml(delivery.pin)}</b></span></p>
          ${
            delivery.deliveryDate || delivery.deliverySlot
              ? `<p>${icon("calendar-clock", "icon-4 text-primary")}<span><small>Delivery Slot:</small><b>${delivery.deliveryDate ? escapeHtml(formatDate(delivery.deliveryDate)) : ""}${delivery.deliveryDate && delivery.deliverySlot ? " • " : ""}${delivery.deliverySlot ? escapeHtml(delivery.deliverySlot) : ""}</b></span></p>`
              : ""
          }
          <p>${icon("wallet", "icon-4 text-primary")}<span><small>Payment Mode:</small>${escapeHtml(order.payment.method)} • <b class="paid-inline">${rupee(order.payment.total)}</b>${order.payment.statusLabel ? `<span class="text-primary status-line">${escapeHtml(order.payment.statusLabel)}</span>` : ""}</span></p>
        </div>
        <div class="order-actions">
          <button type="button" class="btn btn-secondary" data-view="receipt" data-id="${escapeHtml(order.id)}">${icon("file-text", "icon-4")} Invoice</button>
          <button type="button" class="btn btn-secondary" data-view="details" data-id="${escapeHtml(order.id)}">Order Details</button>
          <button type="button" class="btn btn-primary" data-view="tracking" data-id="${escapeHtml(order.id)}">${icon("navigation", "icon-4")} Track Live Delivery</button>
        </div>
      </div>
    </div>
  </article>`;
}

function compactCard(order) {
  const cancelled = order.status === "cancelled";
  const rating = ratings[order.id] ?? order.rating;
  const note = cancelled ? order.cancelNote : order.delivery.deliveredNote;
  const stars =
    rating !== undefined && !cancelled
      ? `<p class="stars" aria-label="${rating.toFixed(1)} rated">${[1, 2, 3, 4, 5]
          .map((n) => `<span class="${n <= Math.round(rating) ? "is-on" : ""}">${icon("star", n <= Math.round(rating) ? "icon-sm icon-fill" : "icon-sm")}</span>`)
          .join("")} ${rating.toFixed(1)} Rated</p>`
      : "";
  return `<article class="order-card" aria-label="Order ${escapeHtml(order.id)}">
    ${orderHeader(order)}
    <div class="order-body">
      <div class="compact-row">
        <div class="tile-grid">${tiles(order.items)}</div>
        <div class="paid-box">
          <p class="muted">${cancelled ? "Order Total" : "Total Paid"} (${escapeHtml(order.payment.method)})</p>
          <p class="paid-box__amount">${rupee(order.payment.total)}</p>
          ${stars}
          ${formatDelivered(order) ? `<p class="muted">${escapeHtml(formatDelivered(order))}</p>` : ""}
        </div>
      </div>
      ${
        note
          ? `<p class="order-note">${cancelled ? icon("info", "icon-4 text-danger") : icon("check", "icon-4 text-primary")} ${escapeHtml(note)}</p>`
          : ""
      }
      <div class="order-actions">
        ${
          cancelled
            ? `<button type="button" class="btn btn-secondary" data-view="details" data-id="${escapeHtml(order.id)}">Order Details</button>`
            : `<button type="button" class="btn btn-secondary" data-rate="${escapeHtml(order.id)}">Rate Produce</button><button type="button" class="btn btn-secondary" data-view="receipt" data-id="${escapeHtml(order.id)}">View Receipt</button>`
        }
        <button type="button" class="btn btn-primary" data-reorder="${escapeHtml(order.id)}">${icon("rotate-ccw", "icon-4")} Reorder Basket</button>
      </div>
    </div>
  </article>`;
}

function paymentSummary(order, actionsHtml) {
  const p = order.payment;
  return `<section class="payment-summary" aria-label="Payment summary">
    <h3>Payment Summary</h3>
    <dl>
      <div><dt>Items Subtotal</dt><dd>${rupee(p.subtotal)}</dd></div>
      <div class="is-accent"><dt>Farm-Direct Discount</dt><dd>-${rupee(p.farmDiscount)}</dd></div>
      <div><dt>Morning Farm Slot Fee</dt><dd>${p.slotFee === 0 ? "FREE" : rupee(p.slotFee)}</dd></div>
      <div><dt>Eco Jute Bag Deposit</dt><dd>${p.bagDeposit === 0 ? "Waived" : rupee(p.bagDeposit)}</dd></div>
    </dl>
    <div class="payment-summary__total"><span>Grand Total</span><b>${rupee(p.total)}</b></div>
    <p class="payment-summary__ref">${icon("shield-check", "icon-sm text-primary")} ${escapeHtml(
      p.reference ||
        (p.status === "awaiting_payment" || p.status === "failed" ? "Payment pending" : `Paid via ${p.method}`),
    )}</p>
    ${actionsHtml ? `<div class="payment-summary__actions">${actionsHtml}</div>` : ""}
  </section>`;
}

function breakdownCard(order) {
  const detailLine = (item) =>
    [item.batch && `Batch #${item.batch}`, item.quantityLabel, item.harvestNote].filter(Boolean).join(" • ");
  return `<article class="order-card" aria-label="Order ${escapeHtml(order.id)}">
    ${orderHeader(order)}
    <div class="order-body order-body--breakdown">
      <section aria-label="Itemized harvest breakdown">
        <div class="card-head">
          <h3>Itemized Harvest Breakdown</h3>
          ${order.delivery.sourcedFrom ? `<span class="text-primary sourced">${icon("tractor", "icon-4")} ${escapeHtml(order.delivery.sourcedFrom)}</span>` : ""}
        </div>
        <ul class="breakdown-list">
          ${order.items
            .map((item, idx) => {
              const glyph = item.complimentary ? "gift" : breakdownIcons[idx % breakdownIcons.length];
              return `<li class="breakdown-line">
                <span class="breakdown-line__icon">${icon(glyph, "icon-5")}</span>
                <div class="min-0">
                  <b>${escapeHtml(item.name)}</b>
                  <p class="muted">${escapeHtml(detailLine(item))}</p>
                </div>
                <div class="breakdown-line__price">
                  <b class="${item.complimentary || item.price === 0 ? "text-primary" : ""}">${item.complimentary || item.price === 0 ? "₹0 (FREE)" : rupee(item.price)}</b>
                  ${item.mrp !== undefined && item.mrp !== item.price ? `<s class="muted">${rupee(item.mrp)}</s>` : ""}
                </div>
              </li>`;
            })
            .join("")}
        </ul>
      </section>
      ${paymentSummary(
        order,
        `<button type="button" class="btn btn-secondary" data-view="receipt" data-id="${escapeHtml(order.id)}">Get Invoice</button>
         <button type="button" class="btn btn-primary" data-reorder="${escapeHtml(order.id)}">Reorder All</button>`,
      )}
    </div>
  </article>`;
}

function orderDialog(order, view) {
  const title = view === "tracking" ? "Live tracking" : view === "receipt" ? "Receipt" : "Order details";
  const body =
    view === "tracking" && order.tracking
      ? `<ol class="timeline">${order.tracking
          .map(
            (stage) =>
              `<li class="is-${stage.state}"><b>${escapeHtml(stage.label)}</b>${stage.time ? `<span>${escapeHtml(formatTime(stage.time))}</span>` : ""}</li>`,
          )
          .join("")}</ol><p class="muted">ETA ${order.delivery.estimatedTime ? escapeHtml(formatEta(order.delivery.estimatedTime)) : "—"}</p>`
      : view === "receipt"
        ? `<dl class="info-list"><div><dt>Subtotal</dt><dd>${rupee(order.payment.subtotal)}</dd></div><div><dt>Farm discount</dt><dd>-${rupee(order.payment.farmDiscount)}</dd></div><div><dt>Slot fee</dt><dd>${rupee(order.payment.slotFee)}</dd></div><div><dt>Bag deposit</dt><dd>${rupee(order.payment.bagDeposit)}</dd></div><div><dt>Total</dt><dd>${rupee(receiptTotal(order.payment))}</dd></div></dl><p class="muted">${escapeHtml(order.payment.method)}${order.payment.statusLabel ? ` • ${escapeHtml(order.payment.statusLabel)}` : ""}</p>${order.payment.reference ? `<p class="muted">${escapeHtml(order.payment.reference)}</p>` : ""}`
        : `<p>${escapeHtml(order.delivery.recipient)} • ${escapeHtml(order.delivery.address)}, ${escapeHtml(order.delivery.pin)}</p><ul>${order.items.map((item) => `<li>${escapeHtml(item.name)} — ${escapeHtml(item.quantityLabel)} — ${item.price === 0 ? "FREE" : rupee(item.price)}</li>`).join("")}</ul>`;
  return `<div class="dialog"><button type="button" class="dialog__overlay" data-close aria-label="Close"></button><div class="dialog__panel dialog__panel--wide" role="dialog" aria-modal="true" aria-labelledby="order-dialog-title"><button type="button" class="dialog__close" data-close aria-label="Close">${icon("x", "icon-4")}</button><h2 class="dialog__title" id="order-dialog-title">${title} • #${escapeHtml(order.id)}</h2>${body}</div></div>`;
}

function rateDialog(order) {
  const current = ratings[order.id] ?? order.rating ?? 0;
  return `<div class="dialog"><button type="button" class="dialog__overlay" data-close aria-label="Close"></button><div class="dialog__panel" role="dialog" aria-modal="true" aria-labelledby="rate-title"><h2 class="dialog__title" id="rate-title">Rate produce from #${escapeHtml(order.id)}</h2><div class="rate-stars">${[1, 2, 3, 4, 5].map((n) => `<button type="button" data-star="${n}" aria-label="${n} star${n === 1 ? "" : "s"}" aria-pressed="${n <= current}">${icon("star", n <= current ? "icon-5 icon-fill" : "icon-5")}</button>`).join("")}</div><div class="dialog__footer"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="button" class="btn btn-primary" data-save-rating>Save rating</button></div></div></div>`;
}

function find(id) {
  return getOrders().find((order) => order.id === id);
}

function init() {
  mountChrome({ home: false });
  render();
  const main = document.getElementById("main");
  main.addEventListener("click", (event) => {
    const next = event.target.closest("[data-filter]");
    if (next) {
      filter = next.dataset.filter;
      render();
      return;
    }
    if (event.target.closest("[data-clear]")) {
      filter = "all";
      query = "";
      render();
      return;
    }
    if (event.target.closest("[data-dismiss]")) {
      notice = null;
      render();
      return;
    }
    const view = event.target.closest("[data-view]");
    if (view) {
      dialog = { order: find(view.dataset.id), view: view.dataset.view };
      render();
      return;
    }
    const rate = event.target.closest("[data-rate]");
    if (rate) {
      ratingOrder = find(rate.dataset.rate);
      render();
      return;
    }
    const star = event.target.closest("[data-star]");
    if (star && ratingOrder) {
      ratings[ratingOrder.id] = Number(star.dataset.star);
      render();
      return;
    }
    if (event.target.closest("[data-save-rating]")) {
      ratingOrder = null;
      notice = { tone: "success", title: "Thanks for the rating:", body: "It is saved in this browser tab only." };
      render();
      return;
    }
    if (event.target.closest("[data-close]")) {
      dialog = null;
      ratingOrder = null;
      render();
      return;
    }
    const again = event.target.closest("[data-reorder]");
    if (again) {
      const order = find(again.dataset.reorder);
      const plan = reorder(order);
      const skippedText = plan.skipped.length
        ? ` ${plan.skipped.join(", ")} ${plan.skipped.length === 1 ? "isn't" : "aren't"} available to reorder.`
        : "";
      notice = plan.lines.length
        ? { tone: "success", title: "Added to your basket:", body: `${plan.lines.length} ${plan.lines.length === 1 ? "item" : "items"} from #${order.id}.${skippedText}` }
        : { tone: "info", title: "Nothing to reorder:", body: `None of the items in #${order.id} are available right now.` };
      render();
    }
  });
  main.addEventListener("input", (event) => {
    if (event.target.matches('input[type="search"]')) {
      query = event.target.value;
      render();
      const field = document.querySelector('input[type="search"]');
      if (field) {
        field.focus();
        field.setSelectionRange(field.value.length, field.value.length);
      }
    }
  });
}

init();
