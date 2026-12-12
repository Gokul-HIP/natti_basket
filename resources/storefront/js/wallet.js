/**
 * Demo wallet. Same localStorage key as the React site.
 * The first visit seeds the design ledger (balance ₹450, cashback ₹250).
 * Checkout does not debit this balance. Nothing is a real payment.
 */

import { KEYS, notifyStore, readJson, writeJson } from "./store.js";

export const cashbackOffers = [
  { id: "harvest-5", title: "Harvest Offer", badge: "5% OFF", badgeTone: "green", description: "Get 5% Cashback on orders above ₹500. Maximum cashback ₹50.", validUntil: "31 Dec 2026" },
  { id: "welcome-100", title: "Welcome Reward", badge: "₹100", badgeTone: "amber", description: "Get ₹100 Cashback on your first order above ₹1,000.", validUntil: "31 Dec 2026" },
  { id: "farm-picks-2", title: "Farm Picks", badge: "2% BACK", badgeTone: "teal", description: "Get 2% Cashback on selected farm-fresh products.", validUntil: "31 Dec 2026" },
];

export const howCashbackWorks = [
  { id: "shop", title: "Shop", description: "Purchase eligible farm-fresh products." },
  { id: "earn", title: "Earn", description: "Receive cashback when your order meets the offer conditions." },
  { id: "redeem", title: "Redeem", description: "Use your available wallet balance on eligible future purchases." },
];

export function createDemoWalletTransactions() {
  return [
    { id: "txn-nb1025", description: "Cashback on Order #NB1025", reference: "NB1025", detail: "Harvest Reward", date: "2026-12-08", amount: 50, status: "credited", kind: "cashback" },
    { id: "txn-nb1024", description: "Order Payment #NB1024", reference: "NB1024", detail: "Wallet Redemption", date: "2026-12-06", amount: -350, status: "debited", kind: "redemption" },
    { id: "txn-welcome", description: "Welcome Cashback", reference: "WELCOME", detail: "New Member Bonus", date: "2026-12-02", amount: 100, status: "credited", kind: "cashback" },
    { id: "txn-nb1020", description: "Cashback on Order #NB1020", reference: "NB1020", detail: "Harvest Reward", date: "2026-11-29", amount: 25, status: "credited", kind: "cashback" },
    { id: "txn-loyalty", description: "Farm Loyalty Cashback", reference: "LOYALTY", detail: "Seasonal Bonus", date: "2026-11-15", amount: 75, status: "credited", kind: "cashback" },
    { id: "txn-opening", description: "Farmstead Opening Credit", reference: "OPENING", detail: "Demo Wallet Credit", date: "2026-11-01", amount: 550, status: "credited", kind: "credit" },
  ];
}

function toTransaction(value) {
  if (!value || typeof value !== "object") return null;
  const status = value.status === "credited" || value.status === "debited" ? value.status : null;
  const kind = ["cashback", "redemption", "credit"].includes(value.kind) ? value.kind : null;
  if (!status || !kind) return null;
  if (["id", "description", "reference", "detail", "date"].some((key) => typeof value[key] !== "string")) return null;
  if (typeof value.amount !== "number" || !Number.isFinite(value.amount) || value.amount === 0) return null;
  return { id: value.id, description: value.description, reference: value.reference, detail: value.detail, date: value.date, amount: value.amount, status, kind };
}

function readStored() {
  const data = readJson(KEYS.wallet);
  if (!data) return null;
  if (data.version !== 1 || !Array.isArray(data.transactions)) return [];
  const seen = new Set();
  const out = [];
  for (const item of data.transactions) {
    const txn = toTransaction(item);
    if (txn && !seen.has(txn.id)) {
      seen.add(txn.id);
      out.push(txn);
    }
  }
  return out;
}

export function getTransactions() {
  const stored = readStored();
  if (stored === null) {
    const transactions = createDemoWalletTransactions();
    writeJson(KEYS.wallet, { version: 1, transactions });
    return transactions;
  }
  return stored;
}

export function summarizeWallet(transactions = getTransactions()) {
  let totalCredits = 0;
  let totalDebits = 0;
  let cashbackEarned = 0;
  for (const txn of transactions) {
    if (txn.amount > 0) {
      totalCredits += txn.amount;
      if (txn.kind === "cashback") cashbackEarned += txn.amount;
    } else if (txn.amount < 0) totalDebits += Math.abs(txn.amount);
  }
  return { balance: Math.max(0, totalCredits - totalDebits), cashbackEarned, totalCredits };
}

export function sortTransactionsNewestFirst(transactions) {
  return [...transactions].sort((a, b) => (a.date === b.date ? b.id.localeCompare(a.id) : a.date < b.date ? 1 : -1));
}
