import { formatDate } from "../format.js";
import { icon } from "../icons.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import {
  FRIEND_REWARD_RUPEES,
  REFERRER_REWARD_RUPEES,
  buildDemoReferralUrl,
  buildReferralInviteMessage,
  formatReferralReward,
  getReferral,
  referralHowItWorks,
  referralStatusLabel,
  referralTerms,
  sortReferralsNewestFirst,
} from "../referral.js";
import { copyText, toast } from "../ui.js";

const RECENT_LIMIT = 3;
let showAllReferrals = false;
let termsExpanded = false;
let copiedCode = false;
let copiedLink = false;
let copyCodeTimer = 0;
let copyLinkTimer = 0;

const stepIcons = {
  invite: "send",
  order: "shopping-bag",
  rewards: "carrot",
};

const statCards = [
  { key: "invitationsSent", label: "Total Invitations Sent", icon: "mail", accent: false },
  { key: "friendsJoined", label: "Friends Joined", icon: "user-plus", accent: false },
  { key: "successfulReferrals", label: "Successful Referrals", icon: "check-circle-2", accent: false },
  { key: "cashbackEarned", label: "Total Cashback Earned", icon: "wallet", accent: true },
];

function statusBadge(status) {
  const label = referralStatusLabel[status] || status;
  return `<span class="status-pill status-pill--${status}">${label}</span>`;
}

function banner() {
  return `<section class="referral-banner" aria-labelledby="referral-banner-heading">
    <div class="referral-banner__copy">
      <p class="eyebrow eyebrow--primary">Refer &amp; Earn Program</p>
      <h2 id="referral-banner-heading">Good Food Is Better When Shared!</h2>
      <p>Invite your friends to ${(window.NAATI_BRAND?.name || "Naati Fresh")}. When they place their first eligible order, you both get rewarded!</p>
      <div class="reward-pair">
        <div class="reward-pair__card reward-pair__card--you">
          <span class="reward-pair__icon">${icon("wallet", "icon-5")}</span>
          <p>You Earn ₹${REFERRER_REWARD_RUPEES} Cashback</p>
        </div>
        <div class="reward-pair__card reward-pair__card--friend">
          <span class="reward-pair__icon">${icon("gift", "icon-5")}</span>
          <p>Friend Gets ₹${FRIEND_REWARD_RUPEES} Off First Order</p>
        </div>
      </div>
    </div>
    <div class="referral-banner__media">
      <img src="/storefront/assets/images/hero-basket.jpg" alt="Friends sharing a farm-fresh vegetable basket">
    </div>
  </section>`;
}

function shareCards(data, message) {
  return `<div class="split-2 share-cards" id="share-cards">
    <section class="plain-card" aria-labelledby="referral-code-heading">
      <h2 id="referral-code-heading">Your Referral Code</h2>
      <p class="muted">Share your code with friends and earn rewards when they complete their first eligible purchase.</p>
      <div class="code-row">
        <code data-testid="referral-code">${data.code}</code>
        <button type="button" class="code-row__copy" data-copy="code">
          ${copiedCode ? icon("check", "icon-sm text-primary") : icon("copy", "icon-sm")}
          <span>${copiedCode ? "Copied" : "Copy"}</span>
        </button>
      </div>
      <button type="button" class="btn btn-primary btn-block" data-share>
        ${icon("share-2", "icon-4")} Share Invite
      </button>
    </section>
    <section class="plain-card" aria-labelledby="invite-friends-heading">
      <h2 id="invite-friends-heading">Invite Friends Easily</h2>
      <textarea readonly aria-label="Invitation message">${message}</textarea>
      <div class="share-actions">
        <button type="button" class="share-btn share-btn--wa" data-whatsapp>WhatsApp</button>
        <button type="button" class="share-btn" data-copy="link">
          ${copiedLink ? icon("check", "icon-sm") : icon("link-2", "icon-sm")}
          Copy Link
        </button>
        <button type="button" class="share-btn" data-share>
          ${icon("share-2", "icon-sm")} Share
        </button>
      </div>
    </section>
  </div>`;
}

