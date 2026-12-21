TASK: Remove the sandbox payment gateway from normal app use. Razorpay only. Small, focused change.

STEP 1 - FIND OUT (report in 5 lines before changing anything)
- For payment NB-PAY-00039 (order NB-ORD-00041), what is its stored gateway/provider value, and what decides the "Payments (Prepaid Sandbox)" label?
- Which gateway handled the retry of refund NB-REF-00008, and where does the text "Refunds cannot be created on your account." come from?
- How does the app choose between Razorpay and SandboxPaymentGateway (config/env/setting)?

STEP 2 - CHANGE
- The app must use Razorpay for payments and refunds in every non-testing environment. SandboxPaymentGateway stays in the code for automated tests only; it must not be selectable or active at runtime outside APP_ENV=testing, and there must be no admin or env setting that turns it on.
- If the "Sandbox" label only means Razorpay test mode, relabel it clearly (for example "Razorpay (test mode)"). Otherwise show the real gateway name.
- Do NOT delete or edit existing payment, order or refund records. Do NOT change the refund idempotency or concurrency logic.

TESTS: focused only (gateway selection per environment, label, refund routing). Run Pint. Do not run the full suite. No screenshots. No scratch files.

REPORT (short): what Step 1 found, the files changed, and the test results.