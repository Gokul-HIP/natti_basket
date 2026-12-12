# NaatiBasket — Package Pricing, Shelf Life, Wishlist, Cart Quantity & Storefront Display

## Authorization

The project owner has approved the following focused changes:

1. Use package sizes and selling options as the single admin interface for product pricing.
2. Remove the separate Pricing & Unit section from Add Product and Edit Product.
3. Use the default package to determine the product price displayed on the storefront home page.
4. Display available package sizes in a small text label on home-page product cards.
5. Add configurable shelf life to Add Product and Edit Product.
6. Display shelf life in the storefront product details.
7. Fix wishlist removal so the product disappears immediately through Livewire without requiring a page refresh.
8. Fix the existing cart quantity decrement (`−`) control so it reduces the quantity correctly and updates the displayed cart state.
9. Properly style the package unit-of-measure dropdown in the admin product form.

This is a focused correction and enhancement of the existing implementation. Do not proceed to broader cart, checkout, customer-address or other roadmap integration.

## 1. Mandatory initial inspection

Before editing:

1. Inspect the current branch, HEAD commit and complete working-tree status.
2. Preserve all existing modifications, including `docs/agent.md`.
3. Inspect the existing `product_packages`, `wishlists` and relevant cart storage/state implementation.
4. Inspect the current admin Product Add/Edit Livewire form.
5. Inspect `ProductService` and `ProductPackageService`.
6. Inspect the storefront Home, Product, Wishlist and Cart Livewire components and their Blade views.
7. Inspect existing wishlist and cart JavaScript, event handling and state synchronization.
8. Inspect the product schema for an existing shelf-life field.
9. Trace the cart decrement action from the visible `−` control through its callback to the actual quantity update and total calculation.
10. Identify whether the cart is currently backed by Livewire, localStorage, session state or another existing mechanism. Preserve the existing architecture for this targeted correction.

Do not assume previous implementation reports guarantee the current repository state.

## 2. Admin product form — remove separate Pricing & Unit

### A. Remove the redundant section

Remove the separate **Pricing & Unit** section from both Add Product and Edit Product.

Remove these standalone form inputs:

- Selling Price
- Actual Price / MRP
- Pack Quantity
- Unit of Measure

These values should no longer be independently configured alongside package options.

### B. Package Sizes / Selling Options becomes the pricing source

The existing Package Sizes / Selling Options section must become the single source of product selling-price configuration.

Each package option should support:

- Package quantity.
- Unit of measure.
- Selling price.
- Actual price / MRP, where applicable.
- Default package selection.
- Add/remove package option.
- Reordering, if already supported.

Example:

| Package | Selling price | Actual price |
|---|---:|---:|
| 250g | ₹12 | — |
| 500g | ₹22 | ₹25 |
| 1kg | ₹40 | — |
| 2kg | ₹76 | — |

The admin must configure these values directly in the package options section.

### C. Default package rules

- Exactly one package must be selected as the default when package options exist.
- The default package determines the product's displayed listing price.
- Changing the default package must update the storefront price after saving.
- The default package's selling price and unit must be reflected wherever legacy product price/unit fields are still required internally.
- The storefront must not independently choose a different default package.

### D. Existing product compatibility

- Do not drop existing product price or unit database columns.
- Do not delete existing product data.
- Retain compatibility with legacy products.
- For products with package options, use the default package as the authoritative price and unit.
- For products without package options, retain the existing legacy price/unit fallback until the product is configured with packages.
- Do not silently overwrite package prices when editing unrelated product fields.
- If a product has no package options, provide clear admin validation or a configuration prompt so the admin can configure its first package before saving it as a package-configured product.

## 3. Style the package unit-of-measure dropdown

The current unit-of-measure dropdown is not styled as requested. Correct its appearance in both Add Product and Edit Product.

Requirements:

- Do not leave the browser's default unstyled select appearance.
- Match the existing NaatiBasket admin form design, including input height, border, radius, typography, spacing and colors.
- Use a consistent custom dropdown treatment with a clear dropdown indicator.
- Style the opened option list as far as the existing UI framework/browser implementation allows.
- Provide visible hover, selected, focus and disabled states.
- Provide a clear validation-error state.
- Ensure keyboard navigation and normal select accessibility are retained.
- Ensure the selected unit is visible and readable.
- Keep the dropdown responsive and usable on mobile.
- Reuse the same styled control in Add Product and Edit Product; do not implement two visually different versions.
- Do not introduce a new UI library solely for this dropdown.

