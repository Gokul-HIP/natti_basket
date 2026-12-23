STAGE D2 — Settings in a popup (Referrals + Cashback admin pages) + share link from APP_URL. Reuse existing admin modal/button components and the current Livewire settings actions; behaviour of saving stays the same.

RULES
- No migrate/wipe on dev DB; tests only on `naatibasket_test`, ONE test process, relevant test files only, full suite ONCE at the end. No commits/pushes, no screenshots/browser, no scratch files, no secrets, don't edit .env, never run config:cache/route:cache/view:cache. If you add Tailwind classes, say so (I run npm run build).

1) SETTINGS IN A POPUP
- Admin Referrals page and admin Cashback page: remove the big always-open "Settings" card from the page body. Put a "Settings" button (gear icon) in the page header, top-right next to the title. It opens a modal containing exactly the same form and fields (switch, amounts, minimum, cap, share message for Referrals; switch + minimum for Cashback), the same validation, audit logging and permission checks (referral.manage / cashback.manage).
- Modal behaviour: opens centred with a backdrop, X close icon top-right, Esc and backdrop click close it (ask for confirm only if the form has unsaved changes), focus trap, body scroll locked while open, scrollable on small screens, Save + Cancel buttons at the bottom. After a successful save: close the modal, show the existing success toast, refresh summary cards. Validation errors keep the modal open and show inline.
- Users with view permission but not manage: no Settings button; show a small read-only status line under the title instead (e.g. "Cashback: On · Minimum ₹300" / "Referral program: On · Referrer ₹50 · Friend ₹0"). Everyone with view permission sees that status line; managers see the button too.
- Mobile friendly. Match existing admin modal styling; reuse the existing modal component/pattern if the admin already has one.

2) SHARE LINKS ALWAYS USE APP_URL
- The referral share link (Refer & Earn page, /w/refer, WhatsApp share message, Copy link) must be built from config('app.url') (scheme + host, trimmed of any trailing slash), NOT from the current request host. If APP_URL is empty, fall back to the request host. Check any other customer-facing absolute links meant to be shared outside the browser and fix them the same way; list what you found.
- /r/{code} must still work on any host that reaches the app.

3) TESTS (focused)
- Settings button opens the modal (Livewire), save succeeds/validates, view-only user sees no button but sees the status line, audit rows still written, existing settings tests updated.
- Share link equals APP_URL + /r/CODE even when the request host differs; trailing slash in APP_URL does not double up.

REPORT (short): files changed, any other shared links fixed, test counts.