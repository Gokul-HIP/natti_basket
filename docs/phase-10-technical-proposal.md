# Naatibasket Phase 10 — Consolidated Technical Proposal

**Status:** Owner defaults approved — awaiting explicit go-ahead before Phase 10 implementation  
**Date:** 2026-12-11  
**Sources reconciled:** Antigravity Phase 10 proposals (v1 + final review) and Cursor Phase 10 proposal.  
**Revision:** Final clarifications — admin adjustment allocation ceilings; persisted per-item refunded accounting for partial refunds/returns; block adjustments during in-flight payment attempts. Implementation authorized after this revision.

> This update is documentation only. No migrations, application code, seeders, tests, permissions, routes, or database records were created or modified—only this proposal document.

---

## 0. Safety and database identity

| Check | Result |
|---|---|
| Dev database (config) | `naatibasket` |
| Test database (`phpunit.xml` forced `DB_DATABASE`) | `naatibasket_test` |
| Coupon / promotion / deal tables created by this review | None |
| Code / migrations / seeders / data changed by this review | No — `docs/phase-10-technical-proposal.md` only |

Both databases remain unchanged. When implementation is explicitly authorized, start against `naatibasket_test` first. Never auto-run against `naatibasket`.

**Out of scope (preserved Phase 1–9 constraints):** no customer-facing REST APIs, no COD, no GPS/live tracking.

---

## 1. Reconciled architecture recommendation

### 1.1 Comparison of the original proposals

| Area | Antigravity | Cursor |
|---|---|---|
| Offer model | `coupons` + `application_mode` (`manual` / `automatic`) | `promotional_offers` |
| Claims | `coupon_redemptions` with pending/redeemed/released/restored states and monetary snapshots | `promotional_offer_claims` with reserved/redeemed/released/restored states |
| Item accounting | Separate deal and coupon money columns; regular unit price | Single `discount_paise` + bucket |
| Order totals | Deal and coupon totals alongside existing `discount_paise` | Rolled-up `discount_paise` |
| Limits | Explicit `daily_per_customer_limit` | `daily_limit`, potentially ambiguous |
| Cooldown | Global `system_settings` keys | Per-offer cooldown |
| Delivery snapshot | Dedicated snapshot table | JSON on `orders` |
| Pricing engines | One calculator and selection service | One calculator and selection service |

### 1.2 Recommended hybrid architecture

Adopt one coupon/promotion engine:

- One `coupons` table with `application_mode` to distinguish manual and automatic offers.
- One pricing calculator.
- One promotion selection service.
- One redemption/claim service.

Use explicit item-level monetary accounting:

- Regular selling-price subtotal.
- Deal unit price charged (`deal_unit_price_paise` immutable snapshot when a deal applies).
- Deal discount.
- Main coupon discount.
- Alternative coupon discount.
- Final net line amount.

Use JSON `delivery_instructions_snapshot` on `orders`, while continuing to write courier-facing text into existing `orders.delivery_instructions`.

Use an explicit daily-per-customer redemption counter. Calendar timezone is **`Asia/Kolkata`** (owner-approved — §11.2). Never share one daily counter across all customers.

Configure cooldown independently per coupon (enable/disable + minutes or hours). After restoration, cooldown is **recomputed** from the latest remaining valid redeemed claim (§6.3)—not blindly cleared if a newer redemption still stands.

**Rationale:** One pricing stack; monetary detail for returns/refunds/reconciliation. Promo `discount_paise` (deal + coupons) stays separate from admin adjustment ledger totals; payable / MOV / refunds use merchandise net after both (§2.3–§2.4, §3.10).

### 1.3 Confirmed architectural constraints

- One unified coupon engine (`coupons` + `application_mode`).
- Two-tier coupon calculation (main + alternative) as specified in §2.2.
- Alternative discount is based on the **realized main discount**, never product prices.
- Deal products receive **neither** main nor alternative coupon discount.
- Single-winner rule among competing **coupons / automatic promotions** only (exactly one coupon winner; no coupon stacking). A valid Deal of the Day may coexist with that coupon when they apply to different products; deal lines never receive coupon discount (§5.1).
- Higher-value eligible automatic coupons may replace a lower-value manual coupon; tie-break per §5.2 (owner-approved).
- Global, per-customer and daily-per-customer limits (mechanics in §3.6 / §6.2); daily buckets use `Asia/Kolkata`.
- Configurable per-coupon cooldown; after restore, recompute from latest remaining valid redeemed claim (§6.3).
- Pending claim TTL: **30 minutes**.
- Campaign / coupon / LMA windows: `starts_at <= now < ends_at`.
- Discount storage: separate `discount_value_paise`, `discount_rate_bps`, `alternative_discount_bps` with bps math (§2.2.1).
- Last-Minute Additions on Cart and Checkout (schema safeguards in §3.8).
- Immutable delivery instruction and monetary snapshots; multiple predefined options plus optional custom text; custom text max **500 characters**.
- Admin ad-hoc discounts use a **separate auditable ledger** (not silent overwrite of coupon `discount_paise` accounting).
- Featured placements **excluded** from Phase 10.
- No customer-facing REST API development in Phase 10.
- Existing Phase 8 order, payment, refund, return, delivery and inventory workflows remain the **intended** integration points; see §7 for inspection depth vs implementation-time verification.
- No COD; no GPS/live tracking.

---

## 2. Exact order and item pricing formulas

All monetary values are integer paise. Quantity uses the existing milli-quantity representation and half-up rounding where needed.

### 2.1 Per order-item line

```text
regular_unit_price_paise = catalogue selling_price_paise at pricing time
                           (persisted as immutable order-item snapshot)

regular_line_subtotal_paise =
    round_half_up(qty_milli * regular_unit_price_paise / 1000)

IF an active, valid Deal of the Day applies
   (guard live AND starts_at <= now < ends_at AND deal_price < catalogue):
    deal_unit_price_paise = deal unit price actually charged
                            (immutable snapshot from deal_campaign_products.deal_price_paise
                             after runtime checks pass)

    deal_line_subtotal_paise =
        round_half_up(qty_milli * deal_unit_price_paise / 1000)

    deal_discount_paise =
        regular_line_subtotal_paise - deal_line_subtotal_paise
ELSE:
    deal_unit_price_paise = NULL
    deal_discount_paise = 0

main_coupon_discount_paise = allocated main coupon share
alternative_coupon_discount_paise = allocated alternative share

net_line_paise =
    regular_line_subtotal_paise
    - deal_discount_paise
    - main_coupon_discount_paise
    - alternative_coupon_discount_paise
```

**Campaign / coupon / LMA window predicate** (owner-approved):

```text
starts_at <= now < ends_at
```

Exclusive end boundary. Apply consistently to deals, coupons and Last-Minute Additions.

**Mandatory invariant:**

```text
regular_line_subtotal_paise
- deal_discount_paise
- main_coupon_discount_paise
- alternative_coupon_discount_paise
= net_line_paise
```

Every discount must be non-negative. Total discounts must not exceed the regular line subtotal. Deal lines must have zero main and alternative coupon discounts.

### 2.2 Two-tier coupon calculation (confirmed)

Partition **non-Deal** lines into:

- **Main pool:** lines matching the coupon’s product/category eligibility.
- **Alternative pool:** non-Deal lines **outside** the main pool.

Deal lines are excluded from **both** pools and receive **no** coupon discount.

```text
eligible_subtotal =
    sum of regular subtotals for main-pool non-Deal lines

alternative_subtotal =
    sum of regular subtotals for alternative-pool non-Deal lines

IF discount_type = fixed:
    main_face = discount_value_paise          # column: discount_value_paise
ELSE:
    main_face = percentage_of(eligible_subtotal, discount_rate_bps)  # §2.2.1
    main_face = min(main_face, max_discount_paise when configured)

realized_main = min(main_face, eligible_subtotal)

IF alternative_discount_bps is null:
    alt_pool = 0
ELSE:
    alt_pool = percentage_of(realized_main, alternative_discount_bps)
    alt_pool = min(alt_pool, realized_main, alternative_subtotal)
```

**Confirmed rules:**

1. Main discount applies only to eligible non-Deal products (main pool).
2. Alternative percentage is calculated from the **actual realized main discount**, not product value.
3. Alternative discount applies only to non-Deal products **outside** the main pool.
4. Cap alternative at both `realized_main` and `alternative_subtotal`.
5. No alternative rate configured (`alternative_discount_bps` NULL) → no alternative discount.
6. Deal products receive neither coupon discount (they may still receive a deal discount on the same order as a coupon applied to other lines — §5.1).

**Example (confirmed):** Nominal main ₹500, main pool can absorb only ₹300 → `realized_main = ₹300`. Alternative 50% (`5_000` bps) of realized main → ₹150 (also capped by alternative-pool subtotal).

Allocate main and alternative discounts independently across their respective pools using deterministic largest-remainder (higher line amount first, then lower `product_id`).

#### 2.2.1 Percentage / fixed storage — separate columns (owner-approved)

Do **not** overload a single `discount_value` column. Use:

