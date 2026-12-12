# Naatibasket Phase 11 — Technical Proposal

**Status:** Owner decisions incorporated — awaiting explicit go-ahead before any Phase 11 implementation  
**Date:** 2026-12-12  
**Sources:** `docs/agent.md` Phase 11 refinement brief; owner-approved Phase 11 decisions; existing Phase 1–10 codebase inventory; `docs/phase-10-technical-proposal.md` (Phase 10 CLOSED)  
**Revision:** Validation pass — D43 Option A reconfirmed; storefront §20 planned-only; consistency fixes (§4 status, §9 refunds, §15 vs §20); confirmation-time cashback snapshots; mandatory completed+settled credit gate; precise wallet/lot/recovery accounting; expiry vs recovery distinction; referral campaign post-end reward eligibility; `cashback.multiple_credits_enabled`; FIFO spend/expiry semantics; required Coupon settings slice.

> This document is documentation only. No migrations, application code, seeders, tests, permissions, routes, database records, or frontend asset copies were created or modified by this planning pass—only this proposal file. The supplied storefront HTML package was **inspected** for planning; it has **not** been integrated.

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
- Customer-facing storefront remains owned by the external frontend developer. A static HTML/CSS/JS package was delivered for later Laravel Blade/Livewire adaptation (**§20**); that package is **customer storefront UI**, not the admin panel. Integration is **not authorized** by this documentation pass.
- Do not reopen Phase 10 promotion/coupon/deal **math or redemption state machines** as redesign work; Phase 11 **requires** Admin Coupon policy settings that expose previously approved Phase 10 business policies as configurable knobs with the same initial defaults (§3.8, §12, §16).
- Preserve accepted Phase 1–10 functionality.

**Phase 10 remains CLOSED.** Browser verification checklist in `docs/agent.md` is verification-only and does not reopen Phase 10 implementation.

---

## 1. Scope defaults (locked by owner decisions)

These defaults lock architecture for the proposal. They are **not** implementation authorization.

1. **Admin-first + domain services.** Build admin Customer 360 surfaces and server-side domain models/services. Do **not** add customer REST APIs in Phase 11. Shape services so a later API layer can call the same methods.
2. **Persisted cart and wishlist** as first-class tables owned by `customer_profile_id`. Converted carts are **preserved**; a **fresh active cart** is created when needed. Active carts do **not** auto-expire. Reuse `CartPricingService` for pricing only—it is not storage.
3. **Wallet + cashback + referral rewards share one ledger.** Immutable ledger entries, credit lots with allocation tracing, cached balance, and outstanding recovery. Recovery blocks spending and is offset by future credits before spendable balance increases (**non-bypassable**).
4. **Cashback:** evaluate + snapshot at **successful order confirmation**; credit only after **completed** + **successful payment settlement**; each qualifying order may earn its own lot when `cashback.multiple_credits_enabled` (default **true**).
5. **Referrals** extend unused `customer_profiles.referred_by` with `NB-REF-` sequence codes, campaign settings, attribution-time snapshots, and reward postings into the wallet ledger—no parallel referral balance. Campaign end blocks **new** attributions only; existing attributions keep snapshotted eligibility.
6. **Reorder** is limited to **completed** orders; clones lines into cart/order draft; revalidates **current** price/stock; creates via existing `OrderService` patterns—never silently replay old paise snapshots.
7. **Centralized Admin settings** for Cashback, Coupons, and Referrals: permission-controlled (view vs update where appropriate), audit-logged, prospective only; prior owner decisions become initial defaults. **Coupon policy settings are a required Phase 11 slice.**
8. **Deferred in Phase 11:** wallet spending on admin-created manual orders; refund-to-wallet as a refund destination.

---

## 2. Existing codebase anchors

| Area | Anchor | Today |
|---|---|---|
| Customer admin shell | `app/Livewire/Admin/Customers/{Index,Show,Form,AddressesIndex}.php` | Profile, addresses, preferences, notes, activity placeholders for Orders/Wallet/Wishlist |
| Customer domain | `app/Models/CustomerProfile.php` | `referred_by` FK + `referrer()` / `referrals()` exist but unused in services/UI |
| Notes / prefs / addresses | `CustomerNoteService`, `CustomerPreferenceService`, `CustomerAddressService`, `CustomerManagementService` | Production-ready |
| Cart pricing | `app/Services/CartPricingService.php` | Stateless deals + single-winner coupon pricing; used by `OrderService::createManualOrder` |
| Orders | `OrderService::createManualOrder`, `Livewire/Admin/Orders/Create.php` | Only public create path; no reorder |
| Settings | `SystemSetting` / `SystemSettingService`, Admin Settings Livewire | MOV, maintenance, auto-assign; audit via `AuditLogger` |
| Sequences | `CodeSequenceService` + `sequence_counters` | Prefix + padded unique sequences (reuse for `NB-REF-`) |
| Permissions | `app/Support/PermissionRegistry.php` | `customers.*`, `settings.*`; no wallet/cart/wishlist/referral/reorder/cashback permissions |
| Audit | `AuditLogger` / `AdminAuditLog` | Pattern for admin actions |

**Gaps by module:** no cart/wishlist/wallet/cashback tables; referral attribution unused; Customer Show still treats Orders/Wallet/Wishlist as future placeholders even though Orders exist elsewhere; no `CustomerProfile::orders()` relation; no Cashback/Coupon/Referral policy settings UI beyond Phase 8 MOV/maintenance.

---

## 3. Module requirements

### 3.1 Customer 360°

**Goal:** One admin customer page that consolidates identity, commerce activity, money, and interest signals.

**Actors:** Admin / roles with `customers.view` (read); finer permissions for money/cart mutations.

**Workflows:**

1. Open customer show → overview KPIs (orders count, LTV paid, open refunds, wallet balance, spendable, outstanding recovery, cart items, wishlist count, referral status).
2. Tab: Orders — list/filter customer orders; link to existing order show; reorder action when eligible.
3. Tab: Cart — view **active** cart lines with live reprice summary; optional history of converted carts.
4. Tab: Wishlist — view/remove items; move-to-cart keeps wishlist row.
5. Tab: Wallet — balance, spendable, outstanding recovery, ledger, credit lots, admin credit/debit (permission-gated; recovery rules apply).
6. Tab: Referrals — invite code, referred-by, successful referrals, reward events / expiry.
7. Existing tabs remain: overview, addresses, preferences, notes, activity/audit.

**Acceptance criteria:**

- Customer show loads without N+1 for summary counts.
- Orders tab lists only that customer’s orders.
- Placeholders for Orders/Wallet/Wishlist are replaced by real tabs.
- `CustomerProfile::orders()` relationship exists and is used.
- Outstanding recovery (if any) is visible on overview and Wallet tab.

**Test scenarios:** customer with zero activity; customer with orders + wallet + recovery + cart; unauthorized role cannot open wallet mutate actions.

---

### 3.2 Cart

**Goal:** Persist carts per customer (admin-visible); price via existing engine; retain conversion history.

**Actors:** Admin with cart view/manage permissions; later storefront via same services.

**Workflows:**

1. Ensure **active** cart for customer (create empty if missing).
2. Add/update/remove line (`product_id`, `qty_milli`).
3. Reprice on demand via `CartPricingService::priceCart`.
4. Optional: apply entered coupon code for preview only (does not reserve claim until order create).
5. On successful order create that consumed the cart: set cart `status = converted`, set `converted_order_id`, **preserve** the converted cart and its lines; create a **new empty active** cart for the customer.

**Owner decisions:**

- Converted carts are preserved; a fresh active cart is created (**D32**).
- Active carts do **not** automatically expire (**D33**).

**Acceptance criteria:**

- At most one `active` cart per customer (unique constraint / partial uniqueness strategy).
- Converted carts remain queryable for history; they are not deleted or line-cleared in place as the sole row.
- Inactive/missing products surface as line errors on reprice; do not silently charge.
- Quantities use existing milli-quantity representation.
- Admin can view active cart (and converted history) from Customer 360.

**Test scenarios:** add/update/remove; reprice with deal + coupon; duplicate active cart rejected; convert preserves old cart and creates new active; product deactivated still visible but flagged; no TTL auto-abandon.

---

### 3.3 Wishlist

**Goal:** Persist product interest list per customer.

**Actors:** Admin view/manage; later storefront via same services.

**Workflows:**

1. Add product (idempotent unique per customer+product).
2. Remove product.
3. “Move to cart” adds/updates cart line; **does not remove** the wishlist item (**D34**).

