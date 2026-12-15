# NaatiBasket S5 — Checkout and Order Placement Technical Proposal

**Status:** Final owner-approved technical proposal — cart commitment uniqueness, cancel-release, and concurrency corrections applied  
**Date:** 2026-12-15 (cart uniqueness refinement)  
**Scope:** Storefront checkout integrating S1–S4 cart with Phase 8+ order lifecycle  
**Constraint:** Proposal documentation only until explicit implementation approval.

### Approved decisions (final)

| Decision | Status |
|----------|--------|
| Razorpay for production; SandboxPaymentGateway for local/testing | **APPROVED** |
| Gateway selection through server-side configuration (never browser input) | **APPROVED** |
| Secure Razorpay payment signature verification | **APPROVED** |
| Secure webhook signature verification | **APPROVED** |
| Idempotent webhook and payment processing | **APPROVED** |
| Dedicated `razorpay_payments` table (multi-attempt ledger per order) | **APPROVED** |
| First valid server-verified capture wins | **APPROVED** |
| Dedicated `invoices` table (one per order; after successful delivery only) | **APPROVED** |
| D1 — Order-line strategy Option A (+ `legacy_product` Admin compatibility) | **APPROVED** |
| D3 — Clear **associated** cart sources only after verified pay **and** successful reservation (§5.4) | **APPROVED** |
| D5 — Remove catalog UI/code; defer destructive DB cleanup | **APPROVED** |
| D6 — Retain unpaid orders; no automatic expiry in S5 | **APPROVED** |
| D7 — Coupons excluded from S5 | **APPROVED** |
| D8 — Optional per-order delivery instructions | **APPROVED — Optional** |
| D9 — Reuse/extend `order_payment_events` if suitable; else one webhook inbox | **APPROVED** |
| No separate delivery-instructions table; no address/profile auto-copy | **APPROVED** |
| Admin / partner / customer may display that order’s instructions | **APPROVED** |
| Basket lines snapshot **both** MRP and selling price | **APPROVED** |
| Legacy Admin reservation path preserved; separate storefront milli-demand path | **APPROVED** |

Implementation may begin only after explicit owner go-ahead. Recommendations that remain are limited to repository-dependent technical details (§16).

---

## 1. Existing implementation audit

### 1.1 Storefront cart (ready to reuse)

| Area | Implementation | Status |
|------|----------------|--------|
| Persistent cart | `Cart` + `CartItem` + `CartService` | Wired |
| Package lines | Unique `cart_items_cart_product_package_unique` on `(cart_id, product_id, product_package_id)` today — **must change for S5 commits** (§5.4.1) | Wired |
| Stock at cart | Live availability; OOS lines excluded from subtotal; **no reservation** | Correct for S5 |
| Weekly baskets | Unique `(cart_id, weekly_basket_id)` today — **must change for S5 commits** (§5.4.2) | Wired |
| Free gifts | Unique `(cart_id, cart_gift_rule_id)` today — **must change for S5 commits** (§5.4.2) | Wired |
| Last-Minute Additions | `LastMinuteAdditionService` → `CartService::add` via default package | Wired |
| Delivery charge | Default address → `ServiceArea` → `ServiceabilityQuery::resolveDeliveryCharge` | Wired |
| Minimum order | `SystemSettingService::minimumOrderValuePaise()` default **100000** (₹1,000); cart CTA blocked when `below_minimum` | Wired (UI gate) |
| Cart Livewire | `App\Livewire\Storefront\Cart` + `storefrontend/pages/cart.blade.php` | Wired |

**Cart summary basis (verified):** `purchasable_subtotal_paise` = package lines + weekly basket snapshot prices. Free gifts and delivery are **excluded** from MOV comparison. `total_payable_paise` = purchasable subtotal + configured delivery charge.

### 1.2 Addresses and serviceability (ready to reuse)

- Storefront: `App\Livewire\Storefront\Address` + `CustomerPortalService` address CRUD.
- Model: `CustomerAddress` with city/area/service-area linking and `isServiceable()`.
- Delivery charge only when default address has a configured `service_area.delivery_charge_paise` (including `0` = free).
- Address forms currently collect `delivery_instructions` at the **address** level — this is **not** the S5 source of truth (see §10).

### 1.3 Checkout / confirmation (not ready)

| Asset | Reality |
|-------|---------|
| `App\Livewire\Storefront\Checkout` | Shell only — renders empty main + `pageScript => checkout` |
| `storefrontend/pages/checkout.blade.php` | Placeholder; UI built in JS |
| `resources/storefront/js/pages/checkout.js` + `checkout.js` | **Client mock** (sessionStorage cart/addresses/orders); includes optional instructions textarea |
| `OrderConfirmation` + `confirmation.js` | Reads **browser-local** order by `?id=`; can show mock instructions |
| Routes | `/checkout`, `/order-confirmation` named and linked from cart |

**There is no Cart → Order conversion path for customers.**

### 1.4 Phase 8+ order lifecycle (admin-only placement)

| Piece | Reality |
|-------|---------|
| Create | `OrderService::createManualOrder` only (no `placeOrder` / storefront create) |
| Items | Product-centric `order_items`; unique `(order_id, product_id)`; **no package_id / line_type / basket / gift** |
| Scheduling columns | `orders.scheduled_delivery_date`, `orders.delivery_slot` exist; **no tomorrow+ or slot-enum validation** |
| Payment | `OrderPaymentService::processPayment` + idempotency; methods `upi` / `card` / `netbanking` (**no COD**) |
| Gateway (today) | `PaymentGatewayInterface` bound to **`SandboxPaymentGateway` only**; production throws; **Razorpay not implemented yet** (approved for S5 — §8) |
| Reservation | `InventoryService::reserveForOrder` after payment when store assigned (or on confirm); product UOM qty from order items |
| Assignment | `AssignmentEligibilityService` + auto-assign settings; store↔partner coverage intersection |
| Customer order history | `CustomerPortalService::listOwnOrders` / `findOwnOrder` — **read** of real `Order` rows; detail already can show `delivery_instructions` |
| Authz | `OrderPolicy` + `orders.create` described as admin/manual |

### 1.5 Inventory mapping gap

Cart thinks in **package units**. Order/reservation think in **product UOM quantity**. Weekly baskets and free gifts are not expanded into reservable order lines today.

### 1.6 Delivery instructions (existing — corrected S5 direction)

**Corrected product rule:** the product must support **per-order free-text delivery instructions** on the order record — not an application-wide removal. Instructions are **optional at checkout (D8 APPROVED)**: customers may omit them; the order field stays NULL/empty. When supplied, text is saved only on that order. Full architecture in **§10–11**.

| Existing artifact | Role today | S5 direction |
|-------------------|------------|--------------|
| `orders.delivery_instructions` (`text`, nullable) | Written by Admin create; shown on Admin Show, partner delivery-show, customer orders detail | **Source of truth** — reuse; optional (NULL/empty OK) |
| `orders.delivery_instructions_snapshot` (JSON) | Built from Phase 10 option catalog + custom text via `DeliveryInstructionService` | **Do not use** for storefront; stop writing new catalog snapshots; leave historical rows intact |
| `customer_addresses.delivery_instructions` | Address-book free text | **Not** order source of truth; remove from customer checkout/address UX for S5 (do not auto-copy onto orders) |
| `customer_preferences.default_delivery_instructions` | Profile default | **Not** used for orders; stop exposing as order default |
| `delivery_instruction_options` + Admin CRUD | Predefined catalog | **Remove UI/application code in S5 (D5 APPROVED)**; defer table/column drops |
| Admin `deliveryNotes` / `OrderDeliveryService` notes | Courier lifecycle operational notes | **Keep** — distinct from customer instructions |
| `admin_notes` | Internal staff notes | **Keep** |

---

## 2. Current checkout-related architecture and data flow

```
[Guest JS cart] --login merge--> [Cart / CartItem / CartWeeklyBasketLine / CartGiftClaim]
                                         |
                                         v
                              CartService::summarizeForUser
                                         |
                                         v
                              Cart Livewire (MOV + OOS + gift eligibility gates)
                                         |
                                         v
                              href storefront.checkout  ★ MOCK ONLY
                                         |
                                         v
                    checkout.js / confirmation.js (sessionStorage "orders")
                                         ✗
                              (no link to Order / OrderPayment)

Admin path (existing):
  Admin Orders Create --> OrderService::createManualOrder
                       --> pending_payment / unpaid / unreserved
                       --> OrderPaymentService::processPayment (sandbox)
                       --> auto-assign store/partner (settings)
                       --> InventoryService::reserveForOrder
                       --> placed / confirmed ...
```

