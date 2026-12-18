# NaatiBasket – Support Chat Sessions, Real-Time Messaging & Global Livewire Back/Forward Navigation Fix

Implement the following improvements in the existing NaatiBasket Laravel 13 / Livewire 4 application.

This is an extension of the existing Support Tickets implementation, not a replacement.

## Important: UI refinement is handled separately

The project owner will complete the Support Tickets Admin UI and Customer Support Chat UI refinements before this implementation begins.

Therefore:

- Treat the latest UI implementation as the approved design.
- Do not redesign the customer support pages.
- Do not redesign the Admin Support Tickets pages.
- Do not replace existing layouts, components, spacing, colors, or interaction patterns.
- Preserve all UI refinements already completed by the project owner.
- Add only the UI elements required for session status, countdown, session extension, and real-time messaging.
- Integrate these elements into the existing design naturally.
- If a UI change is technically necessary, explain why before making a substantial design change.

## 1. Preserve existing project state

- Preserve all existing dirty and unrelated working-tree changes.
- Do not reset, stash, discard, or overwrite unrelated work.
- Do not commit, push, or deploy.
- Do not introduce Filament.
- Follow existing Laravel, Livewire, Blade, Tailwind, and `--nb-*` design conventions.
- Reuse existing notification, broadcasting, authorization, and audit infrastructure.
- Do not modify unrelated storefront, checkout, payment, coupon, dashboard, or notification functionality.

## 2. Support chat session lifecycle

The existing support ticket conversation needs an explicit active chat-session lifecycle.

A ticket and its conversation history must remain persistent. A chat session represents the period during which the customer and support staff are actively permitted to exchange messages.

Implement:

- Start or activate a chat session when the customer starts the support conversation.
- Record session start time and expiry time.
- Display the session's remaining time in both customer and admin interfaces.
- Allow authorized support staff to extend an active or expired session.
- Record who extended the session and when.
- Broadcast session extensions so both interfaces update immediately.
- Clearly display active, expiring, and expired session states.
- When the session expires, prevent new customer and staff replies until an authorized extension or reopening occurs.
- Preserve all previous messages and attachments.
- Do not delete or reset the ticket when a session expires.

### Session design

First inspect the existing ticket lifecycle and database architecture.

Recommend a suitable persistence design. Prefer a separate session record if a ticket can have multiple conversation sessions. Avoid putting session-specific state into unrelated Laravel authentication session tables.

The session duration must be configurable rather than hardcoded throughout the application.

Provide a sensible default and document where administrators can configure it. If there is no existing settings convention suitable for this, propose the simplest compatible approach.

Use server-side time as the authority. Do not trust a browser countdown for expiry enforcement.

Prevent race conditions where a message is submitted at the same time that a session expires or is extended.

Ensure duplicate extension requests do not accidentally create multiple active sessions.

## 3. Real-time customer/admin messaging

Use the existing Laravel Reverb broadcasting infrastructure.

### Customer sends a reply

- Persist the message successfully.
- Broadcast the new public message to authorized Admin/Support Staff viewers.
- Update the Admin conversation without refreshing.
- Update relevant unread indicators and ticket-list information.

### Admin/support sends a reply

- Persist the message successfully.
- Broadcast the new public message to the authorized customer.
- Update the customer's conversation immediately.
- Update relevant unread indicators and ticket-list information.

### Additional requirements

- Use private, authorized broadcasting channels.
- Customers must only receive updates for their own tickets.
- Staff must receive only tickets they are authorized to view.
- Internal notes must NEVER be broadcast to customer channels.
- Internal notes must NEVER appear in customer message lists.
- Do not broadcast attachment storage paths or private file URLs.
- Ensure messages are broadcast only after successful database commit.
- Prevent duplicate messages caused by both Livewire updates and broadcast events.
- Avoid unnecessary full-component refreshes when only a new message needs to be appended.
- Preserve existing notification settings and admin bell functionality.

The interface should automatically scroll to the newest message when appropriate without interrupting a customer who is reading older messages.

Verify real-time behavior with two independent browser sessions: one customer and one support/admin user.

## 4. Real-time session updates

Broadcast:

- Session started.
- Session extended.
- Session expired.
- Session reopened.

