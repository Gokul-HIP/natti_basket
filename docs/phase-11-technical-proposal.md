# Naatibasket Phase 11 — Technical Proposal

**Status:** Planning draft — awaiting owner review and explicit go-ahead before any Phase 11 implementation  
**Date:** 2026-12-11  
**Sources:** `docs/agent.md` Phase 11 planning brief; existing Phase 1–10 codebase inventory  
**Revision:** Initial consolidated proposal (admin-first + domain services)

> This document is documentation only. No migrations, application code, seeders, tests, permissions, routes, or database records were created or modified by this planning pass—only this proposal file.

---

## 0. Safety and database identity

| Check | Result |
|---|---|
| Dev database (config) | `naatibasket` |
| Test database (`phpunit.xml` forced `DB_DATABASE`) | `naatibasket_test` |
| Phase 11 tables created by this review | None |
| Code / migrations / seeders / data changed by this review | No — `docs/phase-11-technical-proposal.md` only |

Both databases remain unchanged. When implementation is explicitly authorized, start against `naatibasket_test` first. Never auto-run against `naatibasket`. No development or production migrations without separate approval.

**Out of scope (preserved Phase 1–10 constraints):**

- No customer-facing REST APIs unless separately requested.
- No Cash on Delivery.
- No GPS or live delivery tracking.
- No Filament; keep custom Livewire/Blade admin UI.
- Customer-facing storefront remains owned by the external frontend developer.
- Do not reopen Phase 10 promotion/coupon/deal business rules.
- Preserve accepted Phase 1–10 functionality.

**Phase 10 remains CLOSED.** Browser verification checklist in `docs/agent.md` is verification-only and does not reopen Phase 10 implementation.

---

## 1. Scope defaults (planning baseline)

These defaults lock architecture for the proposal. They can be revised during owner review before build approval; they are not implementation authorization.

1. **Admin-first + domain services.** Build admin Customer 360 surfaces and server-side domain models/services. Do **not** add customer REST APIs in Phase 11. Shape services so a later API layer can call the same methods.
2. **Persisted cart and wishlist** as first-class tables owned by `customer_profile_id`. Admin can view/manage in Phase 11. Reuse `CartPricingService` for pricing only—it is not storage.
3. **Wallet + cashback share one ledger.** Immutable ledger entries + cached balance on a wallet account. Cashback rules accrue credits by posting ledger entries.
4. **Referrals** extend unused `customer_profiles.referred_by` with invite codes and reward postings into the wallet ledger—no parallel referral balance.
5. **Reorder** clones eligible prior order lines into a cart/order draft, revalidates price/stock, then creates via existing `OrderService` patterns—never silently replay old paise snapshots.

---

## 2. Existing codebase anchors

| Area | Anchor | Today |
|---|---|---|
| Customer admin shell | `app/Livewire/Admin/Customers/{Index,Show,Form,AddressesIndex}.php` | Profile, addresses, preferences, notes, activity placeholders for Orders/Wallet/Wishlist |
| Customer domain | `app/Models/CustomerProfile.php` | `referred_by` FK + `referrer()` / `referrals()` exist but unused in services/UI |
| Notes / prefs / addresses | `CustomerNoteService`, `CustomerPreferenceService`, `CustomerAddressService`, `CustomerManagementService` | Production-ready |
| Cart pricing | `app/Services/CartPricingService.php` | Stateless deals + single-winner coupon pricing; used by `OrderService::createManualOrder` |
| Orders | `OrderService::createManualOrder`, `Livewire/Admin/Orders/Create.php` | Only public create path; no reorder |
| Permissions | `app/Support/PermissionRegistry.php` | `customers.*` only; no wallet/cart/wishlist/referral/reorder permissions |
| Audit | `AuditLogger` / `AdminAuditLog` | Pattern for admin actions |