---

## 3. Identified gaps

1. **No storefront order placement service** converting cart → `Order` + items + payment.
2. **Checkout/confirmation are mocks** — must become Livewire + real order data.
3. **Order item schema** cannot represent packages, weekly baskets, or free gifts cleanly; unique `(order_id, product_id)` blocks paid+gift or overlapping basket components as separate priced lines unless aggregated or uniqueness is relaxed.
4. **Reservation** does not expand package × units or basket `components_snapshot` × basket qty.
5. **Claimed gifts** never become order lines → never reserved.
6. **Delivery date/slot** columns exist but lack S5 validation and Admin Show does not display slot.
7. **Razorpay gateway** not implemented in code yet — only sandbox bound today (architecture **APPROVED**).
8. **Per-order delivery instructions at storefront checkout** not wired to `orders.delivery_instructions`; address/profile defaults and option catalog are the wrong model.
9. **Customer authorization** for creating own orders is missing (admin `orders.create` only).
10. **Duplicate submission / pay retry / webhook idempotency** needs a storefront + Razorpay-safe story (partially present in `OrderPaymentService` for sandbox charges).

---

## 4. Proposed checkout flow

### 4.1 Preconditions (server-enforced, not only UI)

Customer authenticated. Cart non-empty. No unpurchasable lines. No ineligible gift claims. Merchandise net ≥ MOV. Default or selected address serviceable with configured delivery charge (or explicit free `0`). Delivery date ≥ tomorrow (Asia/Kolkata). Slot ∈ {Morning, Afternoon, Evening}.

### 4.2 Steps (storefront)

1. **Cart review** (existing page) → Checkout CTA when gates pass.
2. **Checkout (new Livewire)**  
   - Review lines: packages, weekly baskets (with snapshot components), claimed gifts (₹0), quantities/prices.  
   - Select saved address or create address (reuse Address/portal services; **no address-level instruction field as order input**; do not copy address/profile instructions onto the order).  
   - Resolve delivery charge from selected address service area.  
   - Choose delivery date (min = tomorrow) and slot (Morning preferred default; Afternoon/Evening selectable).  
   - **Delivery instructions (optional):** free-text field for **this order only** → when supplied, persist to `orders.delivery_instructions` (`nullable|string|max:500`); when omitted, leave NULL/empty. No non-empty validation. Do not copy from address/profile/previous orders.  
   - Show subtotal, delivery, payable.  
   - Choose payment method: UPI / Card / Netbanking (no COD).  
   - Place order (single server action with idempotency key).
3. **Server place + pay** (see §8)  
   - Create order from cart snapshots; set `delivery_instructions` from checkout (or NULL/empty if omitted).  
   - Create Razorpay (or sandbox) order server-side for the **server-calculated** payable.  
   - On **verified** payment success: assignment + reservation (existing lifecycle).  
   - At place time, record **durable source-cart associations** for every consumed cart row/claim (§5.4) — do not rely on “clear whole cart later”.  
   - Clear **only those associated source rows** after **verified pay + successful reservation** (**D3 APPROVED**, §8.8). Newer cart changes must survive delayed webhooks.  
   - **No coupons** in S5 checkout totals or payment (**D7 APPROVED**).
4. **Confirmation**  
   - Load real `Order` by code for the authenticated customer.  
   - Show order code, items, address, date, slot, payment status, payable, and **this order’s delivery instructions** when present.

### 4.3 Direct-request bypass prevention

- All placement via authenticated Livewire/server actions only (no trusting client totals).
- Recompute prices/stock/MOV/serviceability/date/slot on the server inside a DB transaction.
- Reject empty cart, OOS, ineligible gifts, unserviceable address, date ≤ today, invalid slot, payable mismatch.
- Never mark paid from an unverified client callback alone (§8).

---

## 5. Proposed order and order-item data mapping

### 5.1 Order header (mostly existing columns)

| Source | Order field |
|--------|-------------|
| Customer profile | `customer_profile_id` |
| Selected address | `customer_address_id` + address/service-area snapshots (existing pattern) |
| Cart merchandise | `subtotal_paise` (packages + baskets; gifts 0) |
| Delivery | `delivery_charge_paise` from selected address area |
| Payable | existing payable computation |
| Schedule | `scheduled_delivery_date`, `delivery_slot` (normalized enum values) |
| Channel | `source_channel = 'storefront'` (new usage of existing column) |
| Instructions | `delivery_instructions` = optional checkout free text for **this order only** (NULL/empty if omitted; no address/profile/previous-order auto-copy; no catalog snapshot) |
| Instructions snapshot | Leave `delivery_instructions_snapshot` **null** for new storefront orders; do not erase historical snapshots |
| Status | `pending_payment` → payment service advances |

### 5.2 Order lines — Option A (**D1 APPROVED**)

**Goal:** Keep Admin/customer receipts cart-shaped (packages, basket parents, gifts) while reserving stock only as merged product-UOM demand in milli-units via a **dedicated storefront** reservation path (legacy Admin path unchanged — §7.5).

#### 5.2.1 Constraint problem (verified)

Today `order_items` has `unique(order_id, product_id)` and `reserveForOrder` treats each item’s `quantity` as **product UOM** (`QuantityScale::parseToMilli`). That cannot represent:

- a weekly basket (not a product),
- a free gift of a product also purchased paid,
- overlapping basket components that share a product with a package line,

without either aggregating away line identity or violating uniqueness.

#### 5.2.2 Approved schema changes (`order_items`)

| Column | Type / null | Used by |
|--------|-------------|---------|
| `line_type` | string enum: `legacy_product`, `product_package`, `weekly_basket`, `free_gift` | all (see §5.2.5 Admin compatibility) |
| `product_id` | **nullable** FK → `products` | required for `legacy_product` / `product_package` / `free_gift`; **NULL for `weekly_basket`** |
| `product_package_id` | nullable FK → `product_packages` | **only** `product_package` / `free_gift` — **never** fabricated for Admin/legacy |
| `weekly_basket_id` | nullable FK → `weekly_baskets` | basket parent only (audit; pricing from snapshots) |
| `cart_gift_rule_id` | nullable | gift audit (optional) |
| `source_cart_item_id` | nullable unsigned bigint | durable ref to `cart_items.id` at place (storefront package lines) |
| `source_cart_weekly_basket_line_id` | nullable unsigned bigint | durable ref to `cart_weekly_basket_lines.id` |
| `source_cart_gift_claim_id` | nullable unsigned bigint | durable ref to `cart_gift_claims.id` |
| `product_name_snapshot` | string (existing) | product name, basket name, or gift product name |
| `package_label_snapshot` | string nullable **(new)** | e.g. `0.25 kg` / `1 bunch` |
| `unit_quantity_snapshot` | keep existing where useful | package size display; for baskets prefer components JSON |
| `unit_of_measure_snapshot` | keep existing | package/gift; null/empty OK on basket parent |
| `package_quantity_milli_snapshot` | unsigned int nullable **(new)** | exact package size in milli at order time (package/gift/components) |
| `unit_price_paise` / selling field | existing | package sell price; basket **selling** snapshot; **0 for gift** |
| `mrp_paise_snapshot` | unsigned bigint nullable **(new)** | **required for weekly_basket** parents (APPROVED); optional/null for others |
| `selling_price_paise_snapshot` | unsigned bigint nullable **(new)** or use `unit_price_paise` consistently for basket sell | basket selling price historical value |
| `quantity` | decimal(12,3) existing | **Semantics depend on `line_type`:** storefront package/basket/gift = commercial unit counts; **`legacy_product` = product UOM** (Admin — unchanged) |
| `line_subtotal_paise` | existing | `unit_price_paise * quantity` (gifts 0); no S5 coupon discounts (**D7**) |
| `components_snapshot` | JSON nullable **(new)** | basket parent only — frozen cart snapshot |
| Drop | `oi_order_product_unique` | commercial identity is `order_items.id` |

**`product_id` nullability:** **Yes — must become nullable** for weekly basket parent lines. Package and gift lines keep non-null `product_id`. Enforce in app validation (CHECK optional later).

