import AxeBuilder from '@axe-core/playwright';
import { fileURLToPath } from 'node:url';
import { editedRunTitle, expect, requestFixtureFragment, signIn, test, waitForApplication, waitForForm } from './support.mjs';

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await waitForApplication(page);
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
    await page.goto('/search');
    await waitForApplication(page);
    await expect(page.locator('#main #search')).toBeVisible();
    const sports = page.locator('#sportid');
    const names = await sports.locator('option').allTextContents();
    const selected = page.locator('#sportid + .ts-wrapper .item');

    await page.getByRole('button', { name: 'none', exact: true }).click();
    await expect(selected).toHaveCount(0);

    await page.getByRole('button', { name: 'all', exact: true }).click();
    await expect(selected).toHaveCount(names.length);
});

test('search opens as a page and preserves its filters after submitting', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.locator('#headline').getByRole('link', { name: 'Search', exact: true }).click();
    await expect(page).toHaveURL(/\/search$/);
    await waitForApplication(page);
    const form = page.locator('#main #search');
    await expect(form).toBeVisible();
    await expect(page.locator('#panels > .panel').first()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    const [mainBox, panelsBox] = await Promise.all([page.locator('#main').boundingBox(), page.locator('#panels').boundingBox()]);
    expect(panelsBox.y).toBeGreaterThanOrEqual(mainBox.y + mainBox.height - 1);
    await form.locator('input[name="title"]').fill('Nonexistent activity for search test');
    await form.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.locator('#main #searchResult')).toContainText('Found 0 activities');
    await expect(form.locator('input[name="title"]')).toHaveValue('Nonexistent activity for search test');
    await waitForApplication(page);
    await expect(page.locator('#overlay')).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
});

test('search results fit on phones and their menu opens with the keyboard', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/search');
    await waitForApplication(page);
    await page.locator('#search').getByRole('button', { name: 'Search', exact: true }).click();
    const result = page.locator('#searchResult [data-activity-result]').first();
    await expect(result).toBeVisible();
    await waitForApplication(page);

    await expect(result.getByRole('cell', { name: /^Distance/ })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);

    const trigger = result.locator('details[data-runalyze-menu] > summary[aria-label="More"]');
    await trigger.press('Enter');
    await expect(result.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
    const { violations } = await new AxeBuilder({ page }).include('#main').analyze();
    expect(violations).toEqual([]);
    await page.keyboard.press('Escape');
    await expect(result.getByRole('link', { name: 'Edit', exact: true })).toBeHidden();
    await expect(trigger).toBeFocused();
});

test('search result actions preserve filters and confirm activity deletion', async ({ page }) => {
    await page.goto('/search');
    await waitForApplication(page);
    const form = page.locator('#main #search');
    await form.locator('input[name="title"]').fill(editedRunTitle);
    await form.getByRole('button', { name: 'Search', exact: true }).click();
    await waitForApplication(page);

    const row = page.locator('#searchResult [data-activity-result]').filter({ has: page.locator('[data-action="privacy"]') }).first();
    const id = await row.locator('[data-action="privacy"]').getAttribute('data-activityid');
    const result = page.locator('#searchResult [data-activity-result]').filter({ has: page.locator(`[data-activityid="${id}"]`) });
    const menu = result.locator('details[data-runalyze-menu] > summary[aria-label="More"]');
    const privacy = result.locator('[data-action="privacy"]');
    await menu.click();
    const before = (await privacy.textContent()).trim();
    const write = page.waitForRequest(request => request.method() === 'POST' && request.url().endsWith('/activity/' + id + '/privacy'));
    await Promise.all([page.waitForEvent('load'), privacy.click()]);
    const saved = await write;
    expect(saved.resourceType()).toBe('fetch');
    expect(saved.headers()['x-requested-with']).toBe('XMLHttpRequest');
    expect(new URLSearchParams(saved.postData()).get('_token')).toBeTruthy();
    await waitForApplication(page);
    await expect(form.locator('input[name="title"]')).toHaveValue(editedRunTitle);
    await expect(privacy).not.toHaveText(before);

    await menu.click();
    await Promise.all([page.waitForEvent('load'), privacy.click()]);
    await waitForApplication(page);
    await expect(privacy).toHaveText(before);

    const deletes = [];
    page.on('request', request => {
        if (request.method() === 'POST' && request.url().endsWith('/activity/' + id + '/delete')) {
            deletes.push(request);
        }
    });
    await menu.click();
    page.once('dialog', dialog => dialog.dismiss());
    await result.getByRole('button', { name: 'Delete activity' }).click();
    await expect(result).toBeVisible();
    expect(deletes).toEqual([]);
});

async function createActivityForDeletion(page, title) {
    await page.goto('/activity/new');
    await waitForApplication(page);
    await expect(page.locator('#activity_tag + .ts-wrapper')).toHaveCount(1);
    await page.locator('#activity_sport').selectOption({ label: 'Running' });
    await page.getByLabel('Title', { exact: true }).fill(title);
    await page.getByLabel('Duration', { exact: true }).first().fill('30:00');
    await page.locator('#activity_distance').fill('5');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The activity has been successfully created.')).toBeVisible();
    await waitForApplication(page);

    const row = page.locator('#data-browser tr.training').filter({ hasText: title });
    await expect(row).toHaveCount(1);
    return (await row.getAttribute('id')).replace('training_', '');
}

const expectDeletionFeedbackAboveHeading = async page => {
    const feedback = page.locator('[data-runalyze-activity-feedback] [role="status"]');
    const heading = page.locator('#data-browser-inner > header');
    await expect(feedback).toHaveText('Activity has been deleted.');
    await expect(heading).toBeVisible();
    await expect.poll(async () => {
        const [message, title] = await Promise.all([feedback.boundingBox(), heading.boundingBox()]);
        return Math.round(title.y - message.y - message.height);
    }).toBeGreaterThanOrEqual(0);
};

test('deleting another activity preserves the dashboard selection and uses native page deletion', async ({ page }) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 1440, height: 900 });
    const first = 'Keep selected for deletion ' + Date.now();
    const second = 'Delete from list ' + Date.now();
    const selected = await createActivityForDeletion(page, first);
    const removed = await createActivityForDeletion(page, second);
    await page.goto('/activities');
    await waitForApplication(page);
    await page.locator('#training_' + selected + ' a.training').first().click();
    await expect(page.locator('#statistics-inner')).toContainText(first);

    const row = page.locator('#training_' + removed);
    await row.locator('details:has([data-action="delete"]) > summary').click();
    page.once('dialog', dialog => dialog.accept());
    const deletion = page.waitForResponse(response => response.url().endsWith('/activity/' + removed + '/delete'));
    await row.locator('[data-action="delete"]').click();
    const response = await deletion;
    expect(response.status()).toBe(204);
    expect(response.request().resourceType()).toBe('fetch');
    expect(new URLSearchParams(response.request().postData()).get('_token')).toBeTruthy();
    await expect(page.locator('#training_' + removed)).toHaveCount(0);
    await expect(page.locator('#training_' + selected)).toHaveClass(/highlight/);
    await expect(page.locator('#statistics-inner')).toContainText(first);
    await expectDeletionFeedbackAboveHeading(page);
    await expect(page.locator('#overlay')).toBeHidden();

    await page.goto('/activity/' + selected);
    await waitForApplication(page);
    const toolbar = page.locator('#main');
    await toolbar.locator('details[data-runalyze-menu] > summary[aria-label="Edit"]').click();
    page.once('dialog', dialog => dialog.accept());
    const standalone = page.waitForRequest(request => request.method() === 'POST' && request.url().endsWith('/activity/' + selected + '/delete'));
    await toolbar.getByRole('button', { name: 'Delete activity' }).click();
    expect((await standalone).isNavigationRequest()).toBe(true);
    await expect(page).toHaveURL(/\/dashboard$/);
    await waitForApplication(page);
    await expect(page.getByText('Activity has been deleted.', { exact: true })).toBeVisible();
    await expect(page.locator('#training_' + selected)).toHaveCount(0);
});

