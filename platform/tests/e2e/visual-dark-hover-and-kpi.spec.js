import { test, expect } from '@playwright/test';

async function loginAs(page, email, expectedUrl = /\/(dashboard|platform\/tenants)/) {
    await page.goto('/login');
    await page.getByTestId('login-email').fill(email);
    await page.getByTestId('login-password').fill('Demo@Phase03!');
    await page.getByTestId('login-submit').click();
    await expect(page).toHaveURL(expectedUrl, { timeout: 20000 });
}

async function ensureDarkMode(page) {
    const isDark = await page.locator('html').evaluate((el) => el.classList.contains('dark'));
    if (!isDark) {
        await page.getByTestId('theme-toggle').click();
        await page.waitForLoadState('networkidle');
    }
    await expect(page.locator('html')).toHaveClass(/dark/);
}

async function measureHoverColors(locator) {
    await expect(locator).toBeVisible({ timeout: 15000 });
    await locator.scrollIntoViewIfNeeded();
    await locator.hover();
    // Wait past Tailwind transition duration (150ms) so computed colors reflect final hover state.
    await locator.page().waitForTimeout(250);

    return locator.evaluate((el) => {
        const style = getComputedStyle(el);
        const canvas = document.createElement('canvas');
        canvas.width = 1;
        canvas.height = 1;
        const ctx = canvas.getContext('2d');

        const toRgba = (cssColor) => {
            ctx.clearRect(0, 0, 1, 1);
            ctx.fillStyle = '#090e1a';
            ctx.fillRect(0, 0, 1, 1);
            ctx.fillStyle = cssColor;
            ctx.fillRect(0, 0, 1, 1);
            const [r, g, b] = ctx.getImageData(0, 0, 1, 1).data;
            return { r, g, b };
        };

        const relativeLuminance = ({ r, g, b }) => {
            const lin = [r, g, b].map((v) => {
                const s = v / 255;
                return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
            });
            return 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2];
        };

        const bgRgb = toRgba(style.backgroundColor);
        const fgRgb = toRgba(style.color);
        const bgLum = relativeLuminance(bgRgb);
        const fgLum = relativeLuminance(fgRgb);
        const lighter = Math.max(bgLum, fgLum);
        const darker = Math.min(bgLum, fgLum);
        const contrastRatio = (lighter + 0.05) / (darker + 0.05);

        return {
            rawBg: style.backgroundColor,
            rawColor: style.color,
            bgRgb,
            fgRgb,
            bgLum: Number(bgLum.toFixed(4)),
            fgLum: Number(fgLum.toFixed(4)),
            contrastRatio: Number(contrastRatio.toFixed(2)),
        };
    });
}

async function checkKpiCardsBounds(page, containerSelector) {
    return page.evaluate((selector) => {
        const root = document.querySelector(selector);
        if (!root) return { count: 0, failures: ['Missing container: ' + selector] };

        const cards = Array.from(root.querySelectorAll('article'));
        const failures = [];

        cards.forEach((card, idx) => {
            if (card.scrollWidth > card.clientWidth) {
                failures.push(`Card ${idx} horizontal overflow: scrollWidth=${card.scrollWidth} > clientWidth=${card.clientWidth}`);
            }
            const cardRect = card.getBoundingClientRect();
            const valWrap = card.querySelector('[data-kpi-value]');
            if (!valWrap) {
                failures.push(`Card ${idx} missing [data-kpi-value]`);
                return;
            }
            const valRect = valWrap.getBoundingClientRect();
            if (valRect.left < cardRect.left - 0.5 || valRect.right > cardRect.right + 0.5) {
                failures.push(`Card ${idx} value overflows horizontally: value=[${valRect.left.toFixed(1)}, ${valRect.right.toFixed(1)}], card=[${cardRect.left.toFixed(1)}, ${cardRect.right.toFixed(1)}]`);
            }
            if (valRect.top < cardRect.top - 0.5 || valRect.bottom > cardRect.bottom + 0.5) {
                failures.push(`Card ${idx} value overflows vertically: value=[${valRect.top.toFixed(1)}, ${valRect.bottom.toFixed(1)}], card=[${cardRect.top.toFixed(1)}, ${cardRect.bottom.toFixed(1)}]`);
            }
        });

        return { count: cards.length, failures };
    }, containerSelector);
}

