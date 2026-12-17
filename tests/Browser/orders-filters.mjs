/**
 * Standalone Playwright browser check for Admin Orders custom dropdown filters.
 *
 * Prerequisites:
 *   npm install --no-save playwright && npx playwright install chromium
 *   Start app against naatibasket_test:
 *     DB_DATABASE=naatibasket_test php artisan serve --host=127.0.0.1 --port=8018
 *
 * Run:
 *   BASE_URL=http://127.0.0.1:8018 ADMIN_EMAIL=verify-admin@naatibasket.test ADMIN_PASSWORD=Password@123 node tests/Browser/orders-filters.mjs
 */

import { chromium } from 'playwright';
import assert from 'node:assert/strict';

const BASE_URL = process.env.BASE_URL ?? 'http://127.0.0.1:8018';
const ADMIN_EMAIL = process.env.ADMIN_EMAIL ?? 'verify-admin@naatibasket.test';
const ADMIN_PASSWORD = process.env.ADMIN_PASSWORD ?? 'Password@123';

async function selectCustomOption(page, selectIndex, optionText) {
    const trigger = page.locator('.nb-cselect__trigger').nth(selectIndex);
    await trigger.click();

    const option = page.locator('#nb-cselect-portal [role="option"]', { hasText: optionText }).first();
    await option.waitFor({ state: 'visible', timeout: 5000 });

    const [response] = await Promise.all([
        page.waitForResponse(
            (res) => res.url().includes('/update') && res.request().method() === 'POST',
            { timeout: 10000 }
        ),
        option.click(),
    ]);

    assert.equal(response.status(), 200, `Expected 200 from Livewire update after selecting "${optionText}"`);
    await page.waitForTimeout(250);
    const triggerText = (await trigger.innerText()).trim();
    assert.ok(triggerText.includes(optionText), `Expected trigger to keep "${optionText}", got "${triggerText}"`);
}

async function main() {
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await context.newPage();

    const consoleErrors = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') consoleErrors.push(msg.text());
    });

    try {
        await page.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle' });
        await page.fill('input[name="email"]', ADMIN_EMAIL);
        await page.fill('input[name="password"]', ADMIN_PASSWORD);
        await Promise.all([
            page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 15000 }),
            page.click('button[type="submit"]'),
        ]);

        await page.goto(`${BASE_URL}/admin/orders`, { waitUntil: 'networkidle' });

        const rows = page.locator('tbody tr');
        const initialCount = await rows.count();
        assert.ok(initialCount > 0, 'Expected at least 1 order row before filtering');

        // 1. Filter by Order Status = Pending Payment
        await selectCustomOption(page, 0, 'Pending Payment');
        const pendingCount = await rows.count();
        assert.ok(pendingCount > 0 && pendingCount <= initialCount, `Expected filtered Pending Payment rows (${pendingCount}) <= ${initialCount}`);

        const rowTexts = await rows.allInnerTexts();
        for (const text of rowTexts) {
            assert.ok(text.includes('Pending Payment'), `Non-matching row found under Pending Payment filter: ${text}`);
        }

        // 2. Combine Payment Status = Unpaid & Delivery Status = Store Assigned
        await selectCustomOption(page, 1, 'Unpaid');
        await selectCustomOption(page, 2, 'Store Assigned');
        const combinedCount = await rows.count();
        assert.ok(combinedCount > 0 && combinedCount <= pendingCount, `Expected combined rows (${combinedCount}) <= ${pendingCount}`);

        // 3. Reset all filters back to All
        await selectCustomOption(page, 0, 'All Order Statuses');
        await selectCustomOption(page, 1, 'All Payment Statuses');
        await selectCustomOption(page, 2, 'All Delivery Statuses');
        const resetCount = await rows.count();
        assert.equal(resetCount, initialCount, `Expected reset row count (${resetCount}) to match initial (${initialCount})`);

        assert.equal(consoleErrors.length, 0, `Unexpected console errors: ${consoleErrors.join('; ')}`);
        console.log(`PASS: initial=${initialCount}, pending=${pendingCount}, combined=${combinedCount}, reset=${resetCount}, consoleErrors=0`);
    } finally {
        await browser.close();
    }
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
