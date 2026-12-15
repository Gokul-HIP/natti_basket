# NaatiBasket S4 – Investigate Missing Last Minute Additions and Fix Cart Delivery Charges

## Objective

Investigate and fix two remaining issues in the NaatiBasket storefront Cart page:

1. Last Minute Additions configured in Admin are still not appearing on the Cart page during their scheduled active period.
2. The Cart Order Summary displays Delivery Charges as **Free**. It must display the applicable delivery fee as a monetary amount and include it in the total payable amount according to the existing delivery-charge configuration and business rules.

Preserve the existing S4 implementation, Free Gifts functionality, cart persistence, and original storefront design.

## Baseline and execution constraints

- Project: NaatiBasket Laravel application.
- Branch: `UI`.
- Reported baseline: `923d0ae`.
- Preserve all existing uncommitted changes.
- Do not reset, stash, discard, or overwrite unrelated changes.
- Do not commit or deploy.
- Do not start S5 checkout/order integration.
- Do not modify Phase 8 order logic.
- Do not introduce unnecessary migrations or schema changes.
- Do not hardcode delivery fees, product names, or offer schedules.

---

## 1. Investigate why Last Minute Additions are still missing

### Current problem

The Admin → Promotions → Last-Minute Additions page contains configured products and their start/end schedules.

The application previously received fixes for:

- Application timezone.
- Inclusive start/end boundaries.
- Admin scheduling status.
- Storefront image URLs.
- Product availability checks.

However, Last Minute Additions are still not appearing on the storefront `/cart` page.

Do not assume the previous fixes resolved the issue. Reproduce and trace the actual current behavior.

### Trace the complete data flow

Inspect each stage:

1. Admin Last-Minute Additions create/edit form.
2. Values saved in the `last_minute_additions` database table.
3. `starts_at` and `ends_at` values stored in the database.
4. Application timezone and current application time.
5. `LastMinuteAddition` model scopes and status calculations.
6. `LastMinuteAdditionService` active-offer query.
7. Product and package availability validation.
8. `StorefrontCatalogueService` or whichever service provides cart bootstrap data.
9. Livewire Cart component and its public properties.
10. Cart Blade view and Last Minute Additions section.
11. JavaScript initialization, event listeners, and rendering.
12. Any caching or stale bootstrap data that could prevent newly active offers from appearing.

Identify the exact stage where the offer disappears.

### Inspect the actual database records

For each configured LMA record, report:

- Record ID.
- Product.
- Active/inactive flag.
- Stored `starts_at`.
- Stored `ends_at`.
- Application timezone.
- Current application time.
- Calculated status.
- Product publication status.
- Default package availability.
- Stock availability.
- Whether the record is returned by the active-offer service.
- Whether it reaches the Cart component.
- Whether it reaches the rendered storefront UI.

Compare the database timestamps with the actual current application time. Do not assume the values are stored in UTC or Asia/Kolkata without checking.

### Required visibility rules

An offer should appear when all applicable conditions are satisfied:

- It is active.
- Its configured start time has been reached.
- Its configured end time has not passed.
- Its product is published and available for sale.
- Its default package is valid and available.
- Stock is available.

The scheduling boundaries must be inclusive:

`starts_at <= current_time AND ends_at >= current_time`

Use the existing project scheduling conventions and application timezone consistently.

Expected behavior:

| Condition | Admin status | Storefront |
|---|---|---|
| Before start time | Scheduled | Hidden |
| Within active window | Active | Visible |
| At the end boundary | Active | Visible |
| After end time | Ended | Hidden |
| Deactivated | Inactive | Hidden |
| Product unavailable | Appropriate unavailable status | Hidden |

Do not require an Admin to manually edit or reactivate an offer after its scheduled start time.

### LMA storefront rendering

When an eligible offer is returned:

- Render the Last Minute Additions section below Free Gifts.
- Display the configured product image, name, description, selling price and MRP where available.
- Add must use the correct product/package through the existing `CartService`.
- Update cart quantities, totals and header cart count without a full page reload.
- Ensure the section is not hidden by an incorrect CSS condition, empty-state check, Livewire lifecycle issue or JavaScript initialization failure.

Do not hardcode the screenshot products.

---

## 2. Fix Delivery Charges in the Cart Order Summary

### Current problem

The Cart page currently displays:

`Delivery Charges: Free`

The user expects the applicable delivery charge to be displayed as a monetary amount and included in the total payable amount.

### Investigation required

Before changing the calculation, inspect the existing project implementation:

- System settings related to delivery charges.
- Any delivery fee configuration or admin settings.
- Existing delivery-charge service or calculation logic.
- Minimum order setting.
- Service area or PIN-code rules, if delivery pricing depends on them.
- Cart subtotal calculation.
- Order Summary Livewire properties and Blade rendering.
- Any JavaScript that independently calculates or overwrites the displayed total.
- Existing order delivery-charge calculations, without modifying Phase 8 order behavior.

Determine why the Cart currently returns or displays `Free`.

Check whether:

- The delivery charge is actually configured as zero.
- The storefront is not reading the configured delivery fee.
- A free-delivery condition is being applied incorrectly.
- The wrong subtotal is used for the delivery-fee threshold.
- A stale or hardcoded `Free` label is being rendered.
- The fee is calculated by one service but omitted from the cart total.
- The fee is being reset during Livewire updates.

### Required behavior

1. Retrieve the applicable delivery fee from the existing configuration or business rules.
2. Calculate the fee using the correct server-side cart and delivery context.
3. Display the actual amount in the Order Summary.
4. Include the delivery fee in the total payable amount.
5. Update the displayed amount when cart quantities or eligible products change.
6. Do not let client-side JavaScript override the authoritative server-side calculation.
7. Preserve the existing minimum order validation of ₹1,000.
8. Keep the existing delivery-charge rules consistent with the rest of the application.

Example of the required display format:

| Order Summary | Amount |
|---|---:|
| Items | Actual item count |
| Subtotal | ₹338 |
| Delivery Charges | ₹X |
| Total Amount | ₹338 + ₹X |

The example is illustrative only. Do not use ₹X as a hardcoded fee.

### Important business-rule safeguards

- Do not invent a delivery charge.
- Do not assume every customer must pay the same fee.
- Do not assume delivery is always free above or below the minimum order.
- Do not create a new delivery-fee setting if an existing setting already covers the requirement.
- If no delivery-fee amount or business rule exists anywhere in the project, stop and report that missing business decision. Ask for the required fee and conditions rather than choosing an arbitrary amount.
- Do not modify checkout or order creation in this increment.

---

## 3. Preserve the existing Cart UI

Use the uploaded screenshots as the visual reference.

Keep the current layout:

1. Cart product list on the left.
2. Order Summary on the right.
3. Free Gifts for You below the cart products.
4. Last Minute Additions immediately below Free Gifts.

Preserve:

- Existing typography, colors, spacing and card design.
- Product images and fallback behavior.
- Free Gift milestone progress and claim states.
- Last Minute Additions horizontal product cards.
- Quantity controls and remove actions.
- Cart item count.
- Order Summary.
- Continue Shopping.
- Responsive desktop and mobile layout.

Do not redesign unrelated storefront pages.

---

## 4. Regression testing

Add regression tests for the confirmed defects.

### Last Minute Additions

- Active offer is returned by the service.
- Active offer reaches the Livewire Cart component.
- Active offer renders on `/cart`.
- Future offer stays hidden.
- Expired offer stays hidden.
- Deactivated offer stays hidden.
- Unpublished product stays hidden.
- Invalid or unavailable package stays hidden.
- Out-of-stock product stays hidden.
- Offer becomes visible automatically when its start time arrives.
- Offer disappears automatically after expiration.
- Adding an LMA product adds the correct package to the persistent cart.
- Cart count and totals update correctly.

### Delivery Charges

- Configured delivery fee is retrieved correctly.
- Cart displays the correct monetary fee.
- Delivery fee is included in the total payable amount.
- Fee updates when cart contents change.
- Applicable free-delivery conditions, if configured, work correctly.
- Minimum order validation remains ₹1,000.
- Livewire updates do not reset the fee to `Free`.
- Client-side manipulation cannot change the authoritative server calculation.

### Regression

Run relevant tests for:

- Persistent cart.
- Cart quantity and stock limits.
- Product/package price calculation.
- Free Gift eligibility and claiming.
- Admin Free Gifts.
- Admin Last Minute Additions.
- Admin customer cart and wishlist.
- Phase 7 inventory regression.
- Relevant Phase 8 regression tests without changing Phase 8 behavior.

---

## 5. Browser verification

Use an authenticated customer session.

### Last Minute Additions

Verify:

1. An offer scheduled for a future time does not appear.
2. An offer whose start time has arrived appears on `/cart`.
3. An expired offer does not appear.
4. A deactivated offer does not appear.
5. The product image and card details render correctly.
6. Clicking Add updates the cart without a full page reload.

### Delivery Charges

Verify:

1. The Cart Order Summary displays the applicable delivery fee as an amount.
2. The total payable amount includes the delivery fee.
3. Changing cart quantities updates the fee and total correctly.
4. The ₹1,000 minimum order message remains correct.
5. Any configured free-delivery condition works as intended.

Verify desktop and mobile layouts.

Do not report browser verification as completed unless it was actually performed.

---

## 6. Final report

Before stopping, report:

- Exact root cause of missing Last Minute Additions.
- Which stage of the Admin-to-storefront flow was failing.
- Files changed and why.
- Actual database scheduling values checked.
- Current application timezone and scheduling behavior.
- Exact root cause of Delivery Charges displaying as Free.
- Existing delivery-fee setting or business rule reused.
- Delivery fee calculation and total calculation.
- Tests run and results.
- Browser verification results for desktop and mobile.
- Any missing business decision or remaining limitation.
- Git branch, HEAD and dirty-tree preservation confirmation.

**Stop after these fixes for owner review. Do not begin S5, commit, or deploy.**