Both customer and admin interfaces must update the displayed session state without refreshing.

Ensure expired sessions are enforced by the backend even if a browser remains open or disconnects.

Do not rely exclusively on browser timers for session expiry.

## 5. Global Livewire browser Back/Forward navigation bug

This is a high-priority application-wide issue.

Current problem:

When a user visits another page and presses the browser Back button to return to a previous page, some Livewire interactions stop working.

Examples:

- Filters no longer respond correctly.
- Dropdowns stop working.
- Popup/modal buttons stop responding.
- Other Livewire actions fail or behave inconsistently.
- Refreshing the page restores functionality.

This issue is not limited to Support Tickets. Investigate and fix the shared application behavior.

### Investigate the root cause

Inspect:

- Livewire 4 navigation and history handling.
- `wire:navigate` usage and page restoration.
- Browser back-forward cache (`pageshow`, `pagehide`, `event.persisted`).
- Alpine initialization and component lifecycle.
- JavaScript event listeners and global handlers.
- Dropdown and modal initialization.
- Custom JavaScript initialized on `DOMContentLoaded`.
- Reverb/Echo initialization and subscription lifecycle.
- Duplicate listeners after navigation.
- Stale Livewire component state after browser history restoration.
- Any custom navigation or page-transition scripts.
- Admin and storefront shared layouts.

Do not blindly add repeated initialization scripts or force full page reloads as a workaround.

### Required fix

Implement a reliable shared solution that ensures:

- Livewire components remain interactive after browser Back.
- Livewire components remain interactive after browser Forward.
- Filters work after returning to a page.
- Dropdowns and popups work after returning to a page.
- Buttons and form submissions work normally.
- Alpine components initialize exactly once per active component.
- JavaScript event listeners do not accumulate after repeated navigation.
- Reverb subscriptions are not duplicated.
- Existing filters, query parameters, and expected page state are preserved.
- Browser refresh continues to work normally.

Apply the solution consistently across both storefront and admin layouts.

Do not introduce a separate fix for each individual page unless a page has a genuinely isolated issue.

## 6. Regression coverage

Add automated tests for:

### Chat sessions

- Session creation and expiry.
- Session extension permissions.
- Unauthorized staff cannot extend.
- Customer cannot extend.
- Expired session rejects new replies.
- Extended session accepts replies.
- Session history remains intact.
- Duplicate extension requests are safe.
- Concurrent message and expiry handling.

### Real-time messaging

- Customer reply broadcasts to authorized staff.
- Staff reply broadcasts to the correct customer.
- Internal notes never broadcast to customers.
- Unauthorized users cannot subscribe to private channels.
- Session extension broadcasts correctly.
- Existing admin notification behavior remains intact.

### Global navigation

Investigate and reproduce the browser Back/Forward problem.

Use browser automation where available to test:

- Admin list → detail → Back → filter.
- Admin list → another page → Back → dropdown.
- Admin page → another page → Back → Livewire popup.
- Storefront page → another page → Back → interactive controls.
- Repeated Back/Forward navigation.
- Refresh after Back navigation.

Automated Livewire feature tests alone are not sufficient to verify this browser lifecycle problem.

## 7. Visual requirements

Preserve the latest UI refinements made by the project owner.

For support chat, integrate:

- Session status.
- Remaining session time.
- Extend Session action for authorized staff.
- An understandable expired-session message.
- Real-time messages in the existing conversation layout.
- Responsive customer and admin interfaces.

Do not introduce unrelated UI redesigns.

## 8. Implementation safety

- Use `naatibasket_test` for testing.
- Do not automatically run migrations against `naatibasket`.
- Do not run production migrations.
- Review any new migration before requesting approval.
- Preserve existing ticket data and messages.
- Avoid destructive schema changes.

## 9. Completion report

Provide:

1. Root cause of the Back/Forward Livewire issue.
2. Global fix and affected shared files.
3. Chat session database design and expiry logic.
4. Session extension authorization and audit history.
5. Real-time broadcasting implementation.
6. Private channel authorization details.
7. Customer/admin functionality added while preserving the approved UI.
8. Automated test results.
9. Two-browser real-time verification results.
10. Back/Forward browser verification results across storefront and admin.
11. Git status and changed-file summary.
12. Remaining limitations.