test('deleting the selected activity clears dashboard details without an overlay', async ({ page }) => {
    test.setTimeout(90_000);
    await page.setViewportSize({ width: 1440, height: 900 });
    const title = 'Delete selected ' + Date.now();
    const id = await createActivityForDeletion(page, title);
    await page.goto('/calendar');
    await waitForApplication(page);
    await page.locator('#training_' + id + ' a.training').first().click();
    const statistics = page.locator('#statistics-inner');
    await expect(statistics).toContainText(title);
    await statistics.locator('details[data-runalyze-menu] > summary[aria-label="Edit"]').click();
    page.once('dialog', dialog => dialog.accept());
    const deletion = page.waitForResponse(response => response.url().endsWith('/activity/' + id + '/delete'));
    await statistics.getByRole('button', { name: 'Delete activity' }).click();
    expect((await deletion).status()).toBe(204);
    await expect(page.locator('#training_' + id)).toHaveCount(0);
    await expect(statistics.locator('em')).toHaveText('Select an activity to see its details.');
    await expectDeletionFeedbackAboveHeading(page);
    await page.setViewportSize({ width: 320, height: 640 });
    await expectDeletionFeedbackAboveHeading(page);
    await expect(page.locator('#overlay')).toBeHidden();
});

test('analysis forms submit in their tools page', async ({ page }) => {
    const trendRequests = [];
    page.on('request', request => {
        if (/\/build\/trend-[^/]+\.js$/.test(new URL(request.url()).pathname)) {
            trendRequests.push(request.url());
        }
    });
    for (const [path, form, result, resultKey] of [
        ['/tools/anova', '#anova-form', '#anova-plot', 'groups'],
        ['/tools/trend-analysis', '#trend-analysis-form', '#trend-analysis-plot', 'values'],
    ]) {
        await page.goto(path);
        await waitForApplication(page);
        expect(trendRequests).toHaveLength(0);
        const request = page.waitForResponse(response => response.url().endsWith(path) && response.request().method() === 'POST');
        await page.locator(form).getByRole('button', { name: 'Start analysis' }).click();
        const response = await request;
        expect(response.ok()).toBe(true);
        expect(await response.json()).toHaveProperty(resultKey);
        await expect(page.locator(result)).not.toHaveClass(/loading/);
        await expect(page.locator(result)).not.toBeEmpty();
        // The response creates a chart element before the lazy-loaded renderer mounts its canvas.
        // Wait for that chart to render before leaving the page.
        await page.locator(result).locator('[data-runalyze-chart]').first().scrollIntoViewIfNeeded();
        await expect(page.locator(result).locator('[data-runalyze-chart] canvas').first()).toBeVisible();
        await page.evaluate(async () => { await document.fonts.ready; });
        await expect(page.locator('#overlay')).toBeHidden();
        expect(trendRequests).toHaveLength(resultKey === 'values' ? 1 : 0);
    }
});

test('a period fills both dates of an analysis', async ({ page }) => {
    const year = String(new Date().getFullYear());
    await page.goto('/tools/trend-analysis');
    await waitForApplication(page);
    const periods = page.locator('#trend_analysis_dateSelect');
    await periods.evaluate((select, value) => select.add(new Option('Year', value)), `${year}-01-01/${year}-12-31`);
    await periods.selectOption({ label: 'Year' });
    await expect(page.locator('#trend_analysis_dateFrom')).toHaveValue(`${year}-01-01`);
    await expect(page.locator('#trend_analysis_dateTo')).toHaveValue(`${year}-12-31`);

    const types = page.locator('#trend_analysis_type');
    await expect(page.locator('#trend_analysis_sport + .ts-wrapper')).toHaveCount(1);
    await page.locator('[data-runalyze-select-none="trend_analysis_sport"]').click();
    await expect(types.locator('option:not(:disabled)')).toHaveCount(0);
    await expect(types).toHaveValues([]);
    await page.locator('#trend_analysis_sport + .ts-wrapper input').fill('Running');
    await page.locator('.ts-dropdown').getByRole('option', { name: 'Running', exact: true }).click();
    const runningId = await page.locator('#trend_analysis_sport option:checked').getAttribute('data-id');
    const runningTypes = types.locator('option:not(:disabled)');
    expect(await runningTypes.count()).toBeGreaterThan(0);
    expect(await runningTypes.evaluateAll(options => [...new Set(options.map(option => option.dataset.sportid))])).toEqual([runningId]);
    await page.locator('[data-runalyze-select-all="trend_analysis_sport"]').click();
    const availableTypes = await types.locator('option:not(:disabled)').evaluateAll(options => options.map(option => option.value));
    expect(availableTypes.length).toBeGreaterThan(0);
    await page.locator('[data-runalyze-select-all="trend_analysis_type"]').click();
    await expect(types).toHaveValues(availableTypes);
    await expect(page.locator('#trend_analysis_type + .ts-wrapper .item')).toHaveCount(availableTypes.length);
});

test('tools have no accessibility violations and no scrollable areas on phones', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    for (const path of ['trend-analysis', 'vo2max-analysis', 'tables', 'tables/vo2max-pace', 'tables/general-pace', 'poster', 'backup', 'backup-import', 'cleanup']) {
        await page.goto('/tools/' + path);
        await waitForApplication(page);
        const { violations } = await new AxeBuilder({ page }).include('#tools-page').analyze();
        expect(violations, path).toEqual([]);
        for (const table of await page.locator('#tools-page [role="region"]').all()) {
            expect(await table.evaluate(element => element.scrollWidth - element.clientWidth), path).toBeLessThanOrEqual(0);
        }
    }
});

test('the cleanup runs with the keyboard', async ({ page }) => {
    await page.goto('/tools/cleanup');
    await waitForApplication(page);
    await page.getByLabel('Recalculate your marathon shape').press('Space');
    await page.getByRole('button', { name: 'Start cleanup' }).press('Enter');
    await expect(page.locator('#cleanup-job-result')).toContainText('Marathon shape');
    await expect(page).toHaveURL(/\/tools\/cleanup$/);
});

test.describe('without JavaScript', () => {
    test('tools keep their basic actions', async ({ page, browser }) => {
        const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), baseURL: new URL(page.url()).origin });
        const plain = await context.newPage();

        await plain.goto('/tools/cleanup');
        await plain.getByRole('button', { name: 'Start cleanup' }).click();
        await expect(plain.locator('.flash-messages')).toContainText('Please select at least one task.');

        await plain.goto('/tools/tables');
        await plain.getByRole('link', { name: /General pace table/ }).click();
        await expect(plain.locator('#main table')).toBeVisible();

        await plain.goto('/tools/backup-import');
        await plain.locator('#file-upload input').setInputFiles('tests/testfiles/backup/default-empty.json.gz');
        await plain.getByRole('button', { name: 'Upload', exact: true }).click();
        await expect(plain).toHaveURL(/\/tools\/backup-import\/import$/);
        await expect(plain.getByRole('button', { name: 'Import', exact: true })).toBeVisible();

        await plain.goto('/tools/anova');
        await expect(plain.locator('#anova-form [role="status"]')).toBeVisible();
        await context.close();
    });
});

test('backup upload opens a native import preview', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/tools/backup-import');
    await waitForApplication(page);
    const upload = page.locator('#main [data-runalyze-backup-upload] input[type="file"]');
    const preview = page.waitForRequest(request => new URL(request.url()).pathname === '/tools/backup-import/import');
    await upload.setInputFiles('tests/testfiles/backup/default-empty.json.gz');
    expect((await preview).isNavigationRequest()).toBe(true);
    await expect(page).toHaveURL(/\/tools\/backup-import\/import$/);
    await expect(page.locator('#main form[action$="/tools/backup-import/import/do"]:not(.ajax)')).toBeVisible();
    await waitForApplication(page);
    await expect(page.locator('#overlay')).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
});

