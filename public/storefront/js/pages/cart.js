import {
  addToCart,
  cartLines,
  getCart,
  giftProgress,
  gifts,
  GIFT_PREFIX,
  isUnlocked,
  lastMinuteProducts,
  minimumOrderRupees,
  nextGift,
  pruneLockedGifts,
  removeFromCart,
  setQty,
  summarize,
} from "../cart.js";
import { escapeHtml } from "../data/products.js";
import { rupee } from "../format.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { subscribeStore } from "../store.js";

const HERO = "/storefront/assets/images/hero-basket.jpg";

function render() {
  pruneLockedGifts();
  const cart = getCart();
  const lines = cartLines(cart);
  const summary = summarize(lines);
  const itemCount = lines.reduce((sum, line) => sum + line.qty, 0);
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap page-pad">
    <div class="page-head">
      <div>
        <p class="eyebrow eyebrow--primary">Farm-to-kitchen order</p>
        <h1 class="display-title">My Basket</h1>
      </div>
      ${itemCount > 0 ? `<span class="count-chip">${icon("check-circle-2", "icon-4 icon-fill")} ${itemCount} ${itemCount === 1 ? "item" : "items"} harvested this morning</span>` : ""}
    </div>
    ${lines.length === 0 ? emptyBasket() : filled(lines, summary, cart)}
  </div>`;
  fillIcons(main);
}

function emptyBasket() {
  const suggestions = lastMinuteProducts({});
  return `<section class="empty">
    <span class="empty-icon">${icon("shopping-bag", "icon-5")}</span>
    <h2>Your basket is empty</h2>
    <p>Looks like you haven't added any farm-fresh produce yet. Explore today's harvest to fill your basket.</p>
    <a class="btn btn-primary" href="/">Browse Fresh Produce</a>
  </section>${suggestions.length ? `<div class="cart-layout"><div class="stack">${lastMinute({})}</div></div>` : ""}`;
}

function filled(lines, summary, cart) {
  return `<div class="cart-layout">
    <div class="stack">${lines.map((line) => lineCard(line)).join("")}</div>
    <aside class="summary-card" data-testid="order-summary">
      <h2>Order Summary</h2>
      <dl class="summary-rows">
        <div><dt>Subtotal</dt><dd>${rupee(summary.subtotal)}</dd></div>
        <div><dt>Delivery Charges</dt><dd class="${summary.deliveryIsFree || (summary.deliveryConfigured && summary.delivery === 0) ? "text-primary" : ""}" data-testid="cart-delivery-charge">${summary.deliveryIsFree || (summary.deliveryConfigured && summary.delivery === 0) ? "Free" : summary.deliveryConfigured ? rupee(summary.delivery) : escapeHtml(summary.deliveryLabel || "At checkout")}</dd></div>
        <div><dt>Farm-Direct Discount</dt><dd class="text-primary">-${rupee(summary.discount)}</dd></div>
      </dl>
      ${summary.belowMinimum ? `<div class="min-note">${icon("info", "icon-4 icon-fill")}<div><b>Minimum Order: ${rupee(minimumOrderRupees())}</b><p>Add ${rupee(summary.remaining)} more to place your farm order.</p></div></div>` : ""}
      <div class="summary-total" data-testid="cart-total-payable"><span>Total Amount</span><b>${rupee(summary.total)}</b></div>
      <a class="btn btn-primary btn-block${summary.belowMinimum ? " is-disabled" : ""}" href="/checkout" ${summary.belowMinimum ? 'aria-disabled="true"' : ""}>Proceed to Checkout ${icon("arrow-right", "icon-4")}</a>
      <a class="continue-link" href="/">${icon("arrow-left", "icon-3")} Continue Shopping</a>
      <div class="summary-trust"><span>${icon("check", "icon-3")} Morning Harvested</span><span>${icon("check", "icon-3")} Zero Chemical Residue</span></div>
    </aside>
    <div class="stack">${giftsHtml(summary.subtotal, cart)}${lastMinute(cart)}</div>
  </div>`;
}

function lineCard(line) {
  const tag = line.product?.tag ?? "Weekly Basket";
  const unit = line.product ? line.pack : "basket";
  return `<article class="cart-line">
    <img src="${escapeHtml(line.product?.img ?? HERO)}" alt="${escapeHtml(line.name)}" width="96" height="96" loading="lazy">
    <div class="cart-line__copy"><span class="mini-tag">${escapeHtml(tag)}</span><h3 class="cart-line__name">${escapeHtml(line.name)}</h3><p class="cart-line__pack">${escapeHtml(line.pack)} • ${rupee(line.unitPrice)} / ${escapeHtml(unit)}</p></div>
    <div class="cart-line__controls">
      <div class="inline-stepper">
        <button type="button" aria-label="Decrease ${escapeHtml(line.name)}" data-delta="-1" data-key="${escapeHtml(line.key)}" ${line.qty <= 1 ? "disabled" : ""}>${icon("minus", "icon-3")}</button>
        <span>${line.qty}</span>
        <button type="button" aria-label="Increase ${escapeHtml(line.name)}" data-delta="1" data-key="${escapeHtml(line.key)}">${icon("plus", "icon-3")}</button>
      </div>
      <b class="cart-line__total">${rupee(line.unitPrice * line.qty)}</b>
      <button type="button" class="icon-btn" aria-label="Remove ${escapeHtml(line.name)}" data-remove="${escapeHtml(line.key)}">${icon("trash-2", "icon-4")}</button>
    </div>
  </article>`;
}

function giftsHtml(subtotal, cart) {
  const next = nextGift(subtotal);
  const unlockedCount = gifts.filter((gift) => isUnlocked(gift, subtotal)).length;
  const msg = next
    ? `${unlockedCount ? `You unlocked Gift #${unlockedCount}! ` : ""}Add ${rupee(next.threshold - subtotal)} more for Gift #${gifts.indexOf(next) + 1}`
    : "You unlocked every gift!";
  return `<section class="gift-panel">
    <div class="gift-head">
      <div class="gift-head__copy"><h2>${icon("gift", "icon-5")} Free Gifts for You <span>Spend &amp; Unlock</span></h2><p class="gift-head__lede">Add fresh native veggies to your basket and unlock authentic farm rewards!</p></div>
      <p class="gift-msg"><span></span>${escapeHtml(msg)}</p>
    </div>
    <div class="gift-track" style="--progress:${giftProgress(subtotal)}%">
      <ol>${gifts.map((gift, index) => {
        const done = isUnlocked(gift, subtotal);
        const current = gift === next;
        const align = index === 0 ? "start" : index === gifts.length - 1 ? "end" : "center";
        return `<li class="align-${align}"><span class="gift-node ${done ? "is-done" : current ? "is-current" : ""}">${done ? icon("check", "icon-4") : icon("lock", "icon-4")}</span><b>${rupee(gift.threshold)}</b><span>${done ? `${escapeHtml(gift.step)} Unlocked` : escapeHtml(gift.step)}</span></li>`;
      }).join("")}</ol>
    </div>
    <div class="gift-grid">${gifts.map((gift) => giftCard(gift, subtotal, cart)).join("")}</div>
  </section>`;
}

