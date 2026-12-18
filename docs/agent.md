TASK: Implement these in ONE session, strictly in this order: (1) Latest Blog, (2) Refund lifecycle, (3) Wallet + cashback, (4) Referral. Finish and test each stage before starting the next. After each stage, write a 5-line checkpoint (done / files / tests / risks). If you run out of budget, stop cleanly at a stage boundary and say which stage is next.

SAFETY
- git status first. Preserve all existing changes. No commits, pushes, deploys.
- Create migration files. Test only on naatibasket_test. Do NOT migrate naatibasket; I will run migrate myself.
- Laravel 13, Livewire 4, Blade, existing services, Spatie permissions, AuditLogger. No Filament. Match existing admin and storefront design. Do not redesign other screens.
- All money in integer paise. Asia/Kolkata. Customer ownership and admin authorization enforced.
- Do not rely on new Tailwind classes without `npm run build` (WSL login shell). Layout-critical rules go in plain CSS.
- Preserve checkout, Razorpay, coupons, orders, inventory, cart behaviour.
- Never claim concurrency or idempotency safety without a test that exercises it.
- No screenshots or browser checks. No scratch or seed scripts left behind. Run any failing test alone and report the real cause; never call a failure "pre-existing" without proof.

POLICY DEFAULTS (owner-approved)
- Cashback is credited after the order is Delivered.
- Refund destination: the admin chooses per refund (original payment method or wallet credit). Never credit the wallet for a refund returned to the original method.
- Partial refund: reverse cashback only for the refunded products.
- Cashback expiry: none.
- Referral qualifies on the friend's FIRST DELIVERED order, new customer only, no coupon used, order merchandise value >= admin-configurable minimum (default ₹299). Referrer is credited ₹50 when it qualifies; referred customer ₹0. Reverse the reward if that order is fully refunded or cancelled.
- The wallet is a credit ledger only. Do NOT add wallet payment at checkout.

STAGE 1 - LATEST BLOG
Admin "Blog" nav and page: list with search, Enabled/Disabled badge, toggle, edit, delete. Form: title, unique slug, rich-text content, featured image, published_at, enabled switch. Admin-only preview (works for disabled blogs). Images: jpeg/png/webp, max 2 MB, real content check, existing storage conventions, placeholder if missing. Sanitize rich-text HTML with an allowlist (p, h2, h3, ul, ol, li, strong, em, a, blockquote, img, br; strip scripts and event attributes; links get rel="noopener"). Permissions blogs.view/create/update/delete; audit-log changes.
Storefront: "Latest Blog" near the start of the top nav. /blog lists enabled blogs only, newest first, paginated, with image, title, excerpt. /blog/{slug} for enabled blogs only; disabled or missing returns 404 with no content leaked (page source, Livewire properties, endpoints). Responsive.

STAGE 2 - REFUND LIFECYCLE
Audit OrderRefundService, order_refunds, order_payment_events, order_payments, razorpay_payments, the gateway and webhook handling, and the refund UI and permissions. Complete: full and partial refunds, Razorpay and sandbox, status and gateway refs, failure details and retry history, duplicate-webhook protection, idempotent requests and retries, over-refund prevention, valid state transitions, customer order refund status and history, admin refund management and permissions, coupon restoration. Investigate the deferred orphan-refund risk (gateway refund succeeds but the local transaction fails, retry double-refunds, concurrent attempts, reconciliation of uncertain outcomes). Fix it safely if possible; otherwise document the exact remaining risk and a safe solution. Refund-to-wallet is built in Stage 3.

STAGE 3 - WALLET + CASHBACK
Wallet: immutable ledger, balance derived from entries and never editable. Types: cashback credit, refund credit, reversal, admin adjustment. Every entry has a source reference and idempotency key; use DB transactions and row locking; prevent duplicates and negative balances; never delete (use reversal entries). Customer My Wallet page (balance, total cashback earned, refund credits, history). Admin wallet management with permissions and audit logs. Refund-to-wallet when the admin chooses it (separate type from cashback).
Cashback config (admin): global enable/disable; per-product (or per-package if the schema needs it) enable/disable and percentage or fixed amount; validation so it never exceeds the eligible paid amount; clear display in product management; default OFF for unconfigured products.
Rules: cashback only on configured products, on merchandise value after non-coupon discounts, excluding delivery and free gifts. ANY coupon on the order means zero cashback for the whole order (including retries and duplicate requests). No double award per order or item. Credit when the order is Delivered. Reverse or recover on cancellations and refunds per the policy defaults. Persist cashback snapshots per order and item; later product config changes never rewrite history.
Display from persisted records only: customer order details show a cashback label and exact amount with pending/credited/reversed status (nothing for coupon or ineligible orders, no internal IDs). Admin order details show total cashback, the per-product breakdown, coupon exclusion, transaction status, reversal status and the ledger reference.

STAGE 4 - REFERRAL
Codes with prefix NB-REF-, unique per eligible customer. Block self-referral, duplicate attribution, circular referrals and obvious abuse. Rewards only through the wallet ledger, idempotent, with reversal per the policy defaults. Customer "Invite a Friend" page: code, copy and share, history, reward status, total earned. Admin: settings (reward amounts, minimum order value, enable switch), history and attribution, reward status, audit history, permissions.

TESTS
For every stage, test the behaviour listed above, including refunds (full, partial, over-refund, duplicate webhooks, failure and retry, concurrency, coupon restoration, cashback and referral reversal, wallet vs original method), wallet (ledger, duplicates, concurrency, negative balance, adjustments), cashback (config, global switch, percentage and fixed, only configured products, coupon means zero, delivery and gift exclusion, reversals, snapshot integrity, customer and admin display), referral (codes, attribution, self-referral, duplicates, ₹50 and ₹0, reversal), and blog (create/edit, image validation, sanitizing, enable/disable, 404 for disabled, permissions, nav, ordering). Then run Pint, `npm run build`, the Razorpay, checkout, coupon, order, inventory and cart regression suites, and the full suite.

FINAL REPORT (short): files and migrations by stage, ledger and idempotency design, how coupon exclusion is enforced, permissions, remaining risks and unresolved decisions, test/Pint/build results, and confirmation that only naatibasket_test was used.