test('activity field changes recalculate pace and track manually entered calories', async ({ page }) => {
    await page.goto('/activity/new');
    await waitForApplication(page);
    await expect(page.locator('#activity')).toHaveAttribute('data-activity-form-ready', 'true');
    await page.locator('#activity_sport').selectOption({ label: 'Running' });

    const duration = page.locator('#activity_s');
    const distance = page.locator('#activity_distance');
    await duration.fill('50:00');
    await duration.press('Tab');
    await distance.fill('10.00');
    await distance.press('Tab');
    await expect(page.locator('#activity_pace')).toHaveValue('5:00');
    await expect(page.locator('#activity_kcalSource')).toHaveValue('estimated');

    const calories = page.locator('#activity_kcal');
    await calories.fill('123');
    await calories.press('Tab');
    await expect(page.locator('#activity_kcalSource')).toHaveValue('manual');

    await duration.fill('1:00:00');
    await duration.press('Tab');
    await expect(page.locator('#activity_pace')).toHaveValue('6:00');
    await expect(page.locator('#activity_kcalSource')).toHaveValue('estimated');

    await page.locator('#activity_is_race').check();
    await expect(page.locator('#activity_is_track')).toBeVisible();
    await page.locator('#activity_is_race').uncheck();
    await expect(page.locator('#activity_is_track')).toBeHidden();
});

test('sport selection and activity fieldset preferences use native controls and Fetch', async ({ page }) => {
    await page.route('**/_internal/service/weather?*', route => route.fulfill({json: {empty: true}}));
    await page.goto('/activity/new');
    await waitForApplication(page);
    await expect(page.locator('#activity')).toHaveAttribute('data-activity-form-ready', 'true');
    await expect(page.locator('.weatherdata-loading-text')).toBeHidden();
    const sport = page.locator('#activity_sport');
    const type = page.locator('#activity_type');
    const checkEquipment = async () => {
        const categories = await sport.evaluate(select => JSON.parse(select.selectedOptions[0].dataset.equipmentTypes));
        await expect(page.locator('#fieldset-equipment')).toBeVisible({visible: categories.length > 0});
        for (const id of categories) {
            const category = page.locator('#activity_equipment_' + id);
            if (await category.count()) {
                await expect(category.locator('..')).not.toHaveAttribute('hidden');
            }
        }
    };
    await sport.selectOption({label: 'Running'});
    await expect(page.locator('#fieldset-distance')).toBeVisible();
    await expect(page.locator('#activity .only-running')).not.toHaveAttribute('hidden');
    await expect(page.locator('#activity .only-power')).toHaveAttribute('hidden', '');
    const runningId = await sport.inputValue();
    const runningType = type.locator(`option[data-sport="${runningId}"]`).first();
    await expect(runningType).not.toBeDisabled();
    await type.selectOption(await runningType.getAttribute('value'));

    await sport.selectOption({label: 'Biking'});
    await expect(page.locator('#activity .only-running')).toHaveAttribute('hidden', '');
    await expect(page.locator('#activity .only-power')).not.toHaveAttribute('hidden');
    await expect(runningType).toBeDisabled();
    await expect(type).not.toHaveValue(await runningType.getAttribute('value'));
    await checkEquipment();

    await sport.selectOption({label: 'Gymnastics'});
    await expect(page.locator('#fieldset-distance')).toBeHidden();
    await expect(page.locator('#fieldset-weather')).toBeHidden();
    await checkEquipment();
    await sport.selectOption({label: 'Running'});
    await expect(page.locator('#fieldset-distance')).toBeVisible();
    await expect(page.locator('#fieldset-weather')).toBeVisible();
    await checkEquipment();

    const fieldset = page.locator('#fieldset-weather');
    const disclosure = fieldset.locator('legend button');
    const wasExpanded = await disclosure.getAttribute('aria-expanded');
    const pending = [];
    await page.route('**/settings/activity-form/field-visibility', route => {pending.push(route);});
    await disclosure.click();
    await expect.poll(() => pending.length).toBe(1);
    const request = pending[0].request();
    expect(request.resourceType()).toBe('fetch');
    expect(request.headers()['x-requested-with']).toBe('XMLHttpRequest');
    const body = new URLSearchParams(request.postData());
    expect(body.get('_token')).toBe(await page.locator('#activity').getAttribute('data-activity-form-visibility-token'));
    expect(body.get('key')).toBe('WEATHER');
    expect(body.get('value')).toBe(String(wasExpanded !== 'true'));
    await expect(disclosure).toHaveAttribute('aria-expanded', body.get('value'));
    const progress = page.getByRole('progressbar', {name: 'Loading', exact: true});
    await expect(progress).toBeVisible();
    await pending[0].fulfill({status: 204});
    await expect(progress).toBeHidden();
});

test('weather uses native requests and shares progress with fragment requests', async ({ page }) => {
    const weatherRequests = [];
    let holdWeather = false;
    await page.route('**/_internal/service/weather?*', route => {
        if (!holdWeather) return route.fulfill({json: {empty: true}});
        weatherRequests.push(route);
    });
    await page.goto('/activity/new');
    await waitForApplication(page);
    await expect(page.locator('#activity')).toHaveAttribute('data-activity-form-ready', 'true');
    await expect(page.locator('.weatherdata-loading-text')).toBeHidden();
    await expect(page.locator('[data-runalyze-request-progress]')).toBeHidden();
    holdWeather = true;
    expect(await page.evaluate(() => [typeof window.jQuery, typeof window.$])).toEqual(['undefined', 'undefined']);

    const progress = page.getByRole('progressbar', {name: 'Loading', exact: true});
    const loadWeather = page.getByRole('button', {name: 'Load weather data'});
    await loadWeather.click();
    await expect.poll(() => weatherRequests.length).toBe(1);
    expect(weatherRequests[0].request().resourceType()).toBe('fetch');
    expect(weatherRequests[0].request().headers()['x-requested-with']).toBe('XMLHttpRequest');
    await expect(progress).toBeVisible();

    let fragment;
    await page.route('**/progress-fixture/parallel', route => { fragment = route; });
    await requestFixtureFragment(page, 'progress-fixture/parallel', 'weather-parallel-fragment');
    await expect.poll(() => Boolean(fragment)).toBe(true);
    expect(fragment.request().resourceType()).toBe('fetch');
    await weatherRequests[0].fulfill({json: {
        empty: false, weatherid: 1, temperature: 19, wind_speed: 1, wind_deg: 0,
        humidity: 50, pressure: 1010, source: {id: 5}
    }});
    await expect(page.locator('#activity_temperature')).toHaveValue('19');
    await expect(progress).toBeVisible();
    await fragment.fulfill({body: '<p>OK</p>'});
    await expect(page.locator('#weather-parallel-fragment')).toHaveText('OK');
    await expect(progress).toBeHidden();

    await loadWeather.click();
    await expect.poll(() => weatherRequests.length).toBe(2);
    await expect(progress).toBeVisible();
    await weatherRequests[1].fulfill({contentType: 'application/json', body: 'Not JSON'});
    await expect(page.locator('.weatherdata-none-text')).toBeVisible();
    await expect(progress).toBeHidden();

    await page.route('**/en/login', route => route.fulfill({body: 'Session expired'}));
    await waitForApplication(page);
    await loadWeather.click();
    await expect.poll(() => weatherRequests.length).toBe(3);
    await weatherRequests[2].fulfill({headers: {'X-Runalyze-Login-Url': '/en/login'}, body: 'Login required'});
    await expect(page).toHaveURL(/\/en\/login$/);
    await expect(page.getByText('Session expired')).toBeVisible();
});

