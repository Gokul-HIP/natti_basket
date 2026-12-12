import { formatDate, formatWalletAmount, formatWalletBalance } from "../format.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import {
  cashbackOffers,
  getTransactions,
  howCashbackWorks,
  sortTransactionsNewestFirst,
  summarizeWallet,
} from "../wallet.js";

const RECENT_LIMIT = 4;
let showAllTransactions = false;

const offerIcons = {
  green: "percent",
  amber: "medal",
  teal: "tractor",
};

const stepIcons = {
  shop: "shopping-basket",
  earn: "banknote",
  redeem: "wallet",
};

function statusBadge(status) {
  const label = status === "credited" ? "Credited" : "Debited";
  const tone = status === "credited" ? "is-credited" : "is-debited";
  return `<span class="status-pill ${tone}">${label}</span>`;
}

function transactionRows(transactions) {
  return transactions
    .map(
      (txn) => `<tr data-testid="wallet-txn-${txn.id}">
      <td>
        <p class="txn-title">${txn.description}</p>
        <p class="txn-meta">Ref: #${txn.reference} • ${txn.detail}</p>
      </td>
      <td class="txn-date">${formatDate(txn.date)}</td>
      <td class="txn-amount ${txn.amount >= 0 ? "text-primary" : ""}">${formatWalletAmount(txn.amount)}</td>
      <td>${statusBadge(txn.status)}</td>
    </tr>`,
    )
    .join("");
}

function transactionCards(transactions) {
  return transactions
    .map(
      (txn) => `<li class="txn-card" data-testid="wallet-txn-mobile-${txn.id}">
      <div class="txn-card__row">
        <div class="min-0">
          <p class="txn-title">${txn.description}</p>
          <p class="txn-meta">Ref: #${txn.reference} • ${txn.detail}</p>
          <p class="txn-date">${formatDate(txn.date)}</p>
        </div>
        <div class="txn-card__aside">
          <p class="txn-amount ${txn.amount >= 0 ? "text-primary" : ""}">${formatWalletAmount(txn.amount)}</p>
          ${statusBadge(txn.status)}
        </div>
      </div>
    </li>`,
    )
    .join("");
}

function balanceCard(summary) {
  return `<section class="wallet-balance" aria-labelledby="wallet-balance-heading" data-testid="wallet-balance-card">
    <div class="wallet-balance__glow wallet-balance__glow--a" aria-hidden="true"></div>
    <div class="wallet-balance__glow wallet-balance__glow--b" aria-hidden="true"></div>
    <div class="wallet-balance__inner">
      <div class="wallet-balance__main">
        <span class="wallet-balance__badge">${icon("sprout", "icon-sm")} Naati Farmstead Rewards</span>
        <h2 id="wallet-balance-heading" class="wallet-balance__amount">Wallet Balance: ${formatWalletBalance(summary.balance)}</h2>
        <p class="wallet-balance__hint">Your rewards and cashback, ready to use.</p>
      </div>
      <div class="wallet-balance__stats">
        <div class="wallet-stat">
          <p class="wallet-stat__label">Cashback earned</p>
          <p class="wallet-stat__value" data-testid="wallet-cashback-earned">${formatWalletBalance(summary.cashbackEarned)}</p>
        </div>
        <div class="wallet-stat">
          <p class="wallet-stat__label">Total wallet credits</p>
          <p class="wallet-stat__value" data-testid="wallet-total-credits">${formatWalletBalance(summary.totalCredits)}</p>
        </div>
      </div>
    </div>
  </section>`;
}

function offersSection() {
  const cards = cashbackOffers
    .map((offer) => {
      const iconName = offerIcons[offer.badgeTone] || "percent";
      return `<article class="offer-card tone-${offer.badgeTone}" data-testid="cashback-offer-${offer.id}">
        <span class="offer-card__badge">${icon(iconName, "icon-sm")} ${offer.badge}</span>
        <h3>${offer.title}</h3>
        <p>${offer.description}</p>
        <p class="offer-card__valid">Valid till ${offer.validUntil}</p>
        <a class="offer-card__link" href="/#products">Shop Now ${icon("arrow-right", "icon-4")}</a>
      </article>`;
    })
    .join("");
  return `<section class="section-block" aria-labelledby="cashback-offers-heading">
    <h2 id="cashback-offers-heading" class="section-title">Earn More Cashback</h2>
    <div class="offer-grid">${cards}</div>
  </section>`;
}

