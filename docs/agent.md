# NaatiBasket — Fix All Address Page Icons Disappearing After Livewire Update

## Problem

On the storefront address page, all icons disappear immediately after clicking:
- Add Your First Address
- Add Delivery Address

The page initially displays icons correctly. After the Livewire interaction opens the address form, the icons disappear.

This affects all icons on the address page, not just the location icon.

## 1. Inspect the root cause

Inspect:

- `resources/views/storefrontend/pages/address.blade.php`
- `app/Livewire/Storefront/Address.php`
- `resources/views/components/storefront/icon.blade.php`
- `resources/storefront/js/`
- Address-related CSS and JavaScript.

Check whether icons use:
- `data-icon` placeholders
- JavaScript `fillIcons()` or similar hydration
- dynamically injected SVG markup
- Alpine elements that are lost during Livewire morphing.

Identify the exact cause before modifying files.

## 2. Permanent fix

Use server-rendered Blade SVG icons throughout the address page.

- Reuse the existing `x-storefront.icon` component.
- Replace JavaScript-dependent icon placeholders with Blade-rendered SVGs.
- Ensure every icon used in the address page is rendered directly in the Blade output.
- Preserve the existing icon appearance, dimensions, stroke, colour, and alignment.
- Ensure icons remain visible after Livewire updates, validation errors, form opening, form closing, editing, and address deletion.
- Do not rely on `fillIcons()` being called again after every Livewire interaction.
- Do not add unnecessary JavaScript event listeners to repair the symptoms.

If an icon is inside an Alpine or Livewire conditional, ensure it is rendered correctly whenever that section becomes visible.

Do not apply `wire:ignore` to the entire address page as a workaround.

## 3. Preserve existing functionality

Do not break:
- City → Area → PIN Code cascading dropdowns.
- Custom storefront dropdown styling.
- Address add/edit/delete/default operations.
- Address validation and serviceability checks.
- Header delivery-address indicator.
- Wishlist and cart indicators.
- Responsive desktop/mobile layout.

Do not introduce migrations or localStorage address state.

## 4. Verification

Test the following sequence:

1. Open `/address`.
2. Confirm all icons are visible.
3. Click Add Your First Address.
4. Confirm every icon remains visible.
5. Select City, Area, and PIN Code.
6. Trigger a validation error.
7. Confirm all icons remain visible.
8. Save the address.
9. Open Edit Address.
10. Delete an address and verify the updated state.
11. Repeat on mobile (390px viewport).

Also inspect the browser console for JavaScript or Alpine errors.

## 5. Regression and restrictions

Run the existing StorefrontAddressTest and relevant wishlist/header regression tests.

Preserve all existing dirty changes and `docs/agent.md`.

Do not commit, deploy, reset, stash, or discard anything.

## 6. Final report

Report the exact root cause, files changed, icon rendering approach, test results, and desktop/mobile verification.

Stop for owner review.