**Do not** invent a fictitious basket product row.

#### 5.2.3 Per-line snapshot contents

**`product_package` (from `CartItem`):**

- FKs: `product_id`, `product_package_id`
- `source_cart_item_id` = `cart_items.id` at place
- Snapshots: name, package label, `package_quantity_milli_snapshot` = `QuantityScale::fromDb(package.quantity)`, UOM, `unit_price_paise` at place time
- `quantity` = cart package unit count (integer ≥ 1) — **not** product UOM
- `line_subtotal_paise` = unit price × count

**`weekly_basket` (from `CartWeeklyBasketLine`):**

- `product_id` = NULL; `weekly_basket_id` set
- `source_cart_weekly_basket_line_id` = line id at place
- `product_name_snapshot` = `name_snapshot`
- Persist **both** `mrp_paise_snapshot` and selling price (`selling_price_paise_snapshot` and/or `unit_price_paise` — one consistent selling field) from cart snapshots at place time
- `quantity` = basket count (commercial units, not UOM)
- `line_subtotal_paise` = selling × basket count
- `components_snapshot` = copy of cart JSON at place time, each element including at least: `product_id`, `product_package_id`, `quantity` (packs per basket), `name`, `package_label`, `package_quantity_milli` (computed at place if not already stored), component `selling_paise` / `mrp_paise` as already in cart snapshot
- Basket remains **one commercial line**; components are **not** separately charged customer lines
- Never re-read live Admin basket config for price or reservation on an existing order

**`free_gift` (from eligible `CartGiftClaim`):**

- Own commercial line, distinct from paid products even when same `product_id`
- `source_cart_gift_claim_id` = claim id at place
- Same package snapshot shape; `unit_price_paise` = 0; `line_subtotal_paise` = 0
- `quantity` = 1 unless claims later support more
- Snapshots from claimed product/package at place time

**`legacy_product` (Admin / historical):** see §5.2.5 — product UOM `quantity`, no package fabrication.

LMA cart lines are normal `product_package` lines.

#### 5.2.4 Alternatives (rejected)

Options B/C are **not** selected. **D1 APPROVED: Option A** as specified above, plus **`legacy_product` for Admin compatibility**.

#### 5.2.5 Legacy Admin order-item compatibility (**APPROVED rule**)

Verified today: Admin `createManualOrder` writes product-centric lines with `quantity` as **product UOM** (`QuantityScale` milli → DB string), **no** `product_package_id`, and `reserveForOrder` interprets item `quantity` as UOM.

| Concern | Approach |
|---------|----------|
| Existing rows after migration | Backfill `line_type = legacy_product`; leave `product_id` / `quantity` / snapshots unchanged; `product_package_id` stays **NULL** — **never invent packages** |
| New Admin creates | Continue writing `legacy_product` with UOM quantity semantics |
| Storefront lines | Only `product_package` / `weekly_basket` / `free_gift` |
| Reservation | `legacy_product` → existing Admin `reserveForOrder` path; storefront types → milli-demand path (§7.5) |
| Uniqueness | Drop `oi_order_product_unique`; Admin still enforces unique product per order in application validation as today |
| Nullable FKs | Package/basket/gift/source-cart columns null on legacy rows |
| Rollback | Migration down restores uniqueness only if no conflicting storefront rows exist; otherwise require forward-fix deploy — document as expand-contract |

**Mandatory:** Do **not** classify Admin/historical lines as `product_package` unless they genuinely have package data. Do **not** reinterpret legacy `quantity` as package count.

### 5.3 Display vs reservation mapping

| Cart source | Persisted `order_items` row | Contributes to reservation demand? |
|-------------|----------------------------|--------------------------------------|
| `CartItem` | `product_package` + `source_cart_item_id` | Yes — via expansion (§7) |
| `CartWeeklyBasketLine` | `weekly_basket` + `source_cart_weekly_basket_line_id` | Yes — via **components_snapshot** only |
| `CartGiftClaim` | `free_gift` + `source_cart_gift_claim_id` | Yes — same as package |
| Admin product line | `legacy_product` (no cart source) | Yes — legacy UOM path only |
| Fictitious basket SKU | **Never** | — |

Reservation never creates a second pass over the same demand: expand → **merge by `product_id` into one milli total** → one active reservation row per product per order (existing idempotent active-reservation guard).

### 5.4 Order ↔ source-cart identity (delayed-payment safety)

**Problem:** Clearing “the whole cart” after a delayed webhook deletes items the customer added while payment was pending. Also, today’s unique indexes block a committed row from coexisting with a new uncommitted row for the same product/package (or basket/rule).

**Environment (verified):** Laravel tests force `DB_CONNECTION=mysql`. The codebase already uses MySQL **STORED generated columns** for conditional uniqueness (e.g. `order_payments.paid_order_id`). PostgreSQL partial indexes are **not** assumed.

**Approach:** durable source refs + `committed_order_id` stamps + **MySQL NULL-friendly unique keys** via generated `uncommitted_guard` columns; selective idempotent cleanup; explicit cancel releases stamps without deleting unpaid orders (**D6**).

#### 5.4.1 Normal cart items — uniqueness strategy (MySQL)

**Today:** unique index `cart_items_cart_product_package_unique` on `(cart_id, product_id, product_package_id)`.

**Conflict:** after place, committed tomato/`0.5 kg` must remain while customer adds tomato/`0.5 kg` again as uncommitted.

**S5 migration (documentation design):**

1. Add nullable `committed_order_id` FK → `orders.id` (`nullOnDelete` or restrict — prefer restrict while order retained).
2. Drop `cart_items_cart_product_package_unique`.
3. Add STORED generated column (same pattern family as `paid_order_id`):

```sql
uncommitted_guard TINYINT UNSIGNED
  AS (CASE WHEN committed_order_id IS NULL THEN 1 ELSE NULL END) STORED
```

4. Add unique index:

`UNIQUE (cart_id, product_id, product_package_id, uncommitted_guard)`  
name e.g. `cart_items_cart_pkg_uncommitted_unique`

**NULL semantics (MySQL):** multiple rows with `uncommitted_guard = NULL` (i.e. committed) may share the same cart/product/package. At most **one** row with `uncommitted_guard = 1` (uncommitted) per cart/product/package. Uniqueness protection is **not** removed — it is scoped to active uncommitted lines.

| Operation | Behavior |
|-----------|----------|
| Add same package while uncommitted row exists | Merge quantity into the **uncommitted** row only |
| Add same package while only committed row(s) exist | Insert **new** uncommitted row (allowed by new unique key) |
| Qty change on committed row | **Forbidden in place** — UI/service rejects; customer adds via new uncommitted row |
| Qty change on uncommitted row | Update that row as today |
| Cart summarize / checkout selection | Default “active cart” = rows where `committed_order_id IS NULL`; committed rows may be shown as “pending payment” but are not re-priced into a new order |
| Concurrent adds | Transaction + lock uncommitted row (`FOR UPDATE`) or insert-or-update on uncommitted key; unique index aborts duplicate uncommitted inserts |

#### 5.4.2 Weekly baskets and gift claims — uniqueness strategy

**Verified constraints today:**

| Table | Existing unique |
|-------|-----------------|
| `cart_weekly_basket_lines` | `(cart_id, weekly_basket_id)` — `cart_weekly_basket_lines_cart_basket_unique` |
| `cart_gift_claims` | `(cart_id, cart_gift_rule_id)` — `cart_gift_claims_cart_rule_unique` |

**Same MySQL pattern:** add `committed_order_id` + `uncommitted_guard` generated column; drop old unique; add:

- Baskets: `UNIQUE (cart_id, weekly_basket_id, uncommitted_guard)`
- Gifts: `UNIQUE (cart_id, cart_gift_rule_id, uncommitted_guard)`

**Gift semantics:** a committed claim for rule R remains for order A’s cleanup identity. A new uncommitted claim for rule R may be created only if gift eligibility rules allow a second claim in the cart service (eligibility/threshold still enforced in app). Cleanup deletes only claims with `committed_order_id = order`. Historical source ids on order lines stay intact. Do not merge new claims into committed claim rows.

**Basket semantics:** committed Family Basket line stays; customer may add Family Basket again as a new uncommitted line with a **fresh** components snapshot at add time. Order A’s snapshot is unaffected.