| Column | Type | When used |
|---|---|---|
| `discount_value_paise` | UNSIGNED BIGINT NULL | Required when `discount_type = fixed`; NULL when percentage |
| `discount_rate_bps` | UNSIGNED INT NULL | Required when `discount_type = percentage`; NULL when fixed |
| `alternative_discount_bps` | UNSIGNED INT NULL | Optional alternative rate as bps of realized main; NULL = no alternative |
| `max_discount_paise` | UNSIGNED BIGINT NULL | Optional cap for percentage main discounts |

**Scale, bounds and rounding (owner-approved):**

| Concept | Rule |
|---|---|
| Scale | `10_000 bps = 100%`; `100 bps = 1%`; `1 bps = 0.01%` |
| Valid `discount_rate_bps` | Integer in `1 … 10_000` inclusive (0.01% … 100%) |
| Valid `alternative_discount_bps` | NULL, or integer in `1 … 10_000` inclusive |
| Fixed amount | `discount_value_paise > 0` when `discount_type = fixed` |
| Mutual exclusivity | Exactly one of `discount_value_paise` / `discount_rate_bps` populated according to `discount_type`; the other MUST be NULL |

```text
percentage_of(base_paise, rate_bps) =
    round_half_up(base_paise * rate_bps / 10_000)
```

Examples: 20% → `2_000` bps; 50% → `5_000` bps; 12.5% → `1_250` bps.

Admin UI may display human percentages; persistence uses the separate columns above.

### 2.3 Order-level totals and calculation order

**Calculation order (confirmed):**

1. Price lines at regular catalogue prices; apply valid deals → deal discounts and `deal_unit_price_paise` snapshots.
2. Select at most one coupon (§5); allocate main/alternative → coupon discounts. **Admin adjustments are not inputs to coupon selection or coupon math.**
3. Sum promo discounts into order promo fields / `discount_paise`.
4. Apply **admin ad-hoc adjustments** from the auditable ledger (§3.10) → `admin_adjustment_paise`.
5. Compute merchandise net, payable, and gates.

```text
orders.subtotal_paise =
    sum of regular_line_subtotal_paise

orders.deal_discount_paise =
    sum of deal_discount_paise

orders.main_coupon_discount_paise =
    sum of main_coupon_discount_paise

orders.alternative_coupon_discount_paise =
    sum of alternative_coupon_discount_paise

orders.coupon_discount_paise =
    main_coupon_discount_paise + alternative_coupon_discount_paise

# Promo-only combined discount (deal + coupons). Does NOT include admin adjustments.
orders.discount_paise =
    deal_discount_paise
    + main_coupon_discount_paise
    + alternative_coupon_discount_paise

# Sum of active admin ledger discount rows for this order (§3.10). Never part of coupon_* columns.
orders.admin_adjustment_paise =
    sum of active order_admin_discount_adjustments.amount_paise

merchandise_net_paise =
    subtotal_paise - discount_paise - admin_adjustment_paise
    # must be >= 0 (reject or cap adjustments that would go negative)

payable_amount_paise =
    merchandise_net_paise + delivery_charge_paise
```

**Phase 8 compatibility:** Existing code often uses `subtotal_paise - discount_paise`. After Phase 10, payable, global MOV, delivery-failure product net, and full-refund merchandise components must use **`merchandise_net_paise`** (promo discount **and** admin adjustment). Coupon redemption counters and coupon discount snapshots **never** include admin adjustments.

### 2.4 Global ₹1,000 minimum order value

Evaluated **after all merchandise discounts including admin adjustments**, **excluding delivery**:

```text
merchandise_net_paise >= global_minimum_order_value_paise   # ₹1,000
# i.e. subtotal_paise - discount_paise - admin_adjustment_paise >= 100000 (paise)
```

Checkout / order-placement gate. Independent of any coupon’s own minimum. Admin adjustments that push merchandise net below ₹1,000 block placement (or must be reduced)—same gate as promo discounts.

### 2.5 Coupon-specific minimum order value

`coupons.minimum_order_value_paise` is a **coupon eligibility gate**.

**Basis (confirmed):** eligible non-Deal regular subtotal **before** coupon discount (`eligible_subtotal` from §2.2).

```text
coupon_mov_basis_paise = eligible_subtotal
```

Rules:

1. NULL → no coupon-level MOV check.
2. Coupon eligible only when `coupon_mov_basis_paise >= minimum_order_value_paise`.
3. Deal lines never contribute to the coupon MOV basis.
4. Evaluated before applying that coupon’s discount.
5. Passing coupon MOV does not waive the global ₹1,000 MOV; both must pass when both apply.
6. Failing coupon MOV only makes that coupon ineligible.

### 2.6 Historical snapshot immutability (confirmed)

Once an order is created, later admin edits to catalogue prices, campaign prices/windows, coupon configuration or delivery-option labels **must not** change historical order money or snapshots.

Immutable once persisted:

| Snapshot | Location |
|---|---|
| Regular unit / line prices | `order_items.regular_unit_price_paise`, Phase 8 `unit_price_paise` / `line_subtotal_paise` |
| Deal unit price charged | `order_items.deal_unit_price_paise` (NULL if no deal) |
| Deal / main / alternative / net | `order_items` discount columns + `net_line_paise` |
| Order promo discount rollups | `orders.*_discount_paise`, `discount_paise` (deal + coupons only) |
| Admin adjustments | Ledger + allocations + `orders.admin_adjustment_paise` / `order_items.admin_adjustment_paise` (§3.10) |
| Promotion calculation outcome | `orders.promotion_snapshot`, `applied_coupon_id`, `applied_coupon_code_snapshot` |
| Redemption money + capacity bucket | `coupon_redemptions` (see §3.5 / §3.6 / §6.2) |
| Delivery instructions | `orders.delivery_instructions_snapshot` + courier text `delivery_instructions` |

Cart/checkout/order **creation** re-reads live catalogue, deals and coupons. Refunds/returns/reconciliation read **stored** snapshots only.

### 2.7 Returns, refunds and reconciliation

| Path | Inspection depth | Proposed coupon behavior |
|---|---|---|
| Delivery-failure refund | Formula inspected: today `productNetSubtotalPaise = subtotal_paise - discount_paise` | Use merchandise net incl. admin (§3.10.4); verify at implementation |
| Full cancellation refund | Method existence inspected; **implementation-time verification** (§7) | Refund captured payable; restore one whole redemption; recompute cooldown (§6.1 / §6.3 / §6.4) |
| Partial refund / return | Surface inspection only; **implementation-time verification** | Scale from item promo net − item admin allocation (§3.10.4); **never** restore coupon usage |
| Admin adjust after capture | — | **Forbidden** in Phase 10; post-payment workflow deferred (§3.10.2) |
| Audit | Order-level `discount_paise` present | Promo columns + admin ledger/allocations |

---

## 3. Consolidated database schema

All monetary values are `UNSIGNED BIGINT` paise unless specified otherwise. Historical FKs use restrictive deletion unless a separately approved lifecycle says otherwise.

### 3.1 `deal_campaigns`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `title` | VARCHAR(180) | |
| `description` | TEXT NULL | |
| `starts_at` / `ends_at` | TIMESTAMP | End must be after start |
| `is_active` | BOOLEAN | Default true |
| `display_order` | INT UNSIGNED | Default 0 |
| `created_by` / `updated_by` | FK users NULL | `nullOnDelete` |
| timestamps | | |

Index: `(is_active, starts_at, ends_at, display_order)`.

**Window predicate** (owner-approved): `starts_at <= now < ends_at` (exclusive end).

### 3.2 `deal_campaign_products`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `deal_campaign_id` | FK `deal_campaigns` | Restrict |
| `product_id` | FK `products` | Restrict |
| `regular_price_paise` | UNSIGNED BIGINT | Config-time reference only |
| `deal_price_paise` | UNSIGNED BIGINT | Positive; below reference regular at config time |
| `is_active` | BOOLEAN | Participation within campaign |
| `display_order` | INT UNSIGNED | |
| `active_product_guard` | TINYINT NULL | `1` only while this row is the product’s currently live deal; else NULL |
| `created_by` / `updated_by` | FK users | |
| timestamps | | |

Constraints:

- Unique `(deal_campaign_id, product_id)`.
- Unique `(product_id, active_product_guard)` — race-condition backstop (multiple NULLs allowed).

#### 3.2.1 Window-eligible

A deal product row is window-eligible at `now` when:

1. Parent campaign `is_active = true`.
2. Row `is_active = true`.
3. Campaign time falls inside `starts_at <= now < ends_at`.

Window-eligibility alone does not charge a deal; runtime catalogue safety still applies (§3.2.3).

#### 3.2.2 `active_product_guard` lifecycle and concurrency

**Invariant:** at most one live deal row per product (`active_product_guard = 1`). Non-overlapping campaigns for the same product across time remain allowed.

**Transactional procedure (required lock order):**