**Acceptance criteria:**

- Unique `(customer_profile_id, product_id)`.
- Inactive products remain listed but marked unavailable.
- Admin wishlist tab on Customer 360.

**Test scenarios:** add duplicate ignored/rejected cleanly; remove; move-to-cart creates/updates cart line **and** leaves wishlist row.

---

### 3.4 Wallet

**Goal:** Auditable customer store credit with immutable ledger, credit-lot tracing, cached balances, and non-bypassable outstanding recovery.

**Actors:**

- View: `wallet.view`
- Adjust: `wallet.adjust` (admin credit/debit with mandatory reason + note)
- System posters: cashback accrual/reversal, referral reward/reversal, recovery offset, expiry clawback, spend allocation (service-only)
- **Deferred:** order wallet payment on admin manual orders; refund-to-wallet destination (**D36 / D37**)

**Workflows:**

1. Lazy-create wallet account on first credit or first Customer 360 wallet tab open.
2. Post ledger entry (credit/debit) inside DB transaction with row lock on wallet account; update cached fields; maintain credit lots and allocation rows (§5).
3. Admin adjustment requires reason code + free-text note; writes immutable ledger + `AuditLogger` (**D35**).
4. **Outstanding recovery:** when a refund reversal cannot fully reclaim an original reward because funds were spent, increase `outstanding_recovery_paise` for the shortfall (**D15**). While `outstanding_recovery_paise > 0`, **block all wallet spending** (**D16**). No administrator may override this restriction (**D18**).
5. **Credit offset order:** all future wallet credits (cashback, referral rewards, admin credits, and any later credit types) **first** reduce `outstanding_recovery_paise`; only the remainder becomes a spendable credit lot (**D17**).
6. **Expiry** clawbacks expire only **remaining unspent** lot balance; expiry **never** creates outstanding recovery for amounts already spent (§5.4).
7. Spending and expiry use FIFO lot order (§5.3).

**Acceptance criteria:**

- Accounting invariants in §5.1 hold and are testable.
- Ledger rows immutable (corrections via new entries only).
- Idempotency key prevents duplicate system posts.
- All amounts integer paise.
- Admin cannot clear recovery or force spend while recovery > 0.
- Every spend/reversal/expiry debit that consumes lot balance writes allocation row(s).

**Test scenarios:** credit; debit; overdraft rejected; duplicate idempotency key no-ops/rejects; spent cashback refund → recovery; expiry of partially spent lot claws only remainder (no recovery); subsequent credits offset recovery first; admin cannot bypass spend block; lot allocations sum correctly.

---

### 3.5 Cashback

**Goal:** Configurable accrual of wallet credits from orders, with confirmation-time snapshots, mandatory completed+settled credit gate, refund reversal, and FIFO expiry.

**Actors:** Admin configures rules and Cashback settings (`cashback.manage` / view); system snapshots, credits, reverses; admin views accruals (`cashback.view`).

**Workflows:**

1. Define cashback rules (percent bps and/or fixed paise, MOV, window, optional product/category scope, per-rule expiry days, priority).
2. **Winner selection (default):** among eligible rules for an order, **highest eligible wins**; **stacking initially disabled** via `cashback.stacking_enabled = false` (**D6**).
3. **Base amount:** final merchandise net after applicable discounts (deals, coupons, admin merchandise adjustments), **excluding delivery** (**D7**) — aligned with Phase 10 `merchandise_net_paise` semantics.
4. **Confirmation-time evaluation (mandatory timing):** at **successful order confirmation**, evaluate eligible rules, select winner(s) per stacking setting, and **snapshot** reward type, reward value / calculation terms, base used, and expiry **duration** (days). Later rule edits or deactivation must not change this snapshot (**D11** timing corrected — snapshot at confirmation, not at credit).
5. **Credit gate (mandatory, non-configurable):** credit wallet **only** when `order_status = completed` **and** payment is successfully settled, using the confirmation snapshot. Posting is **idempotent**. These conditions **cannot** be disabled via Admin settings (**D8** + §3.8.2).
6. On credit: create wallet credit + credit lot; set `expires_at = credited_at + snapshotted_expiry_days` (null days ⇒ non-expiring lot if rule/settings allow null).
7. **Multiple credits:** `cashback.multiple_credits_enabled` initial default **`true`**. When enabled, each qualifying order may earn its **own** independent accrual, wallet credit lot, and expiry. When disabled, a customer may receive at most one posted cashback credit (subsequent orders snapshot/skip per service rules — no second credit).
8. **Refunds:** successful refunds trigger cashback reversal against the order’s accrual/lot (**D12**). Partial refunds reverse **proportionally**; full refunds reverse the **full** snapshotted amount (**D13**). Original credit ledger row stays immutable; reversal = separate ledger entries + lot/allocation updates (**D14**). Unspent lot balance is consumed first; shortfall of already-spent amount → outstanding recovery (**D15**).
9. FIFO expiry processing on remaining lot balances only (**D19**, §5.4).

**Acceptance criteria:**

- Snapshot written at confirmation; credit only after completed+settled; idempotent credit.
- No settings key can disable the completed+settled credit gate.
- Stacking off unless `cashback.stacking_enabled`; multiple order credits gated by `cashback.multiple_credits_enabled`.
- Refund reversal uses lot remaining vs consumed; recovery only for spent shortfall.
- Rule disable after confirmation does not alter snapshot or later credit amount.

**Test scenarios:** confirmation snapshots without crediting; completed+settled credits once; unpaid/cancelled never credits; rule changed after confirmation does not change credit; stacking disabled picks highest only; multiple_credits on/off; full/partial refund reverse; spent → recovery; expiry claws unspent only; duplicate credit job safe.

---

### 3.6 Referrals

**Goal:** Attribute new customers to referrers at registration; reward via wallet when first eligible order completes with settled payment; support campaign controls, attribution snapshots, refund reversal, and FIFO expiry.

**Actors:** Admin view/manage (`referrals.view`, `referrals.manage`); system attribution + reward.

**Workflows:**

1. Each customer gets a unique referral code automatically: prefix `NB-REF-` + unique sequence via `CodeSequenceService` (**D26**).
2. On registration/create, optional referral code sets `customer_profiles.referred_by` **once**; attribution **cannot** change later (**D24**). Snapshot at attribution: referrer/referee reward amounts and **independent** expiry durations from then-current Referral settings (**D25**, **D29**). Null expiry days are permitted as an Admin choice meaning **non-expiring** for that reward type.
3. Campaign controls: enable/disable + start/end (**D22**). Deactivation or expiry of the campaign **blocks new attributions only**. Existing attributed customers **retain snapshotted reward eligibility** and **can still earn** rewards after the campaign ends when their first qualifying order is completed and payment is settled (**D23** clarified).
4. Both referrer and referred-customer rewards are configurable; initial defaults **₹50** referrer / **₹0** referred (**D20**, **D21**).
5. Reward trigger: referred customer’s **first eligible** order is **completed** and payment **successfully settled** (**D27**).
6. Post wallet credits per snapshotted amounts; create `referral_reward_events` + credit lots (`expires_at` from credit time + snapshotted days, or null if non-expiring).
7. Successful refunds of the **qualifying** order reverse referral rewards (**D28**, **D43** — Option A):
   - **Partial refund:** reverse proportionally to the refunded eligible merchandise amount (integer paise only).
   - **Full refund:** reverse the entire referral reward (any remaining unreversed amount).
   - Cumulative referral reward reversals **must never exceed** the original referral reward amount.
   - Preserve the original referral reward ledger entry as **immutable**; record every reversal as a **separate** immutable wallet ledger entry.
   - Repeated refund processing must be **idempotent** (no duplicate reversals).
   - Spent shortfall on a reversal → outstanding recovery (same wallet rules as cashback).
8. Expiry configurable independently per reward type (**D29**); FIFO processing (**D31**).
9. Unlimited referrals initially permitted (**D30**).
10. Anti-abuse: no self-referral; block if referrer == referee; optional same-mobile/email checks.

**Acceptance criteria:**

- `referred_by` set at most once; codes unique; format `NB-REF-` + sequence.
- Reward events idempotent per `(referred_customer, reward_type)`.
- Rewards only via wallet ledger.
- Attribution snapshots immutable after set.
- Campaign off: no new attribution; prior attributions still reward on qualifying order.
- Partial/full refund reversals follow **D43**; cumulative reversals capped at original reward; original credit ledger row never mutated.