#### 5.4.3 Place-order commitment (concurrent-safe)

Inside one DB transaction:

1. Lock candidate source rows `FOR UPDATE` (`committed_order_id IS NULL` only — the active cart).
2. Re-read ownership after lock; if any row already has `committed_order_id`, abort entire place (no half-order).
3. Create unpaid order + Option A lines with `source_cart_*` ids (+ optional `order_source_cart_refs`).
4. Atomic conditional update:  
   `UPDATE … SET committed_order_id = :orderId WHERE id IN (…) AND committed_order_id IS NULL`  
   Require affected row count = expected; else rollback.
5. DB safeguard: application + optional unique `(id)` natural; commit stamp is single-column so a row cannot belong to two orders. Optionally enforce with a check that place only targets uncommitted rows.
6. Repeated place with same idempotency key returns the existing unpaid order without double-commit.

**Do not** create a purchasable order if any source row was committed concurrently by another placement.

#### 5.4.4 After verified pay + successful reservation (D3)

1. Delete **only** rows where `committed_order_id = this order.id`.
2. Mark refs `cleared_at` (idempotent). Webhook retries no-op.
3. Leave all `committed_order_id IS NULL` rows untouched.
4. Never clear by product_id / basket_id / rule_id alone. Never wholesale `DELETE … WHERE cart_id = ?`.

#### 5.4.5 Explicit unpaid-order cancellation → commitment release (**not** auto-expiry)

**D6 unchanged:** retain unpaid orders; **no** time-based expiry/cleanup job in S5.

**Explicit cancel (S5):**

- Prefer **Admin** cancel of eligible unpaid orders via existing lifecycle (`OrderStatus::isCancellable()` already includes `pending_payment`). Customer self-cancel may be deferred; if deferred, document Admin as the recovery path so committed rows are not permanently stuck.
- Cancellation **must not** delete the order row or `razorpay_payments` / payment-attempt history.
- In the same transaction as status → cancelled (when still unpaid / no winning capture):  
  `UPDATE cart_* SET committed_order_id = NULL WHERE committed_order_id = :orderId`  
  (releases only that order’s stamps; uncommitted_guard becomes `1` again — if an uncommitted twin already exists, release must **not** violate unique uncommitted key: if conflict, **delete** the released committed row instead of nulling, or merge quantities into the existing uncommitted twin then delete the committed row — choose merge-into-uncommitted-then-delete for packages/baskets; for gifts merge/eligibility-aware).
- **Recommended release rule on unique conflict:** if an uncommitted twin exists, delete the committed row being released (order snapshots already hold commercial truth); else set `committed_order_id = NULL`.
- Idempotent: second cancel no-ops cart release.
- Do **not** release another order’s stamps.
- If a valid capture already won, do not release via simple unpaid cancel — use refund/cancel workflow.
- Delayed capture **after** cancel: first-valid-capture rules + refund/reconcile; **must not** recreate cart rows or re-stamp commitments.

#### 5.4.6 Failure / delay paths

| Outcome | Cart |
|---------|------|
| Payment pending / failed | Committed rows stay stamped; uncommitted adds allowed under new unique keys |
| Explicit unpaid cancel | Release per §5.4.5; order+attempts retained (**D6**) |
| Pay + reservation incomplete | No delete of committed rows |
| Reservation failure + refund | No delete; stamps remain until cancel or later success clear |
| Delayed webhook success | Delete only this order’s committed rows; newer uncommitted cart survives |

---

## 6. Delivery scheduling storage and validation

| Rule | Implementation |
|------|----------------|
| Timezone | `Asia/Kolkata` |
| Min date | `today + 1 day`; reject today/past in Livewire validation **and** place-order service |
| Slots | Enum `DeliverySlot`: `morning`, `afternoon`, `evening` (labels Morning / Afternoon / Evening) |
| Default UI | Morning selected by default; others selectable |
| Storage | Store enum **value** in `orders.delivery_slot` (migrate admin free-text gradually; normalize on write) |
| Admin | Show date **and** slot on Admin order details (slot display missing today) |
| Legacy admin strings | Display as-is if non-enum; new storefront orders always enum |

---

## 7. Inventory reservation mapping

### 7.1 Timing (align with existing Phase 8)

- **Do not reserve on add-to-cart** (already true).
- Reserve when **verified** payment succeeds and a store is assigned (`OrderPaymentService` path), same as admin orders.
- If payment succeeds but reservation fails → existing auto-refund / failure handling (see §8.5). **Payment success ≠ fulfilment success** (**D3 APPROVED**, §8.8).
- If payment succeeds but store not yet assigned → retain cart until reservation completes (**D3**).
- Re-validate stock at place-order time (fail before payment) using the same expansion math; re-check under lock at reservation time.

### 7.2 Quantity precision (verified in codebase)

| Layer | Representation |
|-------|----------------|
| Stock / reserved on `store_inventories` | `decimal(12,3)` strings |
| In-memory arithmetic | **integer milli-units**, scale **1000**, via `App\Support\QuantityScale` (no float math) |
| `product_packages.quantity` | `decimal:3` package size in product UOM |
| Cart package / basket / gift counts | **integers** (unit counts) |
| Whole UOMs (piece/pack/bunch/dozen) | fractional package sizes rejected by `QuantityScale` |

**Reuse:** `QuantityScale::fromDb`, `parseToMilli`, `toDbString`; `CartService::maxPurchasableUnitsFor` / `availableStockMilliForProduct`; extend `InventoryService` rather than parallel stock math.

### 7.3 Conversion rules (exact)

All demand accumulated in **milli** (`int`), then converted once with `QuantityScale::toDbString` for reservation rows.

```
demand_milli[product_id] = 0   // associative map; merge duplicates

// product_package / free_gift lines:
package_milli = line.package_quantity_milli_snapshot
                // else QuantityScale::fromDb(package.quantity) at place time
line_units    = (int) line.quantity          // package or gift count
demand_milli[product_id] += package_milli * line_units

// weekly_basket parents (do NOT reserve on the parent row):
for each component in line.components_snapshot:
  package_milli = component.package_quantity_milli
                  // snapshotted at place; do not re-read live package if avoidable
  packs         = (int) component.quantity   // packs included per single basket
  baskets       = (int) line.quantity
  demand_milli[component.product_id] += package_milli * packs * baskets
```

Then call a **storefront-only** demand-based API (e.g. `reserveDemandForOrder` / `reserveStorefrontOrder`) that:

1. If the order already has **any active** reservations → no-op success (existing idempotency).
2. Else lock inventories, require `available_milli >= demand_milli` for each product, create **one** reservation per `product_id`.
3. All-or-nothing on shortage.

**Prevents:** float rounding, double-counting the same product across package + basket + gift (merge first), double reservation (active-guard), reserving a fictitious basket SKU.

**Never** pass storefront package-count `order_items.quantity` into legacy `reserveForOrder` as though it were product UOM.

### 7.4 Concurrency / oversell

- Place-order: transactional stock assertion with the same milli map (including other in-flight unpaid orders is **not** reserved — same as today; race closed at reserve lock).
- Reserve: row locks + all-or-nothing.
- Feature tests: concurrent place/pay; package + basket sharing one product; gift + paid same product.

### 7.5 Two independent reservation paths (**APPROVED**)

| Path | Used by | Line types | Quantity meaning | API |
|------|---------|------------|------------------|-----|
| **Legacy Admin** | Existing + new Admin orders | `legacy_product` only | `quantity` = **product UOM** | Existing `InventoryService::reserveForOrder` — **preserve; no silent behavior change** |
| **Storefront** | S5 after verified capture | `product_package`, `weekly_basket`, `free_gift` | Expand → merged **milli demand** | New milli-demand API; **never** pass package-count into legacy method |

Routing: select path by `line_type` / `source_channel` (or “order has any storefront line types”). Mixed Admin+storefront lines on one order are out of scope for S5 — Admin stays `legacy_product` only; storefront orders only use storefront types.

Both paths share inventory row locks, `QuantityScale`, and active-reservation idempotency. They must not be conflated.

---

## 8. Payment lifecycle and failure handling

### 8.1 What is verified today

