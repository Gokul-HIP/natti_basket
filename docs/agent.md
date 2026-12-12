Review and validate **`docs/phase-11-technical-proposal.md` only**.

## Current status

The proposal has already been updated with the following:

### 1. Referral partial-refund decision — D43

**Owner Approved: Option A — Proportional reversal.**

This decision is already documented in:
- §3.6 — Referral workflow
- §7 — Referral lifecycle and calculation
- §14.3 — Owner decision register
- Related wallet accounting and integration references

The approved rules are:
- Successful partial refunds reverse referral rewards proportionally to the refunded eligible merchandise amount.
- Successful full refunds reverse the entire remaining referral reward.
- Calculations use integer paise only.
- Cumulative reversals cannot exceed the original reward.
- Original reward ledger entries remain immutable.
- Each reversal is a separate immutable ledger entry.
- Repeated refund processing is idempotent.

**Do not reopen D43 or list referral partial-refund treatment as an unresolved owner decision.**

### 2. Frontend storefront package — inspected

The frontend developer supplied this directory:

`C:\xampp\htdocs\naati-basket-html-main`

The package has already been inspected and classified as the **customer-facing storefront**, not the admin panel.

The findings are documented in §20:

- Static HTML pages with `.php` filenames; no PHP backend.
- Pages for home, product, cart, checkout, order confirmation, wishlist, addresses, profile, orders, wallet, referral, login, registration, 404 and error.
- Ten CSS stylesheets covering design tokens, base styles, layout, components and page-specific styling.
- ES modules for layout, icons, store functionality, domain functionality, page entrypoints and demo data.
- JPG product/hero images and an agronomist image.
- Google Fonts: Fraunces and Inter.
- Demo browser storage using `sessionStorage` and `localStorage`.
- No real Laravel backend integration.

The proposed integration approach is already documented:
- Separate storefront Blade layout and reusable components.
- Livewire for interactive commerce and account functionality where appropriate.
- Preserve supplied CSS and assets while isolating storefront styles from the existing admin UI.
- Replace demo browser storage and demo data with Laravel-backed functionality.
- Reuse existing Laravel models and services wherever possible.
- Preserve Fortify authentication and enforce customer ownership.
- Avoid introducing customer-facing REST APIs unless separately requested.

The proposal also contains a page-to-backend mapping, integration risks and an eight-stage implementation sequence in §20.

**Do not repeat the frontend inspection or claim that integration has started.**

## Required review

Review the complete `docs/phase-11-technical-proposal.md` and verify the following:

1. D43 is consistently recorded as Owner Approved.
2. Referral partial-refund treatment is not listed as unresolved in §17.
3. The proportional reversal calculation in §7 is consistent with the approved D43 decision.
4. Wallet recovery and immutable-ledger rules do not contradict the referral reversal workflow.
5. The storefront is consistently identified as customer-facing UI, not admin UI.
6. §20 clearly distinguishes existing Laravel functionality, planned Phase 11 functionality and additional storefront integration work.
7. The eight proposed integration stages have sensible dependencies.
8. No section claims that storefront files have been copied, converted to Blade, or integrated.
9. The document preserves all previously approved Phase 1–10 and Phase 11 decisions.
10. Phase 10 coupon, deal, pricing and redemption logic remains unchanged.
11. Any genuinely unresolved technical questions remain unresolved; do not silently invent owner decisions.

If you find contradictions, correct them in the proposal while preserving its existing structure and terminology. Do not change approved business rules.

## Architectural constraints

Preserve these project decisions:

- Laravel 13 custom Livewire/Blade application.
- Existing Fortify authentication and authorization architecture.
- No Filament.
- No customer-facing REST APIs unless separately requested.
- No Cash on Delivery.
- No GPS or live delivery tracking.
- Customer storefront UI is supplied by the external frontend developer.
- Preserve existing admin styling and functionality.
- Do not redesign Phase 10 pricing, coupon, deal or redemption state machines.
- Preserve accepted Phase 1–10 functionality.

## Strict authorization restrictions

This is a **documentation review only**.

You may inspect the proposal and relevant existing project files to validate technical references.

You must not:

- Copy or integrate storefront files.
- Convert HTML pages into Blade.
- Modify CSS, JavaScript or assets.
- Create or modify Livewire components, models, migrations, services, routes or permissions.
- Modify seeders, tests, configuration or database records.
- Run migrations or alter either database.
- Begin Phase 11 implementation.
- Begin storefront integration.

**Only `docs/phase-11-technical-proposal.md` may be modified.**

## Final validation and report

After the review:

1. Confirm whether D43 is consistently documented.
2. Confirm referral partial-refund treatment is no longer unresolved.
3. Confirm §20 accurately documents the inspected storefront package and planned integration.
4. Report any contradictions found and corrected.
5. Confirm only `docs/phase-11-technical-proposal.md` was modified.
6. Confirm no application code, database, migrations or frontend assets were changed.
7. Explicitly state that **Phase 11 implementation and storefront integration remain unauthorized**.

Do not proceed beyond this documentation review.