test('route name lookup uses native POST and releases the form after success and failure', async ({ page }) => {
    const activity = page.locator('#data-browser tr.training').filter({hasText: editedRunTitle}).locator('a.training').first();
    const id = await activity.getAttribute('rel');
    await page.goto('/activity/' + id + '/edit');
    await waitForApplication(page);
    await expect(page.locator('#activity')).toHaveAttribute('data-activity-form-ready', 'true');
    await expect(page.locator('#activity_tag + .ts-wrapper')).toHaveCount(1);

    const button = page.getByRole('button', {name: 'Find route name'});
    test.skip(await button.count() === 0, 'Route name lookup is not configured');
    const notes = page.locator('#activity_notes');
    const notesSection = page.locator('#fieldset-notes');
    if (await notesSection.evaluate(section => section.classList.contains('collapsed'))) {
        await notesSection.locator('legend button').click();
    }
    await notes.fill('Track & hill');
    const routeName = page.locator('#activity_routename');
    const requests = [];
    await page.route('**/activity/*/route-name', route => { requests.push(route); });
    const progress = page.getByRole('progressbar', {name: 'Loading', exact: true});

    await button.click();
    await expect.poll(() => requests.length).toBe(1);
    expect(requests[0].request().method()).toBe('POST');
    expect(requests[0].request().resourceType()).toBe('fetch');
    expect(requests[0].request().headers()['x-requested-with']).toBe('XMLHttpRequest');
    const body = new URLSearchParams(requests[0].request().postData());
    expect(body.get('_token')).toBe(await button.getAttribute('data-csrf-token'));
    expect(body.get('notes')).toBe('Track & hill');
    await expect(button).toBeDisabled();
    await expect(notes).not.toBeEditable();
    await expect(progress).toBeVisible();

    await requests[0].fulfill({json: {routeName: 'River loop', notes: 'Track & hill, bridge', message: 'Route found'}});
    await expect(routeName).toHaveValue('River loop');
    await expect(notes).toHaveValue('Track & hill, bridge');
    await expect(notes).toBeEditable();
    await expect(button).toBeEnabled();
    await expect(page.locator('.route-name-status')).toHaveText('Route found');
    await expect(progress).toBeHidden();

    await button.click();
    await expect.poll(() => requests.length).toBe(2);
    await expect(progress).toBeVisible();
    await requests[1].fulfill({contentType: 'application/json', body: 'Not JSON'});
    await expect(routeName).toHaveValue('River loop');
    await expect(notes).toBeEditable();
    await expect(button).toBeEnabled();
    await expect(page.locator('.route-name-status')).toHaveText(await button.getAttribute('data-error-text'));
    await expect(progress).toBeHidden();
});

test('an activity with a new lap can be saved', async ({ page }) => {
    await page.goto('/activity/new');
    await waitForApplication(page);
    await page.getByLabel('Duration', { exact: true }).first().fill('30:00');
    await expect(page.locator('#activity')).toHaveAttribute('data-activity-form-ready', 'true');
    await expect(page.locator('template.split-prototype')).toHaveCount(1);
    expect(await page.locator('#activity').evaluate(form => [...new FormData(form).keys()].some(name => name.includes('__name__')))).toBe(false);

    const laps = page.locator('.splits > li');
    await page.getByRole('button', { name: 'add new lap' }).press('Enter');
    await expect(laps).toHaveCount(1);
    await laps.first().getByLabel('Distance', { exact: true }).fill('2.50');
    await laps.first().getByLabel('Duration', { exact: true }).fill('12:34');
    await laps.first().getByRole('combobox', { name: 'Intensity' }).selectOption('Rest');
    await laps.first().getByRole('button', { name: 'Copy lap' }).press('Enter');
    await expect(laps).toHaveCount(2);
    await expect(laps.last().getByLabel('Distance', { exact: true })).toHaveValue('2.50');
    await expect(laps.last().getByLabel('Duration', { exact: true })).toHaveValue('12:34');
    await expect(laps.last().getByRole('combobox', { name: 'Intensity' })).toHaveValue('R');
    await laps.first().getByRole('button', { name: 'Remove lap' }).press('Enter');
    await expect(laps).toHaveCount(1);
    await expect(laps.first().getByLabel('Distance', { exact: true })).toHaveAttribute('name', 'activity[splits][0][distance]');

    const { violations } = await new AxeBuilder({ page }).include('#main').analyze();
    expect(violations).toEqual([]);

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.waitForURL('**/dashboard');
    await waitForApplication(page);
    await expect(page.getByText('The activity has been successfully created.')).toBeVisible();
});

test('several uploaded files are listed for the import', async ({ page }) => {
    await page.goto('/activity/upload');
    await waitForApplication(page);
    const preview = page.waitForRequest(request => {
        const url = new URL(request.url());
        return url.pathname === '/activity/upload' && url.searchParams.has('files');
    });
    await page.locator('#file-upload input').setInputFiles(['FR265-with-self-evaluation.fit', 'FR630-with-lth.fit'].map(
        name => fileURLToPath(new URL(`../testfiles/fit/${name}`, import.meta.url))
    ));

    expect((await preview).isNavigationRequest()).toBe(true);
    await page.waitForURL(url => url.pathname.endsWith('/activity/upload') && url.searchParams.has('files'));
    await waitForApplication(page);
    await expect(page.getByRole('heading', { name: 'Choose activities' })).toBeVisible();
    const rows = page.locator('#multi-import-table tbody > tr');
    await expect(rows.getByRole('checkbox')).toHaveCount(2);
    await waitForApplication(page);
    for (const row of await rows.all()) {
        const checkbox = row.getByRole('checkbox');
        const isNew = await row.evaluate(element => !element.classList.contains('possible-duplicate'));
        await expect(checkbox).toBeChecked({ checked: isNew });
        await row.locator('td').nth(2).click();
        await expect(checkbox).toBeChecked({ checked: !isNew });
        await row.locator('td').nth(2).click();
        await expect(checkbox).toBeChecked({ checked: isNew });
    }

    const { violations } = await new AxeBuilder({ page }).include('#main').analyze();
    expect(violations).toEqual([]);
});

for (const [device, width, isListOpen] of [['phones', 390, false], ['wide screens', 1280, true]]) {
    test(`the list of the multi editor does not cover the form on ${device}`, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/activity/multi-editor');
        await waitForApplication(page);
        const list = page.locator('#multi-editor-navigation');
        const form = page.locator('#activity');
        await expect(form).toBeVisible();
        // The loaded form fades in, until then its contrast is too low.
        await expect(page.locator('#multi-editor-form')).toHaveCSS('opacity', '1');
        await expect(page.locator('#overlay')).toBeHidden();
        await expect(list.getByRole('list')).toBeVisible({ visible: isListOpen });

        const [listBox, formBox] = [await list.boundingBox(), await form.boundingBox()];
        expect(listBox.x + listBox.width <= formBox.x || listBox.y + listBox.height <= formBox.y).toBe(true);

        const { violations } = await new AxeBuilder({ page }).include('#main').analyze();
        expect(violations).toEqual([]);
    });
}