Verify the actual rendered control in the browser. A CSS class or a claimed styling change is not sufficient if the browser still displays the default unstyled dropdown.

## 4. Shelf life — Add Product and Edit Product

Add a **Shelf Life** field to the existing admin product form.

Requirements:

- Available on Add Product.
- Available on Edit Product.
- Existing value loads correctly when editing.
- Admin can update the value.
- Persist the value with the canonical Product record.
- Validate input server-side.
- Support understandable values such as `3–5 days`, `5–7 days`, `2 weeks` and `30 days`.
- Use a suitable string field unless the existing schema already provides a better representation.
- If no suitable database field exists, add a safe migration for a nullable shelf-life column.
- Do not modify unrelated product columns or records.
- Legacy products without shelf-life information must continue working without errors.

## 5. Storefront product detail page

Continue using the existing package-selection UI.

Requirements:

- Load saved package options from the canonical product.
- Select the configured default package initially.
- Display package labels and prices.
- Update the selected price and total when the customer changes package or quantity.
- Keep server-side package ownership and price validation.
- Preserve the existing responsive design.

### Shelf-life display

Display the saved shelf-life value in the existing Product Details section.

Follow the supplied reference layout:

- Variety.
- Pack size.
- Source information, where available.
- Shelf life.

Use the actual saved shelf-life value. If it is empty, omit the detail or use the existing appropriate empty-state behaviour. Do not display fabricated values.

## 6. Home page — default package price and available sizes

### A. Display price

For products with package options:

- Use the configured default package's selling price.
- Use the default package's actual price/MRP for the struck-through comparison price, if available.
- Do not use a different legacy product price when package options exist.
- Ensure the displayed price matches the product detail page's initially selected package.

For legacy products without package options, retain the existing product price fallback.

### B. Display available package sizes

Under the product name or near the existing product unit text, display available package sizes in a smaller, secondary text style.

Examples:

- `Available: 250g, 500g, 1kg, 2kg`
- `Available: 1 bunch, 2 bunches, 3 bunches`
- `Available: 5kg`

Requirements:

- Generate labels from saved package options.
- Respect configured display order.
- Keep the text visually smaller and less prominent than the product name and price.
- Avoid making product cards excessively tall.
- On mobile, allow wrapping or truncation without breaking the layout.
- Do not show fabricated package sizes.
- For legacy products without package options, retain the existing unit display.

### C. Default price consistency

The following must agree:

1. Home-page product card.
2. Product detail page on initial load.
3. Selected default package.
4. Product's server-side default package data.

The home page must not show the old standalone price when package options exist.

## 7. Wishlist — immediate Livewire updates

### Current problem

A customer removes/unlikes a product from the wishlist. The product disappears only after manually refreshing the page.

### A. Livewire implementation

Use the existing Wishlist Livewire component as the authoritative owner of wishlist page state.

When the customer removes a product:

1. Trigger a Livewire action.
2. Validate that the wishlist entry belongs to the authenticated customer.
3. Delete the persisted wishlist record.
4. Update the component's in-memory wishlist collection/state immediately.
5. Re-render the wishlist page without a browser refresh.
6. Update the saved-item count immediately.
7. Show the empty-wishlist state immediately when the last product is removed.

Do not depend on a manual refresh.

### B. Wishlist heart controls

Ensure product heart controls stay consistent with persisted wishlist state.

- Removing a product from the wishlist updates its saved state.
- Adding/removing through the product detail heart updates the saved state.
- Product cards reflect the current saved state.
- Wishlist count remains consistent.
- After navigation and reload, state still matches the database.
- Use Livewire events or an appropriate shared state mechanism where components need synchronization.
- Avoid duplicate event handlers and stale JavaScript state.

### C. Remove obsolete wishlist demo behaviour

- Remove wishlist-page localStorage or static demo collections that override Livewire data.
- Do not let a JavaScript-rendered card remain visible after its database record has been deleted.
- Do not maintain two competing sources of wishlist state.
- Keep unrelated storefront JavaScript functionality unchanged.

