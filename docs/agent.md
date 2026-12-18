# NaatiBasket — Deal of the Day Pricing Integrity and Test Isolation Fixes

Implement the approved corrections identified in the Deal of the Day pricing audit.

## Approved business decisions

1. Fix the incorrect `order_items.unit_price_paise` snapshot.
2. Fix captured-payment versus final-order-amount mismatch.
3. Retain proportional package deal pricing:
   - Reference package determines the deal discount percentage.
   - Apply the same percentage to other package selling prices.
   - Use half-up paise rounding.
4. Coupon eligibility must be package-specific, not product-wide.
5. Fix `Phase8ConcurrencyTest` so it cleans up its own committed test records.

## A. Correct order-item price snapshots

Inspect `StorefrontCheckoutService::createPackageOrderItem()` and the existing Phase 10 order-item conventions.

Requirements:
- `unit_price_paise` must retain the regular package selling price.
- `deal_unit_price_paise` must store the actual charged deal price.
- Preserve the regular line subtotal and deal discount in their correct existing columns.
- Ensure line net, order discount, payable amount, reporting and refund calculations remain consistent.
- Update order detail, admin order detail and invoice presentation where necessary to display the actual charged deal price clearly.
- Do not rewrite historical order records.

Add tests proving the regular unit price, deal unit price, subtotal, discount and net amount are all correct.

## B. Prevent payment capture amount mismatches

Inspect the complete existing lifecycle:
- Payment attempt creation.
- Price fingerprint and revalidation.
- Verified capture processing.
- Storefront order placement.
- Payment state transitions.
- Refund compensation and reconciliation.
- Duplicate and delayed webhook handling.

Requirements:
- The final server-calculated order payable amount must equal the verified captured amount before the order can become paid.
- If the deal expires, a product price changes, or any other pricing change makes the final payable amount differ from the captured amount, do not leave the order marked paid.
- Use the existing idempotent refund/compensation mechanism.
- Persist sufficient state to make failed refunds retryable and auditable.
- Duplicate webhook/capture events must not trigger duplicate refunds.
- Do not call an external refund API inside a database transaction that could roll back its result.
- Preserve the existing successful payment flow when amounts match.
- Do not introduce a new payment state machine or redundant refund tables.

Add regression tests for:
1. Deal remains active and captured amount matches.
2. Deal expires between attempt creation and capture.
3. Regular product price changes between attempt creation and capture.
4. Captured amount is greater than the final payable amount.
5. Captured amount is lower than the final payable amount.
6. Refund succeeds.
7. Refund fails and remains retryable.
8. Duplicate capture/webhook does not create a second refund.
9. Order and cart state remain consistent after compensation.

Use exact integer-paise assertions.

## C. Package-specific deal and coupon eligibility

Keep the approved proportional package pricing rule.

Requirements:
- The reference package establishes the discount percentage.
- Other package prices receive the same percentage discount.
- Use integer paise and half-up rounding.
- The actual selected package determines whether the cart line is a deal line.
- A deal on one package must not automatically exclude other packages of the same product from coupon eligibility.
- Verify cart, checkout, order snapshots, coupon calculations, automatic offers and refunds all use the selected package's actual deal status.
- Preserve weekly basket and free gift pricing rules.

Add tests for a product with multiple packages where only the reference package is selected as a deal.

## D. Fix Phase8ConcurrencyTest cleanup

Inspect the test's subprocesses and committed database writes.

Requirements:
- Clean up only records created by this test.
- Capture created record IDs where possible, including records created by subprocesses.
- Ensure cleanup executes even when assertions or subprocesses fail.
- Do not truncate tables or delete shared fixtures.
- Do not modify application concurrency behavior merely to make the test pass.
- Reproduce the reported test-order failure before and after the correction.

## E. Verification

Run:
- New pricing and payment regression tests.
- Existing Phase 10 promotion and checkout tests.
- Razorpay payment tests.
- S5 storefront fulfillment tests.
- Storefront catalogue and weekly basket tests.
- Phase8ConcurrencyTest followed by the previously affected suites.
- Relevant reporting and refund tests.

Report exact pass/fail counts and identify any remaining unrelated failures. Do not label failures as test-order artefacts unless reproduced and explained.

## Safeguards

- Inspect `git status` first.
- Preserve every existing user change, including dirty and untracked files.
- Do not reset, stash, discard or revert unrelated changes.
- Use `naatibasket_test` only.
- Never migrate, seed, truncate or write to `naatibasket`.
- Do not modify unrelated profile, wallet, referral, support or Reports functionality.
- No commit, push or deployment.
- Do not start another implementation phase.

Stop after these corrections and provide a detailed implementation and verification report.