**Test scenarios:** attribute on create; reject self-referral; reward after campaign ended if attributed earlier; reward once on first completed+settled order; second order no extra reward; proportional partial-refund reversal; multiple partials cumulative with cap; full refund clears remaining; idempotent re-process; expiry FIFO; unlimited referrals; separate referrer/referee expiry including null=non-expiring.

---

### 3.7 Reorder

**Goal:** Rebuild a new order/cart from a previous **completed** order with fresh pricing and availability.

**Actors:** Admin with `orders.create` + customer view; service reusable later for storefront.

**Workflows:**

1. From customer order history or order show → “Reorder”.
2. Reject sources that are not `completed` (**D38**).
3. Load source order items; skip inactive/missing products (report skips).
4. Build cart lines with quantities from source (milli).
5. Reprice via `CartPricingService` using **current** prices and stock; do **not** clone expired coupon codes automatically; admin may enter a new code.
6. Confirm address/store defaults from customer; create via `OrderService::createManualOrder` (or “load into cart” only).

**Acceptance criteria:**

- New order has new `order_code` and current catalogue prices unless a live deal applies.
- Partial availability produces explicit skip list; proceed when ≥1 valid line remains (default allow partial).
- Inventory reservation follows existing order create rules.

**Test scenarios:** full reorder; partial skips; empty after skips fails validation; non-completed source rejected.

---

### 3.8 Admin-configurable settings (Cashback, Coupons, Referrals)

**Goal:** Centralize business-policy knobs for Cashback, Coupons, and Referrals under Admin Settings (extending `SystemSettingService` / settings UI patterns), without allowing UI to bypass financial integrity.

**Owner decisions:**

- Centralized Admin-configurable settings for Cashback, Coupons, Referrals (**D1**).
- Previously approved decisions become **initial default** setting values (**D2**).
- Settings are **permission-controlled** and **audit-logged** (**D3**); separate **view** vs **update** where appropriate (**D40**).
- Changes apply **prospectively** only; existing orders, coupon claims, referral attributions, cashback confirmation snapshots, and wallet transactions retain applicable snapshots (**D4**).
- Financial integrity requirements are **never** bypassable through UI settings (**D5**).
- Coupon settings expose configurable business policies while retaining all previously approved Phase 10 defaults (**D39**); this is a **required** Phase 11 slice (**§12**).

#### 3.8.1 Configurable business policies (settings UI may change)

| Domain | Setting (illustrative keys) | Initial default |
|---|---|---|
| Cashback | `cashback.enabled` | `true` |
| Cashback | `cashback.stacking_enabled` | `false` (highest eligible wins) |
| Cashback | `cashback.multiple_credits_enabled` | `true` (each qualifying order may earn its own credit/lot/expiry) |
| Cashback | Per-rule rate/flat, MOV, window, priority, `expires_days_after_credit` | Rule CRUD; null expiry days = non-expiring if Admin chooses |
| Coupons | Global MOV (`minimum_order_value_paise`) | ₹1,000 (`100000` paise) — already exists |
| Coupons | Pending claim TTL minutes | `30` |
| Coupons | Daily/calendar timezone | `Asia/Kolkata` |
| Coupons | Window end semantics | exclusive end `starts_at <= now < ends_at` |
| Coupons | Single-winner / no coupon stacking | `true` |
| Coupons | Auto may replace lower-value manual | `true` |
| Coupons | Tie-break policy | higher discount → lower priority → lower ID; retain manual on equal benefit |
| Coupons | Full refund restores one whole redemption; partial never restores | as Phase 10 |
| Coupons | Cooldown recompute-after-restore | as Phase 10 §6.3 |
| Coupons | Delivery custom text max | `500` |
| Coupons | bps scale / round_half_up | documented constants — prefer **read-only** in UI (§17) |
| Referrals | `referral.enabled` | `true` |
| Referrals | `referral.starts_at` / `referral.ends_at` | null/open or seeded campaign window |
| Referrals | `referral.reward_referrer_paise` | `5000` (₹50) |
| Referrals | `referral.reward_referee_paise` | `0` |
| Referrals | `referral.referrer_expires_days` | Admin-configurable; **null allowed = non-expiring** |
| Referrals | `referral.referee_expires_days` | Independent Admin-configurable; **null allowed = non-expiring** |
| Referrals | `referral.max_referrals_per_referrer` | `null` (unlimited) |

Phase 10 **calculation laws** (two-tier alt-from-realized-main, deal lines get no coupon discount, item accounting columns, claim state machine) remain implemented behaviour; settings expose **policy knobs** only — **no redesign** of pricing calculations, coupon selection mathematics, or redemption state machines.

**Removed from settings (do not add):** `cashback.credit_requires_completed_and_settled` — credit gate is mandatory in services only.

#### 3.8.2 Mandatory financial safeguards (never bypassable via settings UI)

| Safeguard | Rule |
|---|---|
| Cashback credit gate | Credit only if `order_status = completed` **and** payment successfully settled; posting idempotent |
| Confirmation snapshot immutability | Cashback rule selection + terms snapshotted at successful order confirmation; later rule/setting changes do not alter it |
| Ledger immutability | No UPDATE/DELETE of posted wallet ledger rows |
| Snapshot retention | Existing orders, claims, attributions, cashback snapshots, wallet txs retain history when settings change |
| Prospective settings | New setting values apply only to future evaluations / new attributions |
| Outstanding recovery spend block | `outstanding_recovery_paise > 0` ⇒ no wallet spend; **no admin override** |
| Credit offset recovery first | All credits offset recovery before creating/increasing spendable lots |
| Expiry ≠ recovery | Expiry claws **unspent remaining** only; never creates recovery for previously spent amounts |
| Refund reversal integrity | Successful refunds produce reversing ledger entries; originals preserved; spent shortfall may create recovery |
| Idempotency + locking | System money posts require idempotency keys; wallet account row locked in transaction |
| Integer paise only | No float money |
| Phase 10 monetary laws | Alt-from-realized-main, deal exclusion from coupon discount, merchandise net semantics — not toggleable into incorrect math |
| Overdraft on spendable funds | Reject debits that would overdraw spendable balance |

---

## 4. Proposed data model

### 4.1 Entity relationship (conceptual)

```mermaid
erDiagram
    CustomerProfile ||--o{ Cart : owns
    Cart ||--|{ CartItem : contains
    Product ||--o{ CartItem : referenced
    CustomerProfile ||--|{ WishlistItem : wishes
    Product ||--o{ WishlistItem : referenced
    CustomerProfile ||--o| WalletAccount : owns
    WalletAccount ||--|{ WalletLedgerEntry : posts
    WalletAccount ||--|{ WalletCreditLot : tracks_fifo
    WalletCreditLot ||--|{ WalletCreditLotAllocation : consumed_by
    WalletLedgerEntry ||--o{ WalletCreditLotAllocation : debit_side
    CustomerProfile ||--o| ReferralCode : has
    CustomerProfile ||--o| CustomerProfile : referred_by
    ReferralAttribution }o--|| CustomerProfile : referrer
    ReferralAttribution }o--|| CustomerProfile : referred
    ReferralRewardEvent }o--|| ReferralAttribution : from
    CashbackRule ||--o{ CashbackAccrual : generates
    CashbackAccrual }o--|| Order : source
    CashbackAccrual }o--|| WalletLedgerEntry : posts
    Order }o--|| CustomerProfile : placed_by
    SystemSetting ||--|| SystemSetting : commerce_policies
```

### 4.2 Tables (proposed)

#### `carts`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| customer_profile_id | FK | |
| status | string | `active`, `converted`, `abandoned` (abandoned manual/ops only — no auto TTL) |
| coupon_code_preview | string nullable | preview only; not a reservation |
| converted_order_id | FK nullable | set when converted |
| last_priced_at | timestamp nullable | |
| pricing_snapshot | json nullable | last `CartPricingService` summary |
| created_by / updated_by | FK nullable | |
| timestamps | | |

**Constraints:** at most one row with `status = active` per `customer_profile_id`.

**v1 conversion:** mark current cart `converted` + `converted_order_id`; **insert new active cart**.

#### `cart_items`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| cart_id | FK | |
| product_id | FK | |
| qty_milli | unsigned bigint | |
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
| customer_profile_id | FK unique | |
| currency | char(3) | default `INR` |
| balance_paise | bigint | cached ledger sum; never edit without ledger |
| outstanding_recovery_paise | bigint | ≥ 0; spend blocked while > 0 |
| status | string | `active`, `frozen` |
| timestamps | | |