test('the native multi editor saves and continues with the next activity', async ({ page }) => {
    await page.goto('/activity/multi-editor');
    await waitForApplication(page);
    const list = page.locator('#multi-editor-navigation');
    const form = page.locator('#multi-editor-form #activity');
    await expect(form).toBeVisible();
    expect(await page.evaluate(() => typeof window.jQuery)).toBe('undefined');
    const first = list.locator('[data-activity]').first();
    const firstId = await first.getAttribute('data-activity');
    const second = list.locator('[data-activity]').nth(1);
    const secondId = await second.getAttribute('data-activity');
    const selectActivity = async (item, id) => {
        const response = page.waitForResponse(response => {
            const url = new URL(response.url());
            return url.pathname === '/activity/' + id + '/edit' && url.searchParams.get('multi') === '1' && response.ok();
        });
        await item.getByRole('button').first().click();
        expect((await response).request().resourceType()).toBe('fetch');
        await expect(form).toHaveAttribute('data-activity-form-multi-id', id);
        await expect(item.getByRole('button').first()).toHaveAttribute('aria-current', 'true');
    };
    await selectActivity(second, secondId);
    await selectActivity(first, firstId);
    const saveRequest = page.waitForRequest(request => request.method() === 'POST' && /\/activity\/\d+\/edit$/.test(new URL(request.url()).pathname));
    await form.getByRole('button', { name: 'Save and continue', exact: true }).click();
    const saved = await saveRequest;
    expect(saved.resourceType()).toBe('fetch');
    expect(saved.headers()['x-requested-with']).toBe('XMLHttpRequest');
    await expect(form).toHaveAttribute('data-activity-form-multi-id', secondId);
    await expect(second.getByRole('button').first()).toHaveAttribute('aria-current', 'true');
    await expect(page).toHaveURL(/\/activity\/multi-editor$/);
    await expect(page.locator('#overlay')).toBeHidden();
});

test('the prognosis calculator submits in the main content area', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/plugin/prognosis/calculator');
    await waitForApplication(page);
    const form = page.locator('#main #prognosis-calculator');
    await form.locator('#prognosis-vo2max').fill('45');
    await form.locator('#prognosis-distances').fill('5, 10');
    await form.getByRole('button', { name: 'Show prognosis' }).click();
    await waitForApplication(page);
    await expect(form.locator('#prognosis-vo2max')).toHaveValue('45');
    await expect(form.locator('table')).toBeVisible();
    await expect(page.locator('#overlay')).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
});

test('the model decides about the fields of the prognosis calculator without scripts', async ({ browser, page }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState() });
    const plainPage = await context.newPage();
    await plainPage.goto(new URL('/plugin/prognosis/calculator', page.url()).href);
    const form = plainPage.locator('#prognosis-calculator');
    await expect(form.getByLabel('Effective VO2max')).toBeVisible();
    await expect(form.getByLabel('Best result', { exact: true })).toBeHidden();
    await form.getByLabel('Model').selectOption('robert-bock');
    await expect(form.getByLabel('Effective VO2max')).toBeHidden();
    await expect(form.getByLabel('Second best result')).toBeVisible();
    await form.getByLabel('Model').selectOption('david-cameron');
    await expect(form.getByLabel('Best result', { exact: true })).toBeVisible();
    await expect(form.getByLabel('Second best result')).toBeHidden();
    await context.close();
});

test('race statistics sort on a phone without loading Tablesorter', async ({ page, browser }) => {
    test.setTimeout(90_000);
    const prefix = 'Race sorting ' + Date.now();
    const short = prefix + ' short';
    const long = prefix + ' long';
    for (const [title, distance, duration] of [[long, '10', '50:00'], [short, '5', '30:00']]) {
        await page.goto('/activity/new');
        await waitForApplication(page);
        await expect(page.locator('#activity_tag + .ts-wrapper')).toHaveCount(1);
        await page.locator('#activity_sport').selectOption({ label: 'Running' });
        await page.getByLabel('Title', { exact: true }).fill(title);
        await page.getByLabel('Duration', { exact: true }).first().fill(duration);
        await page.locator('#activity_distance').fill(distance);
        await page.locator('#activity_is_race').check();
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(page.getByText('The activity has been successfully created.')).toBeVisible();
        await waitForApplication(page);
    }

    await page.setViewportSize({ width: 390, height: 800 });
    await page.goto('/analysis');
    await waitForApplication(page);
    const raceUrl = await page.locator('#statistics-nav').getByRole('link', { name: 'Race results', includeHidden: true }).getAttribute('href');
    const allUrl = new URL(raceUrl, page.url());
    allUrl.searchParams.set('view', 'all');
    await page.goto(allUrl.href);
    await waitForApplication(page);
    const table = page.locator('#all-competitions-table');
    await expect(table.getByRole('link', { name: short, exact: true })).toBeVisible();
    await expect(table.getByRole('link', { name: long, exact: true })).toBeVisible();
    expect(await table.evaluate(element => Boolean(element.hasInitialized))).toBe(false);
    expect(await page.evaluate(() => performance.getEntriesByType('resource').filter(entry => /\/build\/table-sorting-[^/]+\.js$/.test(entry.name)).length)).toBe(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
    const { violations } = await new AxeBuilder({ page }).include('#statistic').analyze();
    expect(violations).toEqual([]);

    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 800 }, storageState: await page.context().storageState(), baseURL: new URL(page.url()).origin });
    try {
        const plain = await context.newPage();
        await plain.goto(allUrl.href);
        const names = plain.locator('#all-competitions-table a.training').filter({ hasText: prefix });
        await plain.getByRole('combobox', { name: 'Sort by', exact: true }).selectOption('distance');
        await plain.getByRole('combobox', { name: 'Order', exact: true }).selectOption('1');
        await plain.getByRole('button', { name: 'Update', exact: true }).press('Enter');
        await expect(plain).toHaveURL(/view=all&sort=distance&ascending=1/);
        await expect(names).toHaveText([short, long]);
        await expect(plain.locator('#all-competitions-table th[aria-sort]')).toHaveAttribute('aria-sort', 'ascending');

        await plain.getByRole('combobox', { name: 'Order', exact: true }).selectOption('0');
        await plain.getByRole('button', { name: 'Update', exact: true }).press('Enter');
        await expect(names).toHaveText([long, short]);
        await plain.locator('[data-filter="view"] summary').press('Enter');
        await plain.getByRole('link', { name: 'Personal bests', exact: true }).press('Enter');
        await expect(plain).toHaveURL(/view=bests&sort=distance&ascending=0/);
        await expect(plain.locator('#pb-table th[aria-sort]')).toHaveAttribute('aria-sort', 'descending');
    } finally {
        await context.close();
    }
});

test('the race performance chart is operable with the keyboard', async ({ page }) => {
    await page.route('**/race-results/all', async route => {
        const { sportId } = JSON.parse(await page.locator('[data-runalyze-race-performance]').getAttribute('data-runalyze-race-performance'));
        const race = { sport_id: sportId, date: '2026-05-01T10:00:00Z', name: 'City run', age_grade: 0.6, vo2max_by_time: 45, is_fun: false };
        await route.fulfill({ json: [{ ...race, distance: 5, duration: 1272 }, { ...race, distance: 5, duration: 1300 }, { ...race, distance: 10, duration: 2645 }] });
    });
    await page.goto('/race-results/performance-chart');
    await waitForApplication(page);
    const main = page.locator('#main');
    await expect(main.locator('.race circle').first()).toBeVisible();
    await main.getByLabel('Value').selectOption('pace');
    await expect(main.locator('.y.axis')).toContainText('min/km');
    await expect(main.locator('.other-races circle')).toHaveCount(1);
    await main.getByLabel('Show only personal bests').press('Space');
    await expect(main.locator('.other-races circle')).toHaveCount(0);
    const { violations } = await new AxeBuilder({ page }).include('#main').analyze();
    expect(violations).toEqual([]);
});

