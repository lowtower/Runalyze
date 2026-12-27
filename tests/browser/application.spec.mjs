import { expect, test } from '@playwright/test';
import { DateTime } from 'luxon';

const activityFile = 'tests/testfiles/fit/Fenix-2.fit';
const today = DateTime.now().setZone('UTC').toISODate();

const signIn = async (page, password = process.env.RUNALYZE_PASSWORD) => {
    await page.goto('/en/login');
    await page.getByLabel('Username').fill(process.env.RUNALYZE_USERNAME);
    await page.getByLabel('Password').fill(password);
    await page.getByRole('button', { name: 'Login' }).click();
};

test.describe.configure({ mode: 'serial' });

test.beforeEach(async ({ page, baseURL }) => {
    // Map tiles come from other servers.
    await page.route((url) => url.origin !== new URL(baseURL).origin, (route) => route.fulfill({ body: '' }));

    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
    page.errors = errors;
});

test.afterEach(async ({ page }) => {
    expect(page.errors).toEqual([]);
});

test('rejects a wrong password', async ({ page }) => {
    await signIn(page, 'wrong-password');

    await expect(page.getByText('Invalid credentials.')).toBeVisible();
});

test('imports an activity file', async ({ page }) => {
    await signIn(page);
    await page.locator('#headline .fa-plus').hover();
    await page.locator('#headline a[href$="/activity/upload"]').click();
    await page.locator('input[type=file]').setInputFiles(activityFile);

    await expect(page.locator('#activity_time_time')).toHaveValue('15:19:47');
    await page.locator('#activity_time_date').fill(today);
    await page.getByLabel('Title').fill('Imported run');
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    await expect(page.locator('#data-browser')).toContainText('Imported run');
});

test('shows and edits the activity', async ({ page }) => {
    await signIn(page);
    await page.locator('#data-browser').getByText('Imported run').click();
    await expect(page.locator('#statistics-inner svg').first()).toBeVisible();

    await page.locator('#statistics-inner .fa-wrench').hover();
    await page.getByRole('link', { name: 'Edit activity' }).click();
    await page.getByLabel('Title').fill('Edited run');
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    await expect(page.locator('#data-browser')).toContainText('Edited run');
    await expect(page.locator('#data-browser')).not.toContainText('Imported run');
});

test('creates a backup in the background', async ({ page }) => {
    await signIn(page);
    await page.goto('/my/tools/backup');
    await page.getByRole('button', { name: 'Create backup' }).click();
    await expect(page.getByText('Your backup job has been created')).toBeVisible();

    const backup = page.getByRole('link', { name: '.json.gz' });
    await expect(async () => {
        await page.goto('/my/tools/backup');
        await expect(backup).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 60_000 });

    const download = page.waitForEvent('download');
    await backup.click();
    expect((await download).suggestedFilename()).toMatch(/\.json\.gz$/);
});