1. Begin transaction.
2. **Lock the parent `products` row first** (`SELECT … FOR UPDATE` on that `product_id`).
3. Lock all relevant `deal_campaign_products` rows for that product **in deterministic order** (e.g. ascending `id`), then related campaign rows as needed in deterministic order.
4. In the **same transaction:** guard cleanup (clear guards that are no longer window-eligible) → overlap validation → activate at most one window-eligible row (`active_product_guard = 1`).
5. If schedule/activation would create overlapping window-eligible participations for the same product → roll back with validation error.
6. Commit. Unique `(product_id, active_product_guard)` rejects concurrent double-activation; bounded deadlock/unique retries then re-read.

**Scheduled sweeper:** clears ended/inactive guards and activates the next sole window-eligible row when appropriate. Opportunistic cleanup may also run on admin paths.

**Checkout / cart (mandatory):**

- Do **not** trust the guard alone.
- Validate the **actual campaign window** (`starts_at <= now < ends_at`), campaign/product `is_active`, and runtime price safety before charging a deal.
- Stale guard (window ended, guard still `1`) → do not charge; treat as not live; perform/enqueue guard cleanup.

#### 3.2.3 Runtime price safety

Re-read current catalogue `selling_price_paise` at cart, checkout and order creation. Apply deal only when live per §3.2.2 **and** `deal_price_paise <` current catalogue selling price. Otherwise use regular price (`deal_unit_price_paise = NULL`).

When applied, persist `deal_unit_price_paise` as the charged unit price. Later catalogue/campaign edits do not change that snapshot (§2.6).

### 3.3 `coupons`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `code` | VARCHAR(40) NULL | Unique; required for manual |
| `title` | VARCHAR(180) | |
| `description` | TEXT NULL | |
| `application_mode` | VARCHAR(16) | `manual` or `automatic` |
| `discount_type` | VARCHAR(16) | `fixed` or `percentage` |
| `discount_value_paise` | UNSIGNED BIGINT NULL | Fixed amount; required when fixed; NULL when percentage (§2.2.1) |
| `discount_rate_bps` | UNSIGNED INT NULL | Percentage rate in bps; required when percentage; NULL when fixed (§2.2.1) |
| `max_discount_paise` | UNSIGNED BIGINT NULL | Optional percentage main-discount cap |
| `alternative_discount_bps` | UNSIGNED INT NULL | Bps of realized main; NULL = no alternative (§2.2.1) |
| `minimum_order_value_paise` | UNSIGNED BIGINT NULL | Coupon MOV; basis = eligible non-Deal subtotal before coupon (§2.5) |
| `eligibility_scope` | VARCHAR(24) | `all_products`, `selected_products`, `selected_categories`, `combined` |
| `global_redemption_limit` | UNSIGNED INT NULL | |
| `per_customer_limit` | UNSIGNED INT NULL | |
| `daily_per_customer_limit` | UNSIGNED INT NULL | Per customer per calendar day in `Asia/Kolkata` |
| `cooldown_enabled` | BOOLEAN | Default false |
| `cooldown_value` | UNSIGNED INT NULL | |
| `cooldown_unit` | VARCHAR(16) NULL | `minutes` or `hours` |
| `starts_at` / `ends_at` | TIMESTAMP NULL | Window: `starts_at <= now < ends_at` when set |
| `is_active` | BOOLEAN | |
| `priority` | INT | Tie-break: lower number wins after higher benefit (§5.2) |
| `created_by` / `updated_by` | FK users | |
| timestamps | | |

Indexes: `(application_mode, is_active, starts_at, ends_at)`, `(is_active, code)`.

### 3.4 Eligibility pivots

- `coupon_product_eligibilities`: unique `(coupon_id, product_id)`.
- `coupon_category_eligibilities`: unique `(coupon_id, category_id)`.

| Scope | Main-pool eligibility |
|---|---|
| `all_products` | All non-Deal lines (subject to other gates) |
| `selected_products` | Product in product pivot |
| `selected_categories` | Product category in category pivot |
| `combined` | **OR:** product pivot **or** category pivot |

### 3.5 `coupon_redemptions`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `coupon_id` | FK | Restrict |
| `customer_profile_id` | FK | Restrict |
| `order_id` | FK NULL | Restrict when set |
| `idempotency_key` | VARCHAR(100) | Unique |
| `status` | VARCHAR(24) | `pending`, `redeemed`, `released`, `restored` |
| `eligible_subtotal_paise` | UNSIGNED BIGINT | Snapshot |
| `non_eligible_subtotal_paise` | UNSIGNED BIGINT | Snapshot |
| `main_discount_paise` | UNSIGNED BIGINT | Snapshot |
| `alternative_discount_paise` | UNSIGNED BIGINT | Snapshot |
| `total_discount_paise` | UNSIGNED BIGINT | Main + alternative |
| `bucket_date` | DATE | Local calendar date that **owns** this claim’s daily capacity (set at reserve; sticky — §6.2) |
| `reserved_at` | TIMESTAMP | |
| `expires_at` | TIMESTAMP NULL | Pending TTL |
| `redeemed_at` / `released_at` / `restored_at` | TIMESTAMP NULL | |
| `release_reason` | VARCHAR(255) NULL | |
| timestamps | | |

Constraints/indexes: unique idempotency key; at most one relevant redemption per order/coupon; `(coupon_id, status, expires_at)`; `(coupon_id, customer_profile_id, status, redeemed_at)`. Account for nullable `order_id` unique-index behavior.

`bucket_date` is set when the claim becomes **pending** (not deferred until redeem). It does not change when midnight passes or when the claim later redeems/restores.

### 3.6 `coupon_customer_daily_redemptions`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `coupon_id` | FK | |
| `customer_profile_id` | FK | |
| `bucket_date` | DATE | Calendar date in `Asia/Kolkata` |
| `redeemed_count` | UNSIGNED INT | Whole integers only |
| `pending_count` | UNSIGNED INT | Unexpired pending claims reserved against this bucket |

Unique `(coupon_id, customer_profile_id, bucket_date)`.

**Daily capacity for bucket D:**

```text
pending_count(D) + redeemed_count(D)  <=  daily_per_customer_limit
```

(when the limit is non-NULL). Global and per-customer limits continue to count pending + redeemed consistently as in §6.

Full pending / midnight / restore rules: **§6.2**.

---

### 3.7 Order alterations

**Add to `orders`:**

| Column | Type |
|---|---|
| `deal_discount_paise` | UNSIGNED BIGINT default 0 |
| `main_coupon_discount_paise` | UNSIGNED BIGINT default 0 |
| `alternative_coupon_discount_paise` | UNSIGNED BIGINT default 0 |
| `coupon_discount_paise` | UNSIGNED BIGINT default 0 |
| `applied_coupon_id` | FK coupons NULL |
| `applied_coupon_code_snapshot` | VARCHAR(40) NULL |
| `entered_coupon_code_snapshot` | VARCHAR(40) NULL |
| `promotion_snapshot` | JSON NULL |
| `delivery_instructions_snapshot` | JSON NULL |
| `admin_adjustment_paise` | UNSIGNED BIGINT default 0 |

Keep existing `discount_paise` = deal + main + alternative **only** (never admin ledger).

`entered_coupon_code_snapshot` preserves what the customer/admin typed even if an automatic offer wins. `promotion_snapshot` must explain which offer won and why (realized benefit comparison).

Continue writing courier-facing text to `delivery_instructions`.

Admin ad-hoc discounts: see §3.10 (ledger kept separate from coupon columns).

**Add to `order_items`:**

| Column | Type | Notes |
|---|---|---|
| `regular_unit_price_paise` | UNSIGNED BIGINT | Immutable |
| `deal_unit_price_paise` | UNSIGNED BIGINT NULL | Immutable charged deal unit; NULL if no deal |
| `deal_campaign_product_id` | FK NULL | |
| `deal_discount_paise` | UNSIGNED BIGINT default 0 | |
| `main_coupon_discount_paise` | UNSIGNED BIGINT default 0 | |
| `alternative_coupon_discount_paise` | UNSIGNED BIGINT default 0 | |
| `admin_adjustment_paise` | UNSIGNED BIGINT default 0 | Sum of **active** admin allocation shares for this line (§3.10) |
| `net_line_paise` | UNSIGNED BIGINT | Promo net (regular − deal − main − alt); admin is tracked separately on `admin_adjustment_paise` |

Phase 8 `unit_price_paise` / `line_subtotal_paise` retain regular catalogue snapshot meaning; populate `regular_unit_price_paise` consistently.

### 3.8 Delivery instructions and Last-Minute Additions

`delivery_instruction_options`: `id`, `label`, `code` (unique), `display_order`, `is_active`, `allows_custom_text`, timestamps.

**Confirmed delivery-instruction selection:**

- An order may select **multiple predefined** delivery-instruction options.
- An order may also include **optional custom text** (in addition to selected options).
- Persist the chosen options and custom text immutably in `orders.delivery_instructions_snapshot`; continue writing courier-facing summary text to `orders.delivery_instructions`.

**Custom-text length** (owner-approved): maximum **500 characters**. Apply the same limit consistently in:

