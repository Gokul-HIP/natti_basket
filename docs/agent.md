TASK: The paid cart must be cleared on EVERY finalize path, exactly once. Today the Razorpay webhook path (customer closes the tab after paying) does not empty the webview customer's server cart, so the same items stay in the cart and can be paid for again.

SAFETY: git status first. Preserve existing work. No commits. No migrations. Test only on naatibasket_test; one test process at a time. No screenshots. Do not change signature verification, idempotency keys, row locking or the refund path. Run only focused tests (W3, storefront checkout tests, new tests) and Pint; full suite once at the very end.

1. FIND where the cart is cleared today (browser callback vs finalize method vs order creation) and why the webhook path skips it. Report in two lines.
2. Clear the paid cart lines inside the single locked finalize method (CheckoutPaymentAttemptService::acceptVerifiedCapture or the shared order-creation step), in the same transaction as order creation, so callback, webhook and replays all behave the same. It must be idempotent: a replay or the second path to arrive does nothing and creates no second order.
3. Remove only what was paid: use the attempt's cart snapshot. If the customer changed the cart after starting payment (added items or changed quantities), keep the extra items or quantities and remove only the paid ones. Also remove the applied coupon and free-gift selections that belonged to that order.
4. Same behaviour for the main storefront (logged-in customer cart) if it has the same gap; report what you found.
5. TESTS: webhook-only finalize empties the cart; callback then webhook (and webhook then callback) empties it once and creates one order; parallel finalize leaves a consistent empty cart; items added after the attempt started stay in the cart; paid-but-failed (refund) path leaves the cart as is; a customer who sends "Hi" again after paying sees an empty cart.

REPORT (short): where the cart was cleared before, files changed, test and Pint results.