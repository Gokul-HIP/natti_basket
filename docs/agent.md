# NaatiBasket — Admin Dashboard Visual Restoration and Live Chart Refinement

## Objective

The Admin Dashboard database integration is implemented and verified.

However, the current live dashboard UI does not visually match the original Demo Preview design.

The Demo Preview has a polished chart, better visual hierarchy, balanced spacing, attractive KPI cards and well-designed dashboard sections.

The live dashboard currently looks significantly less polished, particularly the Revenue & Order Overview chart.

**Your task is to restore the visual quality of the Demo Preview across the actual live dashboard while retaining real database metrics.**

This is a UI refinement task, not a new dashboard implementation.

## 1. Reference screenshots

Use the supplied screenshots as visual references.

There are two important states:

A. Original Demo Preview:
- Smooth green revenue-area visualization.
- Translucent vertical order-volume columns with green highlights.
- Four well-balanced KPI cards.
- Attractive sales-source progress bars.
- Product ranking cards.
- Delivery performance panel.
- Recent orders table.
- Important alerts and upcoming deliveries.

B. Current Live Metrics:
- Actual database metrics.
- Existing date filters.
- Real order and payment data.
- Current live product and fulfillment data.

The target is to make B look like A without changing the underlying business data.

## 2. Preserve the current implementation

Before making changes:

- Inspect Git branch and working-tree status.
- Read `docs/agent.md`.
- Inspect `AdminDashboardMetricsService.php`.
- Inspect `Dashboard.php`.
- Inspect the dashboard Blade view and all related CSS, JavaScript and chart-rendering code.
- Inspect the existing Demo Preview implementation.
- Identify the differences between Demo Preview and Live Metrics.

Preserve all existing uncommitted work.

Do not reset, stash or discard changes.

Do not change the existing metric calculations unless a specific rendering/data-contract defect is found.

Do not commit, push or deploy.

## 3. Revenue & Order Overview — highest priority

The live chart currently renders a few isolated bars and excessive empty space.

The Demo Preview chart looks significantly better.

Restore the same visual concept in live mode:

- Smooth revenue area or curved revenue trend.
- Soft green gradient fill beneath the revenue curve.
- Translucent grey/green vertical columns for order volume.
- Green accent caps or highlights.
- Proper chart gridlines.
- Consistent chart padding and plot dimensions.
- Clear legend.
- Balanced axis scaling.
- Responsive rendering.
- Consistent typography and colours.

Use the same visual language as the Demo Preview.

### Chart data correctness

The chart must render every expected time bucket, including buckets with zero activity.

Hourly Waves:
- Show all 24 hourly buckets for the selected business day.
- Zero-order and zero-revenue hours must remain present.
- Use Asia/Kolkata boundaries.

Daily Totals:
- Show every day in the selected reporting range.

7-Day Trend:
- Always show all seven dates.
- Do not omit dates without orders.
- Do not compress data to only dates with activity.

### Separate scales

Revenue and order volume have different units and magnitudes.

Use suitable independent scales or normalized rendering so that one series does not visually flatten the other.

Keep the legend accurate.

Do not plot order counts as currency or revenue as order counts.

### Important

Inspect why the live chart currently appears to show isolated bars while the Demo Preview displays a smooth area visualization.

Check:
- SVG path generation.
- X-coordinate distribution.
- Y-axis scaling.
- Zero-value bucket handling.
- Chart container dimensions.
- CSS series selectors.
- Series colour mapping.
- Chart initialization and Livewire DOM updates.

The current screenshot shows black and green bars despite the intended green and grey legend. Fix the actual colour mismatch.

Do not simply increase bar heights or add decorative fake data.

## 4. Restore KPI card design

Restore the Demo Preview's visual quality:

- Same four-column layout where screen width permits.
- Matching card heights.
- Clear label/value hierarchy.
- Appropriate typography.
- Subtle card shadows and borders.
- Small contextual badges.
- Secondary metrics separated by a subtle divider.
- Proper spacing and alignment.

Keep all existing live metric values and definitions.

Examples:
- Today's Revenue.
- Today's Orders.
- Delivered Orders.
- Total Customers.
- Monthly Revenue.
- Pending Orders.
- Ready for Dispatch.
- In Transit.
- Low Stock Products.

Do not show a demo badge on live values.

## 5. Sales Sources

Restore the Demo Preview's horizontal progress-bar design.

