# NaatiBasket — S4 Follow-up: Product Details Popup for Existing Cart Items

## Objective

Implement a product-details popup for products that are already displayed in the customer's `/cart` page.

**Important distinction:**

- Last-Minute Additions are already implemented and displaying correctly. Do not change their existing popup, click behavior, scheduling, or Add to Cart functionality.
- The requested popup is specifically for the normal products already added to the cart, such as Tomato, Spinach, Onion, etc.

When a customer clicks an existing cart product's image, name, or product card, open a product-details popup without navigating away from the cart page.

The customer should be able to view the product information, select an available package size, and add that package to the cart.

## 1. Baseline and constraints

- Project: NaatiBasket Laravel application.
- Branch: `UI`.
- Preserve all existing uncommitted changes.
- Do not reset, stash, discard, or overwrite unrelated changes.
- Do not commit or deploy.
- Do not start S5 checkout/order integration.
- Do not introduce unnecessary migrations or schema changes.
- Preserve the existing persistent cart, Free Gifts, Last-Minute Additions, delivery-fee calculation, and admin functionality.

## 2. Make existing cart products clickable

On `/cart`, make the following elements clickable for each normal cart item:

- Product image.
- Product name.
- Product card or its designated details area.

Clicking any of these should open the product-details popup for that product.

Do not make quantity controls, remove buttons, or other existing cart actions trigger the popup.

Do not navigate to the product-detail page. Keep the customer on `/cart`.

## 3. Product details popup

The popup must display actual product data from the database:

- Product image.
- Product name.
- Full product description.
- Category, where available.
- Product highlights, where available.
- Available package sizes.
- Package-specific selling price.
- MRP, where available.
- Discount or savings, where applicable.
- Stock availability.
- Unit information.

Use the existing product and product-package relationships and existing catalogue services wherever possible.

Do not hardcode product information, package sizes, prices, or stock.

Use the existing storefront image-resolution logic so product images load correctly.

## 4. Package selection

Display all currently valid and available packages belonging to the selected product.

For example, if Tomato has multiple package options, show each available option with its actual package size and price.

Expected behavior:

1. Initially select the package corresponding to the cart item that the customer clicked.
2. If that package is unavailable, select the default available package.
3. Allow the customer to select another available package.
4. Clearly highlight the selected package.
5. Update the selling price, MRP, discount, and unit information when the selection changes.
6. Display stock availability for the selected package.
7. Disable unavailable or out-of-stock packages.
8. Do not allow selection of packages belonging to another product.

The popup must use the same package pricing and availability rules as the existing product-detail page.

## 5. Add to Cart behavior

Provide an Add to Cart action inside the popup.

When the customer selects a package and clicks Add to Cart:

1. Validate the product and selected package on the server.
2. Confirm the package belongs to the selected product.
3. Validate publication status and availability.
4. Validate stock using the existing inventory/cart rules.
5. Add the selected package using the existing `CartService`.
6. Do not implement a separate cart system.
7. If the same product/package already exists in the cart, follow the existing cart line-merging behavior and increment its quantity safely.
8. If the customer selects a different package, preserve the existing package line and add or update the appropriate separate cart line according to the existing cart identity rules.
9. Refresh cart item count, subtotal, delivery fee, and total payable amount.
10. Update the header cart badge.
11. Show success or validation feedback.
12. Prevent duplicate requests and stock-limit violations.

Do not silently replace or remove the original cart item when another package is selected.

## 6. UI and interaction requirements

Preserve the existing NaatiBasket design.

- Use the current storefront typography, colors, spacing, and card style.
- Provide a clear close button.
- Use a responsive modal layout for desktop and mobile.
- Ensure the modal is not clipped by cart containers or overflow rules.
- Provide visible hover and focus states for clickable product areas.
- Support keyboard-accessible interaction.
- Ensure icons and event handlers remain functional after Livewire updates.
- Keep the existing cart quantity and remove controls working as before.

## 7. Last-Minute Additions — explicitly out of scope

Last-Minute Additions are already working.

Do not:

- Change their scheduling logic.
- Change their visibility rules.
- Change their existing product popup or card interaction.
- Change their offer data or Admin configuration.
- Replace their existing Add to Cart behavior.
- Combine Last-Minute Addition logic with the normal cart-item details popup.

The new popup is only for normal products already present in the cart.

## 8. Regression tests

Add or update tests covering:

- Clicking/opening details for a normal cart product.
- Correct product details are loaded.
- The current cart package is selected initially.
- All available packages are displayed.
- Selecting another package updates price and MRP.
- An unavailable package cannot be selected.
- A package from another product cannot be added.
- Adding the selected package uses the existing `CartService`.
- Adding an already-present product/package follows existing quantity-merging behavior.
- Selecting another package does not remove the original package line.
- Stock limits are enforced.
- Cart count, subtotal, delivery charge, and total update correctly.
- Guest/authenticated cart behavior remains consistent with the existing implementation.
- Free Gifts remain functional.
- Last-Minute Additions remain unchanged.

## 9. Browser verification

Use an authenticated customer session.

Verify:

1. Open `/cart`.
2. Click the Tomato image or name.
3. Confirm the Tomato details popup opens.
4. Confirm the existing Tomato package is selected.
5. Confirm all available Tomato package sizes appear.
6. Select another package and confirm the price changes.
7. Add the selected package to the cart.
8. Confirm the original cart line remains intact.
9. Confirm the selected package is added or merged correctly.
10. Confirm subtotal, delivery fee, total, and header cart count update.
11. Repeat with another product such as Spinach.
12. Verify quantity and remove controls still work.
13. Verify Last-Minute Additions and Free Gifts are unaffected.
14. Verify desktop and mobile layouts.

## 10. Final report

Provide:

- Files changed.
- Existing product-details components/services reused.
- How the current cart package is identified and preselected.
- How alternate packages are added without replacing the original line.
- Tests run and results.
- Actual desktop and mobile browser verification.
- Any remaining limitations.

**Stop after this S4 follow-up for owner review. Do not start S5, commit, or deploy.**