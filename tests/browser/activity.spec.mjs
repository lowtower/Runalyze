import AxeBuilder from '@axe-core/playwright';
import { editedRunTitle, expect, expectChartsToRender, signIn, test, waitForApplication } from './support.mjs';

// WebKit reports an error if a page is left while it still loads the modules of its charts and maps.
const waitForModules = (page) => page.waitForLoadState('networkidle');

const showImportedRun = async (page) => {
    const run = page.locator('#data-browser tr.training').filter({ hasText: editedRunTitle });
    await expect(run).toHaveCount(1);

    const link = run.locator('a').first();
    const title = await link.textContent();
    await waitForModules(page);
    await page.goto(await link.evaluate((element) => element.href));
    await waitForModules(page);

    return title;
};

test.beforeEach(async ({ page }) => {
    await signIn(page);
});

test('an activity is accessible', async ({ page }) => {
    await showImportedRun(page);

    const { violations } = await new AxeBuilder({ page }).include('article').analyze();

    expect(violations).toEqual([]);
});

test('the title is in the row of the page header on wide screens', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const title = await showImportedRun(page);

    await expect(page.locator('article h1')).toContainText(title);
    const bottom = (selector) => page.locator(selector).evaluate((element) => element.getBoundingClientRect().bottom);
    expect(await bottom('article h1')).toBeLessThan(await bottom('#headline'));
});

test('an activity fits on a small phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    await showImportedRun(page);

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await page.locator('details[data-runalyze-menu] > summary[aria-label="Edit"]').click();
    await expect(page.getByRole('link', { name: 'Edit activity' })).toBeInViewport();
});

test('the tabs of a section can be used with the keyboard', async ({ page }) => {
    await showImportedRun(page);
    const notes = page.locator('#training-view-tabbed-misc-notes');
    const details = page.locator('#training-view-tabbed-misc-fitdetails');
    await expect(page.getByRole('link', { name: 'Additional notes' })).toHaveAttribute('aria-current', 'true');
    await expect(details).toBeHidden();

    await page.getByRole('link', { name: 'FIT details' }).press('Enter');

    await expect(details).toBeVisible();
    await expect(notes).toBeHidden();
    await expect(page.getByRole('link', { name: 'FIT details' })).toHaveAttribute('aria-current', 'true');
    await expect(page.getByRole('link', { name: 'Additional notes' })).not.toHaveAttribute('aria-current', 'true');
    const section = notes.locator('xpath=ancestor::section[1]');
    const all = section.getByRole('link', { name: 'All', exact: true });
    await all.press('Enter');
    await expect(all).toHaveAttribute('aria-current', 'true');
    await expect(notes).toBeVisible();
    await expect(details).toBeVisible();
    await page.getByRole('link', { name: 'Additional notes' }).press('Enter');
    await expect(details).toBeHidden();
});

test('all heart rate charts can be displayed and the plot selected again', async ({ page }) => {
    await showImportedRun(page);
    const group = page.locator('#training-view-tabbed-heartrate');
    const section = group.locator('xpath=ancestor::section[1]');
    const panels = group.locator(':scope > [data-runalyze-section-tab-panel]');
    await expect(panels).toHaveCount(2);
    const all = section.getByRole('link', { name: 'All', exact: true });
    await all.press('Enter');
    await expect(all).toHaveAttribute('aria-current', 'true');
    await expect(group.locator(':scope > [data-runalyze-section-tab-panel]:visible')).toHaveCount(2);
    await group.locator('[data-runalyze-chart]:visible').first().scrollIntoViewIfNeeded();
    await expect(group.locator('canvas').first()).toBeVisible();

    await section.getByRole('link', { name: 'Heartrate plot', exact: true }).press('Enter');
    await expect(group.locator(':scope > [data-runalyze-section-tab-panel]:visible')).toHaveCount(1);
    await expect(group.locator('canvas').first()).toBeVisible();
});

