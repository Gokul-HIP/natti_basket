# NaatiBasket S5 — Complete Razorpay Checkout UI and Fix Delivery Time Slots

The S5 implementation report confirms that Stages 3–8 are implemented and the backend tests are passing. However, two customer-facing checkout issues remain unresolved:

1. Razorpay Checkout modal integration is incomplete.
2. The checkout page does not display the available delivery time slots under **Available Time Slots**.

Implement and verify both fixes in the existing repository.

This is an implementation task. Do not repeat or rebuild completed S5 functionality unnecessarily.

## 1. Repository safety

Before making changes:

1. Inspect the current branch and working-tree status.
2. Read `docs/agent.md` and the relevant sections of `docs/s5-technical-proposal.md`.
3. Inspect the existing S5 checkout, payment gateway, Razorpay configuration, Livewire components, Blade views, JavaScript, routes, and tests.
4. Trace the actual delivery-slot data flow from backend availability calculation to checkout rendering.
5. Inspect the existing `RazorpayPaymentGateway` and `confirmRazorpayPayment` implementation before integrating the frontend.

Rules:

- Preserve all existing uncommitted work.
- Do not reset, stash, discard, or overwrite unrelated changes.
- Do not change completed S1–S4 functionality unnecessarily.
- Do not alter the existing Admin legacy inventory reservation path.
- Do not introduce COD, coupons, GPS, live tracking, automatic unpaid-order expiry, wallet, referral, or Phase 11 features.
- Do not run migrations against production.
- Do not commit, push, or deploy.
- Do not expose or print payment secrets in logs, browser responses, screenshots, or completion reports.

## 2. Fix Razorpay Checkout frontend integration

### Current problem

The backend can create a Razorpay order and return a publishable key, but the checkout page does not open the Razorpay Checkout modal.

The customer currently cannot complete a real test payment through the storefront.

### Required customer flow

Implement the following flow:

1. Customer selects their delivery address.
2. Customer selects an available delivery date.
3. Customer selects a delivery time slot.
4. Customer optionally enters delivery instructions.
5. Customer selects UPI, Card, or Netbanking.
6. Customer clicks **Place Order & Pay**.
7. The server validates checkout data and creates the real order.
8. The server creates a Razorpay order using the configured gateway.
9. The frontend receives the Razorpay order ID, amount, currency, and publishable key ID.
10. The frontend opens the Razorpay Checkout modal.
11. Customer completes or cancels the payment.
12. On successful payment, the frontend sends the returned Razorpay payment ID, Razorpay order ID, and signature to the existing server-side `confirmRazorpayPayment` flow.
13. The server verifies the signature and confirms payment.
14. Inventory reservation and selective cart cleanup follow the existing approved S5 lifecycle.
15. The customer is redirected to the real order confirmation page.

### Razorpay Checkout UI

Use the official Razorpay Checkout JavaScript SDK.

The checkout modal should show:

- NaatiBasket branding.
- Order description or order code.
- Server-calculated payable amount.
- INR currency.
- Customer name, email, and mobile number when available.
- UPI, Cards, and Netbanking payment methods.
- Razorpay's standard secure payment interface.

Use the existing branding assets and visual language from the NaatiBasket storefront.

Do not build a fake payment modal or collect card details directly on the NaatiBasket website.

The actual payment UI must be Razorpay's hosted Checkout modal.

### Server-side security requirements

- Create the Razorpay order on the server.
- Never accept the amount or currency from browser input as authoritative.
- Never expose `RAZORPAY_SECRET` or the Razorpay key secret to JavaScript.
- Only the publishable key ID may be passed to the browser.
- Continue using server-side signature verification.
- Continue using the existing webhook verification and idempotent payment-processing logic.
- Do not treat the browser success callback as proof of payment.
- The server must verify the returned payment signature before marking payment successful.
- Validate that the Razorpay order belongs to the correct NaatiBasket order and that the amount and currency match.
- Prevent repeated clicks from creating duplicate orders or payment attempts.
- Handle delayed callbacks, duplicate callbacks, and webhook-before-browser-callback scenarios safely.
- Preserve the existing first-valid-capture-wins rule.