- request / Livewire validation,
- `orders.delivery_instructions_snapshot` `custom_text`,
- derived courier-facing `orders.delivery_instructions` generation (prefer reject over silent truncate).

Multiple predefined options + optional custom text (T12) and the 500-character maximum are both owner-approved.

Immutable order snapshot example:

```json
{
  "options": [
    {"id": 1, "label": "Leave at the door", "code": "leave_at_door"}
  ],
  "custom_text": "Please call on arrival."
}
```

#### `last_minute_additions` schema and safeguards

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `product_id` | FK `products` | **Restrict** on delete; required |
| `display_order` | INT UNSIGNED | Default 0 |
| `is_active` | BOOLEAN | Default true |
| `starts_at` / `ends_at` | TIMESTAMP | End after start; window `starts_at <= now < ends_at` |
| `created_by` / `updated_by` | FK users NULL | |
| timestamps | | |

**Constraints and safeguards:**

1. **Uniqueness:** unique (`product_id`) — at most one Last-Minute Addition configuration row per product (prevents duplicate-product admin rows).
2. **Foreign key:** `product_id` → `products.id` with restrictive delete (cannot remove a product that still has an LMA row without an approved lifecycle).
3. **Active-window:** a row is offerable only when `is_active = true` and `starts_at <= now < ends_at`. Outside the window, do not show or add.
4. **Duplicate cart lines:** adding an LMA product that already exists in the cart **must merge** into the existing line (increment quantity); never create a second line for the same `product_id`.
5. **Runtime checks:** validate current inventory availability and serviceability before merge/add; recalculate promotions and global ₹1,000 MOV after change.
6. **Inventory lifecycle:** LMA quantities must use the same order inventory reservation path as other lines — wiring requires **implementation-time verification** (§7).

Last-Minute Additions must appear on Cart and Checkout.

### 3.9 Featured placements

**Excluded from Phase 10** (owner-approved). Separate from Phase 9 Product Highlights. Do not implement `product_featured_placements` in this phase.

### 3.10 Admin ad-hoc discount ledger (owner-approved)

Separate from all coupon columns and coupon redemption math. Never silently rewrite captured payments or coupon redemption rows.

#### 3.10.1 Ledger tables

**`order_admin_adjustments`** (implementation table name; formerly described as `order_admin_discount_adjustments`):

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `order_id` | FK `orders` | Restrict |
| `amount_paise` | UNSIGNED BIGINT | Order-level discount amount (> 0) |
| `reason` | VARCHAR(255) | Required non-empty audit reason |
| `status` | VARCHAR(16) | `active` or `voided` |
| `created_by` | FK users | |
| `voided_by` / `voided_at` / `void_reason` | | Set on void only |
| timestamps | | |

**`order_admin_adjustment_allocations`** (immutable while parent is `active`):

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT PK | |
| `adjustment_id` | FK adjustments | Restrict |
| `order_item_id` | FK `order_items` | Restrict |
| `amount_paise` | UNSIGNED BIGINT | Item share; sum per adjustment = `adjustment.amount_paise` exactly |

**Order / item rollups:**

- `orders.admin_adjustment_paise` = sum of `amount_paise` for **active** adjustments.
- `order_items.admin_adjustment_paise` = sum of allocation amounts for **active** adjustments on that item.
- Invariant: `sum(order_items.admin_adjustment_paise) = orders.admin_adjustment_paise`.

#### 3.10.2 Lifecycle — when apply / void is allowed

| Order payment state | Apply new adjustment | Void active adjustment |
|---|---|---|
| `unpaid` or `failed` (no active in-flight attempt) | **Allowed** (subject to ceilings §3.10.3a and MOV) | **Allowed** |
| **In-flight payment attempt** (`payment_status = pending`, or an `order_payments` row initiated/pending toward capture) | **Blocked** (§3.10.2a) | **Blocked** |
| Payment **captured** / `paid` / `partially_refunded` / `refunded` / `reconciliation_required` | **Forbidden** in Phase 10 | **Forbidden** in Phase 10 |

**Rules:**

1. Apply/void is permitted only when the order is unpaid (or failed with no in-flight attempt) and **before** payment capture.
2. **Post-payment correction is deferred.** Do not invent capture-side refunds, payment amendments, or silent payable rewrites. Any future post-payment admin-credit workflow requires a separate owner-approved design.
3. Apply: validate ceilings (§3.10.3a) inside a transaction → insert `active` adjustment → compute allocations → write allocation rows → recompute rollups and unpaid payable / MOV. On any validation failure, **roll back** the whole transaction (no partial ledger rows).
4. Void before capture (and not in-flight): set `status = voided` (keep row + allocations for audit); exclude voided amounts from rollups; recompute payable / MOV. Do **not** delete history.
5. Never mutate coupon discount columns, redemption status/amounts, or already-captured payment rows from this ledger.

#### 3.10.2a In-flight payment attempts

An **in-flight** attempt exists when `orders.payment_status = pending` and/or there is an active `order_payments` record in an initiated/pending gateway state for that order.

**Phase 10 rule: block** apply and void of admin adjustments while in-flight.

- Rationale: the amount already submitted to the gateway must not diverge from order payable mid-attempt.
- Do **not** auto-invalidate or rewrite gateway attempts from the adjustment service.
- After the attempt resolves to `failed` (and status returns to a non-captured state with no pending attempt), apply/void may proceed again under §3.10.2.
- After capture (`paid`), adjustments remain forbidden (deferred workflow).

#### 3.10.3 Deterministic item-level allocation

Allocate each new active adjustment across **all order items** using each item’s **remaining allocatable promo net** as the weight:

```text
item_promo_net_paise(i) =
    regular_line_subtotal_paise(i)
    - deal_discount_paise(i)
    - main_coupon_discount_paise(i)
    - alternative_coupon_discount_paise(i)
    # = net_line_paise(i) before admin adjustment

remaining_allocatable_paise(i) =
    item_promo_net_paise(i) - current_active_admin_on_item(i)
    # current_active_admin_on_item = order_items.admin_adjustment_paise before this apply

basis_total = sum remaining_allocatable_paise(i) over items with remaining_allocatable_paise > 0
```

#### 3.10.3a Allocation ceilings (reject + rollback)

Before writing any ledger rows:

1. `adjustment.amount_paise` must be `> 0`.
2. `adjustment.amount_paise` must be `<= basis_total` (remaining eligible merchandise across items). Exceeding → **reject**; no rows written.
3. After tentative allocation, every item share must satisfy  
   `existing_active_admin(i) + new_share(i) <= item_promo_net_paise(i)`.  
   If the deterministic allocator would violate this (should not if amount ≤ basis_total), **reject**.
4. Resulting `merchandise_net_paise` must be `>= 0` and still satisfy global MOV if the order is being placed/kept placeable.
5. Validation failure → **transaction rollback**; no orphan adjustments or allocations.

```text
For each eligible item i (remaining_allocatable > 0), in order of descending remaining_allocatable_paise,
then ascending order_item_id:
    raw_i = adjustment.amount_paise * remaining_allocatable_paise(i) / basis_total
    floor_i = floor(raw_i)
    remainder_fraction_i = raw_i - floor_i

Assign floor_i; distribute leftover paise by largest remainder_fraction,
tie-break lower order_item_id.
```

**Guarantees:** non-negative integer shares; sum of new allocations **equals** `adjustment.amount_paise`; cumulative active admin per item never exceeds that item’s promo net; `sum(order_items.admin_adjustment_paise) = orders.admin_adjustment_paise`.

```text
item_merchandise_net_paise(i) =
    item_promo_net_paise(i) - order_items.admin_adjustment_paise(i)
```

#### 3.10.4 Refunds and returns — persisted per-item refunded accounting

Partial refunds/returns must not re-derive consumption only from live recomputation. Persist **refunded-to-date** per item:

**Add to `order_items` (or equivalent refund allocation store reconciled to items):**

| Column | Type | Notes |
|---|---|---|
| `refunded_merchandise_paise` | UNSIGNED BIGINT default 0 | Cumulative merchandise paise already refunded/returned for this line |
| `refunded_qty_milli` | UNSIGNED BIGINT default 0 | Cumulative quantity refunded/returned (milli), if quantity-based returns apply |

**Remaining refundable merchandise for item i:**

```text
item_refundable_paise(i) =
    item_merchandise_net_paise(i) - refunded_merchandise_paise(i)
    # item_merchandise_net includes promo net − active admin allocation snapshot at capture time
```

| Path | Rule |
|---|---|
| **Full refund** | Refund **captured payable**; set item refunded counters to fully consume remaining refundable (or mark order fully refunded). Allocations are historical. Coupon restore per §6.1 when policy applies. |
| **Partial refund / return** | In one transaction: lock order + items; compute request against `item_refundable_paise` / remaining qty; reject if over-consume; increment `refunded_*` **idempotently** (idempotency key on refund/return as in Phase 8); create refund record. Concurrent retries must not double-consume. |
| **Multiple partials** | Each consumes only remaining `item_refundable_paise` / qty until zero; sum of successful merchandise refunds + delivery components reconciles to captured payable (within Phase 8 delivery-refund rules). |
| **Delivery-failure** | Product net = `subtotal - discount_paise - admin_adjustment_paise`; then existing delivery % rules. |
| **Void after capture** | Not allowed in Phase 10 (deferred). |

