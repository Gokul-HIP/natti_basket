TASK: Fix the WhatsApp webview checkout address sheet and header (/w pages). Mobile-first. No screenshots.

SAFETY: git status first. Preserve existing work. No commits. No migrations. Test only on naatibasket_test; one test process at a time. No localStorage/sessionStorage for data. Keep JS idempotent and Livewire-navigation safe. Do not touch the main storefront. Run only focused tests (WhatsappWebviewStageW2Test, W3 test, new tests) plus Pint and node --check; no full suite.

BUG 1: On /w/checkout, "Change Address" opens the "Select Delivery Address" bottom sheet. Selecting an address (default or another) marks it selected but the sheet does NOT close, and the X button does not close it either.
- Find the ROOT CAUSE first (public/webview/js/address-sheet.js, partials/address-sheet.blade.php, Livewire Checkout component; likely open state kept in JS/class vs Livewire re-render/morph, duplicate listeners after livewire:navigated, or wire:ignore missing). Report it in one or two lines.
- Fix so that: tapping an address selects it, updates the "Delivery Address" card at once, and closes the sheet; X closes it; tapping the backdrop closes it; Esc closes it; body scroll lock is always released; reopening works repeatedly, including after Livewire updates and navigation.
- Selected address for the order is stored server-side for the webview customer (e.g. in the webview session or a Checkout state), validated for ownership (a customer can never select another customer's address id), and falls back to the default address. Re-validate the service area when the address changes. Pay must always use the selected address.
- "Add New Address" and "Manage saved addresses" keep working and return to checkout with the new address selected.

TASK 2: Logo in header. Replace the leaf icon + "NAATI FRESH" text in resources/views/webview/partials/header.blade.php with the real Naati Fresh logo image used on the main storefront (find it under public/ and copy it into public/webview/images; do not hotlink or invent a new logo). Logo links to /w, height about 28-32px, crisp, with alt text "Naati Fresh".

TASK 3: Location icon shows the selected address. In the header, next to the pin icon show a compact pill with the selected address (area and PIN, e.g. "Indiranagar · 560038"), truncated with ellipsis so logo, pill and basket icon fit at 360px width. If there is no address yet, show "Add address". Tapping it goes to /w/address (or opens the same address sheet on checkout). The pill must update immediately when the selection changes (Livewire event or re-render), and use the same selected address as checkout.

TESTS: selecting an address stores it and Pay uses it; another customer's address id is rejected; default is used when nothing is selected; header shows the selected address area/PIN and "Add address" when none; logo image is present and served from public/webview/images; no localStorage/sessionStorage keys in public/webview/js; node --check passes on the JS.

REPORT (short): root cause of the sheet not closing, files changed, test and Pint results.