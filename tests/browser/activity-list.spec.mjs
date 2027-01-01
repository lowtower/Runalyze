import AxeBuilder from '@axe-core/playwright';
import { expect, signIn, test, waitForApplication } from './support.mjs';

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
});

test('the columns are chosen and ordered above the list', async ({ page }) => {
    await page.goto('/activities');
    await waitForApplication(page);
    const headings = page.locator('#data-browser thead th');
    const menu = page.locator('[data-column-menu]');
    const save = async name => {
        const saved = page.waitForResponse(response => new URL(response.url()).pathname === '/settings/dataset/columns');
        await menu.getByRole('button', { name, exact: true }).click();
        expect((await saved).status()).toBe(303);
        await expect(menu).not.toHaveAttribute('open', '');
        await waitForApplication(page);
    };

    await menu.locator('summary').click();
    await save('Restore defaults');
    await expect(headings.filter({ hasText: 'TRIMP' })).toHaveCount(1);

    await menu.locator('summary').click();
    await menu.getByRole('checkbox', { name: 'TRIMP', exact: true }).uncheck();
    await menu.getByRole('button', { name: 'Move up: Duration', exact: true }).click();
    await save('Save');
    await expect(headings.filter({ hasText: 'TRIMP' })).toHaveCount(0);
    const labels = (await headings.allTextContents()).map(label => label.trim());
    expect(labels.indexOf('Duration')).toBeLessThan(labels.indexOf('Distance'));

    await menu.locator('summary').click();
    await save('Restore defaults');
    await expect(headings.filter({ hasText: 'TRIMP' })).toHaveCount(1);
});

test('the list never needs to be scrolled sideways', async ({ page }) => {
    await page.goto('/activities');

    for (const width of [320, 390, 700, 1000, 1280, 1600]) {
        await page.setViewportSize({ width, height: 800 });
        const overflow = await page.locator('#data-browser table').evaluate(table => table.scrollWidth - table.parentElement.clientWidth);
        expect(overflow, `at ${width} pixels`).toBeLessThanOrEqual(0);

        const menu = page.locator('[data-column-menu]');
        await menu.locator('summary').click();
        expect(await page.evaluate(() => document.documentElement.scrollWidth), `menu at ${width} pixels`).toBe(width);
        await menu.locator('summary').click();
    }
});

test('the lists of activities are accessible', async ({ page }) => {
    for (const address of ['/activities', '/calendar']) {
        await page.goto(address);
        await waitForApplication(page);
        await page.locator('[data-column-menu] > summary').click();
        const { violations } = await new AxeBuilder({ page }).include('#data-browser').analyze();
        expect(violations, address).toEqual([]);
    }
});