#### 3.10.5 Effects summary

| Calculation | Rule |
|---|---|
| Payable (unpaid) | `merchandise_net_paise + delivery_charge_paise` (§2.3) |
| Global ₹1,000 MOV | `merchandise_net_paise >= MOV` |
| Coupon MOV / selection / redemption | **Ignores** admin adjustments |
| Pre-capture void | Removes adjustment from rollups; payable/MOV recalculated |

---

## 4. Coupon eligibility and allocation examples

Example cart:

- Deal Mango: regular ₹400, deal ₹300.
- Eligible product B: ₹600.
- Non-eligible product C: ₹400.

| Case | Realized main | Alternative | Item allocation |
|---|---:|---:|---|
| Fixed ₹500, no alternative | ₹500 | ₹0 | Mango deal ₹100; B main ₹500; C ₹0 |
| Fixed ₹500, B absorbs ₹300, alternative 50% | ₹300 | ₹150 | B main ₹300; C alternative ₹150 |
| Fixed ₹500, alternative 20% | ₹500 | ₹100 | B main ₹500; C alternative ₹100 |
| 20% capped at ₹500, alt 20%, eligible ₹2,500 | ₹500 | ₹100 | Main capped; alt from realized ₹500 |

Deal products excluded from both coupon pools.

---

## 5. Promotion selection

### 5.1 Deal of the Day vs coupon single-winner (confirmed)

| Rule | Meaning |
|---|---|
| Coupon / automatic single-winner | Exactly **one** winning coupon (manual or automatic) per order. Competing coupons and automatic promotions **do not stack**. |
| Deal coexistence | A valid **Deal of the Day may coexist** with that winning coupon on the **same order** when they apply to **different products**. |
| Deal lines | A product charged under Deal of the Day **must never** receive main or alternative coupon discount. |
| Non-deal lines | May receive main and/or alternative coupon allocation from the single winning coupon. |

Deals are **not** participants in the coupon single-winner comparison. Deal pricing runs first; coupon selection runs on the remaining non-deal pools.

### 5.2 Coupon / automatic selection behavior

1. Build priced cart (regular prices + valid deals).
2. Evaluate the **entered manual coupon** (if any) and all **eligible automatic** coupons.
3. For each candidate, compute **actual realized total discount** (main + alternative) under §2.2 (deal lines already excluded from coupon pools).
4. Apply **only the highest-value coupon**. **No coupon stacking.**
5. An **automatic** offer **may replace** a lower-value manual coupon when its realized benefit is higher (owner-approved).
6. Persist the entered code (`entered_coupon_code_snapshot`) even when automatic wins.
7. Persist which coupon won and the comparison outcome in `promotion_snapshot` (explain winner); also record applied deal lines separately via item snapshots.
8. Recalculate on cart changes; release previous pending claim if the coupon winner changes.

### 5.3 Deterministic coupon selection algorithm (owner-approved)

Does **not** change the approved business rules; only states evaluation order precisely.

```text
candidates = { entered manual coupon if eligible } ∪ { all eligible automatic coupons }

for each c in candidates:
    benefit(c) = realized main + alternative under §2.2

M = max benefit(c) over candidates
W = { c in candidates | benefit(c) = M }

if |W| = 1:
    winner = the sole member of W
else if entered manual coupon is in W:
    # Manual preference applies ONLY on equal realized benefit
    winner = entered manual coupon
else:
    # No manual (or manual not in the tied max set): priority then ID
    winner = member of W with lowest priority number;
              if still tied, lowest coupon id
```

**Implications:**

- Higher realized discount always wins over lower (manual or automatic).
- Automatic replaces manual **only** when automatic benefit is **strictly greater**.
- When manual and automatic share the **same** realized benefit, manual is retained—**before** priority/ID are considered.
- Priority then ID apply only among remaining equal-benefit candidates after the manual-preference rule.

---

## 6. Redemption and concurrency lifecycle

```text
Reserve (pending)  → checkout / order creation
Redeem (redeemed)  → exact payment capture success
Release (released) → cancel before redeem, expiry, or winner replacement
Restore (restored) → whole usage restored after approved full cancel/full refund
```

| Event | Claim | Limits / cooldown / daily bucket |
|---|---|---|
| Apply / unpaid order | Pending claim + TTL | Reserve daily capacity on **reserve-day** bucket (§6.2); pending counts toward limits |
| Payment failed / gateway pending | Keep pending until expiry/cancel | Same sticky bucket continues to hold capacity |
| Exact payment success | Pending → redeemed | Move pending→redeemed on **same** `bucket_date`; cooldown from `redeemed_at` if enabled |
| Cancel before payment | Release | Decrement pending on stored `bucket_date`; no cooldown |
| Full cancel / full refund after payment | Restore **one whole** redemption (§6.1) | Decrement redeemed on **original** `bucket_date`; **recompute** cooldown (§6.3) |
| Partial refund / return | Money path only | **Never** restore usage; cooldown unchanged |
| Abandoned unpaid | Release via sweeper **and** opportunistic path (§6.2.1) | Decrement pending on stored `bucket_date` exactly once |

Pending-claim TTL (owner-approved): **30 minutes** from `reserved_at` (sets `expires_at`).

### 6.1 Whole-redemption restoration (owner-approved)

1. Partial refunds/returns **never** restore coupon usage.
2. Full cancellation or full refund after payment **does** restore **one whole** redemption.
3. Restoration is **idempotent**: `redeemed` → `restored` once; retries must not double-decrement.
4. Restoration reverses **original** counters: global, per-customer, and the daily row for the stored original `bucket_date` (not “today”).
5. After a successful restore, **recompute** cooldown eligibility for that customer+coupon per §6.3 (do **not** blindly clear cooldown if a newer valid redemption remains).
6. Never proportional / fractional restoration.

### 6.3 Cooldown eligibility (owner-approved intent, clarified)

Cooldown is driven by the **latest remaining valid redeemed claim**, not by “last restore event”.

**Definition:**

```text
valid_redeemed = coupon_redemptions for (coupon_id, customer_profile_id)
                 where status = 'redeemed'
                 # excludes pending, released, restored

if valid_redeemed is empty:
    customer is NOT in cooldown for that coupon
else:
    anchor = max(redeemed_at) over valid_redeemed
    cooldown_until = anchor + configured duration (if cooldown_enabled)
    eligible when now >= cooldown_until
```

Restored/reversed claims are excluded from `valid_redeemed`. Recompute this after every redeem and every restore.

**Examples:**

| Scenario | Result |
|---|---|
| Restore the **latest** redemption; no older `redeemed` remains | `valid_redeemed` empty → **not** in cooldown |
| Restore the **latest** redemption; an **older** `redeemed` remains | Cooldown anchored at the older claim’s `redeemed_at` (may still be in cooldown) |
| Restore an **older** redemption while a **newer** `redeemed` remains | Cooldown still anchored at the **newer** `redeemed_at` — restore must **not** clear or shorten that newer cooldown |
| No remaining valid redeemed claims (all restored/released) | **Not** in cooldown |

“Reset cooldown after restore” means: **recompute from remaining valid redeemed claims** (often resulting in no cooldown when the restored claim was the only/latest one)—never erase a newer redemption’s cooldown by restoring an older one.

### 6.4 Redeem and restore locking (confirmed)

Payment-success **redeem** and full-refund **restore** mutate daily counters and cooldown views. They must use the **same coupon-first discipline** as reserve/expiry so they cannot deadlock with §6.2.1 or race cooldown recomputation.

**Lock order (single transaction):**

1. Lock the **coupon** row `FOR UPDATE` (same first lock as reserve/expiry).
2. Lock the target **redemption** row `FOR UPDATE` (by id).
3. Lock that redemption’s **daily counter** key `(coupon_id, customer_profile_id, bucket_date)` via §6.2.2 `must_exist` (counter was created at reserve).
4. Conditional state transition (`pending→redeemed` or `redeemed→restored`) + exact-once counter update.
5. While still holding the coupon lock, **recompute cooldown** (§6.3) by reading remaining `status = redeemed` rows for that coupon+customer (no need to lock every historical redemption if coupon lock serializes all redeem/restore/reserve for the coupon).
6. Commit.

**Compatibility rules:**

- Do **not** lock unrelated expired redemptions on the redeem/restore path (avoids broadening lock sets vs reserve).
- Do **not** lock daily counters before the coupon row.
- Do **not** invent a different lock hierarchy for payment callbacks.
- Idempotent transitions: if status already terminal for that operation, release locks without double-counting.
- Bounded deadlock retries; on retry, re-read redemption status before mutating.

### 6.2 Daily limits, pending claims and midnight crossing

**Timezone** for local calendar dates (owner-approved): `Asia/Kolkata`. All “local date” language below uses that timezone.

**Sticky reserve-day bucket:**