**Gaps by module:** no cart/wishlist/wallet/cashback tables; referral attribution unused; Customer Show still treats Orders/Wallet/Wishlist as future placeholders even though Orders exist elsewhere; no `CustomerProfile::orders()` relation.

---

## 3. Module requirements

### 3.1 Customer 360°

**Goal:** One admin customer page that consolidates identity, commerce activity, money, and interest signals.

**Actors:** Admin / roles with `customers.view` (read); finer permissions for money/cart mutations.

**Workflows:**

1. Open customer show → overview KPIs (orders count, LTV paid, open refunds, wallet balance, cart items, wishlist count, referral status).
2. Tab: Orders — list/filter customer orders; link to existing order show.
3. Tab: Cart — view persisted cart lines with live reprice summary.
4. Tab: Wishlist — view/remove items.
5. Tab: Wallet — balance, ledger, admin credit/debit (permission-gated).
6. Tab: Referrals — invite code, referred-by, successful referrals, reward events.
7. Existing tabs remain: overview, addresses, preferences, notes, activity/audit.

**Acceptance criteria:**

- Customer show loads without N+1 for summary counts.
- Orders tab lists only that customer’s orders.
- Placeholders for Orders/Wallet/Wishlist are replaced by real tabs.
- `CustomerProfile::orders()` relationship exists and is used.

**Test scenarios:** customer with zero activity; customer with orders + wallet + cart; unauthorized role cannot open wallet mutate actions.

---

### 3.2 Cart

**Goal:** Persist one active cart per customer (admin-visible); price via existing engine.

**Actors:** Admin with cart view/manage permissions; later storefront via same services.

**Workflows:**

1. Ensure cart for customer (create empty if missing).
2. Add/update/remove line (`product_id`, `qty_milli`).
3. Reprice on demand via `CartPricingService::priceCart`.
4. Optional: apply entered coupon code for preview only (does not reserve claim until order create).
5. Clear cart after successful order create that consumed it (or mark converted).

**Acceptance criteria:**

- At most one `active` cart per customer (unique constraint).
- Inactive/missing products surface as line errors on reprice; do not silently charge.
- Quantities use existing milli-quantity representation.
- Admin can view cart from Customer 360.

**Test scenarios:** add/update/remove; reprice with deal + coupon; duplicate active cart rejected; product deactivated still visible but flagged.

---

### 3.3 Wishlist

**Goal:** Persist product interest list per customer.

**Actors:** Admin view/manage; later storefront via same services.

**Workflows:**

1. Add product (idempotent unique per customer+product).
2. Remove product.
3. Optional “move to cart” (adds cart line; does not auto-remove wishlist unless configured—default: keep wishlist item).

**Acceptance criteria:**

- Unique `(customer_profile_id, product_id)`.
- Inactive products remain listed but marked unavailable.
- Admin wishlist tab on Customer 360.

**Test scenarios:** add duplicate ignored/rejected cleanly; remove; move-to-cart creates/updates cart line.

---

### 3.4 Wallet

**Goal:** Auditable customer store credit with immutable ledger and cached balance.

**Actors:**

- View: `wallet.view`
- Adjust: `wallet.adjust` (admin credit/debit with reason)
- System posters: order payment allocation, refund-to-wallet, cashback accrual, referral reward (service-only)

**Workflows:**

1. Lazy-create wallet account on first credit or first Customer 360 wallet tab open.
2. Post ledger entry (credit/debit) inside DB transaction; update cached balance; reject overdraft on debit.
3. Admin adjustment requires reason code + free-text note; audit log.
4. Checkout wallet spend (future storefront / later API): reserve or immediate debit at order create—Phase 11 admin may simulate “apply wallet to manual order” only if explicitly approved in open questions; default for Phase 11 admin is **view + adjust**, with order payment integration as slice 4+.

**Acceptance criteria:**