### D. Authorization

- Only authenticated customers can access their own wishlist.
- Every removal action verifies ownership.
- Prevent removal by manipulating another customer's wishlist ID.
- Guest users must be prompted to sign in.
- Only eligible published products may be added.
- Keep the existing unique customer/product constraint.

## 8. Cart — fix quantity decrement

### Current problem

A product has been added to the cart. Pressing the minus (`−`) control does not reduce its quantity.

Fix this existing behaviour without implementing the broader cart/checkout integration.

### A. Trace and fix the actual decrement action

Inspect the existing cart implementation and identify why the minus control is not changing the quantity.

Check for issues such as:

- The minus button not invoking the intended callback.
- Incorrect product or cart-item identifiers.
- A JavaScript event handler not being attached or being attached more than once.
- Livewire state not being updated.
- A stale localStorage/session cart value overwriting the new quantity.
- A quantity update being applied to a different item.
- A rendered cart component not refreshing after the state changes.

Fix the underlying cause rather than adding a visual workaround.

### B. Expected behaviour

When the customer presses `−`:

1. The correct cart item's quantity decreases by one.
2. The displayed quantity updates immediately.
3. The cart item subtotal recalculates.
4. The cart total recalculates.
5. The header cart count/badge updates consistently.
6. The updated cart state remains consistent after navigating away and returning or refreshing, according to the existing cart persistence mechanism.

When the customer presses `+`, the existing increment behaviour must continue working.

Respect the existing minimum-quantity and item-removal rules. Do not invent a new cart policy. If the existing implementation removes an item when quantity reaches zero, preserve that behaviour; otherwise preserve its established minimum quantity.

### C. State consistency

- Use the existing cart state mechanism as the source of truth.
- Ensure the visible quantity, subtotal, total and header count all derive from the same updated state.
- Do not let a JavaScript-rendered cart overwrite a newer Livewire or persisted state.
- Prevent duplicate click handlers and double decrements.
- Ensure repeated clicks work reliably.
- Do not change product prices or package-selection behaviour as part of this fix.
- Do not implement checkout, payment, order creation, stock reservation or new cart database architecture.

## 9. Visual requirements

Use the supplied screenshots as references.

### Admin

- Remove the old Pricing & Unit card entirely.
- Keep Package Sizes / Selling Options as the primary pricing configuration section.
- Properly style the unit-of-measure dropdown.
- Use consistent admin card styling, spacing, validation and button treatments.
- Place Shelf Life in a logical product-information section.
- Ensure Add and Edit forms look consistent.

### Storefront

- Preserve the existing NaatiBasket visual identity.
- Keep package options as selectable cards on product details.
- Display default price and available package sizes on home-page product cards.
- Display shelf life in Product Details.
- Preserve responsive desktop and mobile layouts.
- Keep wishlist removal visually immediate and consistent.
- Ensure cart quantity controls visibly update the quantity and totals.

Do not redesign unrelated storefront sections.

## 10. Database and migration safeguards

Inspect existing migrations before making schema changes.

A shelf-life migration is permitted only if the field does not already exist.

Do not:

- Drop existing product price/unit columns.
- Drop or recreate package tables.
- Recreate wishlist tables.
- Delete existing customer wishlist entries.
- Modify unrelated product/category records.
- Run production migrations.
- Add duplicate package, wishlist or cart structures.

Use the existing package and wishlist models and relationships. The cart correction must use the existing cart persistence/state mechanism.

## 11. Automated tests

### Admin product form

1. Add Product no longer exposes standalone Pricing & Unit fields.
2. Edit Product no longer exposes standalone Pricing & Unit fields.
3. Admin can configure multiple package options.
4. Exactly one default package is enforced.
5. Default package values are persisted correctly.
6. Editing unrelated product information does not delete package options.
7. Invalid package values are rejected.
8. Shelf life can be saved during product creation.
9. Shelf life can be updated during product editing.
10. Existing products without package options remain compatible.
11. The unit dropdown renders the intended styled control in both Add and Edit forms.

### Storefront