function giftCard(gift, subtotal, cart) {
  const unlocked = isUnlocked(gift, subtotal);
  const claimed = Boolean(cart[GIFT_PREFIX + gift.id]);
  return `<article class="gift-card${unlocked ? " is-open" : ""}">
    <div class="gift-card__media"><img src="${escapeHtml(gift.img)}" alt="${escapeHtml(gift.name)}" class="${unlocked ? "" : "is-muted"}"><span>${unlocked ? `<i></i> ${claimed ? "Claimed" : "Unlocked"}` : `${icon("lock", "icon-3")} Locked • Add ${rupee(gift.threshold - subtotal)} more`}</span></div>
    <h3>${escapeHtml(gift.name)}</h3>
    <p class="muted">${escapeHtml(gift.desc)}</p>
    <p><s class="muted">${rupee(gift.mrp)}</s> <b class="${unlocked ? "text-primary" : ""}">${unlocked ? "FREE (₹0)" : `FREE at ${rupee(gift.threshold)}`}</b></p>
    ${unlocked ? `<button type="button" data-claim="${escapeHtml(gift.id)}" ${claimed ? "disabled" : ""}>${claimed ? `${icon("check", "icon-3")} Added to Basket` : `Claim Gift ${icon("plus", "icon-3")}`}</button>` : `<button type="button" disabled>Unlock at ${rupee(gift.threshold)}</button>`}
  </article>`;
}

function lastMinute(cart) {
  const suggestions = lastMinuteProducts(cart);
  if (suggestions.length === 0) return "";
  return `<section class="last-minute" aria-labelledby="last-minute-heading" data-testid="last-minute-additions">
    <h2 id="last-minute-heading">Last Minute Additions</h2>
    <p class="last-minute__lede">Fresh picks to complete today's basket before checkout.</p>
    <ul>${suggestions.map((product) => `<li data-testid="last-minute-card-${escapeHtml(product.id)}">
      <a class="lm-photo" href="/product?id=${encodeURIComponent(product.id)}"><img src="${escapeHtml(product.img)}" alt="${escapeHtml(product.name)}" loading="lazy"></a>
      <h3><a href="/product?id=${encodeURIComponent(product.id)}">${escapeHtml(product.name)}</a></h3>
      ${product.blurb ? `<p class="lm-blurb">${escapeHtml(product.blurb)}</p>` : ""}
      <div class="lm-buy"><div class="lm-price"><b>${rupee(product.price)}</b><span>/${escapeHtml(product.unit)}</span>${product.mrp ? `<p class="lm-mrp">${rupee(product.mrp)}</p>` : ""}</div>
      <button type="button" aria-label="Add ${escapeHtml(product.name)} to basket" data-suggest="${escapeHtml(product.name)}">Add ${icon("plus", "icon-3")}</button></div>
    </li>`).join("")}</ul>
  </section>`;
}

function init() {
  mountChrome({ home: false });
  const main = document.getElementById("main");
  if (!main || main.dataset.cartMode === "server") {
    return;
  }
  render();
  main.addEventListener("click", (event) => {
    const delta = event.target.closest("[data-delta]");
    const remove = event.target.closest("[data-remove]");
    const claim = event.target.closest("[data-claim]");
    const suggest = event.target.closest("[data-suggest]");
    const blocked = event.target.closest("a.is-disabled");
    if (blocked) event.preventDefault();
    if (delta) {
      if (delta.disabled) {
        return;
      }
      event.preventDefault();
      addToCart(delta.dataset.key, Number(delta.dataset.delta));
      return;
    }
    if (remove) {
      event.preventDefault();
      removeFromCart(remove.dataset.remove);
      return;
    }
    if (claim) {
      setQty(GIFT_PREFIX + claim.dataset.claim, 1);
      return;
    }
    if (suggest) addToCart(suggest.dataset.suggest, 1);
  });
  subscribeStore(render);
}

init();