- Methods: UPI, Card, Netbanking — **no COD** (matches S5).
- `OrderPaymentService::processPayment` with idempotency key + payload hash replay.
- Blocks double charge when already paid.
- Sandbox simulates paid / failed / pending / mismatch.
- On paid: auto-assign (settings) → reserve → status transitions; reservation failure triggers `OrderRefundService::createSystemReservationFailureRefund`.
- **Gateway binding today:** only `SandboxPaymentGateway`; **blocked in production**.

### 8.2 Approved gateway architecture

| Environment | Gateway | Selection |
|-------------|---------|-----------|
| Local / automated tests | `SandboxPaymentGateway` | Config/env (e.g. `PAYMENT_GATEWAY=sandbox` or `APP_ENV` + explicit binding) |
| Production | `RazorpayPaymentGateway` | Config/env — **never** chosen by browser input |

- Keep `PaymentGatewayInterface`; bind implementation in `AppServiceProvider` (or dedicated provider) from configuration.
- **Never** expose Razorpay key secret or webhook secret to the browser. Only publishable/key-id style values may be sent to client checkout JS if required by Razorpay Checkout.
- Do **not** put real credentials in source code or documentation (use `.env` / secrets manager only; document **variable names**, not values).

### 8.3 Razorpay server flow (proposed)

1. **Place order** creates local `Order` (`pending_payment` / unpaid) with server-calculated `payable_amount_paise`.
2. **Create `razorpay_payments` attempt** + Razorpay order server-side for that exact amount (paise); store gateway order id on the attempt row (and link domain `order_payments` as appropriate).
3. Client opens Razorpay Checkout with order id + publishable key only.
4. **Client callback is not authoritative.** Treat success callback as a hint to poll/confirm.
5. **Verify payment signature on the server** (Razorpay payment id + order id + signature) before marking paid; update the attempt row.
6. **Webhooks:** verify signature with webhook secret; persist webhook **event id** + processing status; update attempt; handle duplicate, delayed, and out-of-order events **idempotently**.
7. **First valid verified capture wins:** run existing paid-path transitions (assign → reserve → status) **once** for the winning attempt.
8. Prevent duplicate payment processing, duplicate order transitions, and duplicate inventory reservations (paid guards + `is_winning_capture` + active reservation idempotency).

### 8.4 Storefront lifecycle outcomes

| Event | Behavior |
|-------|----------|
| Verified pay + **successful** reservation | Paid path; then **selective** clear of this order’s committed source rows only (§5.4 / **D3**) |
| Verified pay + reservation **failure** | Auto-refund (§8.5); **do not** clear any cart rows |
| Verified pay + store not yet assigned | Retain cart (including committed rows) until reservation completes |
| Failure / abandon before capture | Unpaid order **retained** (**D6**); committed stamps remain until success clear or explicit cancel release |
| Explicit unpaid cancel | Order+attempts kept; commitments released per §5.4.5 |
| Pending / delayed webhook | Never mark paid from client alone; success clears only this order’s committed rows — uncommitted cart B survives |
| Delayed capture after cancel | Refund/reconcile; do not re-stamp or recreate cart rows |
| Duplicate submit / webhook retry | Idempotent pay + idempotent selective clear |

### 8.5 Compensation when payment succeeds but reservation fails

Reuse existing Phase 8 behavior: `OrderPaymentService` sets auto-refund and calls `OrderRefundService::createSystemReservationFailureRefund` so captured funds are not left without stock. Storefront must surface a clear failure/pending-refund state rather than a false “order confirmed with stock” message. **Cart remains** (**D3 APPROVED**) so the customer can adjust stock/address and retry.

### 8.6 Payment-attempt lifecycle, retry, and delayed webhooks

Existing DB already allows multiple `order_payments` per order, with **at most one paid** row enforced by generated unique `paid_order_id`. Build on that:

| Step | Behavior |
|------|----------|
| Attempt N created | New `OrderPayment` with new `idempotency_key`, server-created Razorpay `gateway_order_id`, status initiated/pending; mark as **current attempt** (column or “latest initiated” rule) |
| Client retry | Prefer new attempt + new Razorpay order if previous was failed/cancelled/abandoned; resume only the same pending attempt when safely identical (same amount + key) |
| Signature confirm / webhook | Accept only if payment belongs to this order, amount matches `payable_amount_paise`, signatures verify, and order not already paid by another payment |
| Order already paid | Ignore duplicate success for another attempt; **do not** re-run transitions or reserve again (active reservation / paid guards) |
| Delayed / out-of-order webhook | **First valid server-verified capture wins**, under **serialized locking** (§8.6.1). Losers refunded/reconciled; all attempt rows kept |
| Failed / cancelled attempt | Leave row failed; cart unchanged; customer may start attempt N+1 |

**Hard rules:** never mark paid from browser callback alone; winner is first **server-verified** capture (not first browser callback); serialize concurrent captures (§8.6.1); never run assign/reserve twice; webhook event ids processed once (**D9**); **never overwrite** earlier `razorpay_payments` rows; unpaid orders retained (**D6**).

#### 8.6.1 Concurrent capture serialization

Two valid capture webhooks for different attempts must not both win.

**Required algorithm (transactional):**

1. Begin DB transaction.
2. `SELECT … FROM orders WHERE id = ? FOR UPDATE` (lock order payment outcome). Also lock related domain payment / winning-attempt row as needed.
3. Re-read order `payment_status` / existing winning `razorpay_payments` after the lock.
4. Verify webhook signature (before or inside txn per design) and validate attempt: belongs to order, amount/currency match, server verification OK.
5. If order already paid / winning capture already set → treat this capture as duplicate/superseded → schedule refund/reconcile; commit; **do not** assign/reserve again.
6. Else mark this attempt `is_winning_capture = true`, create/link domain paid `order_payments`, transition order paid — **atomically** in the same transaction.
7. Commit. Then trigger assign + reserve **once** (same txn if feasible, or after-commit with idempotent guards).
8. Unique constraint: at most one winning capture per `order_id` (partial unique on `is_winning_capture` / equivalent). This is a **final integrity safeguard**, not the sole concurrency control.
9. If two txs race: one wins the row lock; the other re-reads paid state and takes the duplicate path. If unique constraint trips on insert/update of winner flag → catch, rollback, retry read → duplicate path.

Out-of-order events must never regress a paid order to pending/failed.

### 8.7 Required environment / config (names only)

Document at implementation time (no secrets in docs):

- `PAYMENT_GATEWAY` (`sandbox` \| `razorpay`)
- `RAZORPAY_KEY_ID`
- `RAZORPAY_KEY_SECRET`
- `RAZORPAY_WEBHOOK_SECRET`
- Optional: webhook enable flag, API base URL overrides for test mode

Production must refuse sandbox charges (existing sandbox guard) and refuse Razorpay if secrets missing (fail closed).

### 8.8 Cart clearing (**D3 APPROVED** — selective)

| Outcome | Action |
|---------|--------|
| Server-verified payment **and** reservation success | Clear **only** source rows committed to this order (§5.4) |
| Payment failed / cancelled / pending | No clear |
| Payment captured but reservation fails → refund | No clear |
| Payment verified but store unassigned / reservation incomplete | No clear |
| Payment success alone | No clear |
| Delayed success after customer built cart B | Clear order A sources only; cart B remains |
| Webhook retry after successful clear | No-op (idempotent `cleared_at` / missing rows) |

Do **not** wholesale-delete the customer cart. Do **not** assume payment success means fulfilment succeeded. **D3 APPROVED** with §5.4 identity rules.

### 8.9 Webhook / event persistence (**D9 APPROVED**)

**Decision APPROVED:** reuse/extend `order_payment_events` if suitable; otherwise create **one** dedicated webhook inbox. Do not run both.

**Inspection note (current repo):** `order_payment_events` already has `gateway_event_id`, `raw_payload`, immutable rows, and FK to `order_payments`, but `gateway_event_id` is nullable and **not unique**, and there is no explicit processing-state column. Prefer **extending** this table (unique `gateway_event_id` where present, processing status, safe retries) if that meets Razorpay webhook needs; if events must exist before a domain `order_payment` row or uniqueness/processing cannot fit cleanly, use one dedicated inbox instead. Final table choice is an implementation detail confirmed at coding time — **D9 itself is not pending**.

### 8.10 Dedicated `razorpay_payments` table (**APPROVED**)

Gateway-specific multi-attempt ledger. Complements (does not replace) domain `order_payments` used by `OrderPaymentService`.

**Relationships**