Derived (not necessarily persisted): `spendable_balance_paise` — see §5.1.

#### `wallet_ledger_entries`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| wallet_account_id | FK | |
| direction | string | `credit` / `debit` |
| amount_paise | unsigned bigint | always positive; sign via direction |
| balance_after_paise | bigint | snapshot after post |
| outstanding_recovery_after_paise | bigint | snapshot after post |
| reason | string | see §5.5 |
| reference_type / reference_id | morph nullable | |
| idempotency_key | string unique | required for system posts |
| note | text nullable | mandatory for admin adjustments |
| created_by | FK nullable | |
| created_at | timestamp | no `updated_at` |

#### `wallet_credit_lots`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| wallet_account_id | FK | |
| source_ledger_entry_id | FK | originating credit entry |
| source_type | string | `cashback`, `referral`, `admin`, … |
| source_reference_type / id | morph nullable | accrual / reward event / etc. |
| original_paise | unsigned bigint | amount that entered the lot after recovery offset |
| remaining_paise | unsigned bigint | unspent, unexpired, unreversed remainder |
| expires_at | timestamp nullable | null = non-expiring |
| status | string | `open`, `depleted`, `expired`, `reversed` |
| timestamps | | |

#### `wallet_credit_lot_allocations` (spend / reversal / expiry trace)

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| wallet_credit_lot_id | FK | lot consumed |
| wallet_ledger_entry_id | FK | debit (or paired) ledger entry |
| amount_paise | unsigned bigint | portion of that debit taken from this lot |
| purpose | string | `spend`, `refund_reversal`, `expiry_clawback`, `admin_debit`, … |
| created_at | timestamp | |

**Invariant:** for each lot, `sum(allocations.amount_paise) + remaining_paise + reversed_out_of_band_if_any = original_paise` under the status transitions defined in §5.3–§5.4 (implementation must keep this reconcilable).

#### `cashback_rules`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | string | |
| is_active | bool | |
| rate_bps | int nullable | |
| flat_paise | bigint nullable | |
| minimum_order_paise | bigint nullable | |
| starts_at / ends_at | timestamps | |
| eligibility_scope | string | `all_orders` / scoped (v2) |
| expires_days_after_credit | int nullable | duration snapshotted at **confirmation**; null = non-expiring |
| priority | int | tie-break — §17 |
| timestamps | | |

#### `cashback_accruals`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| cashback_rule_id | FK nullable | snapshot retains identity if rule deleted |
| order_id | FK | |
| customer_profile_id | FK | |
| status | string | `snapshot_pending_credit`, `posted`, `partially_reversed`, `reversed`, `expired`, `skipped` |
| base_paise | bigint | merchandise net at confirmation |
| accrued_paise | bigint | calculated reward at confirmation |
| reversed_paise | bigint | cumulative reversed after credit |
| expires_days_snapshot | int nullable | duration from confirmation snapshot |
| expires_at | timestamp nullable | set **at credit time** = credited_at + days; null if non-expiring |
| rule_snapshot | json | reward type, value/terms, stacking mode, rule identity, expiry days |
| confirmed_at | timestamp | successful order confirmation |
| credited_at | timestamp nullable | when wallet credit posted |
| wallet_ledger_entry_id | FK nullable | |
| wallet_credit_lot_id | FK nullable | |
| confirmation_idempotency_key | string unique | e.g. `cashback:confirm:{order_id}` |
| credit_idempotency_key | string unique nullable | e.g. `cashback:credit:{order_id}` |
| timestamps | | |

#### `referral_codes`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| customer_profile_id | FK unique | |
| code | string unique | `NB-REF-` + zero-padded sequence |
| is_active | bool | |
| timestamps | | |

#### `referral_attributions`

| Column | Type | Notes |
|---|---|---|
| referred_customer_profile_id | FK unique | |
| referrer_customer_profile_id | FK | |
| referral_code_used | string | |
| referrer_reward_paise_snapshot | bigint | |
| referee_reward_paise_snapshot | bigint | |
| referrer_expires_days_snapshot | int nullable | null = non-expiring |
| referee_expires_days_snapshot | int nullable | null = non-expiring |
| campaign_snapshot | json nullable | |
| attributed_at | timestamp | |
| timestamps | | |

Keep `customer_profiles.referred_by` as the pointer (set once).

#### `referral_reward_events`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| referrer_customer_profile_id | FK | |
| referred_customer_profile_id | FK | |
| order_id | FK nullable | |
| reward_type | string | `referrer` / `referee` |
| amount_paise | bigint | from attribution snapshot (immutable original reward `R`) |
| expires_days_snapshot | int nullable | |
| expires_at | timestamp nullable | set at credit time |
| wallet_ledger_entry_id | FK nullable | original credit entry only |
| wallet_credit_lot_id | FK nullable | |
| status | string | `posted`, `partially_reversed`, `reversed`, `expired`, `skipped` — use `partially_reversed` while cumulative ledger reversals `Ra` are in `(0, R)`; set `reversed` only when `Ra = R` (**D43**). Never mutate `amount_paise` |
| idempotency_key | string unique | credit posting key; refund reversals use separate idempotency keys per refund event |
| timestamps | | |

#### Settings storage

Reuse `system_settings` key/value rows. Updates authorize + audit via extended `SystemSettingService`.

---

## 5. Wallet accounting, lots, FIFO, expiry, and recovery

### 5.1 Cached fields and derived spendable balance

| Field | Definition |
|---|---|
| `balance_paise` | `sum(credit amounts) − sum(debit amounts)` from immutable ledger; cached on `wallet_accounts` |
| `outstanding_recovery_paise` | Obligation from refund reversals that could not reclaim spent reward amounts; ≥ 0 |
| `spendable_balance_paise` | If `outstanding_recovery_paise > 0` → **0 for spending purposes** (all spend blocked). Else → `balance_paise` |
| Credit-lot `remaining_paise` | Unconsumed remainder of a post-offset credit lot |
| Ledger | Append-only; every money movement is a new row |

**Invariants (testable):**

1. `balance_paise == ledger signed sum`.
2. `sum(open lots.remaining_paise) <= balance_paise` (lots track spendable credit origins; recovery offsets and non-lot edge cases must keep this reconcilable — prefer: after any credit fully applied, spendable credits exist only as lots).
3. Spend rejected when `outstanding_recovery_paise > 0` or when debit > `spendable_balance_paise`.
4. No admin UI path clears recovery or forces spend while recovery > 0.

### 5.2 Credit application (including recovery offset)

On any incoming credit of `C` paise (cashback, referral, admin, …), inside one locked transaction:

1. Let `R = outstanding_recovery_paise`.
2. `offset = min(C, R)`.
3. If `offset > 0`: reduce `outstanding_recovery_paise` by `offset`; post ledger entries that record the credit and the recovery offset so the **net** balance increase equals `C − offset` (recommended: credit `C`, then debit `offset` with `reason = recovery_offset`, or an equivalent paired posting that preserves auditability).
4. `lot_amount = C − offset`.
5. If `lot_amount > 0`: increase balance by net `lot_amount` (via the postings above) and create a `wallet_credit_lots` row with `original_paise = remaining_paise = lot_amount`, `expires_at` per source rules.
6. If `lot_amount = 0`: no new spendable lot.

### 5.3 FIFO spend allocation

When spending (future storefront / later API; admin spend deferred for manual orders):

1. Require `outstanding_recovery_paise == 0` and `amount <= balance_paise`.
2. Select open lots with `remaining_paise > 0` in order:
   - **Primary:** `expires_at ASC` with **NULL `expires_at` last** (non-expiring admin/other credits spend **after** all dated lots).
   - **Secondary:** `id ASC` (stable).
3. Consume from each lot; for each consumption write `wallet_credit_lot_allocations` (`purpose = spend`) linking lot ↔ debit ledger entry.
4. Reduce `remaining_paise`; mark `depleted` when zero.
5. Post single spend debit ledger entry (or split — prefer one debit + multiple allocations).

**Non-expiring admin credits:** participate in spend only after every open lot that has a non-null `expires_at` is exhausted (still FIFO among non-expiring by `id ASC`).

### 5.4 Expiry vs recovery (critical distinction)

**Expiry job** (FIFO among due lots):