function transactionsSection(transactions) {
  const sorted = sortTransactionsNewestFirst(transactions);
  const visible = showAllTransactions ? sorted : sorted.slice(0, RECENT_LIMIT);
  const hasMore = sorted.length > RECENT_LIMIT;
  const toggle = hasMore
    ? `<button type="button" class="text-link view-all" data-toggle-txns>
        ${showAllTransactions ? "Show Recent" : "View All Transactions"} ${icon("arrow-right", "icon-4")}
      </button>`
    : "";

  if (sorted.length === 0) {
    return `<section class="section-block" aria-labelledby="wallet-txns-heading">
      <h2 id="wallet-txns-heading" class="section-title">Recent Transactions</h2>
      <p class="dashed-empty" data-testid="wallet-txns-empty">No wallet transactions yet. Cashback from eligible orders will appear here.</p>
    </section>`;
  }

  return `<section class="section-block" aria-labelledby="wallet-txns-heading">
    <div class="section-head">
      <h2 id="wallet-txns-heading" class="section-title">Recent Transactions</h2>
      ${toggle}
    </div>
    <div class="table-wrap table-wrap--desktop">
      <table class="data-table data-table--card">
        <thead>
          <tr><th>Description</th><th>Date</th><th>Amount</th><th>Status</th></tr>
        </thead>
        <tbody>${transactionRows(visible)}</tbody>
      </table>
    </div>
    <ul class="txn-list">${transactionCards(visible)}</ul>
  </section>`;
}

function howItWorksSection() {
  const steps = howCashbackWorks
    .map((step) => {
      const iconName = stepIcons[step.id] || "wallet";
      return `<article class="step-card">
        <span class="step-card__icon">${icon(iconName, "icon-5")}</span>
        <h3>${step.title}</h3>
        <p>${step.description}</p>
      </article>`;
    })
    .join("");
  return `<section class="section-block section-block--last" aria-labelledby="how-cashback-heading">
    <h2 id="how-cashback-heading" class="section-title">How Cashback Works</h2>
    <p class="section-lede">Simple, transparent rewards on every eligible farm-to-table basket.</p>
    <div class="step-grid">${steps}</div>
  </section>`;
}

function emptyState() {
  return `<section class="empty empty--wallet" data-testid="wallet-empty">
    <span class="empty-icon empty-icon--lg">${icon("wallet", "icon-8")}</span>
    <h2>Your wallet is waiting!</h2>
    <p>Start shopping and earn cashback on eligible orders.</p>
    <a class="btn btn-primary" href="/#products">Explore Products ${icon("arrow-right", "icon-4")}</a>
  </section>`;
}

function render() {
  const transactions = getTransactions();
  const summary = summarizeWallet(transactions);
  const empty = transactions.length === 0;
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap page-pad">
    <nav class="crumbs" aria-label="Breadcrumb">
      <a href="/">Home</a>${icon("chevron-right", "icon-3")}
      <a href="/profile">My Account</a>${icon("chevron-right", "icon-3")}
      <span>My Wallet</span>
    </nav>
    <div class="page-intro">
      <h1 class="display-title">My Wallet</h1>
      <p class="lede">Manage your wallet balance and enjoy rewards on your purchases.</p>
    </div>
    ${empty ? emptyState() : balanceCard(summary)}
    ${offersSection()}
    ${empty ? "" : transactionsSection(transactions)}
    ${howItWorksSection()}
  </div>`;
  fillIcons(main);
}

function init() {
  mountChrome({ home: false });
  render();
  document.getElementById("main").addEventListener("click", (event) => {
    if (event.target.closest("[data-toggle-txns]")) {
      showAllTransactions = !showAllTransactions;
      render();
    }
  });
}

init();