1. **Before capacity evaluation or a new reserve:** run **inline expired-pending release** with the scopes in §6.2.1 (coupon-wide before global limits; customer-scoped before per-customer / daily limits). Do **not** rely solely on the scheduled sweeper—expired claims for **other customers** must not keep a global limit blocked.

2. **On reserve (pending):**  
   - `bucket_date = local_date(reserved_at)`  
   - Persist `bucket_date` on the redemption row.  
   - Atomically increment `pending_count` on `(coupon_id, customer_profile_id, bucket_date)`.  
   - Reject if `pending_count + redeemed_count` would exceed `daily_per_customer_limit` for that bucket (when limited).

3. **Crossing midnight while still pending:**  
   - The claim **keeps** its original `bucket_date`.  
   - Capacity is **not** moved to the new local date.  
   - The claim continues to occupy `pending_count` on the original bucket until redeem, release or expiry.  
   - It does **not** consume capacity on the new day’s bucket.

4. **On redeem:** follow §6.4 lock order; then:  
   - Require status `pending` → `redeemed` (idempotent: already `redeemed` is a no-op success).  
   - Decrement `pending_count` and increment `redeemed_count` on the **same stored** `bucket_date` (never re-bucket to “today” after midnight).  
   - Do not change `bucket_date`.  
   - Recompute cooldown eligibility (§6.3) under the same coupon lock.

5. **On release / TTL expiry:**  
   - `pending` → `released` once.  
   - Decrement `pending_count` on stored `bucket_date` only.  
   - Idempotent: already `released` does not decrement again.

6. **On restore** (full cancel/full refund only): follow §6.4 lock order; then:  
   - `redeemed` → `restored` once.  
   - Decrement `redeemed_count` on stored `bucket_date` only.  
   - Recompute cooldown per §6.3 under the same coupon lock.  
   - Idempotent: already `restored` does not decrement again.

7. **New claims after midnight:** evaluate capacity only against the **new** local date’s bucket; prior-day sticky pending claims do not inflate the new day’s counters.

8. Never share one daily counter across customers.

#### 6.2.1 Expired pending release before capacity checks (confirmed)

Delayed sweepers must not block valid new claims—including when the blocking expired pendings belong to **other customers** under a global limit.

**Release scopes (required):**

| Limit about to be evaluated | Expired pending rows to release first |
|---|---|
| **Global** redemption limit for coupon C | **All** expired `pending` claims for coupon C **across all customers** |
| **Per-customer** limit for coupon C + customer U | Expired `pending` claims for coupon C and customer U |
| **Daily** per-customer limit for coupon C + customer U | Expired `pending` claims for coupon C and customer U (then adjust those rows’ original `bucket_date` counters) |

When a reserve path must check global **and** per-customer/daily limits, perform the **coupon-wide** expired release first (covers other customers for the global count), then ensure the acting customer’s expired rows are released (already included if coupon-wide ran).

**Deterministic lock order inside one transaction** (reserve / limit evaluation):

1. Lock the **coupon** row (`coupons.id`) `FOR UPDATE`.
2. Select and lock expired pending **redemption** rows in scope, in deterministic order (ascending `coupon_redemptions.id`), with row locks.
3. **Collect the complete set** of daily-counter keys required by this transaction:
   - every original `(coupon_id, customer_profile_id, bucket_date)` for the locked expired claims, **plus**
   - the **new reservation** key `(coupon_id, acting_customer_profile_id, new_bucket_date)`.
4. **Sort that complete set** deterministically by `customer_profile_id`, then `bucket_date`.
5. **For each key in that sorted order**, acquire a row lock via §6.2.2 (`ensure_and_lock_daily_counter`):
   - Expired-claim original keys: row **must** already exist; missing → **integrity error** (never insert-to-fix).
   - New-reservation key: insert-if-absent then lock (§6.2.2).
6. **Only after** every key in the sorted set is locked:
   - For each locked expired redemption: conditional `pending → released` only if still `pending` and `expires_at <= now`; on success, decrement that row’s original `bucket_date` `pending_count` **exactly once**. Already-`released` rows are no-ops.
7. Evaluate global, per-customer and daily capacity; if allowed, insert the new pending claim and increment the new bucket’s `pending_count`.

#### 6.2.2 Ensuring / locking a daily counter that may not exist

A nonexistent row cannot be locked. For each key in deterministic sorted order:

```text
function ensure_and_lock_daily_counter(key, mode):
    # mode = 'must_exist' | 'create_ok'
    row = SELECT … FROM coupon_customer_daily_redemptions
          WHERE coupon_id, customer_profile_id, bucket_date = key
          FOR UPDATE
    if row found:
        return row
    if mode = 'must_exist':
        raise integrity_error  # missing original counter for expired pending
    # mode = 'create_ok' (new reservation key only):
    try:
        INSERT (coupon_id, customer_profile_id, bucket_date,
                pending_count = 0, redeemed_count = 0)
    catch unique_constraint_violation:
        # concurrent inserter won — fall through to re-read
        pass
    row = SELECT … WHERE key FOR UPDATE
    if row missing:
        # extremely rare; rollback and retry whole transaction
        raise retryable_error
    return row
```

**Rules:**

- Process keys **only** in sorted `(customer_profile_id, bucket_date)` order so insert-if-absent never breaks lock ordering.
- Concurrent insert attempts: unique `(coupon_id, customer_profile_id, bucket_date)` admits one winner; losers catch the violation, then `SELECT … FOR UPDATE` the winner’s row.
- On deadlock or retryable missing-after-insert: rollback and retry the **entire** reserve/release transaction with bounded retries.
- Expiry-release / sweeper paths use the same helper with `must_exist` for every original bucket key (no create-to-fix).
- Never insert a counter solely to absorb a decrement for an expired pending that lacked a counter at reserve time.

**Shared release helper:** inline cleanup and the scheduled sweeper **must** call the same idempotent release routine (conditional `pending → released` + single original-bucket decrement) so concurrent inline + sweeper runs cannot double-decrement.

**Sweeper** (same lock discipline, coupon-by-coupon):

1. Process expired claims **one coupon at a time**. Do **not** batch-lock redemption rows across coupons before acquiring each coupon’s row lock.
2. For coupon C: lock `coupons` row C `FOR UPDATE`.
3. Select and lock C’s expired pending redemptions in ascending `id` order.
4. Collect all original daily-counter keys for those claims; sort by `customer_profile_id`, then `bucket_date`; lock each counter in that order.
5. Run the shared idempotent release helper (conditional transition + exact-once original-bucket decrement). Missing original counter → integrity error (same as reserve path).
6. Proceed to the next coupon.

**Sweeper role:** backstop for abandoned claims that never hit a reserve path. It must not be the only mechanism that frees global capacity held by other customers’ expired pendings.

### Concurrency strategy

- Transactions with bounded deadlock retries.
- Reserve path lock order: **coupon → expired redemptions (by id) → complete daily-counter set sorted by (`customer_profile_id`, `bucket_date`) via §6.2.2 ensure-and-lock → release/decrements → capacity check → insert pending**.
- Redeem/restore path: **coupon → target redemption → that redemption’s daily counter (`must_exist`) → transition + counter + cooldown recompute** (§6.4).
- Sweeper: **per coupon** — coupon lock → that coupon’s expired redemptions → that coupon’s affected counters via §6.2.2 `must_exist` → shared release helper. Never lock redemptions across coupons before their coupon locks.
- Use row locks and conditional state transitions so each expired claim decrements its original bucket exactly once.
- Missing original daily counter for an expired pending = integrity error. New reservation counters: insert-if-absent + re-`FOR UPDATE` under unique constraint (§6.2.2).
- Count only non-expired pending + redeemed after inline release.
- Idempotency keys on claim create, payment callback and state transitions.
- Unique constraints as DB-level race protection.
- Claim-expiry sweeper (same release helper; backstop only); deal-guard sweeper (§3.2.2).
- Deal activation: **product row first**, then deal rows in deterministic order, one transaction.

---

## 7. Phase 8 integration

### 7.1 Code inspected (documentation review only)

The following were checked for **method existence** and, where noted, a **key formula**. This is **not** a full behavioral audit. Coupon hooks into inventory reservation, dispatch, cancellation and returns require **implementation-time verification** before claiming complete integration.

| Area | Location | Inspection depth |
|---|---|---|
| Manual order create + `discount_paise` | `OrderService::createManualOrder` | Method + discount field usage |
| Payment processing | `OrderPaymentService::processPayment` | Method existence |
| Cancel | `OrderFulfillmentService::cancelOrder` | Method existence — **coupon + inventory side effects need implementation-time verification** |
| Refunds | `OrderRefundService` | Class/paths existence — **restore wiring needs implementation-time verification** |
| Returns | `OrderReturnService` | Class existence — **partial-return vs coupon usage needs implementation-time verification** |
| Delivery-failure refund math | `OrderDeliveryService::initiateReturnToStore` | Formula inspected: `productNetSubtotalPaise`, `refundableDeliveryChargePaise` |
| Separate statuses | `Order` model: `order_status`, `payment_status` | Fields present |
| Admin create discount field | `Livewire\Admin\Orders\Create` | Field present |
| Inventory reservation / dispatch | Existing Phase 8 services (as used by order lifecycle) | **Not fully traced for LMA/coupon interaction — implementation-time verification required** |