Requirements:
- Clear source labels and icons.
- Accurate percentages.
- Proper progress-bar widths.
- Consistent spacing.
- Currency totals where supported.
- Proper zero and unsupported states.

Retain the current honest handling of unsupported WhatsApp and Customer Phone Desk channels.

Never fabricate source attribution.

## 6. Top-Selling Products

Restore the product ranking card layout.

Use actual live order-item aggregation.

Show:
- Rank.
- Product image when available.
- Product name.
- Supporting category or other valid product metadata.
- Quantity sold with its actual UOM.
- Net sales value.
- Consistent progress indicators.

Keep the layout visually close to the Demo Preview.

Provide a polished empty state when there is no product velocity data.

Do not invent products or sales figures.

## 7. Delivery Performance

Improve the panel's presentation:

- On-time delivery completion, only if computable.
- Active delivery partners.
- Failed/returned runs.
- Consistent metric rows.
- Clear unavailable state for unsupported SLA calculations.

Do not invent an on-time percentage.

Do not add GPS or live fleet tracking.

## 8. Recent Orders

Restore the original table's visual quality.

Keep real order records.

Improve:
- Header styling.
- Row spacing.
- Source indicators.
- Payment badges.
- Fulfillment status badges.
- Amount alignment.
- Search/filter control.
- Empty state.
- Responsive behavior.

Actions must continue to open the correct existing order detail page.

Do not add fake order rows.

## 9. Important Alerts and Upcoming Deliveries

Maintain the Demo Preview's card layout and visual hierarchy.

Important Alerts:
- Show actual operational alerts.
- Show a clean empty state when there are no active alerts.
- Do not show sample alerts in live mode.

Upcoming Deliveries:
- Use real order delivery dates and slots.
- Group only where supported by persisted order data.
- Display an appropriate empty state.
- No GPS or live tracking.

## 10. Demo Preview separation

Keep the existing Demo Layout Preview functionality if it is already useful.

But ensure:

- Demo mode uses sample values only.
- Live mode uses database values only.
- No sample values leak into live calculations.
- Switching between modes does not corrupt chart state.
- Live mode never displays sample/demo badges or demo alerts.
- The same underlying UI design system is used in both modes.

The goal is visual consistency, not identical numbers.

## 11. Responsive and interaction verification

Verify:
- Desktop widescreen.
- Standard laptop width.
- Tablet.
- Mobile.

Check:
- Chart resizing.
- KPI card stacking.
- Sales source layout.
- Product card layout.
- Recent orders horizontal overflow or responsive alternative.
- Livewire filter changes.
- Chart redraw after filter changes.
- Switching Hourly Waves, Daily Totals and 7-Day Trend.
- Switching Demo Preview and Live Metrics.

Avoid duplicate chart initialization and stale SVG output after Livewire updates.

## 12. Tests and verification

Run existing dashboard tests:

`php artisan test --compact tests/Feature/AdminDashboardMetricsTest.php tests/Feature/AdminAuthAndLayoutTest.php`

Add or update tests only where the chart data contract or rendering state requires it.

Verify that:
- All seven daily buckets are returned.
- All 24 hourly buckets are returned.
- Missing activity is represented by zero values.
- Series labels and values remain correct.
- Live mode never uses demo values.

Perform actual browser verification and compare the resulting live dashboard with the supplied Demo Preview screenshots.

Automated tests alone are not sufficient for this visual task.

## 13. Scope boundaries

Do not:
- Change order or payment business logic.
- Change inventory reservation logic.
- Change financial calculations.
- Change customer records.
- Change production data.
- Add WhatsApp/Phone channel support.
- Implement Reports & Analytics.
- Implement Support Tickets.
- Implement Notifications.
- Implement storefront coupon application.
- Fix the deferred Razorpay refund bug.
- Redesign the entire Admin layout or navigation.

## 14. Completion report

Report:
1. Git status before and after.
2. Files changed.
3. Root cause of the live chart's poor appearance.
4. Chart rendering improvements.
5. KPI and dashboard visual improvements.
6. Confirmation that live database calculations were preserved.
7. Tests and exact results.
8. Browser verification at desktop and mobile widths.
9. Remaining visual differences or limitations.

Do not commit, push or deploy.

**Acceptance criterion:** The actual Live Metrics dashboard should have the same visual quality and chart presentation as the supplied Demo Preview, while every number, chart point, product, order and alert in Live Metrics continues to come from genuine application data.