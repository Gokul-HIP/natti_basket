# NaatiBasket — Final Regression Audit for Five Storefront Fixes

The five storefront fixes have been implemented. Perform a read-only audit first, followed by targeted tests. Do not expand the implementation.

## 1. Safeguards

- Inspect `git status` and the complete diff for the storefront changes.
- Preserve all existing dirty and untracked files.
- Do not reset, stash, revert or overwrite unrelated work.
- Do not commit, push or deploy.
- Use `naatibasket_test` only.
- Do not run migrations or modify `naatibasket`.
- Do not start Profile, Refunds, Wallet, Referral or Reports Stage 4.

## 2. Deal of the Day — pricing audit

Trace the new Deal of the Day price through:

- Catalogue listing and product detail.
- Selected package pricing.
- Cart calculations and persistence.
- Checkout repricing.
- Order and order-item snapshots.
- Payment-attempt fingerprint and verification.
- Refund calculations and historical order display.

Verify interactions with:

- Manual and automatic coupons.
- Last-Minute Additions.
- Weekly Vegetable Baskets.
- Free gifts and gift eligibility thresholds.
- Multiple product packages.
- Deal activation, expiry and checkout between those transitions.

Use exact integer-paise calculations.

**Important business-rule question:** The implementation introduces proportional Deal of the Day pricing for packages other than the campaign's reference package. Do not assume this is correct. Identify the previous behaviour, explain the new calculation with examples, and recommend whether it should remain. Do not change it without reporting the finding first.

Confirm that historical paid orders and their snapshots remain unchanged.

## 3. Regression test failures

Investigate the five order-dependent failures reported in the wider test run.

- Identify the exact shared state or test-order dependency.
- Determine whether the failures are caused by the new changes or existed beforehand.
- Do not change unrelated business logic.
- Do not dismiss failures solely because individual tests pass in isolation.
- Report the four Phase 9 failures separately; do not fix them.

Run the relevant suites in the same combined order that previously produced failures.

## 4. Verify the other four storefront fixes

Confirm that the final implementation still satisfies:

- Product detail Add to Cart preserves package, quantity, stock limits and cart merging.
- Recommendations never expose another customer's purchase history.
- Agronomist card appears only for valid product-level approval.
- All eligible LMA products appear, while unavailable products remain excluded.

## 5. Final report

Return:

1. Deal pricing calculation and interaction audit.
2. Whether proportional package pricing is an approved business rule or requires a decision.
3. Historical order integrity results.
4. Results for coupons, LMA, weekly baskets and free gifts.
5. Explanation of the five order-dependent failures.
6. Focused and combined test results with exact counts.
7. Any confirmed defects, with file and method references.
8. Git and database safeguard confirmation.

Do not make additional code changes unless a specific regression is confirmed. If one is confirmed, report its root cause and proposed minimal correction before implementing it.

Stop after this audit.