Do **not** claim unverified helpers, alternate stacks or fully verified cancel/return/inventory coupon side effects.

### 7.2 Integration map

| Existing workflow | Proposed coupon behavior | Verification note |
|---|---|---|
| Order creation (`pending_payment`) | Bind pending redemption; persist snapshots including `deal_unit_price_paise`; reserve daily bucket (§6.2) | Implement against `OrderService` path |
| Exact payment success | Pending → redeemed on sticky `bucket_date` | Hook into `processPayment` success path; verify idempotency at implementation time |
| Payment failed / pending | Keep pending until expiry/cancel | Verify against real payment statuses at implementation time |
| Cancel without captured payment | Release pending; free sticky-bucket pending capacity | **Verify** cancel path does not skip release |
| Full cancel / full refund with capture | Existing money path (payable includes admin adjustment); restore one whole redemption; recompute cooldown (§6.1 / §6.3) | **Verify** inventory release + refund + coupon restore ordering |
| Delivery-failure refund | Use `merchandise_net_paise` = `subtotal - discount_paise - admin_adjustment_paise` | Extend Phase 8 formula; **verify** at implementation |
| Partial refund / return | Money only; never restore usage | **Verify** return/refund services never call restore |
| Inventory reservation / dispatch | LMA and couponed lines use existing reservation lifecycle | **Implementation-time verification required** |
| Dispatch / fulfilment | No parallel inventory stack | **Implementation-time verification required** |

**Preserve (intended):** payment idempotency; inventory lifecycle; separate `order_status` / `payment_status`. **Update** payable / MOV / delivery-failure to `merchandise_net_paise` (§2.3). Keep promo `discount_paise` deal+coupon-only. Confirm at implementation time against live Phase 8 code.

### 7.3 Prior inspection note

Earlier Antigravity grep for `product_net_subtotal` / `refundable_delivery` failed because real locals are camelCase: `productNetSubtotalPaise`, `refundableDeliveryChargePaise`.

---

## 8. Service architecture

| Service | Responsibility |
|---|---|
| `DealCampaignService` | CRUD, overlap validation, product-first locking, guard lifecycle, runtime window + price checks |
| `CouponAdminService` | Coupon CRUD, eligibility, limits, cooldown |
| `CartPricingService` | Regular/deal pricing, pools, MOV checks, selection + allocation |
| `CouponDiscountCalculator` | Pure paise main/alternative math (bps conversion §2.2.1); deal exclusions |
| `PromotionSelectionService` | Manual + automatic comparison; deterministic algorithm §5.3; single **coupon** winner; deals coexist per §5.1; explain outcome |
| `CouponRedemptionService` | Reserve/redeem/release/restore; §6.2.2 / §6.4 locking; limits; cooldown recompute §6.3; 30-minute TTL; expiry |
| `OrderAdminDiscountAdjustmentService` | Pre-capture apply/void only; item allocation snapshots; rollups; never touches coupon/payment capture rows |
| `DeliveryInstructionService` | Options + immutable snapshots; 500-char custom text |
| `LastMinuteAdditionService` | Active-window offers, uniqueness, inventory/serviceability, cart-line merge |

Integrate with existing `OrderService`, `OrderPaymentService`, `OrderFulfillmentService`, `OrderRefundService`, `OrderReturnService`, `OrderDeliveryService`. No competing checkout/pricing stack. No customer-facing APIs. Inventory/dispatch/cancel/return coupon side effects: **verify at implementation time** (§7).

---

## 9. Permissions matrix

| Permission | Super Admin | Admin | Order Manager | Accounts | Store / Partner |
|---|---:|---:|---:|---:|---:|
| `coupons.view` | ✓ | ✓ | ✓ | ✓ | — |
| `coupons.manage` | ✓ | ✓ | — | — | — |
| `deals.view` / `deals.manage` | ✓ | ✓ | — | — | — |
| `last-minute-additions.manage` | ✓ | ✓ | — | — | — |
| `delivery-instructions.manage` | ✓ | ✓ | — | — | — |
| Apply manual coupon on admin order | ✓ | ✓ | ✓ | — | — |
| View instruction snapshots on order | Via `orders.view` | ✓ | Scoped | Scoped | Scoped |

Final names/mappings must match the existing permission registry at implementation time.

---

## 10. Proposed migration sequence

1. `deal_campaigns`, `deal_campaign_products` (+ `active_product_guard`).
2. `coupons` (`discount_value_paise`, `discount_rate_bps`, `alternative_discount_bps`), eligibility pivots, `coupon_redemptions` (incl. sticky `bucket_date`), `coupon_customer_daily_redemptions` (`pending_count` + `redeemed_count`).
3. Alter `order_items` (`regular_unit_price_paise`, `deal_unit_price_paise`, discount/net columns).
4. Alter `orders` / `order_items` (`admin_adjustment_paise`); create `order_admin_discount_adjustments` + `order_admin_discount_adjustment_allocations` (§3.10).
5. `delivery_instruction_options`.
6. `last_minute_additions` (unique `product_id`, FK restrict, window columns).
7. Permissions and role defaults.
8. Claim-expiry + deal-guard sweepers (30-minute pending TTL).
9. Feature flags as needed (no featured placements in Phase 10).

When implementation is authorized: `naatibasket_test` first. Never auto-run against `naatibasket`.

---

## 11. Owner approval checklist

### 11.1 Confirmed technical definitions (prior)

| # | Topic | Status |
|---|---|---|
| T1 | `deal_unit_price_paise` immutable charged-deal snapshot | Confirmed |
| T2 | Product-row-first locking; one-tx cleanup/overlap/activate; unique guard + sweeper; checkout re-validates window | Confirmed |
| T3 | Combined eligibility **OR** | Confirmed |
| T4 | Two-tier coupon math; alt from realized main; deals excluded | Confirmed |
| T5 | Coupon MOV = eligible non-Deal subtotal before coupon; global ₹1,000 after all merchandise discounts, excl. delivery | Confirmed |
| T6 | Snapshot immutability for prices, promo math, discounts, delivery instructions | Confirmed |
| T7 | Partial refund/return never restores usage; full cancel/refund restores one whole redemption idempotently; cooldown recomputed from latest remaining valid redeemed claim (§6.3) | **Owner-approved** |
| T8 | Single coupon winner; §5.3 algorithm (manual preference only on equal benefit, then priority/ID); Deal coexistence; deal lines never get coupon discount | **Owner-approved** |
| T9 | Sticky reserve-day daily bucket in `Asia/Kolkata`; pending→redeem→restore; midnight does not migrate capacity; transitions idempotent | **Owner-approved** (timezone included) |
| T10 | LMA unique `product_id`, FK restrict, active-window gate, cart merge (no duplicate lines) | Confirmed |
| T11 | Before global limit: release all expired pendings for that coupon (all customers); before per-customer/daily: release that customer’s; full-set counter lock order; missing original counter = integrity error; sweeper coupon-by-coupon; shared idempotent release helper | Confirmed |
| T12 | Multiple predefined delivery-instruction options + optional custom text; max custom text **500 characters** | **Owner-approved** (length included) |

### 11.2 Owner-approved defaults (all 12)

| # | Decision | Status |
|---|---|---|
| 1 | Tie-break: higher discount → lower priority number → lower ID; retain manual coupon on equal benefit | **APPROVED** |
| 2 | After restored redemption, recompute cooldown from latest remaining valid redeemed claim (§6.3) | **APPROVED** |
| 3 | Restore one whole coupon usage after full cancellation/refund; partial refunds/returns never restore | **APPROVED** |
| 4 | Higher-value eligible automatic coupon may replace lower-value manual coupon | **APPROVED** |
| 5 | Admin ad-hoc discounts: separate auditable ledger | **APPROVED** |
| 6 | Featured placements excluded from Phase 10 | **APPROVED** |
| 7 | Separate columns `discount_value_paise`, `discount_rate_bps`, `alternative_discount_bps` | **APPROVED** |
| 8 | Basis points: `10_000 = 100%`; `round_half_up(base * bps / 10_000)` | **APPROVED** |
| 9 | Pending claim TTL: 30 minutes | **APPROVED** |
| 10 | Timezone: `Asia/Kolkata` for daily/calendar calculations | **APPROVED** |
| 11 | Exclusive end: `starts_at <= now < ends_at` | **APPROVED** |
| 12 | Delivery custom text maximum: 500 characters | **APPROVED** |

### 11.3 Remaining open items

None of the former defaults remain pending. Implementation still requires an **explicit owner go-ahead** (§14).

**Deferred / implementation-time (not inventing new Phase 10 workflows):**