```
orders (1) ──< (N) razorpay_payments
order_payments (1) ──< (0..N) razorpay_payments     // optional FK when a domain payment row exists
razorpay_payments (1) ──< (N) webhook/event rows    // via order_payment_events or D9 inbox, keyed by attempt
```

**Proposed columns (documentation schema — not migrated yet)**

| Column | Purpose |
|--------|---------|
| `id` | PK |
| `order_id` | FK → `orders.id` (**required**); index |
| `order_payment_id` | nullable FK → `order_payments.id` (link when domain payment created) |
| `attempt_no` / `attempt_reference` | Monotonic attempt reference per order (unique with `order_id`) |
| `razorpay_order_id` | Gateway order id; index |
| `razorpay_payment_id` | Gateway payment id nullable until known; unique where not null |
| `amount_paise` | Charged amount (server payable snapshot for this attempt) |
| `currency` | e.g. `INR` |
| `status` | initiated / pending / authorized / captured / failed / cancelled / refunded / orphan_refunded (exact enum at impl) |
| `signature_verified_at` | When payment signature verified server-side |
| `webhook_verified_at` | When webhook signature verified |
| `is_winning_capture` | bool — set on the single first-valid-verified winner |
| `captured_at` / `failed_at` | Lifecycle timestamps |
| `failure_code` / `failure_message` | Failure details |
| `refund_id` / `refund_status` / `refunded_amount_paise` / `refunded_at` | Refund details when applicable |
| `idempotency_key` | Attempt idempotency reference; unique per order (or globally) |
| `gateway_response_snapshot` | JSON — sanitized gateway payloads (**no secrets**) |
| `created_at` / `updated_at` | Timestamps |

**Constraints / indexes (approved intent)**

- Every row **must** reference `orders.id` via `order_id`.
- Multiple attempts per order allowed; **preserve all** for audit — never overwrite prior attempts.
- Unique `(order_id, attempt_reference)` (or `attempt_no`).
- Unique `idempotency_key` (at least per order).
- Unique `razorpay_payment_id` where present.
- Partial unique / unique filtered index: at most one `is_winning_capture = true` per `order_id` (**required** integrity backstop alongside `FOR UPDATE` — §8.6.1).
- Indexes on `order_id`, `razorpay_order_id`, `status`, `created_at`.
- **Never** store Razorpay key secret or webhook secret in these rows.

**Lifecycle**

1. Place order → create `razorpay_payments` attempt (initiated) + server-side Razorpay order for `amount_paise`.
2. Client checkout → callback is hint only.
3. Signature and/or webhook verification updates the **same attempt row** (status, ids, verified_at, snapshot).
4. **First valid verified capture** sets `is_winning_capture`, links/creates domain `order_payments` paid path, then assign + reserve once.
5. Later captures on other attempts: keep rows; refund non-winners; no second transition/reserve.
6. Failures update failure fields; customer may open a **new** attempt row.

Sandbox/local may omit writing `razorpay_payments` or write rows with `gateway=sandbox` marker — implementation detail; production Razorpay **must** use this table.

### 8.11 Domain `order_payments` vs `razorpay_payments`

| Table | Role |
|-------|------|
| `order_payments` | Existing domain payment state machine (method, amounts, paid uniqueness via `paid_order_id`) |
| `razorpay_payments` | Razorpay attempt audit + verification evidence + multi-attempt history |

Winning Razorpay attempt drives a single paid `order_payments` row (existing unique paid-order guard).

---

## 9. Store selection and assignment integration

Reuse unchanged:

- `AssignmentEligibilityService` (store coverage, independent partners, store-linked partner ∩ coverage).
- Settings `auto_assign_store_enabled`, `auto_assign_delivery_partner_enabled`.
- Post-payment auto-assign then reserve.
- Manual Admin reassignment workflows.

Storefront does **not** pick store/partner. No GPS / live tracking.

---

## 9A. Invoices (**APPROVED**)

### 9A.1 Purpose and trigger

- Single `invoices` table; **one invoice per order**.
- Generate **only after successful delivery** (`OrderDeliveryStatus::Delivered` / order reaching delivered completion path — not on payment success alone).
- Payment success must **not** create an invoice.
- Issued snapshots must survive later edits to products, packages, customer profile, address book, or live order lines.

### 9A.2 Relationships

```
orders (1) ── (1) invoices     // unique order_id
```

No `invoice_items` table. Line details live in JSON on the invoice row.

### 9A.3 Proposed columns (documentation schema — not migrated yet)

| Column | Purpose |
|--------|---------|
| `id` | PK |
| `order_id` | FK → `orders.id`, **UNIQUE** (one invoice per order) |
| `invoice_number` | Unique human/business number |
| `invoice_date` | Date of issue (delivery-success day or generation timestamp date) |
| `status` | e.g. `issued` / `void` (exact enum at impl; default issued) |
| `currency` | e.g. `INR` |
| `customer_snapshot` | JSON — name, mobile, ids as of generation |
| `billing_address_snapshot` / `delivery_address_snapshot` | JSON — address fields as of generation |
| `subtotal_paise` | Merchandise subtotal snapshot |
| `delivery_charge_paise` | Delivery charge snapshot |
| `discount_paise` | From existing order data only if present; **no new S5 coupon discounts (D7)** |
| `tax_paise` | If/when tax exists; else 0 |
| `total_paise` | Payable / invoice total snapshot |
| `line_items_snapshot` | **JSON array** of invoice lines (packages, baskets, gifts) with names, qtys, unit prices, line totals, basket component summaries as needed |
| `pdf_path` | Storage path to generated PDF |
| `generated_at` | Timestamp |
| `created_at` / `updated_at` | Timestamps |

### 9A.4 Constraints and generation rules

- Unique `order_id`; unique `invoice_number`.
- Generation is idempotent: if invoice exists for order → return existing; never duplicate.
- Guard: only when delivery successfully completed; reject generation for unpaid / undelivered orders.
- `line_items_snapshot` built from **order** snapshots at generation time (order items / components), not live catalogue.
- Do not create a separate invoice-items table.
- PDF generation stores path in `pdf_path`; regenerating PDF for the same invoice may overwrite file but must not create a second invoice row (**open impl detail**: whether PDF regen allowed).

### 9A.5 Lifecycle

Explicit path:

`Order placed → Payment verified → Inventory reserved → Fulfilment → Successful delivery → Invoice generated`

1. Do **not** generate on payment capture, assignment, reservation, packing, or dispatch.
2. On delivery success (same transaction or after-commit/queued job): create `invoices` row + PDF if not exists (idempotent).
3. Customer/Admin may download via `pdf_path` / invoice number.
4. Later catalogue or address changes do not mutate issued snapshots.
5. Second generation request returns the existing invoice — never a second row.

---

## 10. Delivery-instruction architecture (corrected)

### 10.1 Approved product rules

1. Customers **may** provide delivery instructions **per order at checkout** (optional — D8 **APPROVED**).
2. Instructions belong to the **order**, not the address or profile.
3. Reuse **`orders.delivery_instructions`** as the source of truth.
4. **No** separate delivery-instructions table.
5. **No** instruction catalog/master table for S5 storefront (remove unused catalog feature).
6. **Do not** auto-copy from previous orders, addresses, or preferences.
7. Each order retains its own independently saved text (or NULL/empty when omitted).
8. **Admin order details** display that order’s instructions when present (already present — keep).
9. **Assigned delivery partner** views instructions for their assigned order when present (already on partner delivery-show — keep).
10. **Customer order details** display instructions where appropriate when present (already on storefront orders — keep).
11. Checkout must succeed with empty/NULL instructions; no non-empty validation requirement.

Keep `admin_notes` and courier `deliveryNotes` independent.

### 10.2 Existing artifact audit and recommendations

