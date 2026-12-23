STAGE D — Referral program (Naati Fresh). Reuse WalletService (credit/reverse, idempotency keys), CashbackSettings/SystemSettingService pattern, AuditLogger, the Cashback admin page style, the wallet pages. Money = integer paise.

RULES
- No migrate/wipe on dev DB (I run migrate); create migrations but don't run them. Tests only on `naatibasket_test`, ONE test process at a time, only relevant test files, full suite ONCE at the very end. No commits/pushes, no screenshots/browser, no scratch files, no secrets, don't edit .env. Don't touch payment signature/idempotency/locking or the refund state machine except the hooks stated below.
- If you add Tailwind classes, say so (I run npm run build). Keep duplicate JS copies identical (storefront resources/public; webview).
- Run php artisan optimize:clear is MY job; never run config:cache/route:cache/view:cache.

1) DATA
- referral_codes: user_id (unique), code (unique, format NB-REF-XXXXXX using an unambiguous alphabet, no 0/O/1/I), created_at. Created lazily the first time a customer opens My Referrals or shares; never regenerate (stable code).
- referrals: referrer_id, referred_user_id (UNIQUE: a customer can be referred only once), code_used, status (pending|qualified|rewarded|reversed|rejected), first_order_id nullable, referrer_reward_paise, referred_reward_paise (snapshotted at qualification time from the settings), rejected_reason nullable, qualified_at, rewarded_at, timestamps. Add indexes on referrer_id and status.
- Settings via SystemSettingService/a ReferralSettings helper (per-request memoized like CashbackSettings): referral.enabled (default OFF until admin turns it on), referral.referrer_reward_paise (default 5000), referral.referred_reward_paise (default 0), referral.min_first_order_paise (default 0 = no minimum, evaluated on items total after discounts, excluding delivery). All audited via AuditLogger. Permissions referral.view / referral.manage (Admin + Accounts Staff; PermissionRegistry/RoleSeeder).

2) ATTACHING A REFERRAL
- Share link: /r/{code} (or ?ref=CODE on the storefront) stores the code in the session AND a first-party cookie for 30 days, then redirects to the storefront/registration; invalid code = ignored silently. No order IDs in URLs.
- Code entry: field "Referral code (optional)" at sign-up and at checkout (storefront) for customers with no prior order and no existing referral; also in the /w webview checkout. Validate format and existence, show friendly errors.
- Attach rules (enforced server-side, one service ReferralService::attach): referral.enabled; code exists; no self-referral (same user, or same canonical mobile number/same account); referred user has NO previous paid order and no existing referral row; attach is idempotent; a customer cannot be referred after their first paid order. Log rejected attempts with rejected_reason (audit only, no clutter).
- WhatsApp-created customers (passwordless, /w) can use a referral code in /w checkout; same rules.

3) QUALIFY + REWARD (after delivery)
- When the referred customer's FIRST order becomes Delivered (hook the existing OrderDeliveryService::markDelivered path, same single place as cashback; works for storefront, webview and admin/partner delivery routes), run ReferralService::qualifyAndReward in the same style as cashback: if the order is that customer's first-ever Delivered order, referral is pending, items total >= min_first_order_paise, then snapshot the two reward amounts from current settings, credit the referrer wallet (source referral, key `referral-referrer-<referral id>`) and, if > 0, credit the referred customer wallet (key `referral-referred-<referral id>`); status = rewarded. Exactly once, idempotent on replays.
- If that first order is cancelled/failed before delivery: referral stays pending for the NEXT first delivered order. If it is refunded or returned after reward (full refund/return of that order): reverse both rewards with readable reasons ("Referral reward reversed — friend's order NB-ORD-... was refunded"), proportional to the reversible balance like cashback (never below zero, log the shortfall), status = reversed. Partial refunds do not reverse the reward unless the remaining items total falls below the minimum.
- Add wallet transaction source `referral` (enum/DB check updated by migration) and show clear descriptions in all wallet lists ("Referral reward — Priya joined and got their first delivery", no internal IDs, no full phone numbers: mask to first name + last 2 digits or just first name).
- Anti-abuse: one reward per referred customer; same canonical mobile = same account (already enforced); optional configurable cap referral.max_rewards_per_referrer (default 0 = unlimited) on the Referral page.

4) CUSTOMER PAGES
- Storefront account: "Refer & Earn" page (My Referrals): their code with Copy button, share link, "Share on WhatsApp" button (wa.me link with a prefilled message containing the link; message text editable by admin in the Referral page, default "Order fresh produce from Naati Fresh and get ₹X off your wallet... use my code NB-REF-XXXXXX {link}" using the live reward amounts only when > 0), how-it-works in 3 lines, stats cards (friends joined, rewards earned, pending), list of referrals with masked name, status badge (Pending / Rewarded / Reversed) and amount. Hidden entirely when referral.enabled is off. Add navigation link in the account hub.
- Webview /w: a small "Refer & Earn" page (/w/refer, read-only: code, link, Share on WhatsApp) linked from the header/wallet page; hidden when disabled.
- Referred customer sees, when a code is attached: a small banner at checkout "Referral applied — you'll get ₹X in your wallet after your first delivery" only if friend reward > 0; confirmation page mentions it.
- Never reveal other customers' private data to the referrer (masked name only, no phone/email/address/order amounts).

5) ADMIN "REFERRALS" PAGE (sidebar near Cashback)
- Settings card: switch, referrer reward (₹), friend reward (₹, 0 allowed), minimum first order (₹), optional cap per referrer, WhatsApp share message template, Save (referral.manage), audited.
- Summary cards: total referrals, pending, rewarded, reversed, total rewards paid (net of reversals).
- Table: referrer, referred customer, code, status, first order (link to admin order), rewards, dates; search, status filter, paginated; row actions: "Reject" a pending referral with a reason (referral.manage) — rejected never pays. No manual "pay now" button.
- Admin customer detail: new "Referral" panel on the customer page: their code, who referred them, whom they referred, rewards earned. Admin order details: show "First order of a referred customer — referral reward pending/paid".
- Match existing admin tokens/components, mobile-friendly.

6) PERFORMANCE
- Eager load, paginate, memoize settings, no N+1 in the new pages; add a query-count ceiling test for the Refer & Earn page and the admin Referrals page.

7) TESTS (focused)
- Code format/uniqueness/stability; attach rules (self, same mobile, already ordered, already referred, disabled, invalid code); cookie/session link flow.
- Qualify: first delivered order only, minimum respected, exactly once on replays, both rewards snapshotted from settings at that moment, friend reward 0 pays only the referrer, cancelled-before-delivery keeps pending, refund/return after reward reverses both with reasons and never below zero.
- Works for storefront, webview and admin/partner delivery routes.
- Pages: customer page hidden when disabled, masked names, no foreign data leak; /w/refer owner-only; admin settings permissions + audit; admin reject; customer detail panel.
- Query-count ceilings.

REPORT (short): files added/changed, new migrations (not run), new permissions/settings, how the share link/cookie works, where the hook sits, any decision you took that wasn't in the brief, test counts.