function howItWorks() {
  const cards = referralHowItWorks
    .map((step) => {
      const iconName = stepIcons[step.id] || "send";
      return `<article class="step-card">
        <span class="step-card__badge">Step ${step.step}</span>
        <span class="step-card__icon">${icon(iconName, "icon-5")}</span>
        <h3>${step.title}</h3>
        <p>${step.description}</p>
      </article>`;
    })
    .join("");
  return `<section class="section-block" aria-labelledby="referral-how-heading">
    <h2 id="referral-how-heading" class="section-title">How It Works</h2>
    <p class="section-lede">Three simple steps to share fresh produce and earn cashback.</p>
    <div class="step-grid">${cards}</div>
  </section>`;
}

function statsSection(stats) {
  const cards = statCards
    .map(({ key, label, icon: iconName, accent }) => {
      const value =
        key === "cashbackEarned"
          ? `₹${Number(stats.cashbackEarned).toLocaleString("en-IN")}`
          : Number(stats[key]).toLocaleString("en-IN");
      return `<article class="stat-card${accent ? " is-accent" : ""}" data-testid="referral-stat-${key}">
        <span class="stat-card__icon">${icon(iconName, "icon-4")}</span>
        <p class="stat-card__label">${label}</p>
        <p class="stat-card__value${accent ? " text-primary" : ""}">${value}</p>
      </article>`;
    })
    .join("");
  return `<section class="section-block" aria-labelledby="referral-stats-heading">
    <h2 id="referral-stats-heading" class="section-title">Your Referral Activity</h2>
    <div class="stat-grid">${cards}</div>
  </section>`;
}

function historyRows(rows) {
  return rows
    .map(
      (row) => `<tr data-testid="referral-row-${row.id}">
      <td class="txn-title">${row.friendName}</td>
      <td class="txn-date">${formatDate(row.dateInvited)}</td>
      <td>${statusBadge(row.status)}</td>
      <td class="txn-amount">${formatReferralReward(row.rewardAmount)}</td>
    </tr>`,
    )
    .join("");
}

function historyCards(rows) {
  return rows
    .map(
      (row) => `<li class="txn-card" data-testid="referral-row-mobile-${row.id}">
      <div class="txn-card__row">
        <div>
          <p class="txn-title">${row.friendName}</p>
          <p class="txn-date">${formatDate(row.dateInvited)}</p>
        </div>
        <p class="txn-amount">${formatReferralReward(row.rewardAmount)}</p>
      </div>
      <div class="txn-card__badge">${statusBadge(row.status)}</div>
    </li>`,
    )
    .join("");
}

function historySection(data) {
  const sorted = sortReferralsNewestFirst(data.history);
  const visible = showAllReferrals ? sorted : sorted.slice(0, RECENT_LIMIT);
  const hasMore = sorted.length > RECENT_LIMIT;
  const toggle = hasMore
    ? `<button type="button" class="text-link view-all" data-toggle-referrals>
        ${showAllReferrals ? "Show Recent" : "View All Referrals"} ${icon("arrow-right", "icon-4")}
      </button>`
    : "";

  if (sorted.length === 0) {
    return `<section class="section-block" aria-labelledby="referral-history-heading">
      <h2 id="referral-history-heading" class="section-title">Recent Referrals</h2>
      <div class="dashed-empty" data-testid="referral-history-empty">
        <p>You haven&apos;t invited any friends yet. Share your code <span class="text-primary"><b>${data.code}</b></span> to start earning cashback!</p>
        <button type="button" class="text-link" data-scroll-share>Invite Now</button>
      </div>
    </section>`;
  }

  return `<section class="section-block" aria-labelledby="referral-history-heading">
    <div class="section-head">
      <h2 id="referral-history-heading" class="section-title">Recent Referrals</h2>
      ${toggle}
    </div>
    <div class="table-wrap table-wrap--desktop">
      <table class="data-table data-table--card">
        <thead>
          <tr><th>Friend</th><th>Date Invited</th><th>Status</th><th>Reward</th></tr>
        </thead>
        <tbody>${historyRows(visible)}</tbody>
      </table>
    </div>
    <ul class="txn-list">${historyCards(visible)}</ul>
  </section>`;
}