1. Select lots where `expires_at <= now`, `remaining_paise > 0`, status `open`.
2. Order by `expires_at ASC`, then `id ASC`.
3. For each lot, clawback **only `remaining_paise`** (the unspent amount):
   - Post `expiry_clawback` debit.
   - Write allocation `purpose = expiry_clawback`.
   - Set `remaining_paise = 0`, status `expired`.
4. **Do not** increase `outstanding_recovery_paise` because earlier spent portions “reached expiry.” Spent money is already gone from the lot; expiry does not recreate an obligation for it.

**Refund reversals** (may create recovery):

1. Identify the original credit lot via accrual/reward → `wallet_credit_lot_id` (or `source_ledger_entry_id`).
2. Let `target =` reversal amount due (cashback: full or proportional per **D13**; referral: full or proportional per **D43** / §7).
3. `unspent = lot.remaining_paise`.
4. `from_lot = min(target, unspent)`; `shortfall = target − from_lot` (previously consumed amount).
5. Debit `from_lot` from balance; allocate `purpose = refund_reversal`; reduce `remaining_paise`.
6. If `shortfall > 0`: increase `outstanding_recovery_paise` by `shortfall` (**no** fabricated lot debit beyond remaining).
7. Never mutate the original credit ledger row.

### 5.5 Numerical recovery example

All figures in ₹ for readability (stored as paise).

| Step | Event | Lot A remaining | Balance | Outstanding recovery | Spendable? |
|---|---|---|---|---|---|
| 0 | Start | — | 0 | 0 | yes (0) |
| 1 | Cashback credit ₹100 (lot A) | 100 | 100 | 0 | yes 100 |
| 2 | Spend ₹70 (allocates 70 from A) | 30 | 30 | 0 | yes 30 |
| 3 | Full refund reverses ₹100 cashback | 0 | 0 | **70** | **blocked** |
| 4 | Admin credit ₹50 (offsets recovery) | — | 0 | **20** | **blocked** |
| 5 | Cashback credit ₹30 (offsets 20; lot B = 10) | B:10 | 10 | **0** | yes 10 |

At step 3: original credit ledger row remains; separate `cashback_reversal` debit 30 + recovery +70. Expiry is irrelevant here. If instead at step 2 nothing was spent and lot A expired, clawback would debit 100 and recovery would stay 0.

### 5.6 Reason codes (initial)

| Reason | Direction | Typical actor |
|---|---|---|
| `admin_adjustment` | credit or debit | Admin |
| `cashback_accrual` | credit | System |
| `cashback_reversal` | debit | System (refund) |
| `referral_reward` | credit | System |
| `referral_reversal` | debit | System (refund) |
| `recovery_offset` | debit (paired with credit) | System |
| `expiry_clawback` | debit | System |
| `wallet_spend` | debit | System (later) |
| `order_wallet_payment` | debit | System (**deferred**) |
| `refund_to_wallet` | credit | System (**deferred**) |

### 5.7 Other ledger rules

1. Idempotency for system posts; duplicates return existing entry.
2. Frozen wallets: reject customer-initiated spend; allow integrity posts (reversal, recovery offset, expiry).
3. Admin debit while recovery > 0: **blocked** except system integrity postings (reversals/offsets/expiry). No override to “spend anyway.”
4. Audit every admin adjustment (`wallet.adjusted`) with reason + note.
5. INR paise only; UI never writes balance/recovery directly.

---

## 6. Cashback rules (detail)

1. **Confirmation:** on successful order confirmation, if `cashback.enabled` and (if `multiple_credits_enabled = false`, customer has no prior posted/pending cashback credit), evaluate active rules in window against `merchandise_net_paise`.
2. **Stacking:** if `stacking_enabled = false`, pick highest calculated reward; ties → priority then lower rule id (§17 for priority direction).
3. **Snapshot:** persist reward type, value/terms, base, accrued paise, expiry **days**, rule identity, stacking mode. Status `snapshot_pending_credit`. Idempotent on `confirmation_idempotency_key`.
4. **Credit (mandatory):** only when order `completed` **and** payment successfully settled. Use snapshot only (ignore live rule). Post credit + lot; `expires_at = credited_at + expires_days_snapshot` (or null). Status `posted`. Idempotent on `credit_idempotency_key`.
5. **No settings bypass** of step 4.
6. **Refund reversal:** proportional for partial; full for full; lot remaining vs shortfall → recovery (§5.4). Basis for proportion — §17.
7. **Rule disable after confirmation:** snapshot and eventual credit unchanged.

---

## 7. Referral rules (detail)

1. **Code format:** `NB-REF-` + unique sequence (`CodeSequenceService`); pad length — §17.
2. **Attribution:** only when campaign enabled and within start/end; set once; snapshot both reward amounts and **separate** expiry days (null = non-expiring Admin choice).
3. **Self-referral:** reject same person / email / mobile (best-effort).
4. **Campaign off / ended:** **no new attributions**. Existing attributions **keep** snapshotted eligibility and **still receive rewards** when first qualifying order completes with settled payment.
5. **Reward trigger / amounts:** first eligible completed + settled order; amounts from attribution snapshots.
6. **Posting:** ledger + reward events + lots; `expires_at` at credit time from snapshotted days.
7. **Refund of qualifying order (Option A — proportional; Owner Approved D43):**
   - Let `R` = original referral reward amount in paise (per reward type / event; immutable).
   - Let `M0` = original eligible merchandise amount in paise for the qualifying order (the merchandise base used when the reward was granted; integer paise).
   - Let `Mr` = **cumulative** refunded eligible merchandise amount in paise for that order after this refund settles (integer paise; never exceed `M0`).
   - **Desired cumulative reversal** `Rc = floor((R × Mr) / M0)` when `M0 > 0` (integer-paise only; round toward zero / floor). If the refund is a **full** refund of the order (or `Mr` covers the entire eligible merchandise), set `Rc = R`.
   - Let `Ra` = sum of referral reversal amounts already posted for this reward event (integer paise).
   - **This refund’s reversal** `Δ = min(Rc − Ra, R − Ra)`. Cap so cumulative reversals never exceed `R` (`Ra + Δ ≤ R`).
   - If `Δ ≤ 0`, no new reversal (idempotent / no-op).
   - Otherwise post a **separate** immutable `referral_reversal` ledger debit of `Δ` paise; **never** mutate the original `referral_reward` credit row.
   - Multiple partial refunds accumulate via `Mr` / `Ra`; the final reversal is always capped at remaining unreversed reward (`R − Ra`).
   - Spent shortfall on each reversal → outstanding recovery (§5.4).
8. **Unlimited** referrals initially (`max_referrals_per_referrer` null).

---

## 8. Reorder rules

1. **Eligible sources:** `OrderStatus::Completed` only.
2. **Line handling:** map each `OrderItem` → `{product_id, qty_milli}`; skip missing/inactive products.
3. **Pricing / stock:** always current via `CartPricingService` + inventory checks; no historical payable replay.
4. **Coupons:** do not auto-apply historical codes by default.
5. **Partial success:** proceed when ≥1 valid line remains.
6. **Create / cart paths:** `OrderService::createManualOrder` or load into active cart.

---

## 9. Integration map

```mermaid
flowchart LR
    subgraph admin [Admin Livewire]
        CustShow[Customers Show 360]
        OrdCreate[Orders Create]
        SettingsUI[Settings Cashback Coupons Referrals]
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
        SettingsSvc[SystemSettingService extensions]
    end

    subgraph existing [Existing Phase 8 to 10]
        Inv[Inventory reservations]
        Pay[Payments and refunds]
        Promo[Coupons and deals]
        Audit[AuditLogger]
    end

    CustShow --> CartSvc
    CustShow --> WishSvc
    CustShow --> WalletSvc
    CustShow --> RefSvc
    CustShow --> ReorderSvc
    SettingsUI --> SettingsSvc
    ReorderSvc --> CartSvc
    ReorderSvc --> OrderSvc
    CartSvc --> PriceSvc
    OrdCreate --> OrderSvc
    OrderSvc --> PriceSvc
    OrderSvc --> Inv
    OrderSvc --> Promo
    OrderSvc --> CashSvc
    CashSvc --> WalletSvc
    RefSvc --> WalletSvc
    Pay --> CashSvc
    Pay --> RefSvc
    SettingsSvc --> Audit
```

