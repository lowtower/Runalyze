import { expect, signIn, test } from './support.mjs';

const expectPageToFit = async (page) => {
    await page.evaluate(async () => { await document.fonts.ready; });
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBe(0);
};

for (const locale of ['de', 'fr']) {
    test(`the login form fits a phone (${locale})`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`/${locale}/login`);

        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        await expect(page.locator('#username')).toBeVisible();
        await expect(page.locator('#password')).toBeVisible();
        await expectPageToFit(page);
        const submit = page.locator('#login-window input[type=submit]');
        await submit.scrollIntoViewIfNeeded();
        await expect(submit).toBeInViewport({ ratio: 1 });
    });
}

test.describe('public pages without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('signs in with a native form', async ({ page }) => {
        await signIn(page);
        await expect(page).toHaveURL(/\/dashboard$/);
    });

    test('opens the recovery form from the login page', async ({ page }) => {
        await page.goto('/en/login');
        await page.locator('#login-window a[href$="/account/recover"]').click();
        await expect(page.locator('#login-window form input[name$="[username]"]')).toBeVisible();
    });
});

test('keyboard language selection keeps the recovery flow in the chosen locale', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/en/login');
    await page.locator('header summary').press('Enter');
    const german = page.locator('header a[hreflang="de"]');
    await expect(german).toBeVisible();
    await expectPageToFit(page);
    await german.press('Enter');
    await expect(page).toHaveURL(/\/de\/login$/);
    await expect(german).toHaveAttribute('aria-current', 'true');
    await page.locator('#login-window a[href$="/account/recover"]').click();
    await expect(page).toHaveURL(/\/de\/account\/recover$/);
    await expect(page.locator('#login-window form input[name$="[username]"]')).toBeVisible();

    for (const width of [320, 768, 1280]) {
        await page.setViewportSize({ width, height: 720 });
        await expectPageToFit(page);
    }
});

test('the dashboard reflows at tablet widths and half a desktop viewport', async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
    const panels = page.locator('#panels');
    const quickNavigation = page.getByRole('navigation', { name: 'Quick navigation' });

    // A 1280 by 800 viewport at 200% browser zoom has 640 by 400 CSS pixels.
    for (const [width, height] of [[1024, 768], [768, 1024], [640, 400]]) {
        await test.step(`${width} by ${height}`, async () => {
            await page.setViewportSize({ width, height });
            await expect(quickNavigation).toBeVisible();
            await expect(page.locator('#navigation')).toBeHidden();
            await expect(panels).toHaveCSS('column-count', width >= 768 ? '2' : 'auto');
            await expectPageToFit(page);
            const main = await page.locator('#main').boundingBox();
            expect((await panels.boundingBox()).y).toBeGreaterThanOrEqual(main.y + main.height - 1);
            await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
            const bottom = await panels.evaluate(element => element.getBoundingClientRect().bottom);
            expect(bottom).toBeLessThanOrEqual((await quickNavigation.boundingBox()).y + 1);
        });
    }
});

test.describe('touch navigation', () => {
    test.use({ hasTouch: true, viewport: { width: 390, height: 844 } });

    test('the activity list can be refreshed without hover', async ({ page }) => {
        await signIn(page);
        await page.waitForURL('**/dashboard');
        await page.goto('/activities');
        await page.waitForFunction(() => window.Runalyze?.isReady());
        const refresh = page.locator('#refreshDataBrowser');
        await expect(refresh).toHaveAccessibleName('Reload current datasheet');
        expect(await refresh.evaluate(element => {
            for (let node = element; node; node = node.parentElement) {
                if (getComputedStyle(node).opacity === '0') {
                    return false;
                }
            }

            return true;
        })).toBe(true);
        const box = await refresh.boundingBox();
        expect(Math.min(box.width, box.height)).toBeGreaterThanOrEqual(44);
        const response = page.waitForResponse(result => new URL(result.url()).pathname === '/activities/list');
        await refresh.tap();
        expect((await response).ok()).toBe(true);
        await expect(page).toHaveURL(/\/activities$/);
    });
});
