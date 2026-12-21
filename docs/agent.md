TASK: Implement these in ONE session, strictly in this order: (A) Blog enhancements, (B) Refund lifecycle, (C) Wallet + cashback, (D) Referral. Finish and test each stage before starting the next. After each stage write a 5-line checkpoint (done / files / tests / risks). If you run out of budget, stop cleanly at a stage boundary and say which stage is next. Do not start the WhatsApp ordering feature or Reports.

SAFETY
- git status first. Preserve all existing work. No commits, pushes or deploys.
- Create migrations. Test only on naatibasket_test. Do NOT migrate naatibasket; I will run migrate myself.
- Laravel 13, Livewire 4, Blade, existing services, Spatie permissions, AuditLogger. No Filament, no big editor dependency. Match the existing admin and storefront design. Do not redesign other screens.
- Money in integer paise. Asia/Kolkata. Enforce customer ownership and admin authorization.
- Layout-critical rules go in plain CSS, or run `npm run build` (WSL login shell). Keep resources/storefront/js and public/storefront/js identical; verify with sha256sum.
- Preserve checkout, Razorpay, coupons, orders, inventory and cart behaviour.
- Never claim concurrency or idempotency safety without a test that exercises it.
- No screenshots or browser checks. No scratch or seed scripts left behind. Run any failing test alone and report the real cause; never call a failure "pre-existing" without proof.
- Run only focused tests during each stage; run the full suite once at the very end (after `php artisan permission:cache-reset`, one run at a time).

POLICY DEFAULTS (owner-approved)
- Cashback is credited after the order is Delivered.
- Refund destination: the admin chooses per refund (original payment method or wallet credit). Never credit the wallet for a refund returned to the original method.
- Partial refund: reverse cashback only for the refunded products.
- Cashback expiry: none.
- Referral qualifies on the friend's FIRST DELIVERED order, new customer only, no coupon used, merchandise value >= an admin-configurable minimum (default ₹299). Referrer gets ₹50 when it qualifies; referred customer ₹0. Reverse the reward if that order is fully refunded or cancelled.
- The wallet is a credit ledger only. No wallet payment at checkout.

STAGE A - BLOG ENHANCEMENTS (reuse the existing Blog code; do not weaken BlogHtmlSanitizer)
A1. Multiple images: a blog_images table (blog_id, path, sort_order, is_primary, kind: featured|content). Migration copies each existing single featured image in as primary, so old blogs keep working. Admin form: select several images (jpeg/png/webp, 2 MB, real content check, existing storage rules), preview before saving, remove before and after saving, choose primary, reorder (up/down buttons). Primary = card image and detail hero. Others = gallery on the detail page. Only the owning blog's images can be removed; delete a file only if nothing else references it.
A2. Inline images: replace the editor's Image URL prompt with a file picker: validate, upload, loading state, insert at the cursor (save and restore the selection). Store the image in blog_images (kind content) and put its ID in the HTML as <img data-blog-image="ID">; never store a URL in the content. Render by replacing the ID with the secure blog image route URL; skip missing images. Extend the sanitizer allowlist to accept only <img data-blog-image="digits"> (plus alt and a size class) and strip src, external URLs and event attributes. Editor: click an image to select it, with Move up, Move down, Remove and size options (small, medium, full width). Support several inline images; position persists after save and reopen. No drag-and-drop. On save, delete content images no longer in the HTML (only for this blog).
A3. Global switch: Admin setting "Blog feature: Enabled / Disabled" stored with the existing system settings conventions (no new table), default Enabled, changeable from the Admin Blog page header. Disabled: hide "Latest Blog" from the nav (no gap); /blog, /blog/{slug} and public blog image routes return 404; nothing leaks through Livewire or HTML; blog records and their enabled/published values stay unchanged. Admin management, uploads and the admin preview still work. Public visibility needs ALL of: global enabled, blog enabled, published_at not in the future. The nav must update immediately after the admin changes it (no stale cache).

STAGE B - REFUND LIFECYCLE
Audit OrderRefundService, order_refunds, order_payment_events, order_payments, razorpay_payments, the gateway and webhook handling, and the refund UI and permissions first, and put a short audit summary in the checkpoint. Then complete: full and partial refunds, Razorpay and sandbox, status and gateway refs, failure details and retry history, duplicate-webhook protection, idempotent requests and retries, over-refund prevention, valid state transitions, customer order refund status and history, admin refund management and permissions, coupon restoration. Fix the orphan-refund risk (gateway refund succeeds but the local transaction fails, retry double-refunds, concurrent attempts, reconciliation of uncertain outcomes) if it can be done safely; otherwise document the exact remaining risk and a safe solution. Refund-to-wallet is added in Stage C.

STAGE C - WALLET + CASHBACK
Wallet: immutable ledger, balance derived from entries and never editable. Types: cashback credit, refund credit, reversal, admin adjustment. Every entry has a source reference and idempotency key; use DB transactions and row locking; prevent duplicates and negative balances; never delete (use reversal entries). Customer "My Wallet" page (balance, total cashback earned, refund credits, history). Admin wallet management with permissions and audit logs. Refund-to-wallet when the admin chooses it (separate type from cashback).
Cashback config (admin): global enable/disable; per-product (or per-package if the schema needs it) enable/disable and percentage or fixed amount; validation so it never exceeds the eligible paid amount; clear display in product management; default OFF for unconfigured products.
Rules: cashback only on configured products, on merchandise value after non-coupon discounts, excluding delivery and free gifts. ANY coupon on the order means zero cashback for the whole order (including retries and duplicates). No double award per order or item. Credit when the order is Delivered. Reverse or recover on cancellations and refunds per the policy defaults. Persist cashback snapshots per order and item; later product config changes never rewrite history.
Display from persisted records only: customer order details show a cashback label, the exact amount and pending/credited/reversed status (nothing for coupon or ineligible orders, no internal IDs). Admin order details show total cashback, the per-product breakdown, coupon exclusion, transaction status, reversal status and the ledger reference.

STAGE D - REFERRAL
Codes with prefix NB-REF-, unique per eligible customer. Block self-referral, duplicate attribution, circular referrals and obvious abuse. Rewards only through the wallet ledger, idempotent, with reversal per the policy defaults. Customer "Invite a Friend" page: code, copy and share, history, reward status, total earned. Admin: settings (reward amounts, minimum order value, enable switch), history and attribution, reward status, audit history, permissions.

TESTS (focused per stage)
A: multiple upload, primary, ordering, removal, old single-image blogs, invalid and oversized files, cross-blog removal, inline upload and sanitizing (ID only; src, onerror and javascript: stripped), render position, removal cleanup, global switch (persistence, nav, listing, detail and image 404, admin still works, independence from per-blog status).
B: full and partial, over-refund, duplicate webhooks, failure and retry, concurrency, coupon restoration, wallet vs original method.
C: ledger, duplicates, concurrency, negative balance, adjustments, cashback config, global switch, percentage and fixed, only configured products, coupon means zero, delivery and gift exclusion, reversals, snapshot integrity, customer and admin display.
D: codes, attribution, self-referral, duplicates, ₹50 and ₹0, reversal.
At the end: Pint, `npm run build`, the Razorpay, checkout, coupon, order, inventory and cart suites, then one full-suite run.

FINAL REPORT (short): files and migrations by stage, ledger and idempotency design, how coupon exclusion is enforced, how inline images and the global switch work, permissions, remaining risks and unresolved decisions, test/Pint/build results, and confirmation that only naatibasket_test was used.