test('the privacy of an activity changes without leaving the page', async ({ page }) => {
    await showImportedRun(page);
    const address = page.url();
    const edit = page.locator('details[data-runalyze-menu] > summary[aria-label="Edit"]');
    const privacy = page.getByRole('button', { name: /^Make (public|private)$/ });
    await edit.click();
    const before = (await privacy.textContent()).trim();

    const write = page.waitForRequest(request => request.method() === 'POST' && request.url().endsWith('/privacy'));
    await Promise.all([page.waitForEvent('load'), privacy.click()]);
    const saved = await write;
    expect(saved.resourceType()).toBe('fetch');
    expect(saved.headers()['x-requested-with']).toBe('XMLHttpRequest');
    expect(new URLSearchParams(saved.postData()).get('_token')).toBeTruthy();

    expect(page.url()).toBe(address);
    await waitForModules(page);
    await edit.click();
    await expect(privacy).not.toHaveText(before);
    await Promise.all([page.waitForEvent('load'), privacy.click()]);
    await waitForModules(page);
});

test.describe('a public activity', () => {
    const changePrivacy = async (page, name) => {
        await page.locator('details[data-runalyze-menu] > summary[aria-label="Edit"]').click();
        const privacy = page.getByRole('button', { name });
        if (await privacy.count()) {
            await Promise.all([page.waitForEvent('load'), privacy.click()]);
            await waitForModules(page);
        }
    };
    let activityUrl;
    let publicUrl;

    test.beforeEach(async ({ page }) => {
        await showImportedRun(page);
        activityUrl = page.url();
        await changePrivacy(page, 'Make public');
        publicUrl = await page.getByRole('link', { name: 'Public link', includeHidden: true }).getAttribute('href');
    });

    test.afterEach(async ({ page }) => {
        await waitForModules(page);
        await page.goto(activityUrl);
        await waitForModules(page);
        await changePrivacy(page, 'Make private');
    });

    test('is accessible and fits on a small phone', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 700 });
        await page.goto(publicUrl);
        await page.locator('[data-runalyze-map]').scrollIntoViewIfNeeded();
        await expect(page.locator('.leaflet-container')).toBeVisible();

        const { violations } = await new AxeBuilder({ page }).exclude('.sf-toolbar').analyze();

        expect(violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    });

    test('has a map that fills the rest of an embedded page', async ({ page }) => {
        await page.setViewportSize({ width: 500, height: 500 });
        await page.goto(`${publicUrl}?mode=iframe`);
        const map = page.locator('.leaflet-container');
        const spaceBelowTheMap = () => map.evaluate((element) => window.innerHeight - element.getBoundingClientRect().bottom);
        await expect(page.locator('path.route-line')).toBeVisible();
        const { height } = await map.boundingBox();

        const { violations } = await new AxeBuilder({ page }).exclude('.sf-toolbar').analyze();

        expect(violations).toEqual([]);
        expect(await spaceBelowTheMap()).toBe(8);
        await page.setViewportSize({ width: 500, height: 700 });
        await expect.poll(async () => (await map.boundingBox()).height).toBe(height + 200);
        expect(await spaceBelowTheMap()).toBe(8);
    });
});

