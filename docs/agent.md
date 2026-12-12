# Fix Wishlist Icon Rendering, Navigation and Live Updates Using Livewire

## Objective

Fix the remaining wishlist UI and synchronization issues across the Home page, Wishlist page, product cards, and storefront header.

The wishlist currently updates its database state, but the UI is inconsistent:

- The heart icon displays correctly on Home but appears as a blank white circle on the Wishlist page.
- The header wishlist icon/count does not consistently reflect the current saved-item state.
- The breadcrumb/navigation must clearly display `Home > My Account > Wishlist`.
- Adding or removing a product must update all visible wishlist indicators immediately without refreshing the page.

Use the existing database-backed wishlist and Livewire implementation. Do not introduce another wishlist storage mechanism.

## 1. Inspect the existing implementation first

Inspect:

- `app/Livewire/Storefront/Wishlist.php`
- `app/Livewire/Storefront/WishlistIndicator.php`
- Wishlist Blade view and related product-card components.
- Storefront header Blade partial.
- Storefront layout and breadcrumb implementation.
- `WishlistService` and `Wishlist` model.
- Product-card rendering and wishlist JavaScript.
- `resources/storefront/css/` and the corresponding public CSS files.
- Existing wishlist routes and feature tests.

Trace how the heart icon is rendered on Home versus the Wishlist page. Identify the actual cause of the blank icon before changing the implementation.

Check for:

- Different icon markup or icon libraries between the two pages.
- Missing or incorrectly loaded icon fonts, SVGs, or icon assets.
- CSS rules overriding the heart icon's color, fill, visibility, or dimensions.
- White icon on a white background.
- Incorrect `z-index`, clipping, or positioning.
- Livewire DOM morphing or `wire:ignore` preventing the icon from rendering correctly.
- JavaScript replacing or removing the icon after Livewire updates.

Do not apply a CSS-only workaround without identifying the root cause.

## 2. Fix wishlist heart icon rendering

The heart icon must render consistently on every storefront page.

Requirements:

- Saved product: clearly visible filled red heart.
- Unsaved product: clearly visible outlined heart.
- The heart must be visible against the white circular button background.
- The Wishlist page must use the same correct icon rendering as the Home page.
- Do not display an empty white circle when the icon fails to render.
- Preserve the existing button size, placement, border, and product-card design.
- Ensure the icon remains visible after Livewire updates and navigation.

Use one consistent icon-rendering approach for Home, product details, and Wishlist cards.

## 3. Live wishlist state across all pages

All product cards must display the actual saved state.

Requirements:

- Saved product: filled red heart.
- Unsaved product: outlined heart.
- Removing one product must not change the heart state of other saved products.
- Adding or removing a product must update every visible instance of that product.
- Prevent duplicate wishlist records.
- Preserve existing guest behaviour: unauthenticated users are redirected to login or shown the existing login prompt.

Use Livewire events/listeners or a shared Livewire state component to synchronize changes. Do not rely on manually changing DOM classes as the source of truth.

## 4. Header wishlist icon and count

Inspect and fix the wishlist indicator in the storefront header.

Requirements:

- Show the wishlist heart icon correctly.
- Show the authenticated customer's actual wishlist count.
- When an item is added, increment the count immediately.
- When an item is removed, decrement immediately.
- When the wishlist becomes empty, hide the badge or show zero according to the existing header design.
- Keep the header indicator synchronized across Home, Product Details, and Wishlist pages.
- Do not require a page refresh to update the icon or count.
- Ensure Livewire DOM updates do not remove or hide the header heart icon.

The header must not depend on stale JavaScript state or a previous page's cached count.

## 5. Wishlist page and breadcrumb navigation

Preserve the existing Wishlist page design and functionality:

- All Products
- In Stock
- Out of Stock
- Sorting
- Product cards
- Saved-item count
- Empty-wishlist state

The breadcrumb must be clearly visible above the Wishlist heading and follow this structure:

`Home > My Account > Wishlist`

Requirements:

- Home links to the storefront home page.
- My Account links to the appropriate customer account/profile page.
- Wishlist is the current-page label.
- Use visible separators between breadcrumb items.
- Preserve the existing typography, spacing, and responsive layout.
- Verify that the breadcrumb remains visible after wishlist items are removed and the page re-renders.

On removal:

- Remove the card immediately.
- Update the saved-item count immediately.
- Update the header badge immediately.
- Update the removed product's heart state everywhere.
- If the last item is removed, display the existing empty-wishlist state immediately.

## 6. Technical requirements

- Use the existing `WishlistService` for database operations.
- Enforce authenticated-user ownership.
- Use stable Livewire keys for product cards.
- Avoid stale component state and duplicate event listeners.
- Ensure Livewire updates do not break the existing JavaScript-powered storefront layout.
- Remove obsolete wishlist JavaScript state management only where it conflicts with Livewire.
- Do not introduce localStorage/sessionStorage as wishlist persistence.
- Preserve existing product visibility rules.
- Keep icon rendering independent of fragile JavaScript DOM replacement.
- Ensure public CSS/JS copies remain synchronized with their source files wherever the project uses mirrored assets.

## 7. Tests

Add or update automated tests for:

1. Removing one of two saved products immediately updates the list.
2. The remaining saved product retains its filled red heart.
3. Saved and unsaved products render the correct heart markup.
4. The heart icon markup is present on both Home and Wishlist pages.
5. Header count changes from 2 to 1 without refresh.
6. Adding a product updates the header count.
7. Removing the last product displays the empty state and header count zero.
8. Adding the same product twice does not create duplicates.
9. Guest wishlist behaviour remains correct.
10. A customer's wishlist cannot be modified by another customer.
11. Breadcrumb displays Home, My Account, and Wishlist with visible separators.
12. Livewire updates do not remove the header icon or product-card heart markup.

## 8. Browser verification

Use two saved products and verify the complete flow.

### Home page

1. Open Home with two saved products.
2. Confirm both product cards show filled red hearts.
3. Confirm the header wishlist heart and count are visible.
4. Remove one product.
5. Confirm its heart becomes outlined.
6. Confirm the other product remains filled red.
7. Confirm the header count changes from 2 to 1 immediately.

### Wishlist page

1. Navigate to `/wishlist`.
2. Confirm the remaining product is displayed.
3. Confirm its heart icon is visibly filled red, not a blank white circle.
4. Confirm the header heart and count are correct.
5. Confirm the breadcrumb displays `Home > My Account > Wishlist`.
6. Remove the remaining product.
7. Confirm the card disappears immediately.
8. Confirm the empty-wishlist state appears.
9. Confirm the header count becomes zero and the badge follows the existing design.

### Cross-page verification

1. Return to Home.
2. Confirm the removed products show outlined hearts.
3. Add a product again.
4. Confirm the Home card, Wishlist page, and header all reflect the saved state.

Repeat the checks at desktop and mobile widths (approximately 390px).

## 9. Strict boundaries

- Preserve the existing storefront design.
- Do not modify product packages, product pricing, shelf life, cart, checkout, or admin catalogue.
- Do not introduce database migrations.
- Preserve all existing dirty working-tree changes, especially `docs/agent.md`.
- Do not reset, stash, discard, or overwrite existing work.
- Do not commit or deploy.
- Do not claim browser verification unless the actual browser checks have been completed.

## Final report

Report:

- Root cause of the blank wishlist heart icon.
- Root cause of any header icon/count synchronization issue.
- Files created or modified.
- Livewire implementation and event flow.
- Breadcrumb changes.
- Automated test results.
- Desktop and mobile browser verification.
- Any remaining limitations.

Stop for owner review.