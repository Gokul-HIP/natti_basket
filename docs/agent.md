# NaatiBasket — Coupon Icon on Customer Order Details

## Status: COMPLETE

## Implementation Summary

Customer order-detail payment summary now shows a Lucide `ticket-percent` icon before the "Coupon Discount" label when `coupon_discount_paise > 0`. Coupon codes and internal identifiers remain hidden on the customer view. Admin order details were not changed. No calculator, checkout, snapshot, schema, MOV, or settings changes.

## Files Changed (this task)

- `resources/views/storefrontend/pages/orders.blade.php` — coupon row label wraps icon + text; `data-testid="order-detail-coupon-icon"`
- `resources/views/components/storefront/icon.blade.php` — added `ticket-percent` path
- `resources/storefront/js/icons.js` — synced `ticket-percent`
- `public/storefront/js/icons.js` — synced `ticket-percent`
- `resources/storefront/css/account-hub.css` — inline-flex coupon label alignment
- `public/storefront/css/account-hub.css` — synced
- `tests/Feature/StorefrontCouponIntegrationTest.php` — strengthened existing snapshot visibility assertions; added zero-discount omit-icon case

## Behavior

| Case | Result |
|------|--------|
| Persisted coupon discount > 0 | Icon + "Coupon Discount" + amount; no code |
| Discount = 0 | No coupon row / icon |
| My Orders list | Unchanged; no codes |
| Admin order show | Unchanged; still shows code + amount |

## Tests Executed

```sh
php artisan test --compact --filter='test_existing_order_snapshot_survives_setting_disable|test_customer_order_details_omit_coupon_row_when_discount_is_zero|test_orders_list_does_not_expose_coupon_codes|test_placement_persists_alternate_rate_snapshot'
```

Result: **4 passed (29 assertions)**

```sh
php artisan test --compact --filter='StorefrontCouponIntegrationTest::test_existing_order_snapshot_survives_setting_disable|StorefrontCouponIntegrationTest::test_customer_order_details_omit_coupon_row_when_discount_is_zero|StorefrontCouponIntegrationTest::test_orders_list_does_not_expose_coupon_codes'
```

Result: **3 passed (16 assertions)**

Confirmations:
- Coupon codes remain hidden from customer order details (`assertDontSee` code + internal keys).
- Admin still sees code + discount in the existing snapshot test.
- Unrelated dirty coupon/checkout/Admin tree preserved (no reset/stash/clean).

## Browser Verification

Not performed (no live browser pass claimed).

## Remaining Limitations

- Icon is server-rendered via `<x-storefront.icon>`; JS icon map updated for consistency only.
- Snapshot still does not add `discount_type` / max-cap flags (out of scope; prior audit Medium/Low only icon authorized here).
- MOV boundary tests remain thin (out of scope).

## Git Status

**Branch:** `UI` (confirmed before work)

**Before (this task):** Dirty tree already held Phase 10 coupon / UX / mixed-cart / Admin work; `orders.blade.php` lacked coupon icon; `ticket-percent` absent from icon maps.

**After:**

```
 M app/Livewire/Admin/Coupons/Index.php
 M app/Livewire/Storefront/Checkout.php
 M app/Services/CartPricingService.php
 M app/Services/CouponAdminService.php
 M app/Services/CouponDiscountCalculator.php
 M app/Services/StorefrontCheckoutService.php
 M docs/agent.md
 M public/storefront/css/account-hub.css
 M public/storefront/css/checkout-pages.css
 M public/storefront/js/icons.js
 M resources/storefront/css/account-hub.css
 M resources/storefront/css/checkout-pages.css
 M resources/storefront/js/icons.js
 M resources/views/components/storefront/icon.blade.php
 M resources/views/livewire/admin/coupons/index.blade.php
 M resources/views/livewire/admin/orders/show.blade.php
 M resources/views/storefrontend/pages/checkout.blade.php
 M resources/views/storefrontend/pages/order-confirmation.blade.php
 M resources/views/storefrontend/pages/orders.blade.php
 M tests/Feature/Phase10CouponDiscountCalculatorTest.php
?? app/Services/StorefrontCartPromotionService.php
?? tests/Feature/StorefrontCouponIntegrationTest.php
?? tests/Feature/StorefrontMixedCartCouponTest.php
```

No commit / push / deploy / migrate / seed / `.env` change.


## Reports & Analytics Foundation (Stage 1 & Stage 2)

- **`App\Support\ReportPeriod`**: Immutable `Asia/Kolkata` period resolver supporting `today`, `yesterday`, `7d`, `30d`, `month`, `previous_month`, `current_fy`, `previous_fy`, and `custom` (max 366 days, `YYYY-MM-DD`, reversed/invalid dates rejected). Financial years run April 1 through March 31.
- **`App\Services\ReportingMetrics`**: Shared integer-paise financial calculations:
  - **Captured payments**: `order_payments` where `status = 'paid'`, `is_sandbox = 0`, and `paid_at` is in period (avoids duplicate counting across `order_payment_events` / `razorpay_payments`).
  - **Processed refunds**: `order_refunds` where `status = 'processed'`, `is_sandbox = 0`, and `processed_at` is in period.
  - **Orphan / duplicate-capture gateway refunds**: `razorpay_payments` where `is_winning_capture = 0`, `refund_status = 'processed'`, `refunded_amount_paise > 0`, and `refunded_at` is in period — tracked separately via `orphanGatewayRefundsPaise()` / `refundSummary()` and never subtracted from or double-counted against normal order revenue.
  - **Net revenue**: `capturedPaymentsPaise($period) - processedRefundsPaise($period)` (signed integer paise; negative values are preserved, not clamped to zero).
- **Dashboard Metric Corrections (`AdminDashboardMetricsService`)**:
  - **Sales Sources**: Attributed from `order_payments` (`status = 'paid'`, `is_sandbox = 0`, `paid_at` in period) joined to `orders.source_channel` (`storefront`, `admin`). Unpaid, failed, and sandbox payments are excluded.
  - **Top Products**: Ranked from `order_items` on orders with a paid non-sandbox payment in period, excluding `free_gift` lines, grouping by `(line_type, product_id, product_package_id, weekly_basket_id, snapshots)` so incompatible package units are never combined, weekly baskets count once as their own line, and immutable snapshot amounts/names are preserved.
  - **Other Operational Metrics**: `orders_count` (`orders.placed_at` in period, includes unpaid/cancelled checkouts), `delivered_count` (`delivery_status = 'delivered'` by `delivered_at`), `pending_count` / `ready_for_dispatch_count` / `in_transit_count` (current operational queue counts), `customers_count` (all profiles).
- **Financial Visibility (`reports.financial.view`)**: Granted by default to `Admin` and `Accounts Staff` (`Super Admin` via `Gate::before`). Users without `reports.financial.view` receive `null`/`[]` financial fields in `AdminDashboardMetricsService` and `Dashboard` (no revenue cards, revenue chart series, sales sources, product revenue, order amounts, or demo financial preview in DOM or Livewire state).
- **Known Limitations**: `order_payments` holds one winning capture per order while `razorpay_payments` stores duplicate-capture auto-refunds separately; only `storefront` and `admin` `source_channel` values are populated in the current schema.