| Integration | Phase 11 behavior |
|---|---|
| Customers | Extend Show tabs; add `orders()` relation |
| Orders | Confirmation → cashback snapshot; list on 360; reorder path |
| Payments / refunds | Settled payment + completed → cashback/referral **credit**; successful refund → cashback reverse (**D13**) + referral reverse (**D43** proportional / full remaining) via shared wallet recovery rules (§5.4). **Refund-to-wallet deferred** |
| Inventory | Unchanged; enforced at order create / reorder |
| Coupons / deals | Via `CartPricingService`; Phase 10 math unchanged; **required** Coupon policy settings UI |
| Settings | Cashback / Coupon / Referral pages; view vs update permissions; prospective; audited |
| Audit logs | All admin money/cart/settings mutations |

**Lifecycle dependency:**

1. Successful order confirmation → `CashbackService::snapshotForOrder` (idempotent).
2. Order completed **and** payment settled → `CashbackService::creditFromSnapshot` + `ReferralService::maybeRewardForOrder` (idempotent).
3. Refund successfully settled → `CashbackService::reverseForRefund` + `ReferralService::reverseForQualifyingRefund`.
4. Scheduled `ExpireWalletCreditLotsJob` → unspent-only clawbacks (§5.4).

---

## 10. Admin UI plan

### 10.1 Customer Show tabs (target)

| Tab | Content | Permission |
|---|---|---|
| Overview | KPIs including balance, spendable, recovery | `customers.view` |
| Addresses | Existing | `customers.manage-addresses` |
| Preferences | Existing | `customers.manage-preferences` |
| Notes | Existing | `customers.view-notes` |
| Orders | Order table + reorder | `customers.view` + `orders.view` / `orders.create` |
| Cart | Active + converted history | `cart.view` / `cart.manage` |
| Wishlist | List + move-to-cart | `wishlist.view` / `wishlist.manage` |
| Wallet | Balance, recovery, ledger, lots | `wallet.view` / `wallet.adjust` |
| Referrals | Code, attribution, rewards | `referrals.view` |
| Activity | Audit | `customers.view` |

### 10.2 Settings and global pages

| Page | Content | View permission | Update permission |
|---|---|---|---|
| Settings → Coupons policies | Phase 10 configurable policies (required slice) | `coupons.settings.view` (or `settings.view`) | `coupons.settings.update` (or `settings.update`) |
| Settings → Cashback | enable, stacking, multiple_credits; link to rules | `cashback.view` | `cashback.manage` |
| Cashback rules CRUD | windows, rates, expiry days, priority | `cashback.view` | `cashback.manage` |
| Settings → Referrals | enable, window, rewards, separate expiry days (null=non-expiring), max referrals | `referrals.view` | `referrals.manage` |
| Wallets index (optional later) | search, recovery/frozen filters | `wallet.view` | — |

**UI constraint:** no toggle for “credit without completed+settled”; no control that disables recovery spend block or ledger immutability.

### 10.3 Proposed permissions

| Permission | Purpose |
|---|---|
| `cart.view` / `cart.manage` | Cart |
| `wishlist.view` / `wishlist.manage` | Wishlist |
| `wallet.view` / `wallet.adjust` | Wallet |
| `cashback.view` / `cashback.manage` | Accruals / rules / cashback settings |
| `referrals.view` / `referrals.manage` | Attribution / referral settings |
| `coupons.settings.view` / `coupons.settings.update` | Coupon policy settings (required); map to existing `settings.*` if preferred for consistency |

---

## 11. Services and application structure (proposed)

| Service | Responsibility |
|---|---|
| `CartService` | Active cart, lines, reprice, convert (preserve + new active) |
| `WishlistService` | Add/remove/move-to-cart (keep wishlist) |
| `WalletLedgerService` | Ledger, lots, allocations, recovery offset, spend/expiry helpers, invariants |
| `CashbackService` | Confirm snapshot; credit from snapshot; refund reverse; settings-aware eligibility |
| `ReferralService` | Codes, attribute+snapshot, grant/reverse rewards (incl. post-campaign) |
| `ReorderService` | Completed-only reorder |
| `SystemSettingService` (extend) | Cashback / Coupon / Referral keys; view/update authorize + audit |

---

## 12. Phased implementation slices

Implementation is **not** authorized by this document.

| Slice | Scope | Depends on |
|---|---|---|
| **11.A** | Customer 360 Orders tab + `orders()` relation + KPI counts | Existing orders |
| **11.B** | Cart + Wishlist tables/services + Customer tabs | 11.A optional |
| **11.C** | Wallet accounts + ledger + lots + allocations + recovery + admin adjust UI | — |
| **11.D** | Cashback rules + settings (`stacking`, `multiple_credits`) + confirmation snapshot + completed/settled credit + reversal/expiry | 11.C; order + payment hooks |
| **11.E** | Referral codes/sequence + attribution snapshots + campaign settings + post-campaign rewards + reversal/expiry | 11.C; payment/refund hooks |
| **11.F** | Reorder service + UI (completed only, current price/stock) | 11.B recommended |
| **11.G** (**required**) | Coupon policy settings UI exposing Phase 10 configurable policies; view vs update permissions; **no** redesign of Phase 10 math/state machines | Existing coupons/settings |

Each slice: migrations (approved), models, services, Livewire, permissions, feature tests, Pint; run against `naatibasket_test`.

---

## 13. Acceptance criteria and test matrix (summary)

| Area | Must-pass tests |
|---|---|
| Customer 360 | Tabs; KPIs; recovery visible; unauthorized denied |
| Cart | Unique active; convert preserves + new active; no auto-TTL |
| Wishlist | Move-to-cart keeps wishlist |
| Wallet | Invariants; lot allocations; recovery block; credit offsets recovery; expiry unspent-only; admin cannot bypass |
| Cashback | Snapshot at confirmation; credit only completed+settled; idempotent; highest-wins; multiple_credits; refund reverse + recovery; rule change after confirm ignored |
| Referrals | Attribute once; campaign end still rewards existing attributions; separate expiries incl. null; refund reverse path |
| Reorder | Completed only; current price/stock |
| Coupon settings | Required UI; view vs update; Phase 10 defaults; math unchanged |
| Settings | Audit; prospective; no safeguard bypass toggles |
| Regression | Phase 1–10 suite green |

---

## 14. Owner decision register (approved)

### 14.1 Settings framework

| ID | Decision |
|---|---|
| D1 | Centralized Admin settings for Cashback, Coupons, Referrals |
| D2 | Prior approved decisions become initial defaults |
| D3 | Settings permission-controlled and audit-logged |
| D4 | Changes prospective; snapshots retained |
| D5 | Financial integrity never bypassable via UI settings |
| D39 | Coupon settings expose Phase 10 configurable policies (required slice) |
| D40 | Separate settings view vs update permissions where appropriate |
| D41 | `cashback.multiple_credits_enabled` configurable; initial default **enabled** |

### 14.2 Cashback and wallet recovery

| ID | Decision |
|---|---|
| D6 | Highest eligible cashback wins by default; stacking initially disabled |
| D7 | Base = merchandise net after discounts, excl. delivery |
| D8 | Credit only after completed + successful payment settlement (mandatory) |
| D9 | Each order has its own cashback credit and expiry (when multiple credits enabled) |
| D10 | Expiry duration configurable per rule; `expires_at` computed at **credit** from snapshotted days |
| D11 | Confirmation snapshot retained; later rule disable/change does not affect confirmed order |
| D12 | Successful refunds trigger cashback reversal |
| D13 | Partial refunds proportional; full refunds full amount |
| D14 | Original credit immutable; separate ledger entries |
| D15 | Spent shortfall on reversal → outstanding recovery |
| D16 | Outstanding recovery blocks wallet spending |
| D17 | Future credits offset recovery first |
| D18 | No admin override of spend restriction |
| D19 | Expiry uses FIFO; expires **unspent remaining only** (no recovery from expiry of spent amounts) |
| D42 | Evaluate/select/snapshot cashback at successful order confirmation; credit later |

### 14.3 Referrals