| Artifact | Inspected role | Recommendation |
|----------|----------------|----------------|
| `orders.delivery_instructions` | Nullable text; Admin create writes; Show/partner/customer display | **Reuse** — storefront writes when supplied; NULL/empty when omitted |
| `orders.delivery_instructions_snapshot` | JSON from catalog builder | **Stop writing** for new storefront (and prefer stop for new admin creates); **do not erase** historical rows; no destructive drop without separate approval |
| `customer_addresses.delivery_instructions` | Address form field | Remove from storefront/Admin address UX as an order-input path; **do not copy** to orders; **keep column** in S5 (**D5** — no destructive drop) |
| `customer_preferences.default_delivery_instructions` | Profile default | Stop exposing as checkout default; **keep column** in S5 |
| `delivery_instruction_options` + `DeliveryInstructionOption` + `DeliveryInstructionService` + Admin Index + permission | Catalog CRUD | **Remove UI/application code in S5 (D5 APPROVED)**; **do not drop table** in S5 |
| Checkout validation | Mock JS only today | Livewire: **`nullable|string|max:500`** — optional (D8 **APPROVED**); place order allowed when empty |
| Admin Orders Create | Free-text → `delivery_instructions` | Keep writing order field; stop depending on option IDs/snapshot |
| Admin Orders Show | Displays `delivery_instructions` | **Keep** |
| Partner delivery-show | Displays `delivery_instructions` | **Keep** |
| Storefront orders detail | Displays when filled | **Keep** |
| Unrelated updates | Status/assignment/payment edits | Must **not** null out existing `delivery_instructions` |

### 10.3 Implementation approach (when S5 coding is approved)

1. Checkout Livewire: optional order-scoped textarea → `placeStorefrontOrder` → `orders.delivery_instructions` (or NULL/empty if blank).
2. Confirmation + customer orders + Admin Show + partner view: read order field only (show when filled).
3. Stop address/profile instruction UX from implying order defaults; do not auto-fill checkout from them.
4. Remove catalog Admin feature and `DeliveryInstructionService` usage from new order creates (**D5 APPROVED** — code/UI only).
5. Preserve historical order instruction text and any existing snapshots; unrelated updates must not clear existing text.
6. **No destructive** drops of catalog/address/preference columns or `delivery_instruction_options` table in S5 (**D5** — defer separately).

---

## 11. Legacy delivery-instruction data and migration considerations

- Historical `orders.delivery_instructions` values remain valid and visible on Admin/partner/customer detail.
- New storefront orders may have NULL/empty instructions (optional); that does not affect historical non-empty values.
- Historical `delivery_instructions_snapshot` rows remain in DB; new storefront orders leave snapshot null.
- Address/preference instruction columns may retain old data but are not read for checkout placement and are never copied onto new orders.
- Shared migration that created `delivery_instruction_options` also created LMA — any future drop of the catalog table (post-S5) must use a **new** migration targeting only options; **never** drop LMA.
- **S5 does not** include destructive catalog/address/preference column or table drops (**D5 APPROVED** deferral).

---

## 12. Security, authorization, concurrency, duplicate-submission safeguards

| Concern | Approach |
|---------|----------|
| Auth | Checkout/place/pay/confirm require authenticated customer with profile |
| Ownership | Place only against actor’s cart/addresses; confirm/`findOwnOrder` by profile |
| Authz | Customer `place` path; Admin cancel unpaid per existing permissions |
| Price integrity | Server recomputes money; Razorpay amount = server payable |
| MOV | Merchandise net ≥ MOV (exclude delivery; gifts 0); **no coupons (D7)** |
| Stock | Assert at place; reserve under locks at pay |
| Cart commit race | Place locks source rows `FOR UPDATE`; conditional `committed_order_id` update; abort if already committed (§5.4.3) |
| Cart uniqueness | MySQL `uncommitted_guard` unique keys (§5.4.1–5.4.2) |
| Capture race | Order `FOR UPDATE` + winning unique (§8.6.1) |
| Payment trust | Signature + webhook verification; never trust browser alone |
| Secrets | Key secret / webhook secret server-only |
| Idempotency | Place + payment keys; webhook events; selective clear; cancel release |
| Guest | Must login before checkout |

---

## 13. Required migrations (proposed)

1. **Order items S5 columns (D1 APPROVED)** — `line_type` including **`legacy_product`**; nullable `product_id`; package/basket/gift columns; basket MRP+sell; **source_cart_* ids**; **drop** `oi_order_product_unique`; **backfill** existing rows to `legacy_product` without fabricating packages.
2. **Cart commit + uniqueness (MySQL)** — on `cart_items`, `cart_weekly_basket_lines`, `cart_gift_claims`: add `committed_order_id`; add STORED `uncommitted_guard`; **drop** existing cart/product/package, cart/basket, and cart/rule uniques; add uniques that include `uncommitted_guard` (§5.4.1–5.4.2). Optional `order_source_cart_refs` + `cleared_at`.
3. **`razorpay_payments` table (APPROVED)** — per §8.10; winning-capture uniqueness; no secrets.
4. **`invoices` table (APPROVED)** — per §9A; after delivery only; no S5 coupons.
5. **Webhook persistence (D9 APPROVED)** — extend `order_payment_events` **or** one inbox (not both).
6. **`orders.delivery_instructions`** — reuse existing; no separate instructions table.
7. **No S5 destructive catalog/address/preference drops (D5).**
8. **No** unpaid-order expiry (**D6**); **no** destructive rewrite of historical migrations.

Enum `DeliverySlot` is code-level; column remains string.

---

## 14. Required Livewire components, services, models, routes, views

### Add / replace

| Piece | Role |
|-------|------|
| `Checkout` Livewire rewrite | Address, schedule, **optional per-order instructions**, pay CTA, review lines |
| `OrderConfirmation` Livewire rewrite | Load real order by code/query for owner (show instructions when present) |
| `StorefrontCheckoutService` / `placeStorefrontOrder` | Option A lines; lock+commit sources (§5.4.3); **no coupons** |
| `CartService` add/update/merge | Target **uncommitted** rows only; never mutate committed qty in place |
| Selective cart cleanup service | Deletes `committed_order_id = order` after pay+reserve; idempotent |
| Unpaid cancel / commitment release | Admin (or customer if in scope) cancel unpaid → §5.4.5 release; keep order+attempts |
| Storefront milli-demand reserve API | Separate from legacy `reserveForOrder` (§7.5) |
| Admin create path | Continues writing `legacy_product` + UOM reserve |
| `RazorpayPaymentGateway` | Production gateway |
| Capture processor | `FOR UPDATE` serialization + first-valid-capture-wins (§8.6.1) |
| Webhook endpoint + verifier | D9 event store; idempotent retries |
| `Invoice` / `InvoiceService` | After **successful delivery** only |
| `DeliverySlot` enum | morning/afternoon/evening |
| Checkout/confirmation Blade | Server-rendered; Razorpay Checkout JS only as needed |
| Routes | Keep names; add webhook route; possibly `order-confirmation/{orderCode}` |

### Reuse

`CartService`, `WeeklyBasketService`, `CartGiftService`, `CustomerPortalService`, `ServiceabilityQuery`, `SystemSettingService`, `OrderPaymentService`, `InventoryService`, `AssignmentEligibilityService`, `OrderLifecycleService`, Admin fulfillment/delivery services, `orders.delivery_instructions` column, Admin/partner/customer instruction **display**.

### Modify

Admin Orders Show (add **slot** visibility); gateway binding by config; remove delivery-instruction **catalog** UI/code (**D5**); slim address/profile instruction UX; retire mock checkout instruction merge-from-address; hook invoice generation on delivery success; preserve legacy Admin reserve path.

### Do not build in S5

COD, GPS, wallet, referral, **coupons (D7)**, Phase 11 features, delivery calendar beyond date+slot picker, separate delivery-instructions table, destructive catalog DB drops, automatic unpaid-order expiry (**D6**).

---

## 15. Test plan

