# NaatiBasket — Profile, Icon Rendering and Basket Count Corrections

The Customer Profile Stage 1 integration and personal information editing have been implemented. Now fix the remaining UI issues without redesigning the storefront or changing unrelated functionality.

Use the supplied screenshots as the visual reference.

## 1. Mandatory safeguards

- Inspect Git status and diffs before editing.
- Preserve all existing modified, untracked and user-created files.
- Do not reset, stash, revert or overwrite unrelated work.
- Do not commit, push or deploy.
- Use `naatibasket_test` only.
- Do not run migrations.
- Do not access or modify the `naatibasket` production database.
- Do not modify unrelated storefront functionality.
- Do not start Refunds, Wallet, Referral or Reports Stage 4.
- Preserve the existing profile design and Stage 1 implementation.

## 2. Fix Profile Edit Information icon rendering

On `/profile`, the Edit Information button and its pencil icon must render correctly.

Investigate the actual icon-rendering mechanism rather than replacing the icon with an unrelated symbol.

Requirements:

- The pencil icon must display correctly in read mode.
- Clicking Edit Information must switch the Personal Information card into edit mode.
- Cancel and Save Changes must display correctly.
- Icons must remain visible after Livewire DOM morphing and component updates.
- Do not introduce duplicate event handlers or duplicate icon initialization.
- Preserve the existing button styling, alignment, spacing and responsive layout.

Check whether the issue is caused by Livewire morphing, `fillIcons()`, icon replacement, missing icon mappings, or JavaScript initialization order.

## 3. Fix Reset Password icon rendering on login page

The Reset Password icon on the login page has a similar rendering problem.

Investigate the login and password-reset UI and identify the actual cause.

Requirements:

- The Reset Password icon must render correctly.
- It must remain visible after relevant UI interactions and Livewire updates, if applicable.
- Do not change password-reset functionality.
- Do not change authentication, validation, Fortify routes or password-reset behavior.
- Do not redesign the login page.
- Preserve existing icon style and sizing.

Check whether the profile and login issues share a common icon initialization or rendering problem. If they do, fix the shared root cause rather than adding separate fragile workarounds.

## 4. Fix basket item count on the profile page

The header basket icon currently does not show the product count on `/profile`, even though the basket contains products.

Investigate:

- The existing cart indicator component.
- How the basket count is calculated.
- How the header receives cart state on different storefront pages.
- Whether the profile page uses a different header or JavaScript initialization path.
- Whether Livewire navigation or DOM morphing causes the count to disappear.

Requirements:

- Show the correct current basket item count on `/profile`.
- Use the existing persisted cart and cart-count logic.
- Do not use hardcoded values, demo data, localStorage-only counts or a separate duplicate cart query.
- Match the count behavior used on the storefront home and product pages.
- Update the count correctly when products are added, removed or quantities change.
- Preserve guest-cart and authenticated-customer cart behavior.
- Do not count free gifts or other cart entries differently from the existing header's established count rule.
- Do not change cart pricing, checkout or inventory behavior.

If the existing header indicator is shared, restore its correct initialization on the profile page rather than creating a second implementation.

## 5. Confirm the Personal Information editing restrictions

The latest approved behavior is:

**Editable:**
- Full Name.
- Date of Birth.

**Read-only:**
- Registered Mobile.
- Email Address.

Do not allow customers to change email or mobile in this task. Do not introduce a new verification workflow.

Preserve the existing name and DOB validation and persistence behavior.

## 6. Preserve temporarily hidden profile sections

Keep these three sections hidden using Blade comments, with their original markup preserved:

1. Native Produce in the summary statistics.
2. Harvest Notifications & Basket Alerts.
3. Your Direct Farmer Support.

The summary card must show only **Local Farm Spent**.

Do not delete their source markup, CSS or JavaScript.

## 7. Tests and verification

Add or update focused tests covering:

1. Edit Information pencil icon is rendered in read mode.
2. Edit mode and its actions remain functional after Livewire updates.
3. Reset Password icon renders correctly on the login page.
4. Basket count is present on `/profile` when the cart contains products.
5. Basket count matches the existing header count on other storefront pages.
6. Basket count updates after cart changes.
7. Guest and authenticated cart behavior remains correct.
8. Email and mobile remain read-only.
9. Full Name and Date of Birth editing continue to work.
10. The three temporarily hidden sections remain absent from rendered profile HTML.
11. Manage Devices and existing profile navigation continue working.

Run the relevant profile, login/authentication, cart and session-management tests.

Run Pint on modified PHP files.

Run relevant JavaScript syntax checks and the required asset build if the changed files require it.

Do not fix unrelated test failures.

## 8. Browser verification

Verify these pages in an actual browser:

- `/profile`
- Login page
- Password reset page, if it uses the affected icon component
- Storefront home page
- Product page

Check:

- Edit Information icon renders.
- Edit mode and Cancel/Save Changes work.
- Reset Password icon renders.
- Basket count appears on the profile header.
- Basket count matches the other storefront pages.
- Basket count updates after cart changes.
- Desktop and mobile layouts remain usable.
- No JavaScript console errors.
- No duplicate icon initialization or event handlers.

Do not claim browser verification if it was not performed.

## 9. Final report

Report:

- Root cause of the profile icon issue.
- Root cause of the login Reset Password icon issue.
- Whether both issues shared a common cause.
- Exact files changed.
- How the profile basket count is sourced and refreshed.
- Confirmation that only Full Name and Date of Birth are editable.
- Confirmation that the three profile sections remain preserved in Blade comments.
- Focused and combined test results.
- JavaScript checks and asset build results.
- Browser verification results.
- Confirmation that existing profile styling and cart behavior were preserved.
- Confirmation that only `naatibasket_test` was used.
- Confirmation that no migrations, production data changes, commits, pushes or deployments occurred.

Stop after these corrections. Do not begin another profile stage or unrelated feature.