| ID | Decision |
|---|---|
| D20 | Referrer and referred rewards configurable |
| D21 | Defaults ₹50 / ₹0 |
| D22 | Campaign enable/disable + start/end |
| D23 | Campaign end blocks **new** attributions only; existing attributions keep snapshotted eligibility and can still earn on qualifying completed+settled order |
| D24 | Attribution at registration; immutable |
| D25 | Reward amounts + independent expiry durations snapshotted at attribution |
| D26 | Codes `NB-REF-` + unique sequence |
| D27 | Rewards after first eligible completed + settled order |
| D28 | Referral rewards reversed after successful refunds of qualifying order |
| D29 | Expiry configured **separately** for referrer vs referred; **null = non-expiring** allowed as Admin choice |
| D30 | Unlimited referrals initially |
| D31 | Referral expiry FIFO (unspent remaining only) |
| D43 | **Owner Approved — Option A:** Referral rewards are reversed **proportionally** based on the refunded eligible merchandise amount when a qualifying order is partially refunded. Full refunds reverse the entire referral reward. **Mandatory safeguards:** integer-paise precision only; cumulative reversals never exceed the original reward; original reward ledger entry immutable; each reversal is a separate immutable ledger entry; refund reprocessing idempotent |

### 14.4 Cart, wishlist, wallet ops, reorder

| ID | Decision |
|---|---|
| D32 | Converted carts preserved; fresh active cart created |
| D33 | Active carts do not auto-expire |
| D34 | Wishlist kept on move-to-cart |
| D35 | Admin wallet adjust: credit/debit, mandatory reason+note, immutable ledger, audit |
| D36 | Wallet spend on admin manual orders deferred |
| D37 | Refund-to-wallet deferred |
| D38 | Reorder: completed only; current prices and stock |

---

## 15. Explicit non-goals for Phase 11 implementation (when later approved)

- Customer-facing REST APIs (unless separately requested).
- Building a **competing** customer UI that discards the supplied storefront package — when storefront work is authorized, **adapt** `naati-basket-html-main` into Laravel Blade/Livewire per **§20** (planned only; not started).
- Redesigning Phase 10 coupon/deal/LMA math or redemption state machines (policy settings only).
- COD, GPS, live tracking.
- Multi-currency wallets.
- Wallet spend on admin manual orders (deferred).
- Refund-to-wallet destination (deferred).
- Support ticket system (placeholder until a later phase).
- Restyling or replacing the **admin** panel with storefront CSS/chrome.

---

## 16. Distinction guide

| Kind | Meaning | Examples |
|---|---|---|
| **Approved owner decision** | Locked product rule (§14) | Recovery blocks spend; confirmation-time cashback snapshot; campaign end still pays existing attributions; referral partial-refund **D43** Option A |
| **Initial configurable default** | Setting value at seed; Admin may change prospectively (§3.8.1) | `stacking_enabled=false`; `multiple_credits_enabled=true`; referrer ₹50; claim TTL 30m |
| **Mandatory non-bypassable safeguard** | Enforced in services; no settings toggle (§3.8.2) | Completed+settled credit gate; ledger immutability; expiry does not create recovery for spent amounts; referral reversal cumulative cap + integer paise (**D43**) |
| **Unresolved question** | Needs owner or implementation clarification (§17) | Payment status enum mapping; cashback proportional refund basis confirmation |

---

## 17. Unresolved technical questions

Only genuinely open **implementation** items remain. There is **no** remaining unresolved owner decision on referral partial-refund treatment (resolved as **D43** / Option A). Do not treat the items below as approved product defaults.

### 17.1 Implementation clarifications

1. **Payment “successfully settled” / order “confirmation” mapping:** which existing order/payment statuses constitute confirmation (for snapshot) vs settled+completed (for credit), and which refund statuses trigger reversal?
2. **Cashback proportional refund basis:** confirm `refunded_merchandise_paise / original_merchandise_net_paise` vs other bases.
3. **Cashback tie-break** when rewards are equal: priority ascending vs descending, then lower rule id?
4. **Initial seed cashback rule:** seed a default rule (e.g. 1% / 100 bps) or start with zero rules?
5. **Referral code pad length** for `NB-REF-` sequence.
6. **Phase 11 attribution channels:** admin create only vs also storefront registration with optional code (the delivered storefront `register.php` accepts `?ref=` in demo JS only — real attribution still needs an authorized backend path).
7. **Coupon settings v1 editability:** which Phase 10 knobs are editable vs read-only constants (bps scale / round mode likely read-only)?
8. **Storefront hosting model:** when authorized, Blade/Livewire inside this Laravel app vs continuing as a separate frontend talking to future APIs (Phase 11 default remains **no customer REST APIs** unless separately requested — see §20).

---

## 18. Current status and next action

| Area | Status |
|---|---|
| Phases 1–9 | Complete |
| Phase 10 | Closed |
| Phase 10 browser checks | Pending (verification only) |
| Phase 11 requirements / technical proposal | **This document (D43 + storefront UI plan recorded)** |
| Phase 11 implementation | **Not authorized** |
| Storefront HTML → Laravel integration | **Planned only (§20) — not started** |

**Next action:** Owner may review remaining §17.1 clarifications and the §20 storefront integration plan. Phase 11 backend implementation and frontend integration each require a later explicit approval prompt. No coding, migrations, asset copies, Blade conversion, or database changes until then.

---

## 19. Document change summary (this revision)

| Section | Update |
|---|---|
| Header / §0 | D43 + storefront plan retained; documentation-only / not integrated |
| §3.6 / §7 / §14 | **D43** Owner Approved Option A reconfirmed — no reopen |
| §4 `referral_reward_events` | Status model aligned with cumulative partial reversals (`partially_reversed` / `reversed` when `Ra = R`); original `amount_paise` immutable |
| §9 | Refund integration row cites **D13** + **D43** + §5.4 recovery |
| §15 | Clarified non-goal: do not replace/discard supplied storefront; adapt per §20 when authorized; do not restyle admin with storefront CSS |
| §16 | D43 listed under approved decisions / safeguards |
| §17 | Referral partial-refund **not** unresolved; technical clarifications retained |
| §20 | Storefront inventory + planned Blade/Livewire integration — **not implemented** |
| §18–§19 | Status + this validation summary |

**Confirmation:** Only `docs/phase-11-technical-proposal.md` was modified. No application implementation files, migrations, seeders, tests, routes, permissions, configuration, database records, or frontend assets were changed or copied. **Phase 11 implementation and storefront integration remain unauthorized.**

---

## 20. Frontend storefront UI integration (planned — not implemented)

**Status:** Planning / inventory only. Files were inspected at `C:\xampp\htdocs\naati-basket-html-main`. **Nothing from that directory has been copied into this Laravel repository.**

### 20.1 Classification (admin vs customer)

| Question | Finding |
|---|---|
| Is this the admin panel? | **No.** No Operations Dashboard, staff/roles, deal/coupon admin, inventory, or delivery-ops chrome. |
| Is this the customer storefront? | **Yes.** Home shop, product detail, basket, checkout, wishlist, wallet, referral, profile, addresses, orders, login/register. |
| Ambiguity | Low. README states static conversion of the Naati Basket React **website**; demo storage is browser-only. Treat as the external frontend developer’s customer UI deliverable. |

### 20.2 UI inventory (as found)

**Pages (`.php` extension; content is static HTML — no PHP backend in the package):**

| Page group | Files | Notes |
|---|---|---|
| Shop / marketing | `index.php`, `product.php` | Hero, categories, product grid, baskets, recipes/about sections |
| Commerce | `cart.php`, `checkout.php`, `order-confirmation.php` | Basket, checkout, confirmation (`?id=`) |
| Account | `profile.php`, `orders.php`, `address.php`, `wishlist.php`, `wallet.php`, `referral.php` | Account hub surfaces |
| Auth | `login.php`, `register.php` | Password / OTP / reset UI (demo only) |
| Errors | `404.php`, `error.php` | Standalone error shells |

**CSS (`css/`):** `tokens.css`, `base.css`, `layout.css`, `components.css`, `pages.css`, plus scoped sheets `shop-pages.css`, `checkout-pages.css`, `account-pages.css`, `account-hub.css`, `auth-pages.css`. Design tokens use **oklch** CSS variables; fonts **Fraunces** + **Inter** via Google Fonts (not vendored in-folder).

**JavaScript (ES modules under `js/`):**

| Area | Modules |
|---|---|
| Chrome | `layout.js`, `home-nav.js`, `icons.js`, `ui.js`, `format.js`, `store.js`, `product-card.js`, `address-sheet.js` |
| Domain (demo) | `cart.js`, `checkout.js`, `orders.js`, `wishlist.js`, `wallet.js`, `referral.js`, `addresses.js`, `profile.js`, `auth.js`, `validate.js` |
| Page entrypoints | `js/pages/{home,product,cart,checkout,confirmation,address,wishlist,wallet,referral,profile,orders,login,register}.js` |
| Demo data | `js/data/products.js`, `product-content.js`, `demo-orders.js` |