test.describe('with a touchscreen', () => {
    test.use({ hasTouch: true });

    test('a tap on a chart shows the values', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 800 });
        await showImportedRun(page);
        const chart = page.locator('[data-runalyze-chart]:visible').first();
        await chart.scrollIntoViewIfNeeded();
        await expect(chart.locator('canvas').first()).toBeVisible();
        const before = await chart.screenshot();

        await chart.tap();

        await expect(async () => {
            expect((await chart.screenshot()).equals(before)).toBe(false);
        }).toPass({ timeout: 5000 });
    });

    test('a tap on the route shows distance and time', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 800 });
        await showImportedRun(page);
        const map = page.locator('[data-runalyze-map]');
        await map.scrollIntoViewIfNeeded();
        const besideTheLine = await page.locator('path.route-line').evaluate((line) => {
            const matrix = line.getScreenCTM();
            const positions = Array.from({ length: 50 }, (_, index) => {
                const { x, y } = line.getPointAtLength(line.getTotalLength() * index / 50).matrixTransform(matrix);

                return { x: x + 6, y };
            });

            return positions.find(({ x, y }) => document.elementFromPoint(x, y)?.matches('path'));
        });

        await page.touchscreen.tap(besideTheLine.x, besideTheLine.y);

        await expect(map.locator('.leaflet-tooltip')).toContainText('Distance:');
        await expect(map.locator('.polyline-marker-pos')).toBeVisible();
    });

    test('one finger moves the map only in fullscreen', async ({ page }) => {
        await page.addInitScript(() => {
            const matchMedia = window.matchMedia.bind(window);
            window.matchMedia = (query) => query === '(pointer: coarse)' ? { matches: true } : matchMedia(query);
        });
        await showImportedRun(page);
        await page.locator('[data-runalyze-map]').scrollIntoViewIfNeeded();
        const map = page.locator('.leaflet-container');
        const fullscreen = map.locator('.leaflet-control-zoom-full');
        await expect(map).not.toHaveClass(/leaflet-touch-drag/);

        await fullscreen.click();
        await expect(map).toHaveClass(/leaflet-touch-drag/);

        await fullscreen.click();
        await expect(map).not.toHaveClass(/leaflet-touch-drag/);
    });
});


test('activity analyses open beside the dashboard panels on a phone', async ({ page }) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 320, height: 640 });
    await showImportedRun(page);
    const activityUrl = page.url();
    await waitForApplication(page);
    await page.locator('article [data-runalyze-chart]:visible').first().scrollIntoViewIfNeeded();
    await expect(page.locator('article .runalyze-chart-frame canvas').first()).toBeVisible();
    for (const suffix of ['splits-info', 'vo2max-info', 'elevation-info', 'climb-score', 'time-series-info', 'sub-segments-info']) {
        await page.goto(`${activityUrl}/${suffix}`);
        await waitForApplication(page);
        await expect(page.locator('#main h1, #main h3').first(), suffix).toBeVisible();
        await expect(page.locator('#panels > .panel').first(), suffix).toBeVisible();
        await expect(page.locator('#overlay'), suffix).toBeHidden();
        await expect(page.locator('#main .loading')).toHaveCount(0);
        await expectChartsToRender(page.locator('#main'));
        expect(await page.evaluate(() => document.documentElement.scrollWidth), suffix).toBe(320);
        const { violations } = await new AxeBuilder({ page }).include('#main').analyze();
        expect(violations, suffix).toEqual([]);
    }
});

test('the lap form offers the button that fits to its fields', async ({ page }) => {
    await showImportedRun(page);
    await page.goto(`${page.url()}/splits-info`);
    const calculate = page.getByRole('button', { name: 'Show calculated laps' });
    const manual = page.getByRole('button', { name: 'Show manual laps' });

    await page.locator('#rounds-configurator [name="distance"]').fill('');
    await expect(manual).toBeVisible();
    await expect(calculate).toBeHidden();

    await page.locator('#rounds-configurator [name="distance"]').fill('2');
    await expect(calculate).toBeVisible();
    await expect(manual).toBeHidden();

    await page.keyboard.press('Enter');
    await expect(page.locator('#rounds-info-window tbody tr').first()).toContainText(/2[.,]00/);
});


