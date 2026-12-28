import AxeBuilder from '@axe-core/playwright';
import { expect, signIn, test } from './support.mjs';

const showLatestActivity = async (page) => {
    const link = page.locator('#data-browser tr.training a').first();
    const title = await link.textContent();
    await page.goto(await link.evaluate((element) => element.href));

    return title;
};

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
});

test('an activity is accessible', async ({ page }) => {
    await showLatestActivity(page);

    const { violations } = await new AxeBuilder({ page }).include('article').exclude('.leaflet-container').analyze();

    expect(violations).toEqual([]);
});

test('the title is in the row of the page header on wide screens', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const title = await showLatestActivity(page);

    await expect(page.locator('article h1')).toContainText(title);
    const bottom = (selector) => page.locator(selector).evaluate((element) => element.getBoundingClientRect().bottom);
    expect(await bottom('article h1')).toBeLessThan(await bottom('#headline'));
});

test('an activity fits on a small phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    await showLatestActivity(page);

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByRole('link', { name: 'Edit activity' })).toBeInViewport();
});

test('the tabs of a section can be used with the keyboard', async ({ page }) => {
    await showLatestActivity(page);
    const notes = page.locator('#training-view-tabbed-misc-notes');
    const details = page.locator('#training-view-tabbed-misc-fitdetails');
    await expect(page.getByRole('link', { name: 'Additional notes' })).toHaveAttribute('aria-current', 'true');
    await expect(details).toBeHidden();

    await page.getByRole('link', { name: 'FIT details' }).press('Enter');

    await expect(details).toBeVisible();
    await expect(notes).toBeHidden();
    await expect(page.getByRole('link', { name: 'FIT details' })).toHaveAttribute('aria-current', 'true');
});

test('the privacy of an activity changes without leaving the page', async ({ page }) => {
    await showLatestActivity(page);
    const address = page.url();
    const edit = page.getByRole('button', { name: 'Edit', exact: true });
    const privacy = page.getByRole('button', { name: /^Make (public|private)$/ });
    await edit.click();
    const before = (await privacy.textContent()).trim();

    await Promise.all([page.waitForEvent('load'), privacy.click()]);

    expect(page.url()).toBe(address);
    await edit.click();
    await expect(privacy).not.toHaveText(before);
    await Promise.all([page.waitForEvent('load'), privacy.click()]);
});

test.describe('with a touchscreen', () => {
    test.use({ hasTouch: true });

    test('a tap on a chart shows the values', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 800 });
        await showLatestActivity(page);
        const chart = page.locator('.runalyze-chart:has(canvas)').first();
        await chart.scrollIntoViewIfNeeded();
        const before = await chart.screenshot();

        await chart.tap();

        await expect(async () => {
            expect((await chart.screenshot()).equals(before)).toBe(false);
        }).toPass({ timeout: 5000 });
    });
});