**Assets:** `assets/images/*.jpg` (hero + produce), `assets/agronomist/agronomist.jpg`, empty `favicon.ico`, `robots.txt`, `README.md`.

**Reusable chrome:** Header/footer injected by `js/layout.js` (except auth / 404 / error). Mobile deliver-to strip, wishlist/cart counts, category nav on home. Checkout address bottom sheet (`address-sheet.js`). Icon system via `data-icon` + `icons.js`.

**Responsive behaviour:** Viewport meta on all pages; layout CSS + mobile header deliver link; cart/checkout as dedicated page bodies. Visual QA at multiple widths is required after Blade conversion (not done here).

**Client storage (demo only — must not remain the source of truth after integration):**

| Concern | Browser store | Key |
|---|---|---|
| Cart / checkout draft / profile edits | `sessionStorage` | `naati_basket_*_v1` |
| Wishlist / addresses / orders / wallet / referral | `localStorage` | `naati_basket_*_v1` |

### 20.3 Laravel integration approach (when later authorized)

**Preserve design:** Prefer shipping the supplied `css/` and `assets/` largely as-is (scoped under e.g. `public/storefront/` or Vite `resources/css/storefront/`) rather than restyling to match admin Tailwind tokens. Do **not** merge storefront tokens into the admin shell globally.

**Blade / layouts / components (suggested):**

| Storefront concern | Laravel shape |
|---|---|
| Shared `<head>` (tokens, fonts, favicon) | `resources/views/layouts/storefront.blade.php` |
| Header / footer markup currently built in `layout.js` | Blade partials / components (`x-storefront.header`, `x-storefront.footer`) — prefer server-rendered chrome over JS HTML injection once Livewire owns state |
| Product card, category card, buttons | Blade components mirroring `components.css` class names |
| Auth shells | Layout variant without shop header nav |
| Error pages | Blade views for 404 / generic error using supplied markup |

**Livewire (suggested) for interactive commerce/account:**

| UI page | Likely Livewire (or hybrid) | Why |
|---|---|---|
| Home product grid / filters | Livewire or Blade + small Alpine | Catalogue from DB; filters |
| Product detail | Livewire | Packs, qty, add-to-cart, related |
| Cart | Livewire | Lines, LMA, gifts, summary — server cart |
| Checkout / address sheet | Livewire | Address pick, delivery instructions, place order |
| Wishlist / addresses / profile | Livewire | Persisted customer data |
| Orders list/detail / reorder | Livewire | Real orders + Phase 11 reorder |
| Wallet / referral | Livewire | Real ledger / codes (Phase 11) |
| Login / register | Fortify / Livewire auth views | Real accounts; replace demo OTP |

**Assets / CSS:** Copy or Vite-import storefront CSS as a **separate** entry (e.g. `storefront.css`) so admin `app.css` / Material Symbols chrome do not collide. Keep Google Fonts or self-host Fraunces/Inter under license review. Map image paths to `public/` or media library URLs.

**JavaScript:** Treat demo `js/data/*` and browser storage as **throwaway**. Prefer Livewire + Alpine for UI state. Reuse only presentational helpers (icons, format) if they do not fight Livewire morphing. ES module page scripts must not remain the authority for cart/orders/wallet.

**AuthZ:** Customer sessions via existing Fortify/customer auth; never reuse admin permission gates. Enforce customer ownership on cart, wishlist, addresses, orders, wallet views.

### 20.4 Data and functionality mapping

| Storefront page | Existing / planned Laravel anchors | Already available? | Gaps / additional development |
|---|---|---|---|
| Home / categories / products | `Product`, `Category`, catalogue admin, images | Catalogue **yes** (admin) | Storefront-facing product queries, publish rules, search; replace demo `products.js` |
| Product detail (recipes, nutrition, agronomist) | Products, recipes, agronomist, verification | Partially | Public product DTO; recipe linkage; agronomist display rules |
| Cart / LMA / deals / coupons | Phase 10 `CartPricingService`, deals, coupons, LMA; Phase 11 persisted cart (§3.2) | Pricing services **yes**; **persisted customer cart tables planned, not built** | Cart persistence, storefront add/update/remove, gift rules if in UI |
| Checkout / payment | `OrderService`, payments, delivery slots/areas | Admin manual order **yes** | Customer checkout path, gateway session, payment status mapping (§17.1) |
| Order confirmation / orders / reorder | Orders domain; Phase 11 reorder (§3.7 / §8) | Orders **yes**; reorder **planned** | Customer order list/detail; tracking UI is demo — no GPS (out of scope) |
| Wishlist | Phase 11 wishlist (§3.3) | **Planned** | Tables/services/UI |
| Addresses | `CustomerAddressService` | **Yes** (admin) | Customer self-service CRUD + checkout picker |
| Profile / preferences | Customer profile / preferences | Partially (admin) | Customer self-service profile |
| Wallet | Phase 11 wallet ledger (§3.4) | **Planned** | Full wallet UI wired to ledger; demo balance discard |
| Referral | Phase 11 referrals (§3.6); `referred_by` unused today | **Planned** | Codes, share, history, `?ref=` on register (**D24–D27**, **D43**) |
| Login / register | Fortify / customer users | Auth stack exists | OTP/SMS if required; wire `?ref=` attribution |
| Stock | Inventory | Backend **yes** | Storefront availability (demo always-in-stock) |

**Do not invent schemas here** beyond requirements already in this proposal (cart, wishlist, wallet, referral, cashback). Any extra fields implied only by demo UI (e.g. weekly basket subscriptions, gift thresholds) must be listed as **new product questions** before migrations.

**UI-implied extras to confirm with owner (not approved schemas):**

- Weekly vegetable basket / subscription SKUs on home.
- Cart “free gift” thresholds.
- In-page order tracking map/timeline (conflicts with “no GPS / live tracking” unless reduced to status timeline only).

### 20.5 Integration risks

| Risk | Detail |
|---|---|
| CSS conflicts | Storefront oklch tokens + Fraunces/Inter vs admin Material/Tailwind/`--nb-*` variables — isolate stylesheets and body classes |
| JS vs Livewire | Demo ES modules mutate DOM and storage; Livewire morph can fight them — retire storage-backed modules early |
| Asset paths | Relative `css/`, `js/`, `assets/` break under Laravel URL roots — use Vite/`asset()` |
| Auth | Demo login must not ship; session fixation / OTP theatre |
| Authorization | Customer IDOR if order/wallet/referral pages omit ownership checks |
| Responsive regression | Header/nav/checkout sheet need 390px + desktop QA after conversion |
| Phase 10 regression | Storefront must call `CartPricingService` / promotion rules — do not reimplement coupon/deal math in JS |
| Scope creep | Admin panel must not be restyled by storefront CSS |

### 20.6 Proposed implementation sequence (authorization-gated)

Each stage requires explicit go-ahead. Dependencies are noted.

1. **Asset & layout shell** — Import CSS/assets; Blade `layouts/storefront`; static home chrome without Livewire commerce. *Independent of Phase 11 tables.*
2. **Catalogue browse** — Home + product detail from DB; read-only. *Depends on existing catalogue.*
3. **Auth + profile + addresses** — Real Fortify/customer session; address book. *Depends on customer domain.*
4. **Persisted cart + wishlist** — Replace browser storage; LMA/deal/coupon pricing via existing services. *Depends on Phase 11 cart/wishlist authorization + schema.*
5. **Checkout + payment + confirmation** — Server order create; gateway; no COD. *Depends on payment mapping (§17.1) + order services.*
6. **Orders + reorder** — List/detail; reorder into cart. *Depends on Phase 11 reorder.*
7. **Wallet + referral + cashback surfaces** — Ledger-backed UI; registration `?ref=`. *Depends on Phase 11 wallet/referral/cashback authorization + **D43** reversals on refunds.*
8. **Hardening** — Remove demo JS/data; permission/IDOR tests; visual regression 1440/390; ensure admin suite unaffected.

**Separation of concerns:** (A) UI conversion to Blade/CSS, (B) data integration to Laravel services, (C) additional backend (Phase 11 modules) — do not conflate A with C.

### 20.7 Explicit non-claims

- No files from `naati-basket-html-main` were copied into `natti_basket`.
- No Blade/Livewire storefront routes were created.
- Phase 11 implementation remains unauthorized.
- Frontend integration remains unauthorized until a separate owner prompt.