- **Post-payment admin adjustment / void** — explicitly deferred (§3.10.2); requires a future owner-approved financial workflow.
- Inventory/dispatch/cancel/return coupon wiring verification (§7).
- Extending Phase 8 payable / delivery-failure helpers to `merchandise_net_paise`.
- Admin ledger apply/void UX details.
- Optional future: invalidate in-flight payment and require a new attempt instead of blocking adjustments (§3.10.2a chooses **block** for Phase 10).

---

## 12. Final architecture comparison

| Topic | Antigravity | Cursor | This proposal |
|---|---|---|---|
| Offer engine | Unified coupons + mode | Unified promotional offers | Unified `coupons` + mode |
| Item money | Deal + coupon columns | Single discount + bucket | Regular − deal − main − alt = net; + `deal_unit_price_paise` |
| Selection | Manual vs auto rules varied | Benefit / priority | §5.3: max benefit; manual wins on equal benefit; else priority then ID |
| Admin discount | Ad-hoc `discount_paise` | — | Pre-capture ledger + item allocations; post-payment deferred; excluded from coupon math |
| Daily / global limits | Per-customer field | Ambiguous | Sticky bucket in `Asia/Kolkata`; coupon-wide expired release before global; customer-scoped before per-customer/daily |
| Delivery options | — | — | Multiple predefined + optional custom text; 500-char max **approved** |
| Deal concurrency | Guard concept | — | Product lock first; deterministic deal locks; one tx; sweeper; checkout window check |
| Campaign end | Ambiguous | — | `starts_at <= now < ends_at` **approved** |
| % storage | Varied | Varied | Separate `discount_value_paise` / `discount_rate_bps` / `alternative_discount_bps`; bps half-up **approved** |
| Restore / cooldown | Open / proportional risk | Open | Whole restore on full cancel/refund; cooldown from latest remaining redeemed; partial never |
| LMA | — | — | Unique product, FK, window, cart merge |
| Customer API | None | None | None |
| COD / GPS | N/A | N/A | Out of scope |

---

## 13. Test plan

### New Phase 10 tests

- Two-tier main/alternative math; alt from realized main; ₹500→₹300 / 50%→₹150 case.
- Deal exclusion from both coupon pools.
- Percentage conversion with separate paise/bps columns; invalid bps bounds rejected; half-up `base * bps / 10_000`.
- Largest-remainder allocation determinism.
- Manual vs automatic realized-benefit selection; auto replaces only when strictly higher; equal benefit keeps manual; then priority/ID (§5.3).
- Deal + coupon on same order for different products; deal line never receives coupon discount; two coupons never stack.
- Global / per-customer / daily-per-customer limits; customer isolation; `Asia/Kolkata` buckets.
- Concurrent missing daily-counter creation: insert-if-absent + unique violation re-read/`FOR UPDATE`; lock order preserved (§6.2.2).
- Concurrent reservation vs expiry release: idempotent single decrement; compatible locking.
- Expired pending: coupon-wide release before global limit; customer-scoped before per-customer/daily; full-set counter sort/lock; missing original counter fails; sweeper coupon-by-coupon.
- Pending reserve increments `pending_count` on reserve-day bucket.
- Pending claim crossing midnight still holds original bucket; does not consume next-day capacity.
- Redeem after midnight converts pending→redeemed on original `bucket_date` only; idempotent.
- Release/expiry decrements original pending bucket once.
- Delivery custom text rejects over 500 characters.
- Exclusive window `starts_at <= now < ends_at` for deals, coupons and LMA.
- Restore decrements original redeemed bucket once; idempotent.
- Cooldown from latest remaining valid redeemed claim: restore latest alone clears cooldown; restore older while newer remains keeps newer anchor; no remaining redeemed → not in cooldown.
- Cooldown enable/disable and minute/hour units.
- Admin adjustment apply before payment updates payable and MOV; allocate across items with largest-remainder; item sums equal order total.
- Reject adjustment exceeding remaining allocatable merchandise; per-item cumulative admin never exceeds promo net; failed apply rolls back fully.
- Block apply/void while payment in-flight (`pending` / active payment attempt); allow again after failed attempt; forbid after capture.
- Admin adjustment after payment capture rejected.
- Void adjustment before payment restores payable/MOV; history retained; allocations excluded from rollups.
- Partial refunds / multiple partial returns increment persisted `refunded_merchandise_paise` / qty; cannot over-consume; idempotent under retry; full refund reconciles to captured payable; no coupon restore on partial.
- Redeem/restore concurrency under §6.4; cooldown consistent with §6.3.
- Deal rejection on catalogue price change; overlapping deal rejected; non-overlapping hand-off; stale guard + checkout window validation.
- Product-first lock order under concurrency.
- Claim TTL 30 minutes expiry/release.
- Payment success redeem; payment failure keeps pending.
- Partial refund/return does not restore usage.
- Full cancel/refund restores one whole usage.
- Featured placements not present in Phase 10.
- Coupon MOV vs global ₹1,000 independence.
- Snapshot immutability after admin price/coupon/option edits.
- LMA: unique product_id enforced; inactive/outside-window hidden; cart merge (no duplicate lines); inventory/serviceability.
- Item totals reconcile to order totals.
- Payment / redeem / restore idempotency.
- Implementation-time verification cases for cancel, return, dispatch and inventory reservation with coupons/LMA.

### Regression

- Full Phase 1–9 PHPUnit suite; especially Phase 8 order/payment/refund/return/inventory/concurrency.
- Pint; `npm run build` when UI lands; desktop/mobile admin UI checks.

---

## 14. Explicit implementation gate

- Documentation-only update to `docs/phase-10-technical-proposal.md`.
- No migrations, seeders, permissions, routes, tests, application code or database records changed.
- `naatibasket` and `naatibasket_test` unchanged.
- All 12 former defaults in §11.2 are **owner-approved**.
- **Stop here.** Do **not** begin Phase 10 implementation until the owner gives an **explicit implementation go-ahead**. Defaults approval alone is not authorization to write migrations or application code.

---

## 15. Storefront bug-fix addendum (product detail, recommendations, agronomist, LMA, Deal of the Day)

Root causes and corrections after Phase 10 went live. No migrations or schema changes.

| Issue | Root cause | Correction |
| --- | --- | --- |
| Detail page Add to Cart failed ("cannot be added to your account cart") | `cart.js::resolveCartTarget` resolves the product/package ids only from the catalogue `products` list, which the detail page did not contain for the viewed product, so the add was rejected client-side. | `Storefront\Product` now sends the product (with `productId` and package ids) and related products in `naati-catalogue-data`; `products.js` merges them; `product.js` uses the default pack from `isDefault`/`defaultPackId`. Server stock clamping and merge rules in `CartService::add` are unchanged. |
| "You May Also Like" was a static slice | Hardcoded catalogue slice, no order history. | New `StorefrontRecommendationService`: reads only the signed-in customer's own placed-or-later order lines, ranks purchasable products by category affinity (purchased categories, current category, sibling categories), excludes the current and already purchased products, falls back to the current category for guests and new customers. At most three bounded candidate queries (pool of 24), eager-loaded, no ML. Section hidden when empty. |
| Agronomist card showed placeholder content | Hardcoded `AGRONOMIST` constant in `product-content.js`. | Removed. `StorefrontCatalogueService::agronomistPayload()` returns data only for a current `approved_by_admin` product verification by an active agronomist; the card is not rendered otherwise. Agronomist photos are served through `CatalogueMediaController` only for such agronomists. |
| Admin showed two LMA rows but storefront one | Data, not a bug: Brinjal had no store stock, so the existing eligibility rule (publishable, default package, `maxPurchasableUnitsFor >= 1`) correctly hid it. | Eligibility extracted into `LastMinuteAdditionService::evaluateStorefrontEligibility()` (returns a block reason); the admin list shows "Hidden on storefront: <reason>" for active, in-window rows that are not shown. Activation, window (inclusive end) and one-config-per-product rules unchanged. |
| Onion at ₹40 deal shown as ₹50 | Catalogue payloads, cart, promotion pricing and checkout read `selling_price_paise` directly and ignored live deals. | `DealCampaignService::liveDealsForProducts()` (one query per page) and `packageDealPrice()`; the catalogue, detail, `CartService::resolveLineUnitPricing`, `StorefrontCartPromotionService` and `StorefrontCheckoutService` all use them. The deal window is re-evaluated on every request (`starts_at <= now < ends_at`, guard row, deal below catalogue price). Orders store `deal_discount_paise` at order level and `regular_unit_price_paise`, `deal_unit_price_paise`, `deal_campaign_product_id`, `deal_discount_paise` per item (existing columns). The payment-attempt cart fingerprint includes the charged unit price so a deal starting or ending mid-checkout invalidates the attempt. Coupons still skip deal lines. |

Tests: `tests/Feature/StorefrontProductDetailFixesTest.php` (15 tests). Browser-verified on `naatibasket_test`.

Remaining limitations: a future-dated deal arms its guard through `deals:sweep-guards` (every minute), so it can start up to one minute after `starts_at`. Pack sizes other than the deal's reference package use a proportional, half-up deal price. The cart page and checkout show the deal as a strike-through and "Deal of the Day" row; order confirmation and invoice layouts were not redesigned.