### Environment configuration

I have Razorpay test credentials and will add them to the `.env` file.

I currently have:

- `RAZORPAY_KEY`
- `RAZORPAY_SECRET`

Inspect the existing configuration and determine the exact environment variable names expected by the application.

If the application currently expects names such as `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET`, either:

- Keep the existing names and clearly document the correct names I must use, or
- Add backward-compatible support for `RAZORPAY_KEY` and `RAZORPAY_SECRET`.

Do not silently ignore supplied credentials.

Do not rename existing variables without checking all references.

Update `.env.example` with empty placeholders and clear descriptions. Do not put actual credentials in `.env.example`, source code, or committed files.

I will enter the real test credentials locally.

Confirm that:

- `PAYMENT_GATEWAY=razorpay` selects Razorpay.
- Local/test environments can use the Razorpay test credentials when explicitly configured.
- Sandbox remains available when the gateway is configured as sandbox.
- Production continues to fail closed when Razorpay configuration is missing.
- Test mode and live mode are not accidentally mixed.

Do not print credential values in the completion report.

## 3. Fix Available Time Slots not displaying

### Current problem

The checkout page contains the delivery scheduling section, but **Available Time Slots** does not show any selectable options.

The required slots are:

- Morning
- Afternoon
- Evening

Morning must be selected by default when it is available.

### Investigate the actual cause

Do not immediately hardcode the options into Blade.

Trace the complete data flow:

1. How checkout loads the selected delivery address.
2. How the service area is resolved from that address.
3. How delivery-date availability is calculated.
4. How available delivery slots are obtained.
5. Whether the backend returns an empty array, null, or an unexpected format.
6. Whether Livewire properties are initialized correctly.
7. Whether changing the address or date refreshes slot availability.
8. Whether Blade conditional rendering hides the slot section.
9. Whether JavaScript or Livewire morphing prevents the options from appearing.
10. Whether any availability query incorrectly excludes all three slots.

Identify and fix the root cause.

### Required behavior

- Display the heading **Available Time Slots**.
- Display Morning, Afternoon, and Evening as clearly visible selectable options.
- Morning should be selected by default when available.
- The customer must be able to select another available slot.
- The selected slot must have a clear visual selected state.
- Use the existing NaatiBasket checkout design and styling.
- Make the controls usable on desktop and mobile.
- Keep the selected value synchronized with the Livewire/server-side checkout state.
- Validate the selected slot again on the server when placing the order.
- Persist the chosen slot on the order using the existing S5 implementation.
- Do not accept an arbitrary browser-supplied slot.

If slots are genuinely unavailable for a particular address/date, show a clear explanation instead of an empty section. Do not invent availability.

However, if the business rule is simply that all three slots are available, ensure those three options are returned and displayed correctly.

### Delivery date behavior

Preserve the existing approved rule:

- Delivery starts from tomorrow.
- Today and past dates are not selectable.
- Use `Asia/Kolkata` for date validation.
- Changing the delivery date must refresh availability correctly.
- Do not introduce a delivery calendar or new scheduling system.

## 4. Checkout page UI requirements

Improve the existing checkout page so the complete customer journey is clear and usable.

The page should include:

**Delivery address**
- Saved address selection.
- Add/select address using the existing address workflow.
- Show the selected address clearly.

**Delivery schedule**
- Delivery date selector.
- Clearly visible **Available Time Slots**.
- Morning, Afternoon, Evening options.
- Morning selected by default when available.

**Delivery instructions**
- Optional textarea.
- Maximum 500 characters.
- Clearly indicate that this field is optional.
- Do not prefill it from saved addresses or previous orders.

**Payment method**
- UPI.
- Card.
- Netbanking.
- Clearly show the selected method.

**Order summary**
- Product and package details.
- Weekly basket lines and free gifts where applicable.
- Subtotal.
- Delivery charge.
- Final payable amount.
- Minimum order requirement of ₹1,000, excluding delivery charges and free gifts.

**Primary action**
- Button label: **Place Order & Pay**.
- Show a loading/processing state during order creation and payment initiation.
- Prevent duplicate submissions.
- If Razorpay opens, let the customer complete payment in its official modal.
- If payment fails or is cancelled, show an understandable message and preserve the order/cart/payment history according to the existing S5 lifecycle.