- Balance always equals sum of ledger signed amounts (invariant testable).
- Ledger rows immutable (no update/delete of posted rows; corrections via reversing entries).
- Idempotency key prevents duplicate system posts.
- All amounts integer paise.

**Test scenarios:** credit; debit; overdraft rejected; duplicate idempotency key no-ops/rejects; reverse entry restores balance; concurrent debit safety.

---

### 3.5 Cashback

**Goal:** Configurable accrual of wallet credits from completed eligible orders.

**Actors:** Admin configures rules (`cashback.manage`); system accrues; admin views accruals (`cashback.view`).

**Workflows:**

1. Define active cashback rule (percent bps and/or fixed paise, MOV, start/end, product/category scope optional).
2. On order reaching eligible status (default: `completed`), evaluate rules once; create accrual + wallet credit ledger post.
3. Expiry: optional `expires_at` on accrual; expired unused cashback clawed back via ledger debit (if not yet spent—FIFO spend tracking required if expiry enabled).

**Planning default for v1:** cashback credits are normal wallet balance (fungible) with **no FIFO expiry clawback in first slice**; rules may still store `expires_at` as informational until spend-tracking is approved. See open questions.

**Acceptance criteria:**

- One accrual evaluation per order per rule (idempotent).
- Accrual posts wallet credit with `reason = cashback_accrual` and `reference` to order/accrual.
- Deal/coupon interaction: cashback base = merchandise net after deals/coupons/admin adjustments (payable merchandise component)—confirm in open questions.

**Test scenarios:** eligible completed order accrues once; cancelled order does not; rule window closed skips; duplicate job safe.

---

### 3.6 Referrals

**Goal:** Attribute new customers to referrers; reward via wallet when conditions met.

**Actors:** Admin view/manage (`referrals.view`, `referrals.manage`); system attribution + reward.

**Workflows:**

1. Each customer gets a unique referral code (e.g. `NB-REF-XXXXXX`) on activation or first referrals tab open.
2. On registration/create, optional referral code sets `customer_profiles.referred_by` once (immutable after set).
3. Reward trigger (default): referred customer’s **first** order reaches `completed`.
4. Post wallet credits to referrer (and optionally referee) per active referral program settings.
5. Anti-abuse: no self-referral; block if referrer == referee; optional same-mobile/email checks.

**Acceptance criteria:**

- `referred_by` set at most once.
- Reward events idempotent per (program, referred_customer, reward_type).
- Rewards only via wallet ledger.

**Test scenarios:** attribute on create; reject self-referral; reward once on first completed order; second order no extra reward; missing code ignored.

---

### 3.7 Reorder

**Goal:** Rebuild a new order/cart from a previous order with fresh pricing and availability.

**Actors:** Admin with `orders.create` + customer view; service reusable later for storefront.

**Workflows:**

1. From customer order history or order show → “Reorder”.
2. Load source order items; skip inactive products (report skips).
3. Build cart lines with quantities from source (milli).
4. Reprice via `CartPricingService` (current deals/coupons—do **not** clone expired coupon codes automatically; admin may enter a new code).
5. Confirm address/store defaults from customer; create via `OrderService::createManualOrder` (or intermediate “load into cart” only).

**Eligible source statuses (default):** `completed`, `delivered` path equivalent (`completed`); exclude `cancelled` and pure return-terminal orders unless owner overrides.

**Acceptance criteria:**

- New order has new `order_code` and current catalogue prices unless a live deal applies.
- Partial availability produces explicit skip list; does not fail entire reorder if ≥1 line remains (configurable—default allow partial).
- Inventory reservation follows existing order create rules.

**Test scenarios:** full reorder; partial skips; empty after skips fails validation; cancelled source rejected.

---

## 4. Proposed data model

### 4.1 Entity relationship (conceptual)