test('the general settings can be saved', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/settings/general');
    await waitForApplication(page);
    const form = page.locator('main#page form#config_tab_general');
    await expect(form).toBeVisible();
    const weekStart = form.getByLabel('Beginning of the week');
    const original = await weekStart.inputValue();
    const changed = original === '1' ? '0' : '1';
    await weekStart.selectOption(changed);
    await page.getByRole('button', { name: 'Activity form', exact: true }).click();
    await expect(page.getByLabel('Heart rate unit')).toBeHidden();
    await expect(page.getByRole('checkbox', { name: 'Calculate energy' })).toBeVisible();

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The settings have been saved.')).toBeVisible();
    await waitForApplication(page);
    await expect(page.locator('#ajax form#config_tab_general')).toHaveCount(0);
    expect((await page.reload()).request().method()).toBe('GET');
    await waitForApplication(page);
    await expect(weekStart).toHaveValue(changed);
    await weekStart.selectOption(original);
    await form.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The settings have been saved.')).toBeVisible();
    await waitForApplication(page);
});

test('plugins can be reordered and saved with the keyboard', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/settings/plugins');
    await waitForApplication(page);
    const names = page.locator('#_legend_1 li p:first-child');
    const [first, second] = await names.allTextContents();

    const moveDown = page.getByRole('button', { name: `Move down: ${first}`, exact: true });
    await moveDown.press('Enter');
    await expect(names.nth(0)).toHaveText(second);
    await expect(names.nth(1)).toHaveText(first);
    await expect(moveDown).toBeFocused();
    await expect(page.getByRole('textbox', { name: `Order: ${first}`, exact: true })).toHaveValue('2');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The settings have been saved.')).toBeVisible();
    await waitForApplication(page);
    await page.goto('/settings/plugins');
    await waitForApplication(page);
    await expect(names.nth(0)).toHaveText(second);
    // Restore the original order for the following tests.
    await page.getByRole('button', { name: `Move up: ${first}`, exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The settings have been saved.')).toBeVisible();
    await waitForApplication(page);
    await page.goto('/settings/plugins');
    await expect(names.nth(0)).toHaveText(first);
});

test('plugin configuration opens as a page with the keyboard', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/settings/plugins');
    await waitForApplication(page);
    const panels = page.getByRole('button', { name: 'Panels', exact: true });
    await panels.press('Enter');
    await expect(panels).toHaveAttribute('aria-expanded', 'true');
    await page.getByRole('link', { name: 'Configuration: Prognosis', exact: true }).press('Enter');
    await expect(page.locator('main#page').getByRole('heading', { name: 'Plugin configuration: Prognosis' })).toBeVisible();
    await waitForApplication(page);
    await expect(page.getByRole('checkbox', { name: 'Use marathon shape' })).toHaveAccessibleDescription(/adapt prognosis for long distances/);
    const { violations } = await new AxeBuilder({ page }).include('main#page').analyze();
    expect(violations).toEqual([]);
    await page.locator('main#page').getByRole('link', { name: 'Plugins', exact: true }).click();
    await expect(page).toHaveURL(/\/settings\/plugins$/);
    await expect(page.locator('main#page').getByRole('heading', { name: 'Plugins', exact: true })).toBeVisible();
    await waitForApplication(page);
});

test('form help can be opened and dismissed on a small screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/settings/sport');
    await page.getByRole('link', { name: 'Running', exact: true }).click();
    await waitForApplication(page);

    const help = page.locator('#sport_seasonStart_help');
    const tip = page.getByRole('tooltip');
    await expect(help).toHaveAttribute('title', /Statistics per season/);
    await help.focus();
    await expect(tip).toContainText('Statistics per season');
    await expect(tip).toBeInViewport();
    await expect(help).toHaveAttribute('aria-describedby', 'runalyze-tooltip');
    await page.keyboard.press('Escape');
    await expect(tip).toHaveCount(0);
    await expect(help).toBeFocused();
    await expect(help).toHaveAttribute('title', /Statistics per season/);

    await help.click();
    await expect(tip).toContainText('Statistics per season');
    await expect(tip).toBeInViewport();
    await page.locator('#headline').click({ position: { x: 1, y: 1 } });
    await expect(tip).toHaveCount(0);
    await expect(page.locator('#overlay')).toBeHidden();
});

test('a help icon works on a touchscreen and retains a native title without JavaScript', async ({ page, browser }) => {
    await page.goto('/settings/sport');
    await page.getByRole('link', { name: 'Running', exact: true }).click();
    await waitForApplication(page);
    const url = page.url();
    const settings = { viewport: { width: 320, height: 640 }, storageState: await page.context().storageState() };

    const touch = await browser.newContext({ ...settings, hasTouch: true });
    try {
        const mobile = await touch.newPage();
        await mobile.goto(url);
        await waitForApplication(mobile);
        await mobile.locator('#sport_seasonStart_help').tap();
        const tip = mobile.getByRole('tooltip');
        await expect(tip).toContainText('Statistics per season');
        await expect(tip).toBeInViewport();
        await mobile.locator('#headline').tap({ position: { x: 1, y: 1 } });
        await expect(tip).toHaveCount(0);
        await expect(mobile).toHaveURL(url);
    } finally {
        await touch.close();
    }

    const noScripts = await browser.newContext({ ...settings, javaScriptEnabled: false });
    try {
        const plain = await noScripts.newPage();
        await plain.goto(url);
        await expect(plain.locator('#sport_seasonStart_help')).toHaveAttribute('title', /Statistics per season/);
        await expect(plain.getByRole('tooltip')).toHaveCount(0);
    } finally {
        await noScripts.close();
    }
});

test('sport zone prototypes are not submitted when JavaScript is disabled', async ({ page, browser }) => {
    await page.goto('/settings/sport');
    await page.getByRole('link', { name: 'Running', exact: true }).click();
    await waitForApplication(page);

    const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState() });
    try {
        const plain = await context.newPage();
        await plain.goto(page.url());
        const form = plain.locator('form[name="sport"]');
        await expect(form.locator('template.bound-prototype')).toHaveCount(2);
        const names = await form.evaluate(element => [...new FormData(element).keys()]);
        expect(names.filter(name => name.includes('__name__'))).toEqual([]);
    } finally {
        await context.close();
    }
});

test('general settings sections open exclusively with the keyboard', async ({ page }) => {
    await page.goto('/settings/general');
    await waitForApplication(page);
    const legends = page.locator('#main legend[data-runalyze-fieldset-exclusive] > button');
    await expect(legends.first()).toHaveAttribute('aria-expanded', 'true');
    await expect(legends.nth(1)).toHaveAttribute('aria-expanded', 'false');
    await legends.nth(1).press('Enter');
    await expect(legends.first()).toHaveAttribute('aria-expanded', 'false');
    await expect(legends.nth(1)).toHaveAttribute('aria-expanded', 'true');
    await expect(legends.nth(1)).toBeFocused();
    await legends.nth(1).press('Space');
    await expect(legends.nth(1)).toHaveAttribute('aria-expanded', 'true');
});

test('zones and the icon of a sport can be changed', async ({ page }) => {
    await page.goto('/settings/sport');
    await page.getByRole('link', { name: 'Running', exact: true }).click();
    await expect(page.locator('main#page').getByRole('heading', { name: 'Edit sport' })).toBeVisible();
    await waitForApplication(page);

    const zones = page.getByRole('group', { name: 'Pace zones' });
    const count = await zones.getByRole('listitem').count();
    await zones.getByRole('button', { name: 'Add pace zone' }).click();
    await zones.getByRole('textbox', { name: 'Name' }).last().fill('Tempo');
    await zones.getByRole('button', { name: 'Copy' }).last().click();
    await expect(zones.getByRole('textbox', { name: 'Name' }).last()).toHaveValue('Tempo');
    await expect(zones.getByRole('listitem')).toHaveCount(count + 2);
    await zones.getByRole('button', { name: 'Remove' }).last().click();
    await expect(zones.getByRole('listitem')).toHaveCount(count + 1);
    const heartRate = page.getByRole('group', { name: 'Heart rate zones' });
    const heartRateCount = await heartRate.getByRole('listitem').count();
    await heartRate.getByRole('button', { name: 'add new zone', exact: true }).click();
    await heartRate.getByRole('textbox').last().fill('165');
    await heartRate.getByRole('button', { name: 'Copy' }).last().press('Enter');
    await expect(heartRate.getByRole('textbox').last()).toHaveValue('165');
    await heartRate.getByRole('button', { name: 'Remove' }).last().press('Enter');
    await expect(heartRate.getByRole('listitem')).toHaveCount(heartRateCount + 1);
    await expect(zones.getByRole('listitem')).toHaveCount(count + 1);

    const icon = page.locator('summary[aria-label^="Icon"]');
    await icon.press('Enter');
    await page.getByRole('button', { name: 'Trekking', exact: true }).press('Enter');
    await expect(icon).toHaveAccessibleName(/Trekking/);
    await expect(icon).toBeFocused();

    await expect(page.getByLabel('Speed unit')).toBeVisible();
    await page.getByRole('checkbox', { name: 'Has a distance' }).uncheck();
    await expect(page.getByLabel('Speed unit')).toBeHidden();
});