Do not redesign unrelated storefront pages.

## 5. Payment failure and recovery behavior

Verify these scenarios:

1. Razorpay modal opens successfully.
2. Customer completes a successful test payment.
3. Server verifies the payment signature.
4. Customer is redirected to the correct order confirmation page.
5. Customer closes the Razorpay modal.
6. Customer payment fails.
7. Customer refreshes the checkout page.
8. Customer clicks Place Order & Pay repeatedly.
9. Browser callback arrives after a webhook has already confirmed payment.
10. Webhook confirms payment before the browser callback.
11. A delayed payment callback arrives for an already-cancelled order.
12. A second valid capture is processed according to the existing duplicate-capture refund/reconciliation logic.

Do not clear cart contents until the existing approved conditions are satisfied:

- Server-verified payment.
- Successful inventory reservation.

Do not weaken payment verification to make the frontend work.

## 6. Required tests

Add or update automated tests covering:

### Razorpay integration
- Razorpay gateway configuration recognizes the documented environment variables.
- Publishable key ID is returned to the frontend.
- Secret key is never returned to the frontend.
- Razorpay order creation uses the server-calculated amount.
- Correct Razorpay order ID is passed to Checkout.
- Payment callback reaches the existing server-side verification flow.
- Invalid signatures remain rejected.
- Duplicate submissions do not create unintended duplicate orders.
- Payment cancellation does not mark an order paid.
- Browser callback and webhook processing remain idempotent.

### Delivery slots
- Morning, Afternoon, and Evening are displayed when available.
- Morning is selected by default.
- Customer can select Afternoon or Evening.
- Selected slot is preserved in Livewire state.
- Changing delivery date refreshes availability.
- Changing address refreshes availability.
- Invalid slot values are rejected server-side.
- Empty availability shows a clear message instead of a blank section.
- Selected delivery slot is persisted on the created order.

### Regression
- Sandbox checkout still works.
- Existing S5 order placement still works.
- Inventory reservation behavior is unchanged.
- Selective cart cleanup remains unchanged.
- Existing Admin orders and legacy reservation behavior remain unchanged.
- Existing customer order history and confirmation pages remain functional.

## 7. Browser verification

Use the local development environment and a signed-in test customer.

Verify the actual checkout page, not only Livewire feature tests.

At minimum:

1. Open checkout while signed in.
2. Confirm delivery address selection.
3. Confirm delivery date selection.
4. Confirm all three available time slots are visible.
5. Confirm Morning is selected by default.
6. Select Afternoon and verify the selection state.
7. Select Evening and verify the selection state.
8. Confirm optional delivery instructions.
9. Confirm the order summary and payable amount.
10. Select UPI, Card, and Netbanking and verify the selected state.
11. With Razorpay test credentials configured, click **Place Order & Pay**.
12. Confirm that the official Razorpay Checkout modal opens.
13. Verify the test payment flow using Razorpay's official test-mode procedure.
14. Verify server-side payment confirmation and order confirmation.
15. Verify the cart is cleared only after successful reservation.

If a logged-in browser session or valid test credentials are unavailable, state exactly which steps could not be verified. Do not claim browser verification based only on feature tests.

## 8. Completion report

Report:

1. Root cause of the missing time slots.
2. Exact files changed.
3. Exact Razorpay environment variable names supported.
4. Confirmation that the publishable key ID is exposed only where needed and the secret remains server-side.
5. How the Razorpay Checkout modal is opened and how its callback is verified.
6. Checkout UI changes.
7. Delivery slot rendering and validation changes.
8. Automated test commands and actual pass/fail counts.
9. Browser verification results.
10. Any remaining limitations.
11. Confirmation that no commits, pushes, or deployments were performed.

Do not claim the Razorpay frontend integration is complete unless the actual Checkout modal has been exercised successfully or the exact verification limitation is documented.

Do not claim the time-slot issue is fixed unless the options are visible and selectable in the signed-in checkout browser session.

**Begin with repository inspection, identify both root causes, then implement and verify the two fixes.**