test.describe('Surgical Visual Fix — Dark Mode Hover Contrast & KPI Card Containment', () => {
    test('Dark Mode hover surfaces stay dark with readable contrast, and large YER KPI amounts stay strictly inside cards', async ({ page }) => {
        test.setTimeout(120000);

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

        await page.setViewportSize({ width: 1440, height: 900 });
        await loginAs(page, 'owner@demo.local', /\/dashboard/);
        await page.waitForLoadState('networkidle');
        const wasDarkInitially = await page.locator('html').evaluate((el) => el.classList.contains('dark'));
        await ensureDarkMode(page);

        try {
            // Check Dashboard KPI bounds in Dark Mode
            const dashBounds = await checkKpiCardsBounds(page, 'main');
            expect(dashBounds.count).toBeGreaterThanOrEqual(4);
            expect(dashBounds.failures).toEqual([]);

            // 1. /onboarding inactive step button 02
            await page.goto('/onboarding');
            await page.waitForLoadState('networkidle');
            const onboardingHover = await measureHoverColors(page.getByTestId('onboarding-step-btn-2'));
            expect(onboardingHover.bgLum, JSON.stringify(onboardingHover)).toBeLessThan(0.15);
            expect(onboardingHover.contrastRatio, JSON.stringify(onboardingHover)).toBeGreaterThanOrEqual(4.5);

            // 2. /billing secondary onboarding button
            await page.goto('/billing');
            await page.waitForLoadState('networkidle');
            const billingHover = await measureHoverColors(page.locator('main a[href$="/onboarding"]').first());
            expect(billingHover.bgLum, JSON.stringify(billingHover)).toBeLessThan(0.15);
            expect(billingHover.contrastRatio, JSON.stringify(billingHover)).toBeGreaterThanOrEqual(4.5);

            // 3. /alerts mark-all-read button & inactive rules tab
            await page.goto('/alerts');
            await page.waitForLoadState('networkidle');
            const alertsMarkReadHover = await measureHoverColors(page.getByTestId('mark-all-read-btn'));
            expect(alertsMarkReadHover.bgLum, JSON.stringify(alertsMarkReadHover)).toBeLessThan(0.15);
            expect(alertsMarkReadHover.contrastRatio, JSON.stringify(alertsMarkReadHover)).toBeGreaterThanOrEqual(4.5);

            const alertsRulesTabHover = await measureHoverColors(page.getByTestId('tab-alerts-rules'));
            expect(alertsRulesTabHover.bgLum, JSON.stringify(alertsRulesTabHover)).toBeLessThan(0.15);
            expect(alertsRulesTabHover.contrastRatio, JSON.stringify(alertsRulesTabHover)).toBeGreaterThanOrEqual(4.5);

            // 4. /integrations inactive tab ("اكتشاف الحقول والربط")
            await page.goto('/integrations');
            await page.waitForLoadState('networkidle');
            const integrationsTabHover = await measureHoverColors(page.getByTestId('tab-mappings'));
            expect(integrationsTabHover.bgLum, JSON.stringify(integrationsTabHover)).toBeLessThan(0.15);
            expect(integrationsTabHover.contrastRatio, JSON.stringify(integrationsTabHover)).toBeGreaterThanOrEqual(4.5);

            // 5. /inventory inactive filter pill ("منخفض / نافذ") & row adjust button ("تسوية مخزون")
            await page.goto('/inventory');
            await page.waitForLoadState('networkidle');
            const inventoryFilterHover = await measureHoverColors(page.getByTestId('stock-filter-low'));
            expect(inventoryFilterHover.bgLum, JSON.stringify(inventoryFilterHover)).toBeLessThan(0.15);
            expect(inventoryFilterHover.contrastRatio, JSON.stringify(inventoryFilterHover)).toBeGreaterThanOrEqual(4.5);

            const inventoryAdjustBtn = page.locator('[data-testid^="adjust-btn-"]').first();
            const inventoryAdjustHover = await measureHoverColors(inventoryAdjustBtn);
            expect(inventoryAdjustHover.bgLum, JSON.stringify(inventoryAdjustHover)).toBeLessThan(0.15);
            expect(inventoryAdjustHover.contrastRatio, JSON.stringify(inventoryAdjustHover)).toBeGreaterThanOrEqual(4.5);

            // 6. /orders KPI cards containment (live data + large multi-million YER stress check at 1440px and 1024px)
            await page.goto('/orders');
            await page.waitForLoadState('networkidle');
            const ordersLiveBounds = await checkKpiCardsBounds(page, '[data-testid="orders-kpi-grid"]');
            expect(ordersLiveBounds.count).toBe(6);
            expect(ordersLiveBounds.failures).toEqual([]);

            // Simulate 20,681,000.00 YER amounts in DOM (zero DB mutation) across all 6 cards
            await page.evaluate(() => {
                const sample = ['20,681,000.00', '518,000.00', '0.00', '20,163,000.00', '18,027,000.00', '2,136,000.00'];
                const cards = document.querySelectorAll('[data-testid="orders-kpi-grid"] article');
                cards.forEach((card, i) => {
                    const numEl = card.querySelector('[data-kpi-value] p');
                    if (numEl) numEl.textContent = sample[i] ?? '20,681,000.00';
                });
            });
            const ordersLargeBoundsDesktop = await checkKpiCardsBounds(page, '[data-testid="orders-kpi-grid"]');
            expect(ordersLargeBoundsDesktop.failures).toEqual([]);

            await page.setViewportSize({ width: 1024, height: 800 });
            await page.waitForTimeout(150);
            const ordersLargeBoundsLg = await checkKpiCardsBounds(page, '[data-testid="orders-kpi-grid"]');
            expect(ordersLargeBoundsLg.failures).toEqual([]);

            // 7. /financials KPI cards containment
            await page.setViewportSize({ width: 1440, height: 900 });
            await page.goto('/financials');
            await page.waitForLoadState('networkidle');
            const financialsBounds = await checkKpiCardsBounds(page, '[data-testid="financials-metrics-grid"]');
            expect(financialsBounds.count).toBe(10);
            expect(financialsBounds.failures).toEqual([]);

            const cspViolations = await page.evaluate(() => window.__cspViolations || []);
            expect(cspViolations).toEqual([]);
            expect(consoleErrors).toEqual([]);
            expect(pageErrors).toEqual([]);
        } finally {
            if (!wasDarkInitially) {
                const currentlyDark = await page.locator('html').evaluate((el) => el.classList.contains('dark'));
                if (currentlyDark) {
                    await page.getByTestId('theme-toggle').click();
                    await page.waitForLoadState('networkidle');
                }
            }
        }
    });
});