test('a sport can be created and deleted on a phone without an overlay', async ({ page }) => {
    test.setTimeout(60_000);
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/settings/sport');
    await page.getByRole('link', { name: 'Add a custom sport' }).click();
    await expect(page.locator('main#page').getByRole('heading', { name: 'Add new sport' })).toBeVisible();
    await waitForForm(page);
    const name = 'Mobile test sport ' + Date.now();
    await page.getByLabel('Name', { exact: true }).fill(name);
    await Promise.all([
        page.waitForURL(/\/settings\/sport\/\d+\/edit$/),
        page.locator('main#page form[name="sport"]').getByRole('button', { name: 'Add', exact: true }).click()
    ]);
    await expect(page.locator('main#page').getByRole('heading', { name: 'Edit sport' })).toBeVisible();
    await page.locator('main#page').getByRole('link', { name: 'back to list' }).click();
    await waitForApplication(page);
    const sport = page.getByRole('link', { name, exact: true });
    await expect(sport).toBeVisible();
    const remove = page.getByRole('button', { name: 'Delete: ' + name, exact: true });
    const canceled = page.waitForEvent('dialog');
    page.once('dialog', dialog => dialog.dismiss());
    await remove.click();
    expect((await canceled).type()).toBe('confirm');
    await expect(sport).toBeVisible();
    page.once('dialog', dialog => dialog.accept());
    await remove.click();
    await expect(sport).toHaveCount(0);
    await expect(page).toHaveURL(/\/settings\/sport$/);
    await expect(page.locator('#overlay')).toBeHidden();
});

test('equipment categories and objects can be managed on a phone without an overlay', async ({ page }) => {
    test.setTimeout(60_000);
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/settings/equipment');
    await waitForForm(page);
    const main = page.locator('main#page');
    await main.getByRole('link', { name: 'Add an equipment category' }).click();
    await expect(main.getByRole('heading', { name: 'Add an equipment category' })).toBeVisible();
    await main.getByLabel('Name', { exact: true }).fill('Mobile equipment category');
    const sports = main.getByRole('combobox', { name: 'Assigned sports' });
    await sports.fill('Running');
    await page.locator('.ts-dropdown').getByRole('option', { name: 'Running', exact: true }).click();
    await main.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(main.getByRole('heading', { name: 'Edit equipment category' })).toBeVisible();
    await waitForForm(page);
    const categoryUrl = page.url();

    await main.getByRole('link', { name: 'Add an equipment object' }).click();
    await expect(main.getByRole('heading', { name: 'Add an equipment object' })).toBeVisible();
    await waitForForm(page);
    await main.getByLabel('Name', { exact: true }).fill('Mobile equipment item');
    await main.getByLabel('prev. distance', { exact: true }).fill('10');
    await main.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page).toHaveURL(categoryUrl);
    await expect(main.getByRole('link', { name: 'Mobile equipment item' })).toBeVisible();
    await waitForForm(page);

    await page.goto(categoryUrl.replace(/\/edit$/, '/table'));
    await waitForForm(page);
    await expect(main.getByRole('heading', { name: 'Your equipment: Mobile equipment category' })).toBeVisible();
    await expect(main.getByText('There are no equipment objects for this category.')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await main.getByRole('link', { name: 'back to list' }).click();
    await expect(page).toHaveURL(categoryUrl);
    await waitForForm(page);
    await main.getByRole('link', { name: 'Mobile equipment item', exact: true }).click();
    await expect(main.getByRole('heading', { name: 'Edit equipment' })).toBeVisible();
    await waitForForm(page);
    await main.getByLabel('Name', { exact: true }).fill('Mobile equipment renamed');
    await main.getByRole('button', { name: 'Update', exact: true }).click();
    await expect(page).toHaveURL(categoryUrl);
    const item = main.getByRole('link', { name: 'Mobile equipment renamed' });
    await expect(item).toBeVisible();
    const remove = main.getByRole('button', { name: 'Delete: Mobile equipment renamed' });
    await waitForForm(page);
    page.once('dialog', dialog => dialog.dismiss());
    await remove.click();
    await expect(item).toBeVisible();
    page.once('dialog', dialog => dialog.accept());
    await remove.click();
    await expect(item).toHaveCount(0);
    await waitForForm(page);

    await main.getByRole('link', { name: 'back to list' }).click();
    await expect(page).toHaveURL(/\/settings\/equipment$/);
    await waitForForm(page);
    page.once('dialog', dialog => dialog.accept());
    await main.getByRole('button', { name: 'Delete: Mobile equipment category' }).click();
    await expect(main.getByRole('link', { name: 'Mobile equipment category' })).toHaveCount(0);
    await waitForForm(page);
    await expect(page.locator('#overlay')).toBeHidden();
});