```mermaid
erDiagram
    CustomerProfile ||--o| Cart : has_active
    Cart ||--|{ CartItem : contains
    Product ||--o{ CartItem : referenced
    CustomerProfile ||--|{ WishlistItem : wishes
    Product ||--o{ WishlistItem : referenced
    CustomerProfile ||--o| WalletAccount : owns
    WalletAccount ||--|{ WalletLedgerEntry : posts
    CustomerProfile ||--o| ReferralCode : has
    CustomerProfile ||--o| CustomerProfile : referred_by
    ReferralRewardEvent }o--|| CustomerProfile : referrer
    ReferralRewardEvent }o--|| CustomerProfile : referred
    CashbackRule ||--o{ CashbackAccrual : generates
    CashbackAccrual }o--|| Order : source
    CashbackAccrual }o--|| WalletLedgerEntry : posts
    Order }o--|| CustomerProfile : placed_by
```

### 4.2 Tables (proposed)

#### `carts`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| customer_profile_id | FK | |
| status | string | `active`, `converted`, `abandoned` |
| coupon_code_preview | string nullable | preview only; not a reservation |
| converted_order_id | FK nullable | set when converted |
| last_priced_at | timestamp nullable | |
| pricing_snapshot | json nullable | last `CartPricingService` summary |
| created_by / updated_by | FK nullable | |
| timestamps | | |

**Constraints:** unique `(customer_profile_id)` where `status = active` (partial unique / application-enforced + DB strategy per MySQL capabilities—prefer generated uniqueness key or single-row-per-customer with status).

**Recommended v1:** one row per customer; `status` flips to `converted` and a new active row is created when needed—or reset lines in place after convert. **Default:** single cart row per customer (unique `customer_profile_id`), clear items on convert, keep same row.

#### `cart_items`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| cart_id | FK | |
| product_id | FK | |
| qty_milli | unsigned bigint | existing quantity scale |
| timestamps | | |

**Constraints:** unique `(cart_id, product_id)`.

#### `wishlist_items`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| customer_profile_id | FK | |
| product_id | FK | |
| added_at | timestamp | |
| timestamps | | |

**Constraints:** unique `(customer_profile_id, product_id)`.

#### `wallet_accounts`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| customer_profile_id | FK unique | one wallet per customer |
| currency | char(3) | default `INR` |
| balance_paise | bigint | cached; never edit without ledger |
| status | string | `active`, `frozen` |
| timestamps | | |

#### `wallet_ledger_entries`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| wallet_account_id | FK | |
| direction | string | `credit` / `debit` |
| amount_paise | unsigned bigint | always positive; sign via direction |
| balance_after_paise | bigint | snapshot after post |
| reason | string | enum-like: `admin_adjustment`, `cashback_accrual`, `referral_reward`, `order_payment`, `refund_to_wallet`, `reversal`, … |
| reference_type | string nullable | morph class |
| reference_id | bigint nullable | morph id |
| idempotency_key | string unique | required for system posts |
| note | text nullable | |
| created_by | FK nullable | admin actor when manual |
| created_at | timestamp | no `updated_at` (immutable) |

#### `cashback_rules`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | string | |
| is_active | bool | |
| rate_bps | int nullable | |
| flat_paise | bigint nullable | |
| minimum_order_paise | bigint nullable | |
| starts_at / ends_at | timestamps | window |
| eligibility_scope | string | `all_orders` / selected products/categories (v2) |
| expires_days_after_credit | int nullable | informational until FIFO approved |
| priority | int | |
| timestamps | | |

#### `cashback_accruals`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| cashback_rule_id | FK | |
| order_id | FK | |
| customer_profile_id | FK | |
| accrued_paise | bigint | |
| wallet_ledger_entry_id | FK nullable | |
| status | string | `posted`, `skipped`, `reversed` |
| idempotency_key | string unique | e.g. `cashback:{rule}:{order}` |
| timestamps | | |

#### `referral_codes`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| customer_profile_id | FK unique | |
| code | string unique | e.g. `NB-REF-` + 6 hex |
| is_active | bool | |
| timestamps | | |

