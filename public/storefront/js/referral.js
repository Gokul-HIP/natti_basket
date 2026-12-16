/**
 * Demo referral programme. Sharing does not credit the wallet or create accounts.
 * The first visit seeds the design history. The code is always NAATI100.
 * Register does not read ?ref=, matching the React form.
 */

import { KEYS, readJson, writeJson } from "./store.js";

export const REFERRAL_CODE = "NAATI100";
export const REFERRER_REWARD_RUPEES = 100;
export const FRIEND_REWARD_RUPEES = 100;
export const DEMO_REFERRAL_PATH = `/register?ref=${REFERRAL_CODE}`;

export const referralHowItWorks = [
  { id: "invite", step: 1, title: "Invite Your Friends", description: "Share your referral code or invitation link with friends and family." },
  { id: "order", step: 2, title: "They Place Their First Order", description: "Your friend signs up using your referral code and completes their first eligible purchase." },
  { id: "rewards", step: 3, title: "Both Earn Rewards", description: `You receive ₹${REFERRER_REWARD_RUPEES} cashback and your friend gets ₹${FRIEND_REWARD_RUPEES} off their first eligible order.` },
];

export const referralTerms = [
  `Referral rewards apply only to eligible first-time ${(window.NAATI_BRAND?.name || "Naati Fresh")} customers.`,
  `Cashback is credited to your ${(window.NAATI_BRAND?.name || "Naati Fresh")} wallet after your friend's first eligible order is completed and delivered.`,
  "Referral codes cannot be used on your own account or combined with certain promotional offers.",
  "Minimum order value and delivery area conditions apply as per current offer terms.",
  `${(window.NAATI_BRAND?.name || "Naati Fresh")} reserves the right to update, modify, or discontinue referral offers at any time.`,
];

export const referralStatusLabel = {
  invitation_sent: "Invitation Sent",
  joined: "Joined",
  reward_earned: "Reward Earned",
};

export function buildReferralInviteMessage(code = REFERRAL_CODE) {
  return `Hey! I've been shopping for fresh and quality products on ${(window.NAATI_BRAND?.name || "Naati Fresh")}. Join using my referral code ${code} and get ₹${FRIEND_REWARD_RUPEES} off your first eligible order. Let's enjoy farm-fresh goodness together!`;
}

export function buildDemoReferralUrl(origin = window.location.origin) {
  return `${String(origin).replace(/\/$/, "")}${DEMO_REFERRAL_PATH}`;
}

export function createDemoReferralHistory() {
  return [
    { id: "ref-rahul", friendName: "Rahul", dateInvited: "2026-12-08", status: "reward_earned", rewardAmount: 100 },
    { id: "ref-priya", friendName: "Priya", dateInvited: "2026-12-06", status: "joined", rewardAmount: null },
    { id: "ref-arjun", friendName: "Arjun", dateInvited: "2026-12-04", status: "invitation_sent", rewardAmount: null },
  ];
}

export function createDemoReferralStats() {
  return { invitationsSent: 12, friendsJoined: 5, successfulReferrals: 3, cashbackEarned: 300 };
}

export function formatReferralReward(amount) {
  if (amount === null) return "Pending";
  return `₹${Number(amount).toLocaleString("en-IN")}`;
}

export function sortReferralsNewestFirst(records) {
  return [...records].sort((a, b) =>
    a.dateInvited === b.dateInvited
      ? String(b.id).localeCompare(String(a.id))
      : a.dateInvited < b.dateInvited
        ? 1
        : -1,
  );
}

function seed() {
  const payload = {
    version: 1,
    code: REFERRAL_CODE,
    stats: createDemoReferralStats(),
    history: createDemoReferralHistory(),
  };
  writeJson(KEYS.referral, payload);
  return payload;
}

export function getReferral() {
  const data = readJson(KEYS.referral);
  if (!data) return seed();
  if (data.version !== 1) return seed();
  return {
    version: 1,
    code: typeof data.code === "string" && data.code ? data.code : REFERRAL_CODE,
    stats: data.stats && typeof data.stats.invitationsSent === "number" ? data.stats : createDemoReferralStats(),
    history: Array.isArray(data.history) ? data.history : createDemoReferralHistory(),
  };
}
