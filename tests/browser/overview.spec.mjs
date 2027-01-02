import AxeBuilder from '@axe-core/playwright';
import { expect, signIn, test, waitForApplication } from './support.mjs';

const panel = (page, name) => page.locator('#panels > .panel').filter({ has: page.getByRole('button', { name, exact: true }) });
const panelNames = (page) => page.locator('#panels [data-runalyze-panel-action="toggle"]').allTextContents().then((names) => names.map((name) => name.trim()));

const answerOf = async (page, address) => {
    const response = await page.waitForResponse(response => response.url().includes(address) && response.ok());
    expect(response.request().resourceType()).toBe('fetch');
    expect(response.request().headers()['x-requested-with']).toBe('XMLHttpRequest');
    if (response.request().method() === 'POST') {
        expect(new URLSearchParams(response.request().postData()).get('_token')).toBeTruthy();
    }
    return response;
};

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
});

test('the panels are accessible', async ({ page }) => {
    const { violations } = await new AxeBuilder({ page }).include('#panels').analyze();

    expect(violations).toEqual([]);
});

test('a panel stays collapsed after a reload', async ({ page }) => {
    const toggle = panel(page, 'Sports').getByRole('button', { name: 'Sports', exact: true });
    const content = panel(page, 'Sports').locator('.panel-content');
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');

    await Promise.all([answerOf(page, '/plugin/toggle/'), toggle.press('Enter')]);
    await expect(content).toBeHidden();
    await page.reload();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(content).toBeHidden();

    await Promise.all([answerOf(page, '/plugin/toggle/'), toggle.click()]);
    await expect(content).toBeVisible();
});

test('the order of the panels can be changed with the keyboard', async ({ page }) => {
    const [first, second, ...others] = await panelNames(page);
    const menu = panel(page, first).locator('details[data-runalyze-menu] > summary');

    await menu.press('Enter');
    await Promise.all([answerOf(page, '/down'), page.getByRole('button', { name: 'Move down' }).press('Enter')]);
    await expect.poll(() => panelNames(page)).toEqual([second, first, ...others]);
    await expect(menu).toBeFocused();
    await page.reload();
    expect(await panelNames(page)).toEqual([second, first, ...others]);

    await menu.click();
    await Promise.all([answerOf(page, '/up'), page.getByRole('button', { name: 'Move up' }).click()]);
    await expect.poll(() => panelNames(page)).toEqual([first, second, ...others]);
    await expect(menu).toBeFocused();
});

test('panel refresh keeps native actions working after replacement', async ({ page }) => {
    await waitForApplication(page);
    await page.evaluate(() => {
        if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime still loaded');
    });
    const sports = panel(page, 'Sports');
    const toggle = sports.getByRole('button', { name: 'Sports', exact: true });
    const oldToggle = await toggle.elementHandle();
    const menu = sports.locator('details[data-runalyze-menu] > summary');

    await menu.press('Enter');
    const panelId = (await sports.getAttribute('id')).slice('panel-'.length);
    await Promise.all([answerOf(page, '/plugin/' + panelId), page.getByRole('button', { name: 'Update', exact: true }).press('Enter')]);
    await expect.poll(() => oldToggle.evaluate(element => element.isConnected)).toBe(false);
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');

    await Promise.all([answerOf(page, '/plugin/toggle/'), toggle.press('Enter')]);
    await expect(sports.locator('.panel-content')).toBeHidden();
    await Promise.all([answerOf(page, '/plugin/toggle/'), toggle.press('Enter')]);
    await expect(sports.locator('.panel-content')).toBeVisible();
});

test('the sports panel switches between the periods', async ({ page }) => {
    const sports = panel(page, 'Sports');
    await expect(sports.locator('#sports_1')).toBeVisible();

    await sports.getByRole('button', { name: 'Total' }).click();

    await expect(sports.locator('#sports_3')).toBeVisible();
    await expect(sports.locator('#sports_1')).toBeHidden();
});

test('the panels fit on a small screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await panel(page, 'Calculations').locator('details[data-runalyze-menu] > summary').click();
    await page.getByRole('link', { name: 'Show shape' }).click();
    await expect(page).toHaveURL(/\/plugin\/rechenspiele\/shape/);
    await waitForApplication(page);
    await expect(page.locator('#main')).toContainText(/shape/i);
    await expect(page.locator('#overlay')).toBeHidden();
});

test('the week is accessible', async ({ page }) => {
    const { violations } = await new AxeBuilder({ page }).include('#data-browser').analyze();

    expect(violations).toEqual([]);
});

test('the week changes without reloading the page and stays selected', async ({ page }) => {
    await waitForApplication(page);
    await page.evaluate(() => {
        if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime still loaded');
    });
    const heading = page.locator('#data-browser h1');
    await expect(heading).toHaveText('This week');

    await page.getByRole('link', { name: 'Previous week' }).press('Enter');
    await expect(heading).toHaveText(/^Week \d+$/);
    const week = await heading.textContent();

    await page.locator('#refreshDataBrowser').evaluate(link => link.click());
    await page.waitForLoadState('networkidle');
    await expect(heading).toHaveText(week);

    await page.getByRole('link', { name: 'This week' }).click();
    await expect(heading).toHaveText('This week');
});

test('an activity opens below the week', async ({ page }) => {
    await waitForApplication(page);
    await page.evaluate(() => {
        if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime still loaded');
    });
    const activity = page.locator('#data-browser tr.training a').first();
    const title = await activity.textContent();

    const url = await activity.getAttribute('href');
    await Promise.all([answerOf(page, url), activity.click()]);

    await expect(page.locator('#statistics-inner h1').first()).toContainText(title);
    expect(new URL(page.url()).pathname).toBe('/dashboard');
});

test('the whole area of each activity is its link', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 3000 });
    await waitForApplication(page);
    const activities = page.getByRole('list', { name: 'Days of the week' }).getByRole('link');
    await expect(activities).not.toHaveCount(0);

    for (const activity of await activities.all()) {
        const isOnlyOneOfTheDay = await activity.evaluate((link) => link.closest('li').querySelectorAll('a').length === 1);
        const area = isOnlyOneOfTheDay ? activity.locator('xpath=ancestor::li') : activity;

        expect(await area.evaluate((element) => {
            const { left, right, top, bottom } = element.getBoundingClientRect();
            const points = [[left + 6, top + 6], [right - 6, top + 6], [(left + right) / 2, (top + bottom) / 2], [left + 6, bottom - 6], [right - 6, bottom - 6]];

            return [...new Set(points.map(([x, y]) => document.elementFromPoint(x, y).closest('a')?.href))];
        })).toEqual([await activity.evaluate((link) => link.href)]);
    }
});

test('the week fits on a small phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await expect(page.getByRole('list', { name: 'Days of the week' }).getByRole('listitem')).toHaveCount(7);
});

test('a month opens its calendar', async ({ page }) => {
    await page.getByRole('list', { name: 'Distance per month' }).getByRole('link').first().click();

    await expect(page).toHaveURL(/\/calendar\?start=\d+&end=\d+$/);
});

test('the panels are beside the week on wide screens and below it on small ones', async ({ page }) => {
    const top = (selector) => page.locator(selector).first().evaluate((element) => element.getBoundingClientRect().top);

    await page.setViewportSize({ width: 1440, height: 900 });
    expect(await top('#main')).toBe(await top('#headline'));
    expect(await top('#panels')).toBe(await top('#main section'));

    await page.setViewportSize({ width: 390, height: 844 });
    expect(await top('#panels')).toBeGreaterThan(await top('#main'));
});
