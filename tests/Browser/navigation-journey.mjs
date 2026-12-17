/**
 * Automated SPA (wire:navigate) journey across all Admin sidebar pages without full reloads.
 *
 * Prerequisites:
 *   npm install --no-save playwright && npx playwright install chromium
 *   DB_DATABASE=naatibasket_test php artisan serve --host=127.0.0.1 --port=8018
 *
 * Run:
 *   BASE_URL=http://127.0.0.1:8018 ADMIN_EMAIL=<email> ADMIN_PASSWORD=<password> node tests/Browser/navigation-journey.mjs
 */

import { chromium } from 'playwright';
import assert from 'node:assert/strict';

const BASE_URL = process.env.BASE_URL ?? 'http://127.0.0.1:8018';
const ADMIN_EMAIL = process.env.ADMIN_EMAIL;
const ADMIN_PASSWORD = process.env.ADMIN_PASSWORD;

if (!ADMIN_EMAIL || !ADMIN_PASSWORD) {
    console.error('Missing ADMIN_EMAIL or ADMIN_PASSWORD environment variables.');
    process.exit(1);
}

const SIDEBAR_PATHS = [
    '/admin/dashboard',
    '/admin/orders',
    '/admin/orders/create',
    '/admin/refunds',
    '/admin/payments',
    '/admin/deliveries',
    '/admin/customers',
    '/admin/customer-addresses',
    '/admin/coupons',
    '/admin/free-gifts',
    '/admin/weekly-baskets',
    '/admin/last-minute-additions',
    '/admin/products',
    '/admin/categories',
    '/admin/agronomists',
    '/admin/product-verifications',
    '/admin/inventory',
    '/admin/inventory/movements',
    '/admin/inventory/transfers',
    '/admin/local-stores',
    '/admin/delivery-partners',
    '/admin/notifications',
    '/admin/staff',
    '/admin/roles',
    '/admin/service-areas',
    '/admin/audit-logs',
    '/admin/settings',
];

async function navigateViaSidebar(page, path) {
    const link = page.locator(`aside a[href$="${path}"]`).first();
    if ((await link.count()) === 0) {
        return false;
    }
    await Promise.all([
        page.waitForURL((u) => u.pathname === path, { timeout: 10000 }),
        link.click(),
    ]);
    await page.waitForTimeout(200);
    return true;
}

async function assertNoDuplicateSelectWrappers(page, contextLabel) {
    const stats = await page.evaluate(() => {
        const selects = Array.from(document.querySelectorAll('select')).filter(
            (s) => !s.multiple && s.size <= 1 && !s.hasAttribute('data-native') && !s.classList.contains('sr-only')
        );
        const wrappers = document.querySelectorAll('.nb-cselect');
        return {
            selectCount: selects.length,
            wrapperCount: wrappers.length,
            hasLivewire: typeof window.Livewire !== 'undefined',
            hasAlpine: typeof window.Alpine !== 'undefined',
            echoIsObject: !window.Echo || typeof window.Echo.socketId === 'function',
        };
    });
    assert.equal(stats.wrapperCount, stats.selectCount, `[${contextLabel}] Duplicate or missing .nb-cselect wrappers`);
    assert.equal(stats.hasLivewire, true, `[${contextLabel}] window.Livewire missing`);
    assert.equal(stats.hasAlpine, true, `[${contextLabel}] window.Alpine missing`);
    assert.equal(stats.echoIsObject, true, `[${contextLabel}] window.Echo.socketId broken`);
}

async function testOrdersFilterOnce(page, label) {
    let updateCount = 0;
    const onReq = (req) => {
        if (req.method() === 'POST' && req.url().includes('/update')) {
            updateCount += 1;
        }
    };
    page.on('request', onReq);
    try {
        const trigger = page.locator('.nb-cselect__trigger').first();
        await trigger.click();
        const option = page.locator('#nb-cselect-portal [role="option"]', { hasText: 'Pending Payment' }).first();
        await option.waitFor({ state: 'visible', timeout: 5000 });
        const [res] = await Promise.all([
            page.waitForResponse((r) => r.method() === 'POST' && r.url().includes('/update'), { timeout: 10000 }),
            option.click(),
        ]);
        assert.equal(res.status(), 200, `[${label}] Expected HTTP 200 on Orders filter`);
        await page.waitForTimeout(250);
        assert.equal(updateCount, 1, `[${label}] Expected exactly 1 update request, got ${updateCount}`);
        const text = (await trigger.innerText()).trim();
        assert.ok(text.includes('Pending Payment'), `[${label}] Trigger text did not stay Pending Payment`);
    } finally {
        page.off('request', onReq);
    }
}

async function testInventoryModal(page, label) {
    const adjustBtn = page.locator('button:has-text("Adjust")').first();
    await adjustBtn.click();
    await page.locator('text=Adjust Store Stock').first().waitFor({ state: 'visible', timeout: 5000 });
}

async function main() {
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await context.newPage();

    const consoleErrors = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') consoleErrors.push(msg.text());
    });
    page.on('pageerror', (err) => consoleErrors.push(err.message));

    let documentLoads = 0;
    page.on('request', (req) => {
        if (req.isNavigationRequest() && req.resourceType() === 'document') {
            documentLoads += 1;
        }
    });

    try {
        await page.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle' });
        await page.fill('input[name="email"]', ADMIN_EMAIL);
        await page.fill('input[name="password"]', ADMIN_PASSWORD);
        await Promise.all([
            page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 }),
            page.click('button[type="submit"]'),
        ]);
        const loadsAfterLogin = documentLoads;

        // Forward walk
        for (const path of SIDEBAR_PATHS) {
            const ok = await navigateViaSidebar(page, path);
            if (!ok) continue;
            await assertNoDuplicateSelectWrappers(page, `fwd:${path}`);
            if (path === '/admin/orders') await testOrdersFilterOnce(page, 'fwd:/admin/orders');
            if (path === '/admin/inventory') await testInventoryModal(page, 'fwd:/admin/inventory');
        }

        // Backward walk
        for (const path of [...SIDEBAR_PATHS].reverse()) {
            const ok = await navigateViaSidebar(page, path);
            if (!ok) continue;
            await assertNoDuplicateSelectWrappers(page, `bwd:${path}`);
            if (path === '/admin/orders') await testOrdersFilterOnce(page, 'bwd:/admin/orders');
        }

        // Browser Back / Forward
        await page.goBack({ waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(250);
        await assertNoDuplicateSelectWrappers(page, 'goBack');
        await page.goForward({ waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(250);
        await assertNoDuplicateSelectWrappers(page, 'goForward');

        assert.equal(documentLoads, loadsAfterLogin, 'Expected zero full document reloads during sidebar journey');
        assert.equal(consoleErrors.length, 0, `Console errors: ${consoleErrors.join('; ')}`);
        console.log('PASS: full sidebar navigation journey completed with 0 reloads and 0 console errors.');
    } finally {
        await browser.close();
    }
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
