import { test, expect } from '@playwright/test';
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const screenshotsDir = path.resolve(__dirname, '../../../docs/screenshots/v2');

async function loginAs(page, email, expectedUrl = /\/(dashboard|platform\/tenants)/) {
    await page.goto('/login');
    await page.getByTestId('login-email').fill(email);
    await page.getByTestId('login-password').fill('Demo@Phase03!');
    await page.getByTestId('login-submit').click();
    await expect(page).toHaveURL(expectedUrl, { timeout: 20000 });
}

test.describe('Phase 10 Commercial SaaS, Onboarding, Billing, Licensing & Showcase Screenshots E2E', () => {
    test('Onboarding wizard, Billing quotas, Platform Admin licensing & 6 live portfolio screenshots pass with zero errors', async ({ page }) => {
        test.setTimeout(180000);
        fs.mkdirSync(screenshotsDir, { recursive: true });

        const consoleErrors = [];
        const pageErrors = [];

        page.on('console', (msg) => {
            if (msg.type() === 'error') consoleErrors.push(msg.text());
        });
        page.on('pageerror', (err) => pageErrors.push(err.message));

        await page.addInitScript(() => {
            window.__cspViolations = [];
            document.addEventListener('securitypolicyviolation', (e) => {
                window.__cspViolations.push({
                    violatedDirective: e.violatedDirective,
                    blockedURI: e.blockedURI,
                });
            });
        });

        // 1. Owner logs into Arabic Light Dashboard (Default) & verifies UI/UX Polish + Screenshot 1 & Notification Bell
        await page.setViewportSize({ width: 1440, height: 900 });
        await loginAs(page, 'owner@demo.local', /\/dashboard/);
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(800);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');

        // Verify formal executive KPI card styling (crisp white surface in Light mode)
        const netSalesBgLight = await page.getByTestId('kpi-net-sales').evaluate((el) => getComputedStyle(el).backgroundColor);
        expect(netSalesBgLight).toBe('rgb(255, 255, 255)');

        // Verify sticky desktop sidebar stays pinned when scrolling >= 600px
        const scrollInfo = await page.evaluate(async () => {
            window.scrollTo(0, 700);
            await new Promise((r) => setTimeout(r, 150));
            const sidebar = document.querySelector('[data-testid="app-sidebar"]');
            const rect = sidebar.getBoundingClientRect();
            return {
                scrollY: window.scrollY,
                sidebarTop: Math.round(rect.top),
                sidebarHeight: Math.round(rect.height),
                position: getComputedStyle(sidebar).position,
            };
        });
        expect(scrollInfo.scrollY).toBeGreaterThanOrEqual(600);
        expect(scrollInfo.position).toBe('sticky');
        expect(scrollInfo.sidebarTop).toBe(0);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.waitForTimeout(200);

        await page.screenshot({ path: path.join(screenshotsDir, 'dashboard-ar-light.png'), fullPage: true });

        // Verify Notification Bell dropdown renders strictly ABOVE sidebar in Arabic RTL & captures notification-bell-open.png
        await page.getByTestId('header-bell-btn').click();
        const bellDropdown = page.getByTestId('header-bell-dropdown');
        await expect(bellDropdown).toBeVisible({ timeout: 10000 });
        const bellLayerRtl = await page.evaluate(() => {
            const header = document.querySelector('[data-testid="app-header"]');
            const sidebar = document.querySelector('[data-testid="app-sidebar"]');
            const dropdown = document.querySelector('[data-testid="header-bell-dropdown"]');
            const box = dropdown.getBoundingClientRect();
            const hit = document.elementFromPoint(box.left + box.width / 2, box.top + 24);
            return {
                headerZ: parseInt(getComputedStyle(header).zIndex || '0', 10),
                sidebarZ: parseInt(getComputedStyle(sidebar).zIndex || '0', 10),
                dropdownZ: parseInt(getComputedStyle(dropdown).zIndex || '0', 10),
                inViewport: box.left >= 0 && box.right <= window.innerWidth,
                hitInsideDropdown: dropdown.contains(hit),
                hitInsideSidebar: sidebar.contains(hit),
            };
        });
        expect(bellLayerRtl.headerZ).toBeGreaterThan(bellLayerRtl.sidebarZ);
        expect(bellLayerRtl.inViewport).toBe(true);
        expect(bellLayerRtl.hitInsideDropdown).toBe(true);
        expect(bellLayerRtl.hitInsideSidebar).toBe(false);
        await page.screenshot({ path: path.join(screenshotsDir, 'notification-bell-open.png'), fullPage: false });
        // Close bell dropdown cleanly
        await page.getByTestId('header-bell-btn').click();
        await expect(bellDropdown).toBeHidden({ timeout: 5000 });

        // 2. Onboarding Wizard (/onboarding) 4-step flow
        await page.goto('/onboarding');
        await page.waitForLoadState('networkidle');
        await page.getByTestId('onb-save-step1').click();
        await expect(page.getByTestId('onb-save-step2')).toBeVisible({ timeout: 10000 });
        await page.getByRole('button', { name: /تخطي|Skip/i }).click();
        await expect(page.getByTestId('onb-save-step3')).toBeVisible({ timeout: 10000 });
        await page.getByTestId('onb-save-step3').click();
        await expect(page.getByTestId('onb-goto-integrations')).toBeVisible({ timeout: 10000 });

        // 3. Billing & Quota Meters (/billing)
        await page.goto('/billing');
        await page.waitForLoadState('networkidle');
        await expect(page.getByTestId('active-plan-card')).toBeVisible();
        await expect(page.getByTestId('quota-meter-users')).toBeVisible();
        await expect(page.getByTestId('quota-meter-branches')).toBeVisible();
        await expect(page.getByTestId('quota-meter-warehouses')).toBeVisible();
        await expect(page.getByTestId('quota-meter-data_sources')).toBeVisible();

        // Change plan to business then back to enterprise
        await page.getByTestId('billing-plan-select').selectOption('business');
        await page.getByTestId('billing-change-plan-btn').click();
        await page.waitForTimeout(600);
        await page.getByTestId('billing-plan-select').selectOption('enterprise');
        await page.getByTestId('billing-change-plan-btn').click();
        await page.waitForTimeout(600);

        // 4. Switch to English LTR + Dark Theme on /dashboard & capture Screenshot 2
        await page.goto('/dashboard');
        await page.waitForLoadState('networkidle');
        await page.getByTestId('locale-toggle').click();
        await page.waitForLoadState('networkidle');
        await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
        await page.getByTestId('theme-toggle').click();
        await page.waitForLoadState('networkidle');
        await expect(page.locator('html')).toHaveClass(/dark/);
        await page.waitForTimeout(800);

        const netSalesBgDark = await page.getByTestId('kpi-net-sales').evaluate((el) => getComputedStyle(el).backgroundColor);
        expect(['rgb(15, 23, 42)', 'oklch(0.208 0.042 265.755)']).toContain(netSalesBgDark);

        // Verify Notification Bell dropdown layering in English LTR as well
        await page.getByTestId('header-bell-btn').click();
        await expect(page.getByTestId('header-bell-dropdown')).toBeVisible({ timeout: 10000 });
        const bellLayerLtr = await page.evaluate(() => {
            const sidebar = document.querySelector('[data-testid="app-sidebar"]');
            const dropdown = document.querySelector('[data-testid="header-bell-dropdown"]');
            const box = dropdown.getBoundingClientRect();
            const hit = document.elementFromPoint(box.left + box.width / 2, box.top + 24);
            return {
                inViewport: box.left >= 0 && box.right <= window.innerWidth,
                hitInsideDropdown: dropdown.contains(hit),
                hitInsideSidebar: sidebar.contains(hit),
            };
        });
        expect(bellLayerLtr.inViewport).toBe(true);
        expect(bellLayerLtr.hitInsideDropdown).toBe(true);
        expect(bellLayerLtr.hitInsideSidebar).toBe(false);
        await page.getByTestId('header-bell-btn').click();
        await expect(page.getByTestId('header-bell-dropdown')).toBeHidden({ timeout: 5000 });

        await page.screenshot({ path: path.join(screenshotsDir, 'dashboard-en-dark.png'), fullPage: true });

        // Restore Light & Arabic before Integration / Command / Reports / Mobile views
        await page.getByTestId('theme-toggle').click();
        await page.waitForLoadState('networkidle');
        await page.getByTestId('locale-toggle').click();
        await page.waitForLoadState('networkidle');

        // 5. Capture Integrations, Commands & Reports screenshots
        await page.goto('/integrations');
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(600);
        await page.screenshot({ path: path.join(screenshotsDir, 'integrations-center.png'), fullPage: true });

        await page.goto('/commands');
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(600);
        await page.screenshot({ path: path.join(screenshotsDir, 'command-center.png'), fullPage: true });

        await page.goto('/reports');
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(600);
        await page.screenshot({ path: path.join(screenshotsDir, 'reports-center.png'), fullPage: true });

        // 6. Mobile Viewport Screenshot (390x844)
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/dashboard');
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(800);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
        expect(overflow).toBe(false);
        await page.screenshot({ path: path.join(screenshotsDir, 'mobile-dashboard.png'), fullPage: false });

        // Restore desktop viewport & logout owner
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.getByTestId('logout-btn').click();
        await expect(page).toHaveURL(/\/login/);

        // 7. Platform Super Admin: /platform/tenants subscription + Ed25519 license issue & verify
        await loginAs(page, 'admin@platform.local', /\/platform\/tenants/);
        await page.waitForLoadState('networkidle');
        await expect(page.getByTestId('platform-tenant-row-al-noor-trading')).toBeVisible();
        await expect(page.getByTestId('issue-license-btn')).toBeVisible();
        await page.getByTestId('issue-license-btn').click();
        await page.waitForTimeout(800);
        await page.getByTestId('verify-license-LIC-DEMO-2026-001').click();
        await page.waitForTimeout(600);

        const cspViolations = await page.evaluate(() => window.__cspViolations || []);
        expect(cspViolations).toEqual([]);
        expect(consoleErrors).toEqual([]);
        expect(pageErrors).toEqual([]);
    });
});
