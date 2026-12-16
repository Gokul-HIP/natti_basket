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
