import AxeBuilder from '@axe-core/playwright';
import { expect, signIn, test } from './support.mjs';

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
});

test('a new tag can be added and removed with the keyboard', async ({ page }) => {
    await page.goto('/activity/new');
    const tags = page.locator('#activity_tag');
    const input = page.getByRole('combobox', { name: 'Assigned tags' });
    await input.fill('Hill <repeats>');

    await expect(page.locator('.ts-dropdown').getByRole('option')).toHaveText(['Add a tag: Hill <repeats>']);
    await input.press('Enter');
    await expect(tags).toHaveValues(['Hill <repeats>']);

    await input.press('Backspace');
    await expect(tags).toHaveValues([]);
});

test('all sports of the search can be selected at once', async ({ page }) => {
    await page.goto('/my/search');
    const sports = page.locator('#sportid');
    const names = await sports.locator('option').allTextContents();
    const selected = page.locator('#sportid + .ts-wrapper .item');

    await page.getByRole('button', { name: 'none', exact: true }).click();
    await expect(selected).toHaveCount(0);

    await page.getByRole('button', { name: 'all', exact: true }).click();
    await expect(selected).toHaveCount(names.length);
});

test('an activity with a new lap can be saved', async ({ page }) => {
    await page.goto('/activity/new');
    await page.getByLabel('Duration', { exact: true }).first().fill('30:00');
    await page.getByRole('button', { name: 'add new lap' }).click();
    await page.getByRole('combobox', { name: 'Intensity' }).selectOption('Rest');

    const { violations } = await new AxeBuilder({ page }).include('#ajax').analyze();
    expect(violations).toEqual([]);

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The activity has been successfully created.')).toBeVisible();
});
