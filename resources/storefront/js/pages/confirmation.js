import { escapeHtml } from "../data/products.js";
import { formatDate, formatPlaced, rupee } from "../format.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { findOrderById, itemImage } from "../orders.js";

const orderId = new URLSearchParams(window.location.search).get("id") || "";

function render() {
  const order = orderId ? findOrderById(orderId) : null;
  if (order) document.title = `Order #${order.id} Received — ${(window.NAATI_BRAND?.name || "Naati Fresh")}`;
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap page-pad">${order ? confirmation(order) : missing()}</div>`;
  fillIcons(main);
}

function missing() {
  return `<section class="empty empty--confirm" data-testid="confirm-missing">
    <span class="empty-icon empty-icon--lg">${icon("package-search", "icon-5")}</span>
    <h1 class="display-title">Order not found</h1>
    <p>We couldn't find order #${escapeHtml(orderId || "—")} in this browser.</p>
    <div class="form-actions">
      <a class="btn btn-primary" href="/orders">${icon("package-check", "icon-4")} View My Orders</a>
      <a class="btn btn-outline" href="/">${icon("shopping-bag", "icon-4")} Continue Shopping</a>
    </div>
  </section>`;
}

function paymentStatusLabel(order, unpaid, paid, cod) {
  if (order.payment.statusLabel) return order.payment.statusLabel;
  if (paid) return "Paid";
  if (cod) return "Payment Due on Delivery";
  if (unpaid) return "Awaiting payment";
  return "Simulated Payment Confirmed (Demo)";
}

function confirmation(order) {
  const unpaid = order.payment.status === "awaiting_payment" || order.payment.status === "failed";
  const paid = order.payment.status === "paid";
  const cod = order.payment.status === "pending_cod" || order.payment.method === "Cash on Delivery";
  let note = "";
  if (unpaid) {
    note = `<strong>Payment pending:</strong> ${rupee(order.payment.total)} is yet to be paid. No payment has been collected for this order.`;
  } else if (paid) {
    note = `<strong>Payment received:</strong> ${rupee(order.payment.total)} has been paid.`;
  } else if (cod) {
    note = `<strong>Cash on Delivery selected:</strong> Payment of <strong>${rupee(order.payment.total)}</strong> will be due on delivery at your doorstep.`;
  } else {
    note = `<strong>Demo payment simulation:</strong> Payment confirmation via <strong>${escapeHtml(order.payment.method)}</strong> is simulated in this demo application. No real financial transaction was processed.`;
  }
  const delivery = order.delivery;
  const deliveryDate = delivery.deliveryDate ? formatDate(delivery.deliveryDate) : formatDate(order.placedDate);
  const linesLabel = `${order.items.length} ${order.items.length === 1 ? "line" : "lines"}`;

  return `<div class="confirm">
    <section class="plain-card confirm-hero">
      <span class="confirm-hero__icon">${icon("check-circle-2", "icon-8")}</span>
      <p class="eyebrow eyebrow--primary">${unpaid ? "Order Received" : "Order Confirmed"} • #${escapeHtml(order.id)}</p>
      <h1>${unpaid ? "We've Received Your Order" : "Your Order Has Been Placed!"}</h1>
      <p class="muted">Placed on ${escapeHtml(formatPlaced(order))}. Our partner farmers will harvest your basket fresh at dawn.</p>
      <p class="status-note confirm-note" role="status">${icon("info", "icon-4")} <span>${note}</span></p>
      <div class="form-actions">
        <a class="btn btn-primary" href="/orders">${icon("package-check", "icon-4")} View My Orders</a>
        <a class="btn btn-outline" href="/">${icon("shopping-bag", "icon-4")} Continue Shopping</a>
      </div>
    </section>

    <div class="confirm-grid">
      <section class="plain-card">
        <h2>${icon("map-pin", "icon-4 text-primary")} Delivery Address</h2>
        <p class="confirm-strong">${escapeHtml(delivery.recipient)}</p>
        ${delivery.mobile ? `<p class="muted confirm-mobile">${escapeHtml(delivery.mobile)}</p>` : ""}
        <p class="muted">${escapeHtml(delivery.address)} — ${escapeHtml(delivery.pin)}</p>
        ${
          delivery.instructions
            ? `<p class="confirm-instructions"><strong>Delivery instructions:</strong> ${escapeHtml(delivery.instructions)}</p>`
            : ""
        }
      </section>
      <section class="plain-card">
        <h2>${icon("calendar-clock", "icon-4 text-primary")} Schedule &amp; Payment</h2>
        <dl class="confirm-dl">
          <div><dt>Delivery Date</dt><dd>${escapeHtml(deliveryDate)}</dd></div>
          ${
            delivery.deliverySlot
              ? `<div><dt>Time Slot</dt><dd>${escapeHtml(delivery.deliverySlot)}</dd></div>`
              : ""
          }
          <div><dt>${icon("credit-card", "icon-sm text-primary")} Payment Method</dt><dd>${escapeHtml(order.payment.method)}</dd></div>
          <div><dt>Payment Status</dt><dd class="text-primary confirm-status">${escapeHtml(paymentStatusLabel(order, unpaid, paid, cod))}</dd></div>
        </dl>
      </section>
    </div>

    <section class="plain-card">
      <div class="card-head">
        <h2>Ordered Produce</h2>
        <span class="muted">${linesLabel}</span>
      </div>
      <ul class="confirm-items">
        ${order.items
          .map(
            (item) => `<li>
            <img src="${escapeHtml(itemImage(item))}" alt="${escapeHtml(item.name)}" width="48" height="48">
            <div class="min-0">
              <b>${escapeHtml(item.name)}</b>
              <span class="muted">${escapeHtml(item.quantityLabel)}${item.origin ? ` • ${escapeHtml(item.origin)}` : ""}</span>
            </div>
            <span class="${item.complimentary || item.price === 0 ? "text-primary" : ""}">${
              item.complimentary || item.price === 0 ? "FREE" : rupee(item.price)
            }</span>
          </li>`,
          )
          .join("")}
      </ul>
      <dl class="summary-rows confirm-summary">
        <div><dt>Item Subtotal</dt><dd>${rupee(order.payment.subtotal)}</dd></div>
        <div class="text-primary"><dt>Farm-Direct Discount</dt><dd>-${rupee(order.payment.farmDiscount)}</dd></div>
        <div><dt>Farm Packaging</dt><dd class="text-primary">Free</dd></div>
        <div><dt>Delivery Fee</dt><dd class="text-primary">${order.payment.slotFee === 0 ? "Free" : rupee(order.payment.slotFee)}</dd></div>
        <div class="confirm-summary__total"><dt>Grand Total</dt><dd>${rupee(order.payment.total)}</dd></div>
      </dl>
    </section>
  </div>`;
}

mountChrome({ home: false });
render();