function termsSection() {
  const visible = termsExpanded ? referralTerms : referralTerms.slice(0, 3);
  return `<section class="plain-card terms-card" aria-labelledby="referral-terms-heading">
    <div class="section-head">
      <h2 id="referral-terms-heading">Referral Terms &amp; Conditions</h2>
      <button type="button" class="text-link" data-toggle-terms>
        ${termsExpanded ? "Show Less" : "View Full Terms"}
      </button>
    </div>
    <ul class="terms">${visible.map((term) => `<li>${term}</li>`).join("")}</ul>
  </section>`;
}

function render() {
  const data = getReferral();
  const message = buildReferralInviteMessage(data.code);
  const main = document.getElementById("main");
  main.innerHTML = `<div class="wrap page-pad">
    <nav class="crumbs" aria-label="Breadcrumb">
      <a href="/">Home</a>${icon("chevron-right", "icon-3")}
      <a href="/profile">My Account</a>${icon("chevron-right", "icon-3")}
      <span>Invite a Friend</span>
    </nav>
    <div class="page-intro">
      <h1 class="display-title">Invite Friends &amp; Earn Rewards</h1>
      <p class="lede">Share the goodness of farm-fresh products with your friends and earn rewards together.</p>
    </div>
    ${banner()}
    ${shareCards(data, message)}
    ${howItWorks()}
    ${statsSection(data.stats)}
    ${historySection(data)}
    <div class="section-block section-block--last">${termsSection()}</div>
  </div>`;
  fillIcons(main);
}

async function onClick(event) {
  const data = getReferral();
  const message = buildReferralInviteMessage(data.code);
  const url = buildDemoReferralUrl();

  if (event.target.closest("[data-toggle-referrals]")) {
    showAllReferrals = !showAllReferrals;
    render();
    return;
  }
  if (event.target.closest("[data-toggle-terms]")) {
    termsExpanded = !termsExpanded;
    render();
    return;
  }
  if (event.target.closest("[data-scroll-share]")) {
    document.getElementById("share-cards")?.scrollIntoView({ behavior: "smooth", block: "start" });
    return;
  }

  const copy = event.target.closest("[data-copy]");
  if (copy) {
    const kind = copy.dataset.copy;
    const text = kind === "code" ? data.code : kind === "link" ? url : message;
    const ok = await copyText(text);
    const label =
      kind === "code" ? "Referral code copied" : kind === "link" ? "Invite link copied" : "Invite message copied";
    toast(ok ? label : "Could not copy");
    if (ok && kind === "code") {
      copiedCode = true;
      window.clearTimeout(copyCodeTimer);
      copyCodeTimer = window.setTimeout(() => {
        copiedCode = false;
        render();
      }, 2000);
      render();
    }
    if (ok && kind === "link") {
      copiedLink = true;
      window.clearTimeout(copyLinkTimer);
      copyLinkTimer = window.setTimeout(() => {
        copiedLink = false;
        render();
      }, 2000);
      render();
    }
    return;
  }

  if (event.target.closest("[data-whatsapp]")) {
    const text = encodeURIComponent(`${message}\n${url}`);
    window.open(`https://wa.me/?text=${text}`, "_blank", "noopener,noreferrer");
    return;
  }

  if (event.target.closest("[data-share]")) {
    if (navigator.share) {
      try {
        await navigator.share({ title: `Join ${(window.NAATI_BRAND?.name || "Naati Fresh")}`, text: message, url });
        return;
      } catch (error) {
        if (error?.name === "AbortError") return;
      }
    }
    const ok = await copyText(`${message}\n${url}`);
    toast(ok ? "Invite message copied" : "Sharing is not available on this device");
  }
}

mountChrome({ home: false });
render();
document.getElementById("main").addEventListener("click", (event) => {
  onClick(event);
});