test('calculated laps can be sorted on a phone without JavaScript', async ({ page, browser }) => {
    await showImportedRun(page);
    const url = page.url() + '/splits-info';
    await page.setViewportSize({ width: 320, height: 700 });
    await page.goto(url);
    await waitForApplication(page);
    await expect(page.locator('#rounds-info-window')).toBeVisible();
    expect(await page.evaluate(() => [typeof window.jQuery, typeof window.$, typeof window.Runalyze])).toEqual(['undefined', 'undefined', 'undefined']);
    expect(await page.evaluate(() => performance.getEntriesByType('resource').filter(entry => /\/build\/table-sorting-[^/]+\.js$/.test(entry.name)).length)).toBe(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);

    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 320, height: 700 }, storageState: await page.context().storageState() });
    try {
        const plain = await context.newPage();
        await plain.goto(url);
        await plain.locator('#rounds-configurator [name=distance]').fill('2');
        await plain.getByRole('button', { name: 'Show calculated laps' }).press('Enter');
        await expect(plain.locator('#rounds-info-window tbody tr').first()).toContainText(/2[.,]00/);
        const numbers = plain.locator('#rounds-info-window tbody tr td:first-child');
        await expect(numbers).toHaveText(['1.', '2.']);
        await plain.getByRole('combobox', { name: 'Sort by', exact: true }).selectOption('lapDistance');
        await plain.getByRole('combobox', { name: 'Order', exact: true }).selectOption('1');
        await plain.locator('#rounds-sort button[type=submit]').press('Enter');
        await expect(numbers).toHaveText(['2.', '1.']);
        await expect(plain.locator('#rounds-info-window th[aria-sort]')).toHaveAttribute('aria-sort', 'ascending');
        await expect(plain.locator('#rounds-configurator [name=distance]')).toHaveValue('2');
        await plain.getByRole('combobox', { name: 'Order', exact: true }).selectOption('0');
        await plain.locator('#rounds-sort button[type=submit]').press('Enter');
        await expect(numbers).toHaveText(['1.', '2.']);
        await expect(plain.locator('#rounds-info-window th[aria-sort]')).toHaveAttribute('aria-sort', 'descending');
        await plain.getByRole('combobox', { name: 'Sort by', exact: true }).selectOption('default');
        await plain.locator('#rounds-sort button[type=submit]').press('Enter');
        await expect(numbers).toHaveText(['1.', '2.']);
    } finally {
        await context.close();
    }
});

test('the dataset action menu works after a fragment reload on a small phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/activities');
    await waitForApplication(page);
    const row = page.locator('#data-browser [data-activity-result]').filter({ hasText: editedRunTitle });
    const details = row.locator('details[data-runalyze-menu]').filter({ has: page.locator('summary[aria-label="More"]') });
    const trigger = details.locator('summary');
    await trigger.click();
    await expect(details).toHaveAttribute('open', '');
    await expect(details.getByRole('link', { name: 'Edit', exact: true })).toBeInViewport();
    await page.keyboard.press('Escape');
    await expect(details).not.toHaveAttribute('open', '');

    const old = await details.elementHandle();
    await page.locator('#refreshDataBrowser').evaluate(link => link.click());
    await expect.poll(() => old.evaluate(element => element.isConnected)).toBe(false);
    await trigger.click();
    await expect(details.getByRole('link', { name: 'Edit', exact: true })).toBeInViewport();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await details.getByRole('link', { name: 'Edit', exact: true }).click();
    await expect(page).toHaveURL(/\/activity\/\d+\/edit$/);
    await waitForApplication(page);
    await expect(page.locator('#activity_tag + .ts-wrapper')).toBeVisible();
});

test('dataset navigation remains usable without JavaScript', async ({ page, browser }) => {
    const context = await browser.newContext({
        javaScriptEnabled: false,
        storageState: await page.context().storageState(),
        viewport: { width: 320, height: 640 },
    });

    try {
        const plain = await context.newPage();
        await plain.goto('/activities');
        const row = plain.locator('#data-browser [data-activity-result]').filter({ hasText: editedRunTitle });
        const menu = row.locator('details[data-runalyze-menu]').filter({ has: plain.locator('summary[aria-label="More"]') });
        await menu.locator('summary').press('Enter');
        await expect(menu.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
        expect(await plain.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
        await menu.getByRole('link', { name: 'Edit', exact: true }).click();
        await expect(plain).toHaveURL(/\/activity\/\d+\/edit$/);
    } finally {
        await context.close();
    }
});