test('equipment statistics can be sorted on a phone without JavaScript', async ({ page, browser }) => {
    test.setTimeout(90_000);
    const activity = page.locator('#data-browser .training[id^="training_"]').filter({ hasText: editedRunTitle });
    const activityId = (await activity.getAttribute('id')).replace('training_', '');
    const activityUrl = '/activity/' + activityId + '/edit';
    await page.goto(activityUrl);
    await waitForApplication(page);
    const activityDate = await page.locator('#activity_time_date').inputValue();

    await page.goto('/settings/equipment/category/add');
    await waitForApplication(page);
    const main = page.locator('main#page');
    await main.getByLabel('Name', { exact: true }).fill('Sorting equipment category');
    await main.getByLabel('Mode', { exact: true }).selectOption({ label: 'Multiple choice' });
    const sports = main.getByRole('combobox', { name: 'Assigned sports' });
    await sports.fill('Running');
    await page.locator('.ts-dropdown').getByRole('option', { name: 'Running', exact: true }).click();
    await main.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(main.getByRole('heading', { name: 'Edit equipment category' })).toBeVisible();
    const categoryUrl = page.url();
    await waitForApplication(page);

    for (const [name, distance] of [['Sort shoes 10', '100'], ['Sort shoes 2', '9']]) {
        await page.goto(await main.getByRole('link', { name: 'Add an equipment object' }).getAttribute('href'));
        await expect(main.getByRole('heading', { name: 'Add an equipment object' })).toBeVisible();
        await waitForApplication(page);
        await main.getByLabel('Name', { exact: true }).fill(name);
        await main.getByLabel('prev. distance', { exact: true }).fill(distance);
        await main.getByLabel('Start of use', { exact: true }).fill(activityDate);
        await main.getByRole('button', { name: 'Add', exact: true }).click();
        await expect(page).toHaveURL(categoryUrl);
        await expect(main.getByRole('link', { name, exact: true })).toBeVisible();
        await waitForApplication(page);
    }

    await page.goto(activityUrl);
    await waitForApplication(page);
    await expect(page.locator('#activity_tag + .ts-wrapper')).toHaveCount(1);
    await page.getByRole('checkbox', { name: 'Sort shoes 10', exact: true }).check();
    await page.getByRole('checkbox', { name: 'Sort shoes 2', exact: true }).check();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Changes have been saved.')).toBeVisible();
    await waitForApplication(page);
    await expect(page.locator('#activity_tag + .ts-wrapper')).toHaveCount(1);

    const tableUrl = categoryUrl.replace(/\/edit$/, '/table');
    await page.setViewportSize({ width: 390, height: 800 });
    await page.goto(tableUrl);
    await waitForApplication(page);
    const table = page.locator('#list-of-all-equipment');
    await expect(table.locator('tbody tr')).toHaveCount(2);
    expect(await table.evaluate(element => Boolean(element.hasInitialized))).toBe(false);
    expect(await page.evaluate(() => performance.getEntriesByType('resource').filter(entry => /\/build\/table-sorting-[^/]+\.js$/.test(entry.name)).length)).toBe(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);

    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 800 }, storageState: await page.context().storageState(), baseURL: new URL(page.url()).origin });
    try {
        const plain = await context.newPage();
        await plain.goto(tableUrl);
        await plain.getByRole('combobox', { name: 'Sort by', exact: true }).selectOption('distance');
        await plain.getByRole('combobox', { name: 'Order', exact: true }).selectOption('1');
        await plain.getByRole('button', { name: 'Update', exact: true }).press('Enter');
        await expect(plain).toHaveURL(/sort=distance&ascending=1/);
        const names = plain.locator('#list-of-all-equipment tbody tr td:first-child');
        await expect(names).toHaveText(['Sort shoes 2', 'Sort shoes 10']);
        await expect(plain.locator('#list-of-all-equipment th[aria-sort]')).toHaveAttribute('aria-sort', 'ascending');
        await plain.getByRole('combobox', { name: 'Order', exact: true }).selectOption('0');
        await plain.getByRole('button', { name: 'Update', exact: true }).press('Enter');
        await expect(names).toHaveText(['Sort shoes 10', 'Sort shoes 2']);
    } finally {
        await context.close();
    }

    await page.goto('/settings/equipment');
    await waitForApplication(page);
    page.once('dialog', dialog => dialog.accept());
    await main.getByRole('button', { name: 'Delete: Sorting equipment category' }).click();
    await expect(main.getByRole('link', { name: 'Sorting equipment category' })).toHaveCount(0);
    await waitForApplication(page);
});

test('body values can be added and deleted on a phone', async ({ page, browser }) => {
    await page.setViewportSize({ width: 390, height: 800 });
    await page.goto('/body-values/add');
    await waitForApplication(page);
    await expect(page.locator('#main form')).toBeVisible();
    await expect(page.locator('#overlay')).toBeHidden();
    await page.getByLabel('Date').fill('2020-02-03');
    await page.getByLabel('Weight').fill('71.5');

    const saved = page.waitForResponse(response =>
        response.request().method() === 'POST' && new URL(response.url()).pathname === '/body-values/add'
    );
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    expect((await saved).status()).toBe(302);
    await expect(page).toHaveURL(/\/body-values\/table$/);
    await waitForApplication(page);

    const table = page.locator('#list-of-all-body-values');
    await expect(page.locator('[data-runalyze-tablesorter-target]')).toHaveCount(0);
    expect(await table.evaluate(element => Boolean(element.hasInitialized))).toBe(false);
    expect(await page.evaluate(() => performance.getEntriesByType('resource').filter(entry => /\/build\/table-sorting-[^/]+\.js$/.test(entry.name)).length)).toBe(0);
    await page.getByRole('combobox', { name: 'Sort by', exact: true }).selectOption('time');
    await page.getByRole('combobox', { name: 'Order', exact: true }).selectOption('1');
    await page.getByRole('combobox', { name: 'per page', exact: true }).selectOption('50');
    await page.getByRole('button', { name: 'Update', exact: true }).click();
    await expect(page).toHaveURL(/sort=time&ascending=1&size=50/);
    await expect(table.locator('th[aria-sort]')).toHaveAttribute('aria-sort', 'ascending');
    const entry = table.getByRole('link', { name: '03.02.2020' });
    await expect(entry).toBeVisible();
    expect(await table.evaluate(element => element.scrollWidth <= element.parentElement.clientWidth)).toBe(true);
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 800 }, storageState: await page.context().storageState(), baseURL: new URL(page.url()).origin });
    try {
        const plain = await context.newPage();
        await plain.goto('/body-values/table');
        await plain.getByRole('combobox', { name: 'Sort by', exact: true }).selectOption('time');
        await plain.getByRole('combobox', { name: 'Order', exact: true }).selectOption('1');
        await plain.getByRole('combobox', { name: 'per page', exact: true }).selectOption('50');
        await plain.getByRole('button', { name: 'Update', exact: true }).press('Enter');
        await expect(plain).toHaveURL(/sort=time&ascending=1&size=50/);
        await expect(plain.locator('#list-of-all-body-values').getByRole('link', { name: '03.02.2020' })).toBeVisible();
        await expect(plain.locator('#list-of-all-body-values th[aria-sort]')).toHaveAttribute('aria-sort', 'ascending');
    } finally {
        await context.close();
    }
    page.once('dialog', dialog => dialog.dismiss());
    await table.getByRole('button', { name: 'Delete: 03.02.2020' }).click();
    await expect(entry).toBeVisible();
    page.once('dialog', dialog => dialog.accept());
    await table.getByRole('button', { name: 'Delete: 03.02.2020' }).click();
    await expect(entry).toHaveCount(0);
});

test('a wrong password is rejected when changing the mail address', async ({ page }) => {
    await page.goto('/settings/account');
    await waitForApplication(page);
    await page.getByRole('link', { name: 'Change your mail address' }).click();
    await expect(page.locator('main#page #main form')).toBeVisible();
    await waitForApplication(page);
    await page.getByLabel('Enter your current password').fill('wrong password');
    await page.getByLabel('Mail', { exact: true }).fill('new-address@example.org');
    await page.getByRole('button', { name: 'Change', exact: true }).click();

    await expect(page.getByLabel('Enter your current password')).toHaveAccessibleDescription('Please enter your current password');
    await waitForApplication(page);

    await page.getByRole('link', { name: 'Account settings' }).last().click();
    await expect(page.getByRole('heading', { name: 'Account settings' })).toBeVisible();
    await waitForApplication(page);
});

test('the options of the public athlete page only show up when it is enabled', async ({ page }) => {
    await page.goto('/settings/privacy');
    const option = page.getByRole('checkbox', { name: 'Show private activities in list' });

    await page.getByRole('checkbox', { name: 'Enable public athlete page' }).check();
    await expect(option).toBeVisible();
    await page.getByRole('checkbox', { name: 'Enable public athlete page' }).uncheck();
    await expect(option).toBeHidden();
});

for (const path of ['/settings/general', '/settings/account', '/settings/password', '/settings/account/delete', '/settings/privacy', '/settings/api-tokens', '/settings/two-factor', '/settings/dataset', '/settings/plugins', '/settings/sport', '/settings/sport/add/custom', '/settings/tags', '/settings/equipment', '/settings/equipment/category/add', '/body-values/add', '/body-values/table']) {
    test(`${path} fits on a small screen`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 640 });
        await page.goto(path);
        await waitForApplication(page);
        const content = page.locator('main :has(> header h1)').last();
        await expect(content).toBeVisible();
        await content.locator('fieldset.collapsed').evaluateAll(sections => sections.forEach(section => section.classList.remove('collapsed')));

        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
        const { violations } = await new AxeBuilder({ page }).include('main :has(> header h1)').analyze();
        expect(violations).toEqual([]);
    });
}