#### `referral_program_settings` (single-row or system_settings keys)

Prefer `system_settings` keys for v1:

- `referral.reward_referrer_paise`
- `referral.reward_referee_paise`
- `referral.trigger` = `first_completed_order`
- `referral.enabled`

#### `referral_reward_events`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| referrer_customer_profile_id | FK | |
| referred_customer_profile_id | FK | |
| order_id | FK nullable | triggering order |
| reward_type | string | `referrer` / `referee` |
| amount_paise | bigint | |
| wallet_ledger_entry_id | FK nullable | |
| idempotency_key | string unique | |
| timestamps | | |

**Existing column:** keep `customer_profiles.referred_by` as the attribution pointer (set once).

---

## 5. Ledger rules

1. **Immutability:** never UPDATE/DELETE posted ledger rows. Corrections = reversing entry (`reason = reversal`, reference original entry).
2. **Balance invariant:** `balance_paise == sum(credits) - sum(debits)` for the account.
3. **Overdraft:** debits that would make balance < 0 fail validation (unless `wallet.allow_overdraft` later—default false).
4. **Idempotency:** system posters must supply `idempotency_key`; duplicates return existing entry.
5. **Frozen wallets:** reject customer-initiated debits; admin may still reverse with permission.
6. **Audit:** every admin adjustment also writes `AuditLogger` (`wallet.adjusted`).
7. **Currency:** INR paise only in Phase 11.
8. **No silent balance edits:** UI never writes `balance_paise` directly.

### Reason codes (initial)

| Reason | Direction | Typical actor |
|---|---|---|
| `admin_adjustment` | credit or debit | Admin |
| `cashback_accrual` | credit | System |
| `referral_reward` | credit | System |
| `order_wallet_payment` | debit | System (later slice) |
| `refund_to_wallet` | credit | System (later slice) |
| `reversal` | opposite of original | Admin/System |

---

## 6. Referral rules

1. **Code format:** `NB-REF-` + 6 uppercase hex from `random_bytes(3)`; collision retry; unique DB constraint. Generate via dedicated helper (same pattern as automatic coupon codes).
2. **Attribution timing:** only at customer create/register when a valid active code is supplied; set `referred_by` once; ignore later attempts.
3. **Self-referral:** reject if code belongs to same person / same user email / same mobile (best-effort).
4. **Reward trigger (default):** first order for referred customer with `order_status = completed`.
5. **Reward amounts:** from system settings (owner open question for values).
6. **Posting:** wallet ledger only; create `referral_reward_events` for audit.
7. **Disable:** `referral.enabled = false` stops new attribution and new rewards; historical rows remain.

---

## 7. Reorder rules

1. **Eligible sources (default):** `OrderStatus::Completed` only.
2. **Line handling:** map each `OrderItem` → `{product_id, qty_milli}` from current item quantity fields; skip if product missing or `is_active = false`.
3. **Pricing:** always call `CartPricingService` at confirm time; do not copy historical `unit_price` / deal / coupon snapshots as payable truth.
4. **Coupons:** do not auto-apply `applied_coupon_code_snapshot` unless still valid and admin opts in; default opt-out.
5. **Deals:** apply only if currently live for the product.
6. **Partial success:** if some lines skip, show summary; proceed when ≥1 valid line remains.
7. **Create path:** `OrderService::createManualOrder` with customer’s chosen serviceable address.
8. **Cart path (optional UI):** “Load into cart” writes `cart_items` instead of immediate order create.

---

## 8. Integration map

