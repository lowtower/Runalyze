import AxeBuilder from '@axe-core/playwright';
import { fileURLToPath } from 'node:url';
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

test('several uploaded files are listed for the import', async ({ page }) => {
    await page.goto('/activity/upload');
    await page.locator('#file-upload input').setInputFiles(['FR265-with-self-evaluation.fit', 'FR630-with-lth.fit'].map(
        name => fileURLToPath(new URL(`../testfiles/fit/${name}`, import.meta.url))
    ));

    await expect(page.getByRole('heading', { name: 'Choose activities' })).toBeVisible();
    await expect(page.locator('#multi-import-table tbody').getByRole('checkbox')).toHaveCount(2);

    const { violations } = await new AxeBuilder({ page }).include('#ajax').analyze();
    expect(violations).toEqual([]);
});

for (const [device, width, isListOpen] of [['phones', 390, false], ['wide screens', 1280, true]]) {
    test(`the list of the multi editor does not cover the form on ${device}`, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/activity/multi-editor');
        const list = page.locator('#ajax-navigation');
        const form = page.locator('#activity');
        await expect(form).toBeVisible();
        await expect(list.getByRole('list')).toBeVisible({ visible: isListOpen });

        const [listBox, formBox] = [await list.boundingBox(), await form.boundingBox()];
        expect(listBox.x + listBox.width <= formBox.x || listBox.y + listBox.height <= formBox.y).toBe(true);

        const { violations } = await new AxeBuilder({ page }).include('#ajax-outer').analyze();
        expect(violations).toEqual([]);
    });
}

test('the general settings can be saved', async ({ page }) => {
    await page.goto('/settings?key=config_tab_general');
    await page.getByRole('button', { name: 'Activity form', exact: true }).click();
    await expect(page.getByLabel('Heart rate unit')).toBeHidden();
    await expect(page.getByRole('checkbox', { name: 'Calculate energy' })).toBeVisible();

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The settings have been saved.')).toBeVisible();
});

test('a wrong password is rejected when changing the mail address', async ({ page }) => {
    await page.goto('/settings/account');
    await page.getByRole('link', { name: 'Change your mail address' }).click();
    await page.getByLabel('Enter your current password').fill('wrong password');
    await page.getByLabel('Mail', { exact: true }).fill('new-address@example.org');
    await page.getByRole('button', { name: 'Change', exact: true }).click();

    await expect(page.getByLabel('Enter your current password')).toHaveAccessibleDescription('Please enter your current password');

    await page.getByRole('link', { name: 'Account settings' }).last().click();
    await expect(page.getByRole('heading', { name: 'Account settings' })).toBeVisible();
});

test('the options of the public athlete page only show up when it is enabled', async ({ page }) => {
    await page.goto('/settings/privacy');
    const option = page.getByRole('checkbox', { name: 'Show private activities in list' });

    await page.getByRole('checkbox', { name: 'Enable public athlete page' }).check();
    await expect(option).toBeVisible();
    await page.getByRole('checkbox', { name: 'Enable public athlete page' }).uncheck();
    await expect(option).toBeHidden();
});

for (const path of ['/settings?key=config_tab_general', '/settings/account', '/settings/password', '/settings/account/delete', '/settings/privacy', '/settings/api-tokens', '/settings/two-factor']) {
    test(`${path} fits on a small screen`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 640 });
        await page.goto(path);
        const content = page.locator('.ui:has(> header h1)').last();
        await expect(content).toBeVisible();
        await content.locator('fieldset.collapsed').evaluateAll(sections => sections.forEach(section => section.classList.remove('collapsed')));

        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
        const { violations } = await new AxeBuilder({ page }).include('.ui:has(> header h1)').analyze();
        expect(violations).toEqual([]);
    });
}