| Suite | Cases |
|-------|-------|
| Place success | Packages + basket + gift → order lines, payable, date/slot, source_channel; optional instructions when supplied |
| MOV | Subtotal ₹999 fail; ₹1000 pass; delivery excluded; gifts excluded |
| Stock | OOS package/basket component/gift rejected at place |
| Basket snapshot | Admin edits basket after cart add → order still uses cart snapshot for price + reservation |
| Schedule | Today/past rejected; tomorrow OK; invalid slot rejected |
| Address | Unserviceable / missing charge config rejected |
| Instructions omitted | Checkout succeeds; order `delivery_instructions` remains NULL or empty |
| Instructions supplied | Text persisted on that order only; Admin/partner/customer detail show same text |
| Instructions isolation | **Not** copied from address/profile/previous orders |
| Instructions survival | Existing order instructions survive unrelated order updates |
| Catalog removal | Admin delivery-instructions index gone/403 after feature removal; new orders do not require option IDs |
| Payment fail / cancel / pending | No reservation; cart kept; retry works |
| Razorpay verify | Invalid signature rejected; valid signature marks paid once |
| `razorpay_payments` | Multiple attempts preserved; winning capture flagged; secrets absent from rows |
| First-valid-capture-wins | Two verified captures → one transition/reserve; loser refunded; both rows kept |
| Multi-attempt / delayed webhook | Out-of-order webhook cannot double-pay/reserve |
| Webhook | Duplicate event id ignored; single event store (D9); never double-reserve |
| Client callback alone | Does not mark paid without server verify |
| Reservation failure after paid | Auto-refund; cart **not** cleared |
| Pay+reserve success | **Only** committed source rows for that order removed |
| Committed + uncommitted same package | Both coexist under `uncommitted_guard` unique |
| Add after place | Merges into uncommitted twin; committed row untouched |
| Basket/gift after place | New uncommitted basket/claim rows allowed |
| Delayed webhook + newer cart | Uncommitted additions **remain** |
| Duplicate webhook clear | Idempotent — no second destructive cleanup |
| Concurrent place | Two placements cannot commit the same source row |
| Explicit unpaid cancel | Releases only that order’s stamps; order+attempts kept; duplicate cancel safe |
| Cancel A ≠ release B | Order B commitments untouched |
| Delayed capture after cancel | Refund/reconcile; no cart re-consume |
| Store unassigned after pay | Cart retained until reservation completes |
| Invoice not on pay / on delivery | Pay ≠ invoice; delivery → one invoice; regen no-op |
| Invoice snapshot freeze | Later catalogue/address edits do not alter issued invoice |
| Milli merge | Package + basket + gift sharing a product → single reservation qty |
| Admin migration backfill | Existing items readable as `legacy_product`; UOM meaning unchanged; no fabricated packages |
| New Admin order | Legacy reservation path; storefront milli path unused |
| Storefront vs Admin paths | Each path keeps its quantity semantics; baskets/gifts do not break Admin |
| Concurrent captures | Two webhooks → one winner; one pay transition; one assign/reserve; loser refunded; paid order never regresses |
| Capture lock retry | Unique winner constraint + `FOR UPDATE`; loser path idempotent |
| No coupons / unpaid retained | **D7** / **D6** |
| Duplicate submit | Idempotent place/pay |
| Regression | S1–S4 cart/gifts/LMA/baskets/address; Phase 8 admin create/pay (sandbox) |

**Concurrency test note:** If PHPUnit cannot reliably stress true parallel DB transactions, add an integration harness against the production DB engine (MySQL/MariaDB) that fires concurrent capture processors and asserts a single winner.

Audit checks already performed: repository grep for delivery instructions; inspection of `CartService`, `OrderService`, `OrderPaymentService`, `InventoryService`, checkout stubs, migrations, permissions; explore agents across cart, orders, and instructions. This revision re-checked Admin/partner/customer instruction display paths and payment auto-refund hook.

---

## 16. Dependencies, risks, and implementation readiness

### Decision status (all owner decisions APPROVED)

| # | Decision | Status | Notes |
|---|----------|--------|-------|
| — | Razorpay + sandbox; config gateway; signature + webhook; idempotent | **APPROVED** | §8 |
| — | `razorpay_payments` ledger; first valid server-verified capture wins | **APPROVED** | §8.10–8.11 |
| — | `invoices` one-per-order after **successful delivery** only | **APPROVED** | §9A |
| — | Optional per-order `orders.delivery_instructions`; no separate table; no auto-copy | **APPROVED** | §10 / D8 |
| D1 | Option A order lines + storefront milli demand | **APPROVED** | §5.2 / §7.5 |
| D3 | Selective clear of committed source rows after verified pay **and** reservation | **APPROVED** | §5.4 / §8.8 |
| D5 | Remove catalog UI/code; defer destructive DB cleanup | **APPROVED** | §10–11 / §13 |
| D6 | Retain unpaid orders; no automatic expiry in S5 | **APPROVED** | §8.4 / §13 |
| D7 | Coupons excluded from S5 | **APPROVED** | §4 / §9A / §14 |
| D9 | Extend `order_payment_events` if suitable; else one inbox | **APPROVED** | §8.9 |

### Genuinely unresolved implementation details (not owner decisions)

1. Whether extended `order_payment_events` fully fits Razorpay webhooks vs one dedicated inbox (**D9 approved either way**).
2. Exact DDL for winning-capture uniqueness (generated column vs filtered unique) — intent mandatory.
3. Whether PDF regen is allowed for an existing invoice row.
4. Exact after-commit vs queued hook for invoice generation on delivery success.
5. Basket sell column naming (`selling_price_paise_snapshot` vs `unit_price_paise`) — both MRP and sell required.
6. Whether source-cart refs live only as columns on `order_items` or also in `order_source_cart_refs`.
7. Whether customer self-cancel of unpaid orders ships in S5 vs Admin-only release (§5.4.5) — Admin path is required either way.
8. Exact cancel-release conflict resolution when an uncommitted twin already exists (merge-then-delete vs delete committed) — proposal recommends merge/delete; confirm at implementation.

### Risks

- Legacy cart unique indexes would block committed+uncommitted twins — mitigated by MySQL `uncommitted_guard` redesign (§5.4.1–5.4.2).
- Wholesale cart clear after delayed pay — mitigated by selective committed-row delete.
- Stuck commitments without cancel — mitigated by explicit unpaid cancel release (**not** auto-expiry).
- Mis-feeding package-count into legacy UOM reserve — `legacy_product` vs storefront routing (§7.5).
- Concurrent capture / commit races — `FOR UPDATE` + conditional updates + uniques.
- Catalog UI removal — keep historical DB rows (**D5**).

### Dependencies

- S1–S4 cart/address/gift/basket work must remain intact (including uncommitted weekly-basket UI).
- Phase 8 payment + inventory services remain the backbone (Admin reserve path unchanged).
- Asia/Kolkata app timezone consistency for “tomorrow”.
- Production Razorpay credentials and webhook endpoint provisioning (ops).

### Proposed implementation sequence (after explicit implementation go-ahead)

1. Cart uniqueness migrations (`uncommitted_guard`) + `committed_order_id` + order-item/`legacy_product` backfill (§5.4 / §5.2.5).  
2. `CartService` uncommitted-only merge; `placeStorefrontOrder` lock+commit; milli-demand reserve; Admin reserve untouched.  
3. Checkout Livewire (optional instructions; **no coupons**).  
4. `razorpay_payments` + locked capture-wins; webhook (**D9**); sandbox E2E.  
5. Selective clear after pay+reserve; **explicit unpaid cancel → commitment release**; confirmation; Admin slot UI.  
6. `invoices` on **successful delivery** only.  
7. Remove delivery-instruction catalog **UI/code** (**D5**); no destructive drops.  
8. Tests: uniqueness coexistence, cancel release, concurrent commit/capture, invoice, Admin compatibility, regression.  
9. Owner UAT on staging.

---

## Appendix A — Reuse vs change summary

| Reuse as-is | Add / change |
|-------------|--------------|
| Cart + baskets + gifts + LMA | `uncommitted_guard` uniques + commits + selective clear + cancel release |
| Address / MOV / serviceability | Checkout Livewire; Option A + `legacy_product` |
| Legacy Admin `reserveForOrder` | **Unchanged**; storefront milli-demand separate |
| OrderPaymentService + assignment | `razorpay_payments` + locked first-valid-capture-wins |
| Delivery completion | Invoice after delivery; Admin slot UI |
| Instructions / coupons | Optional order instructions; catalog code removed; coupons out of S5 |

## Appendix B — Implementation gaps (owner decisions resolved)

1. ~~Option A / uniqueness~~ — **D1 APPROVED** (+ `legacy_product` compatibility).  
2. ~~Two reservation paths~~ — **APPROVED** (§7.5).  
3. Free-text slot vs enum / mock checkout → real confirmation — still to implement.  
4. ~~Razorpay ledger / capture-wins / serialization~~ — **APPROVED** (§8.6.1).  
5. ~~Selective cart clear / source identity / MySQL uncommitted uniqueness / cancel release~~ — **documented** (§5.4).  
6. ~~Instructions / D5 / invoices / D6 / D7 / D9~~ — **APPROVED**.
