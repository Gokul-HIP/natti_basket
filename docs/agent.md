TASK: Restore Razorpay prefill after the popup experiment. Do not change W3 server logic or the full-viewport CSS.

1. In public/webview/js/razorpay-checkout.js set the PREFILL_CONTACT_AND_EMAIL constant back to true, so prefill sends name, contact and email when available. Send contact in international format +91XXXXXXXXXX (the customer's canonical mobile number). Keep remember_customer: false and modal.confirm_close: true.
2. Update the existing Razorpay options test accordingly (contact present in +91 format, remember_customer false, confirm_close true, no method/config/display blocks).
3. Run node --check, the W3 test and Pint only.

REPORT (short): the final options and files changed.