```mermaid
flowchart LR
    subgraph admin [Admin Livewire]
        CustShow[Customers Show 360]
        OrdCreate[Orders Create]
    end

    subgraph domain [Domain services]
        CartSvc[CartService]
        WishSvc[WishlistService]
        WalletSvc[WalletLedgerService]
        CashSvc[CashbackService]
        RefSvc[ReferralService]
        ReorderSvc[ReorderService]
        PriceSvc[CartPricingService]
        OrderSvc[OrderService]
    end

    subgraph existing [Existing Phase 8 to 10]
        Inv[Inventory reservations]
        Pay[Payments and refunds]
        Promo[Coupons and deals]
    end

    CustShow --> CartSvc
    CustShow --> WishSvc
    CustShow --> WalletSvc
    CustShow --> RefSvc
    CustShow --> ReorderSvc
    ReorderSvc --> CartSvc
    ReorderSvc --> OrderSvc
    CartSvc --> PriceSvc
    OrdCreate --> OrderSvc
    OrderSvc --> PriceSvc
    OrderSvc --> Inv
    OrderSvc --> Promo
    CashSvc --> WalletSvc
    RefSvc --> WalletSvc
    Pay -.-> WalletSvc
```

| Integration | Phase 11 behavior |
|---|---|
| Customers | Extend Show tabs; add `orders()` relation |
| Orders | List on 360; reorder into create path |
| Payments / refunds | Optional later: refund-to-wallet reason; not required for first slices |
| Inventory | Unchanged; enforced at order create |
| Coupons / deals | Via `CartPricingService` only; Phase 10 rules preserved |
| Audit logs | All admin money/cart mutations |

---

## 9. Admin UI plan

### 9.1 Customer Show tabs (target)

| Tab | Content | Permission |
|---|---|---|
| Overview | Identity + KPI cards (orders, LTV, wallet, cart, wishlist, referrals) | `customers.view` |
| Addresses | Existing | `customers.manage-addresses` |
| Preferences | Existing | `customers.manage-preferences` |
| Notes | Existing | `customers.view-notes` |
| Orders | Order table + reorder action | `customers.view` + `orders.view` |
| Cart | Lines, reprice, edit qty | `cart.view` / `cart.manage` |
| Wishlist | Products list | `wishlist.view` / `wishlist.manage` |
| Wallet | Balance + ledger + adjust modal | `wallet.view` / `wallet.adjust` |
| Referrals | Code, referred-by, rewards | `referrals.view` |
| Activity | Audit (existing) | `customers.view` |

Replace current overview “future module” chips and activity placeholder list with real links/tabs.

### 9.2 Optional global pages (later slices)

- Wallets index (search by customer, frozen filter) — `wallet.view`
- Cashback rules CRUD — `cashback.manage`
- Referrals program settings — `referrals.manage`

### 9.3 Proposed permissions

| Permission | Purpose |
|---|---|
| `cart.view` / `cart.manage` | View / mutate carts |
| `wishlist.view` / `wishlist.manage` | View / mutate wishlists |
| `wallet.view` / `wallet.adjust` | View ledger / post admin adjustments |
| `cashback.view` / `cashback.manage` | View accruals / manage rules |
| `referrals.view` / `referrals.manage` | View attribution / manage program settings |

Seed via `PermissionRegistry` + `RoleSeeder` following existing patterns. Admin role gets all; narrower roles get view-only where appropriate.

---

## 10. Services and application structure (proposed)

| Service | Responsibility |
|---|---|
| `CartService` | Ensure cart, mutate lines, reprice, convert/clear |
| `WishlistService` | Add/remove/move-to-cart |
| `WalletLedgerService` | Ensure account, credit/debit, reverse, balance invariant |
| `CashbackService` | Evaluate rules on order completed; post accrual |
| `ReferralService` | Issue codes, attribute, grant rewards |
| `ReorderService` | Build lines from order; load cart or create order |

Keep Livewire thin; authorize in services with Gate/policies consistent with Phase 8–10.

Listeners / observers (suggested):

- `OrderLifecycle` transition to `completed` → `CashbackService::accrueForOrder` + `ReferralService::maybeRewardForOrder`.

---

## 11. Phased implementation slices (for later approval)

