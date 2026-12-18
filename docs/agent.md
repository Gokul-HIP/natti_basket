TASK: Redesign the Weekly Vegetable Baskets Add/Edit modal (Admin > Promotions). UI only: no migration, model, validation, route, field-name or save-logic changes. Add and Edit must use ONE shared form (no duplicated markup).

FIX
1. Remove the modal's inner scrollbar. Hide it with scrollbar-width:none and the ::-webkit-scrollbar rule; scrolling may still work on short screens. Header and footer stay fixed.
2. Basket products row: Package and Qty must not overlap. Use Product on its own row, then Package | Qty (88px) | Add button, all 42px high and aligned.
3. Use the admin skin for Starts/Ends (42px, 10px radius) and a fixed 3-row description with a character counter.

LAYOUT
- Desktop (>=1024px): wide two-column modal (max 1040px).
  - Left, "Basket details": name, description, Starts | Ends, Display order | Active switch (switch card as tall as the input).
  - Right, "Products and pricing":
    - Products card with an "n item(s)" count.
    - Compact product rows: name, package, price, qty, Remove. Empty state is a dashed box.
    - List max-height about 224px, scrollbar hidden.
    - Pricing card: calculated MRP and Sell, "Reset to calculated", then Final MRP | Final price, and a live "Customers save ₹N".
- Sticky footer: Cancel + "Save basket" (Add) or "Save changes" (Edit).
- Mobile (<=768px): bottom sheet, single column, 92dvh max, fixed footer with 48px buttons.

IMPORTANT
- Write layout rules as plain CSS in a <style> block with an "nbw-" class prefix, or run `npm run build`. Do NOT rely on new Tailwind classes without a rebuild, because that previously squashed the product names and the Remove button.
- Keep the existing variables: $row['product_name'], package_label, selling_paise, mrp_paise, etc.
- If x-admin.modal has no 5xl width, add it to its width map.
- Use <x-admin.select> for dropdowns. The frontend must be wire:navigate safe, with no body scroll lock left behind.
- Do not touch the storefront or the Home hero. "Family Naati Basket" is a product name.

FINISH
- Just implement it. Do NOT take screenshots, open a browser or do visual checks; I will check the UI myself.
- Run `npm run build` (WSL login shell) and the full test suite. Run any failing test alone and give the real cause.
- Remove any scratch or seed scripts.

REPORT: changed files, and the build and test results (short).