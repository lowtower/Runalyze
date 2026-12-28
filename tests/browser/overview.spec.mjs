import AxeBuilder from '@axe-core/playwright';
import { expect, signIn, test } from './support.mjs';

const panel = (page, name) => page.locator('#panels > .panel').filter({ has: page.getByRole('button', { name, exact: true }) });
const panelNames = (page) => page.locator('#panels [data-runalyze-panel-action="toggle"]').allTextContents().then((names) => names.map((name) => name.trim()));

const answerOf = (page, address) => page.waitForResponse((response) => response.url().includes(address) && response.ok());

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.locator('#panels > .panel').first().waitFor();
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
    const menu = panel(page, first).getByRole('button', { name: `Menu: ${first}` });

    await menu.press('Enter');
    await Promise.all([answerOf(page, '/down'), page.getByRole('button', { name: 'Move down' }).press('Enter')]);
    await expect(menu).toBeFocused();
    expect(await panelNames(page)).toEqual([second, first, ...others]);
    await page.reload();
    expect(await panelNames(page)).toEqual([second, first, ...others]);

    await menu.click();
    await Promise.all([answerOf(page, '/up'), page.getByRole('button', { name: 'Move up' }).click()]);
    await expect(menu).toBeFocused();
    expect(await panelNames(page)).toEqual([first, second, ...others]);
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
    await panel(page, 'Calculations').getByRole('button', { name: 'Menu: Calculations' }).click();
    await page.getByRole('link', { name: 'Show shape' }).click();
    await expect(page.locator('#ajax')).toContainText(/shape/i);
});