Implementation is **not** authorized by this document. Suggested build order after approval:

| Slice | Scope | Depends on |
|---|---|---|
| **11.A** | Customer 360 Orders tab + `orders()` relation + KPI counts | Existing orders |
| **11.B** | Cart + Wishlist tables/services + Customer tabs | 11.A optional |
| **11.C** | Wallet accounts + ledger + admin adjust UI | — |
| **11.D** | Cashback rules + accrual on completed orders → wallet | 11.C |
| **11.E** | Referral codes + attribution + rewards → wallet | 11.C |
| **11.F** | Reorder service + UI from order/customer | 11.B recommended |

Each slice: migrations (approved), models, services, Livewire, permissions, feature tests, Pint; run against `naatibasket_test`.

---

## 12. Acceptance criteria and test matrix (summary)

| Area | Must-pass tests |
|---|---|
| Customer 360 | Tabs render; KPIs accurate; unauthorized denied |
| Cart | Unique active cart; line CRUD; reprice deals/coupons; convert clears/flags |
| Wishlist | Unique product; remove; move-to-cart |
| Wallet | Credit/debit; overdraft; idempotency; reversal; balance invariant |
| Cashback | Accrue once on completed; skip cancelled; rule window |
| Referrals | Code unique; attribute once; self-ref reject; reward once |
| Reorder | Completed only; skip inactive; fresh prices; partial OK |
| Regression | Full Phase 1–10 suite green; no promo rule drift |

---

## 13. Open owner questions

These do not block architecture drafting; they set numeric/policy defaults before implementation.

1. **Referral reward amounts:** referrer paise? referee paise? zero referee OK?
2. **Cashback default rule:** percent bps vs flat? base amount = merchandise net after promotions?
3. **Cashback expiry:** fungible wallet credit (v1 default) vs FIFO expiry clawback?
4. **Cart TTL / abandoned status:** auto-abandon after N days?
5. **Wallet on admin manual orders:** allow applying wallet balance at `createManualOrder` in Phase 11, or defer to API/storefront phase?
6. **Refund-to-wallet:** offer as refund destination alongside current refund flows?
7. **Reorder eligibility:** include non-completed statuses (e.g. `delivered` if distinct in ops)?
8. **Wishlist move-to-cart:** remove from wishlist after move?
9. **Referral attribution channel:** admin create form only in Phase 11, or also `CustomerPortalService::registerFromStorefront` when code supplied?

**Proposed owner defaults if unanswered before build:**

| Question | Default |
|---|---|
| Referral rewards | Referrer ₹50 (5000 paise); referee ₹0 |
| Cashback | 1% (`100` bps) of merchandise net after promotions; no MOV |
| Cashback expiry | Fungible; no clawback in v1 |
| Cart TTL | No auto-abandon in v1; status manual/converted only |
| Wallet on manual order | Defer spend-on-order to later slice |
| Refund-to-wallet | Defer |
| Reorder eligibility | `completed` only |
| Wishlist move | Keep wishlist item |
| Portal attribution | Wire `CustomerPortalService` if register accepts optional code |

---

## 14. Explicit non-goals for Phase 11 implementation (when later approved)

- Customer-facing REST APIs.
- Replacing external storefront.
- Changing Phase 10 coupon/deal/LMA math or redemption states.
- COD, GPS, live tracking.
- Multi-currency wallets.
- Support ticket system (placeholder copy may remain until a later phase).

---

## 15. Current status and next action

| Area | Status |
|---|---|
| Phases 1–9 | Complete |
| Phase 10 | Closed |
| Phase 10 browser checks | Pending (verification only) |
| Phase 11 requirements / technical proposal | **This document** |
| Phase 11 implementation | **Not authorized** |

**Next action:** Owner review of this proposal (especially §13 open questions). Implementation starts only on a later explicit approval prompt. No coding, migrations, or database changes until then.
