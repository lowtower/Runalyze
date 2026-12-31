import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const build = JSON.parse(readFileSync(new URL('../../public/build/entrypoints.json', import.meta.url), 'utf8'));
const scripts = build.entryPoints['runtime-full'].js.map(path => `<script type="module" src="/${path}"></script>`).join('');
const featureChunks = /\/build\/(maps|multi-select|activity-form|upload)-[^/]+\.js$/;

async function openFixture(page, markup = '') {
    await page.route('**/lazy-feature-fixture', route => route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html><meta charset="utf-8"><div hidden data-runalyze-bootstrap data-runalyze-options data-shared-view="false"></div><div id="container"><div id="main" data-runalyze-dashboard-url="/dashboard">${markup}</div></div>${scripts}`
    }));
    await page.goto('/lazy-feature-fixture');
    await page.waitForFunction(() => window.Runalyze?.isReady());
}

test('map and select modules are requested once, after their first fragment', async ({ page }) => {
    const requests = [];
    page.on('request', request => {
        if (featureChunks.test(new URL(request.url()).pathname)) {
            requests.push(new URL(request.url()).pathname.match(featureChunks)[1]);
        }
    });
    let release;
    const delayed = new Promise(resolve => { release = resolve; });
    await page.route(url => featureChunks.test(url.pathname), async route => {
        await delayed;
        await route.continue();
    });
    await openFixture(page);
    expect(requests).toEqual([]);

    await page.evaluate(() => {
        document.querySelector('#main').innerHTML = '<div hidden data-runalyze-map="{}"></div><select multiple data-runalyze-multi-select><option value="1">One</option><option value="2">Two</option></select>';
        Runalyze.reinit();
        Runalyze.reinit();
    });
    await expect.poll(() => [...requests].sort()).toEqual(['maps', 'multi-select']);
    await page.evaluate(() => {
        window.removedSelect = document.querySelector('select');
        document.querySelector('#main').innerHTML = '<div hidden data-runalyze-map="{}"></div><select multiple data-runalyze-multi-select><option value="1">One</option><option value="2">Two</option></select>';
        Runalyze.reinit();
    });
    release();
    await page.waitForFunction(() => window.RunalyzeLeaflet?.Routes && document.querySelector('select').tomselect);
    await expect(page.locator('.ts-wrapper')).toHaveCount(1);
    expect(await page.evaluate(() => Boolean(window.removedSelect.tomselect))).toBe(false);

    await page.evaluate(() => {
        window.firstSelect = document.querySelector('select');
        window.firstSelect.tomselect.addItem('1');
        Runalyze.reinit();
    });
    await expect(page.locator('select')).toHaveValues(['1']);
    await page.evaluate(() => {
        document.querySelector('#main').innerHTML = '<select multiple data-runalyze-multi-select><option value="3">Three</option></select>';
        Runalyze.reinit();
    });
    await page.waitForFunction(() => !window.firstSelect.tomselect && document.querySelector('select').tomselect);
    await expect(page.locator('.ts-wrapper')).toHaveCount(1);
    expect([...requests].sort()).toEqual(['maps', 'multi-select']);
});

test('failed feature requests keep the native select and upload controls usable', async ({ page }) => {
    await page.route(url => featureChunks.test(url.pathname), route => route.abort());
    await openFixture(page, `
        <div data-runalyze-map="{}" data-map-error="Map unavailable"></div>
        <label for="sports">Sports</label><select id="sports" multiple data-runalyze-multi-select><option value="1">One</option><option value="2">Two</option></select>
        <div data-runalyze-activity-upload data-upload-endpoint="/fixture/upload" data-csrf-token="fixture" data-import-url="/fixture/import" data-upload-error="Upload unavailable"><input type="file" data-extensions=".fit"></div>
    `);
    await expect(page.getByText('Map unavailable')).toBeVisible();
    await page.getByLabel('Sports').selectOption(['2']);
    await expect(page.getByLabel('Sports')).toHaveValues(['2']);
    await expect(page.locator('.ts-wrapper')).toHaveCount(0);

    const upload = page.locator('input[type=file]');
    await upload.setInputFiles({ name: 'test.fit', mimeType: 'application/octet-stream', buffer: Buffer.from('fixture') });
    await expect(page.getByText('Upload unavailable')).toBeVisible();
    await expect(upload).toBeEnabled();
    await expect(page.locator('[data-runalyze-activity-upload]')).not.toHaveClass(/loading/);
});

const trendChunk = /\/build\/trend-[^/]+\.js$/;
const trendForm = `
    <div><form data-runalyze-trend action="/fixture/trend" method="post">
        <select id="trend_analysis_valueToLookAt"><option>Distance</option></select>
        <button type="submit">Calculate trend</button></form>
        <div data-runalyze-trend-result data-plot-error="Plotting failed" data-request-error="Request failed"
            data-empty="No results" data-median="Median" data-measurements="Activities" data-trend="Trend"></div>
    </div>`;
const trendResponse = {
    values: { 1000: 1, 2000: 4, 3000: 9, 4000: 16, 5000: 25 },
    range: { from: 1000, to: 5000 },
    formatter: { kind: 'number' }
};

test('trend calculation waits for submission and ignores a replaced form', async ({ page }) => {
    const requests = [];
    let release;
    const delayed = new Promise(resolve => { release = resolve; });
    await page.route(url => trendChunk.test(url.pathname), async route => {
        requests.push(route.request().url());
        await delayed;
        await route.continue();
    });
    await page.route('**/fixture/trend', route => route.fulfill({ json: trendResponse }));
    await openFixture(page, trendForm);
    expect(requests).toEqual([]);

    await page.getByRole('button', { name: 'Calculate trend' }).click();
    await expect.poll(() => requests.length).toBe(1);
    await page.evaluate(markup => {
        window.oldTrendPlot = document.querySelector('[data-runalyze-trend-result]');
        document.querySelector('#main').innerHTML = markup;
    }, trendForm);
    release();
    await page.getByRole('button', { name: 'Calculate trend' }).click();
    const plot = page.locator('[data-runalyze-trend-result]');
    await expect(plot.locator('[data-runalyze-chart]')).toHaveCount(1);
    await expect(plot).not.toHaveClass(/loading/);
    expect(await page.evaluate(() => window.oldTrendPlot.childElementCount)).toBe(0);
    expect(requests).toHaveLength(1);
});

test('a failed trend module request clears the loading state and shows the plot error', async ({ page }) => {
    await page.route(url => trendChunk.test(url.pathname), route => route.abort());
    await page.route('**/fixture/trend', route => route.fulfill({ json: trendResponse }));
    await openFixture(page, trendForm);
    await page.getByRole('button', { name: 'Calculate trend' }).click();
    const plot = page.locator('[data-runalyze-trend-result]');
    await expect(plot).toHaveText('Plotting failed');
    await expect(plot).not.toHaveClass(/loading/);
});

const tableSortingChunk = /\/build\/table-sorting-[^/]+\.js$/;
const sortableTable = `<table id="sort-fixture" data-runalyze-tablesorter><thead><tr><th>Number</th></tr></thead>
    <tbody><tr><td>20</td></tr><tr><td>3</td></tr></tbody></table>`;
const pagedTable = `<table id="paged-fixture"><thead><tr><th>Number</th></tr></thead>
    <tbody>${Array.from({ length: 25 }, (_, index) => `<tr><td>${index + 1}</td></tr>`).join('')}</tbody></table>
    <div hidden data-runalyze-tablesorter-target="#paged-fixture">
        <button class="first">First</button><button class="prev">Previous</button><span class="pagedisplay"></span>
        <button class="next">Next</button><button class="last">Last</button>
        <select class="pagesize"><option value="10">10</option><option value="20" selected>20</option></select>
    </div>`;

test('table sorting loads once on demand and initializes the current fragment', async ({ page }) => {
    const requests = [];
    let release;
    const delayed = new Promise(resolve => { release = resolve; });
    await page.route(url => tableSortingChunk.test(url.pathname), async route => {
        requests.push(route.request().url());
        await delayed;
        await route.continue();
    });
    await openFixture(page);
    expect(requests).toEqual([]);
    expect(await page.evaluate(() => [typeof jQuery.tablesorter, typeof jQuery.trim])).toEqual(['undefined', 'undefined']);
    await page.evaluate(markup => {
        document.querySelector('#main').innerHTML = markup;
        window.removedSorter = document.querySelector('table');
        Runalyze.reinit();
        Runalyze.reinit();
    }, sortableTable);
    await expect.poll(() => requests.length).toBe(1);
    await page.evaluate(markup => {
        document.querySelector('#main').innerHTML = markup;
        Runalyze.reinit();
    }, sortableTable + pagedTable);
    await expect(page.locator('#paged-fixture tbody tr:visible')).toHaveCount(25);
    await expect(page.locator('[data-runalyze-tablesorter-target]')).toHaveAttribute('hidden', '');
    await expect(page.locator('[data-runalyze-tablesorter-target]')).toBeHidden();
    release();
    await page.waitForFunction(() => document.querySelector('#sort-fixture').hasInitialized && !document.querySelector('[data-runalyze-tablesorter-target]').hidden);
    expect(await page.evaluate(() => Boolean(window.removedSorter.hasInitialized))).toBe(false);
    await page.locator('#sort-fixture th').press('Enter');
    await expect(page.locator('#sort-fixture tbody tr').first()).toHaveText('3');
    await expect(page.locator('#paged-fixture tbody tr:visible:not(.pagerSavedHeightSpacer)')).toHaveCount(20);
    await page.getByRole('button', { name: 'Next', exact: true }).click();
    await expect(page.locator('#paged-fixture tbody tr:visible').first()).toHaveText('21');
    await page.evaluate(() => Runalyze.reinit());
    await page.getByRole('button', { name: 'Previous', exact: true }).click();
    await expect(page.locator('#paged-fixture tbody tr:visible').first()).toHaveText('1');
    expect(requests).toHaveLength(1);
});

test('a failed table sorting request leaves all rows visible and the pager hidden', async ({ page }) => {
    let requests = 0;
    await page.route(url => tableSortingChunk.test(url.pathname), route => {
        requests++;
        return route.abort();
    });
    await openFixture(page, pagedTable);
    await expect.poll(() => requests).toBe(1);
    await expect(page.locator('#paged-fixture tbody tr:visible')).toHaveCount(25);
    await expect(page.locator('[data-runalyze-tablesorter-target]')).toHaveAttribute('hidden', '');
    await expect(page.locator('[data-runalyze-tablesorter-target]')).toBeHidden();
    await page.evaluate(() => Runalyze.reinit());
    expect(requests).toBe(1);
    expect(await page.evaluate(() => Boolean(document.querySelector('#paged-fixture').hasInitialized))).toBe(false);
});
