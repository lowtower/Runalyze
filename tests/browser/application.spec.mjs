import { DateTime } from 'luxon';
import { editedRunTitle, expect, signIn, test, waitForApplication } from './support.mjs';

const activityFile = 'tests/testfiles/fit/Fenix-2.fit';
const today = DateTime.now().setZone('UTC').toISODate();

test.describe.configure({ mode: 'serial' });

test('rejects a wrong password', async ({ page }) => {
    await signIn(page, 'wrong-password');

    await expect(page.getByText('Invalid credentials.')).toBeVisible();
});

test('imports an activity file', async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
    await waitForApplication(page);
    await page.locator('#headline a[href$="/activity/upload"]').click();
    await expect(page).toHaveURL(/\/activity\/upload$/);
    await waitForApplication(page);
    await page.locator('#main input[type=file]').setInputFiles(activityFile);
    await page.waitForURL(url => url.pathname.endsWith('/activity/upload') && url.searchParams.has('file'));
    await waitForApplication(page);
    await expect(page.locator('#main #activity_time_time')).toHaveValue('15:19:47');
    await page.locator('#activity_time_date').fill(today);
    await page.getByLabel('Title').fill('Imported run');
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    await page.waitForURL('**/dashboard');
    await waitForApplication(page);
    await expect(page.locator('#data-browser')).toContainText('Imported run');
});

test('shows and edits the activity', async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
    await waitForApplication(page);
    await page.locator('#data-browser tr.training').getByText('Imported run').click();
    await expect(page.locator('#statistics-inner h1')).toBeVisible();
    await expect(page.locator('#statistics-inner .runalyze-chart-frame canvas').first()).toBeVisible();

    await page.locator('#statistics-inner').getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('link', { name: 'Edit activity' }).click();
    await page.waitForURL(/\/activity\/\d+\/edit$/);
    await waitForApplication(page);
    await expect(page.locator('#main #activity')).toBeVisible();
    await page.getByLabel('Title').fill(editedRunTitle);
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    await expect(page.getByText('Changes have been saved.')).toBeVisible();
    await waitForApplication(page);
    await page.goto('/dashboard');
    await waitForApplication(page);
    await expect(page.locator('#data-browser')).toContainText(editedRunTitle);
    await expect(page.locator('#data-browser')).not.toContainText('Imported run');
});

test('creates a backup in the background', async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
    await waitForApplication(page);
    await page.goto('/tools/backup');
    await waitForApplication(page);
    await page.getByRole('button', { name: 'Create backup' }).click();
    await expect(page.getByText('Your backup job has been created')).toBeVisible();

    const backup = page.getByRole('link', { name: '.json.gz' });
    await expect(async () => {
        await page.goto('/tools/backup');
        await waitForApplication(page);
        await expect(backup).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 60_000 });

    const download = page.waitForEvent('download');
    await backup.click();
    expect((await download).suggestedFilename()).toMatch(/\.json\.gz$/);
});
