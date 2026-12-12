STYLE TWEAKS – Storefront Home (CSS/Blade only, no logic changes, no DB changes)

1) MAKE THE CATEGORY CARDS BIGGER
- The Shop by Category cards (main + sub) are too small and leave a large empty gap below them before "02 / Daily kitchen staples".
- Increase the card size by about 25–30%: wider card (e.g. ~190–200px min width → ~230–240px), taller image (use one shared aspect-ratio, e.g. 4/3 or 1/1), bigger name (16–17px) and count line (13px), a little more inner padding (12px).
- Main cards and sub cards must STILL be exactly the same size, and opening/closing a group must still cause 0px layout shift (re-measure the heading y-position of "02 / Daily kitchen staples" before and after; report the numbers).
- Check that with a group open (main + 2–3 sub cards) the row still fits at 1280px without horizontal overflow; if not, let sub cards shrink evenly (flex-basis) rather than overflow. Check 390px too.
- Reduce the vertical gap under the category row slightly so the spacing between the row and the next section looks balanced (the extra space comes from the old fixed min-height / section padding – tune it, do not remove section spacing).

2) CHANGE THE BLACK/DARK BORDERS TO THE FILTER'S LIGHT GREEN
- The selected main card (open group) and the selected sub card currently use a dark/black-green border. Replace it with the SAME light green used as the background of the "All / Naati Specials / Under ₹50 / Leafy" filter bar. Find that colour in the CSS (the filter bar's background token/hex) and reuse the same variable; do not hard-code a new green.
- Keep the border width reserved on all cards (no layout shift), 2px for selected, 1px soft for normal.
- Because light green on cream is low contrast, add a very subtle tint to the selected card background (same light green at ~35–40% opacity) so the selected state is still clearly visible. Keep a visible focus-visible ring for keyboard users (a darker green outline is OK ONLY for :focus-visible, not for the selected state).
- Same colour for hover on cards (border only, slightly softer).

3) SORT DROPDOWN COLOURS
- The sort trigger's border when open/focused is currently black-green: change it to the same filter light green.
- In the open list, the selected/hovered option background is currently a pinkish grey: change it to the same filter light green (selected = that green, hovered = the same green at lower opacity). Keep the check icon and bold text for the selected row, text colour dark green/near-black for readability.
- Panel border: 1px soft light green or the existing soft neutral, no black.
- Check dark mode if the storefront has it.

SCREENSHOTS
1280px: collapsed row, Vegetables open, Tomato selected (zoom on the selected card at 2x), sort dropdown open. 390px: group open. Also report the measured layout shift (must be 0).