12. Home page displays the default package selling price.
13. Home page displays the default package MRP when configured.
14. Available package sizes are displayed in configured order.
15. Product detail page initially selects the default package.
16. Package switching updates price and total.
17. Shelf life is displayed using the saved product value.
18. Missing shelf life does not break product details.
19. Legacy products continue to display their fallback price/unit.

### Wishlist

20. Customer can remove a saved product.
21. Removed product disappears immediately from the Livewire-rendered list.
22. Saved-item count updates immediately.
23. Empty-wishlist state appears immediately after removing the final item.
24. Wishlist state persists after reload.
25. Another customer's wishlist entry cannot be removed.
26. Product detail and product-card heart states stay synchronized.
27. Guest wishlist behaviour still requires authentication.

### Cart

28. Pressing minus reduces the correct item's quantity.
29. Repeated minus clicks continue to work.
30. Item subtotal updates after decrement.
31. Cart total updates after decrement.
32. Header cart count updates after decrement.
33. Existing plus/increment behaviour still works.
34. Minimum quantity/item-removal behaviour remains correct.
35. Cart state remains consistent after navigation and reload according to the existing persistence mechanism.
36. Updating one cart item does not change another item's quantity.

Run existing catalogue, admin product, authentication, session-management, storefront header, wishlist and cart regression tests.

## 12. Browser verification

Verify desktop and mobile behaviour.

### Admin Add Product

- No separate Pricing & Unit section.
- Package configuration is clear and usable.
- Unit dropdown is visibly styled, not the browser's default unstyled control.
- Dropdown options, selected state, focus and validation appearance are usable.
- Default package selection works.
- Shelf Life can be entered.
- Saving persists package and shelf-life values.

### Admin Edit Product

- Existing packages load.
- Package options can be changed.
- Default package can be changed.
- Unit dropdown uses the same styled control as Add Product.
- Shelf Life loads and can be updated.
- Unrelated edits preserve package data.

### Home page

- Default package selling price is shown.
- MRP appears when configured.
- Available package sizes appear in small text.
- Changing the default package in admin changes the home-page display after save.
- Legacy products continue to display correctly.

### Product details

- Package options and selected default work.
- Price and total update correctly.
- Shelf life displays in Product Details.
- Responsive layout remains intact.

### Wishlist

- Remove a saved item.
- Confirm it disappears without refreshing.
- Confirm the count changes immediately.
- Remove the final item and confirm the empty state.
- Navigate away and return to verify persisted state.
- Test adding/removing from product cards and product details.

### Cart

- Add a product to the cart.
- Increase its quantity.
- Press minus once and verify the quantity decreases by one.
- Press minus repeatedly and verify each click updates the correct item.
- Verify subtotal, total and header cart count.
- Verify the existing minimum quantity/removal behaviour.
- Refresh or navigate away and return to verify persistence.
- Repeat on a mobile viewport.

## 13. Execution restrictions

- Preserve all existing changes.
- Do not modify `docs/agent.md`.
- Do not reset, stash, clean, overwrite or discard existing work.
- Do not commit, push or deploy.
- Do not implement broader cart, checkout, orders, addresses, wallet, referral or Phase 11 functionality.
- The explicitly approved cart work is limited to fixing the existing quantity decrement and its dependent UI state.
- Do not modify unrelated admin or authentication modules.
- Do not introduce unrelated refactoring.

If the current implementation has a structural issue that prevents safe changes, report it before making an unrelated schema or architecture change.

## 14. Final report

Return:

1. Initial branch, commit and working-tree status.
2. Files created and modified.
3. Confirmation that Pricing & Unit was removed from both Add and Edit Product.
4. Package configuration and default-package persistence behaviour.
5. Confirmation that the unit dropdown is styled and browser-verified.
6. Shelf-life field and database changes, if any.
7. Home-page default price and available package-size behaviour.
8. Product detail shelf-life display.
9. Livewire wishlist removal and state synchronization.
10. Cart decrement root cause and exact fix.
11. Cart quantity, subtotal, total and header-count verification.
12. Automated test results with assertion counts.
13. Desktop/mobile browser verification.
14. Regression test results.
15. Final working-tree status and remaining limitations.

Do not commit or deploy.

Stop after these changes and wait for owner review before starting another increment.