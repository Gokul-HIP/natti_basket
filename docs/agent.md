CHANGE OF DECISION – replaces the earlier prefix instructions. Do NOT hard-code the prefix. Make it an admin setting on the Coupons page.

1. Add a "Coupon settings" button on the Coupons page (visible only to users who can already manage coupons; reuse the existing permission, do not invent a new one). It opens a small modal with one field: "Automatic coupon prefix".
2. Store it with the existing settings mechanism (the one behind System Settings). No new table. If the settings store cannot hold it, STOP and tell me. Default value: NB-FRESH-.
3. CouponAdminService reads the prefix from the setting when generating automatic codes. It only affects newly generated coupons; existing codes are never changed.
4. Validation when saving the prefix: trimmed and uppercased, only A-Z, 0-9 and hyphen, 2 to 12 characters, must end with a hyphen. Reject it if any existing manual coupon code starts with it.
5. Reserved prefixes: manual coupon codes must be rejected if they start with the current prefix OR any prefix ever used for automatic coupons (keep the list: NB-AUTO-, NB-FRESH- and every prefix saved later). The validation message should name the reserved prefix that matched.
6. Log every prefix change in the audit log (old value, new value, acting user).
7. Existing coupons (including the NB-AUTO- ones) stay valid and untouched. No data changes.
8. Tests: update the 6 assertions that expect NB-AUTO- so they expect the default NB-FRESH- (show me each exact diff; change nothing else in those tests). Add tests: changing the prefix makes new automatic coupons use it; an invalid prefix is rejected; a prefix conflicting with an existing manual code is rejected; manual codes starting with the current prefix, a previous prefix, NB-AUTO- or NB-FRESH- are rejected; old coupons keep their codes.
9. Run the full suite and report the results, with screenshots of the Coupons page and the settings modal at 1440px and 390px.

Then do Phase 3 (Last-Minute Additions and Delivery Instructions) exactly as written in my previous message, followed by Phase 4 (audit only).x