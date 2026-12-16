# NaatiBasket S5 — Final Targeted Verification Audit (Read-Only)

Perform a final read-only audit of the S5 corrective implementation on the existing `UI` branch.

**Do not modify any files. Do not fix issues during this audit. Report evidence and exact findings only.**

## 1. Repository safety

- Confirm current branch and Git working-tree status.
- Preserve every existing uncommitted change.
- Do not reset, stash, clean, overwrite, or discard files.
- Do not modify `.env`, run migrations, or change database records.
- Do not commit, push, or deploy.

## 2. Verify reservation routing

Inspect and verify:

- Admin order confirmation.
- Store reassignment.
- Payment-time reservation.
- Shared `InventoryService::reserveOrderInventory()` routing.
- `orderRequiresStorefrontReservation()` classification.

Confirm:
- Storefront orders use `reserveStorefrontOrder()`.
- Admin/manual and historical legacy orders use `reserveForOrder()`.
- `legacy_product` compatibility is preserved.
- Package quantities, weekly basket component snapshots, and free gifts use milli-demand correctly.
- Repeated confirmation/reassignment cannot deduct inventory twice.
- Failed reservation does not leave partial inventory deductions or an incorrectly confirmed order.

Report exact methods and relevant test evidence.

## 3. Critical: concurrent duplicate-refund protection

Inspect the complete refund lifecycle, especially:

- `acceptVerifiedCapture()`
- `markAttemptSuperseded()`
- `requestOrphanRefund()`
- `refundCapturedPayment()`
- `gateway_response_snapshot.orphan_captures`
- Refund status and refund ID persistence.
- Webhook and callback idempotency.

Determine whether two concurrent processes handling the same additional Razorpay payment ID can both initiate a refund.

Verify whether the transition to `refund_requested` is protected by:
- A database row lock and transaction, or
- An atomic conditional update, or
- Another durable concurrency-safe mechanism.

A normal read-check-write sequence without concurrency protection is insufficient.

Also verify:
- The same orphan payment ID cannot be refunded twice.
- Different orphan payment IDs are independently tracked.
- A failed refund remains retryable.
- A retry does not duplicate a refund already accepted by Razorpay.
- The original winning capture is never overwritten.
- The order is paid and inventory-reserved only once.

**If the implementation uses a JSON snapshot, specifically inspect whether concurrent updates can overwrite each other's orphan-capture entries.**

Run a concurrency-focused test if the existing test infrastructure supports it. If it cannot be tested, state that explicitly. Do not claim concurrency safety based only on sequential tests.

## 4. Critical: selective cart cleanup after Admin confirmation

Trace the complete Admin confirmation path after successful reservation.

Verify that cleanup deletes or updates only:
- `cart_items` committed to the confirmed order.
- `cart_weekly_basket_lines` committed to the confirmed order.
- `cart_gift_claims` committed to the confirmed order.

Confirm that:
- Rows added to the cart after order placement survive.
- Rows belonging to another order survive.
- An uncommitted equivalent cart row is not accidentally deleted.
- Repeated confirmation does not delete unrelated cart content.
- Cleanup is transactional or safely idempotent.

Inspect the actual queries and predicates. Do not rely only on method names or comments.

If a suitable test exists, run it. Otherwise, report the missing test without changing code.

## 5. Verify PHPUnit isolation

Confirm:
- `phpunit.xml` forces `PAYMENT_GATEWAY=sandbox`.
- `tests/TestCase.php` maintains the intended isolation.
- Dedicated Razorpay tests explicitly configure Razorpay and mock HTTP calls.
- Running tests with shell `PAYMENT_GATEWAY=razorpay` does not cause ordinary tests to use Razorpay.

Run the focused tests with the shell environment override if safe.

## 6. Run regression tests

Run the relevant existing tests without changing code:

- `S5SchemaFoundationTest.php`
- `StorefrontCheckoutPlacementTest.php`
- `S5StorefrontFulfillmentTest.php`
- `RazorpayPaymentTest.php`
- `CheckoutDeliverySlotsAndRazorpayUiTest.php`
- Related cart selective-cleanup tests.
- Related Admin confirmation and reassignment tests.
- Related legacy inventory reservation tests.
- Related webhook idempotency and invoice lifecycle tests.

Report exact commands and actual results.

## 7. Final report

For each of the eight verification areas, provide:

- PASS / FAIL / NOT VERIFIED.
- Relevant class and method names.
- Actual database constraints or locking mechanisms.
- Test names and results.
- Any remaining race conditions or gaps.

The eight areas are:

1. Storefront Admin confirmation reservation.
2. Storefront store-reassignment reservation.
3. Legacy Admin/historical reservation compatibility.
4. Same-attempt second-capture refund.
5. Concurrent duplicate-refund protection.
6. Refund failure and retry.
7. Selective cart cleanup after Admin confirmation.
8. PHPUnit sandbox isolation.

Also explicitly report these known limitations:
- Invoice PDF is still a stub, not a production-rendered invoice.
- Public Razorpay webhook delivery has not yet been verified against a publicly reachable endpoint.
- Live Admin confirmation of `NB-ORD-00015` has not yet been verified, unless safely verified during this audit.

Do not silently mark these limitations as passed.

**Final verdict must be one of: READY TO CLOSE, NOT READY TO CLOSE, or READY WITH EXPLICIT RELEASE CAVEATS.**

No implementation changes are permitted during this audit.