Do not commit, push, deploy, or run production migrations.

Do not claim browser verification succeeded unless it was actually performed.


---

# Reports & Analytics (Stages 1–3)

## Routes & Livewire Components

All routes live under `/admin/reports` (`admin.reports.*`) and require `auth`, `EnsureAccountIsActive`, `EnsureNotAgronomist`, and `permission:reports.view` (decoupled from `dashboard.view`):

- `GET /admin/reports` (`admin.reports.index`) → `App\Livewire\Admin\Reports\Index`
- `GET /admin/reports/products` (`admin.reports.products`) → `App\Livewire\Admin\Reports\ProductSales`
- `GET /admin/reports/packages` (`admin.reports.packages`) → `App\Livewire\Admin\Reports\PackageSales`
- `GET /admin/reports/weekly-baskets` (`admin.reports.weekly-baskets`) → `App\Livewire\Admin\Reports\WeeklyBasketSales`
- Financial routes additionally require `permission:reports.financial.view`:
  - `GET /admin/reports/revenue` (`admin.reports.revenue`) → `App\Livewire\Admin\Reports\RevenueSummary`
  - `GET /admin/reports/collections` (`admin.reports.collections`) → `App\Livewire\Admin\Reports\PaymentCollections`
  - `GET /admin/reports/refunds` (`admin.reports.refunds`) → `App\Livewire\Admin\Reports\RefundSummary`

## Permission Requirements

- `reports.view`: Required for the Reports landing page and non-financial product/package/basket reports (granted by default to `Admin`, `Accounts Staff`; `Super Admin` via `Gate::before`).
- `reports.financial.view`: Required for Financial Reports (`/revenue`, `/collections`, `/refunds`), financial summary cards on `/admin/reports`, and monetary sales columns on product/package/basket reports.
- `reports.export`: Reserved for future CSV/Excel export stage.

## Supported Date Filters (`App\Support\ReportPeriod`)

- Timezone: `Asia/Kolkata`, half-open interval `[start, end)` (`>= start` and `< end` where `end` is next-day `00:00:00`).
- Presets: `today`, `yesterday`, `7d`, `30d`, `month`, `previous_month`, `current_fy` (April 1–March 31), `previous_fy`, `custom` (max 366 days).
- Shared Livewire trait: `App\Livewire\Admin\Reports\Concerns\WithReportPeriodFilter` with URL query-string preservation (`?preset=...&from=...&to=...`).

## Financial Metric Definitions (`App\Services\ReportingMetrics`)

- **Captured Payments**: `SUM(order_payments.captured_amount_paise)` where `status = 'paid'`, `is_sandbox = 0`, `paid_at` in `[start, end)`.
- **Processed Refunds**: `SUM(order_refunds.amount_paise)` where `status = 'processed'`, `is_sandbox = 0`, `processed_at` in `[start, end)`.
- **Orphan / Duplicate-Capture Gateway Refunds**: `SUM(razorpay_payments.refunded_amount_paise)` where `is_winning_capture = 0`, `refund_status = 'processed'`, `refunded_at` in `[start, end)`. Tracked separately; never subtracted from normal order revenue.
- **Net Revenue**: `Captured Payments − Processed Refunds` (unclamped; negative values preserved; cash-flow based, not accounting profit).

## Product, Package & Weekly Basket Rules

- Uses immutable `order_items` snapshots (`product_name_snapshot`, `package_label_snapshot`, `unit_of_measure_snapshot`, `net_line_paise`, `admin_adjustment_paise`) on paid non-sandbox orders (`order_status != 'cancelled'`, `payment_status NOT IN ('unpaid', 'failed')`).
- Excludes `free_gift` lines.
- Package variants are grouped by `product_package_id` and snapshot labels/units without combining incompatible units.
- Weekly Baskets are counted once per basket line without expanding `components_snapshot`.

## Known Data Limitations

- `order_items` does not snapshot historical category names; Product/Package reports resolve category via `products.category_id` where available.
- Product/basket line sales exclude delivery charges and order-level refunds, so they do not necessarily equal Net Revenue.
- CSV/Excel exports are deferred to Stage 4.
