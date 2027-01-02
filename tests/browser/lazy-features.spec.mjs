import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const build = JSON.parse(readFileSync(new URL('../../public/build/entrypoints.json', import.meta.url), 'utf8'));
const scripts = build.entryPoints['runtime-full'].js.map(path => `<script type="module">import { application } from "/${path}"; window.fixtureApp = application;</script>`).join('');
const featureChunks = /\/build\/(maps|multi-select|activity-form|upload)-[^/]+\.js$/;

async function openFixture(page, markup = '') {
    await page.route('**/lazy-feature-fixture', route => route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html><meta charset="utf-8"><div hidden data-runalyze-bootstrap data-runalyze-options data-shared-view="false"></div><div id="container"><div id="main" data-runalyze-dashboard-url="/dashboard">${markup}</div></div>${scripts}`
    }));
    await page.goto('/lazy-feature-fixture');
    await page.waitForFunction(() => window.fixtureApp?.isReady());
    expect(await page.evaluate(() => typeof window.Runalyze)).toBe('undefined');
}

test('a tooltip stays beside its trigger when the web font finishes loading', async ({ page }) => {
    let release;
    const delayed = new Promise(resolve => { release = resolve; });
    const fonts = [];
    await page.route(/\/build\/archivo-[^/]+\.woff2$/, async route => {
        fonts.push(route.request().url());
        await delayed;
        await route.continue();
    });
    const styles = build.entryPoints.ui.css.map(path => `<link rel="stylesheet" href="/${path}">`).join('');
    await page.route('**/tooltip-font-fixture', route => route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html><meta charset="utf-8">${styles}<div id="container" style="padding: 100px 300px">
            <span>WWWWWWWW</span>
            <span data-runalyze-tooltip title="Formatted label">Formatted</span>
            <span id="left" class="atLeft" data-runalyze-tooltip title="Left">Left</span>
            </div>${scripts}`
    }));
    try {
        await page.goto('/tooltip-font-fixture', { waitUntil: 'domcontentloaded' });
        await page.waitForFunction(() => typeof window.fixtureApp?.init === 'function');
        await page.evaluate(() => {
            fixtureApp.init();
            document.querySelector('#left').dispatchEvent(new MouseEvent('mouseover', { bubbles: true, relatedTarget: document.body }));
        });
        await expect.poll(() => fonts.length).toBeGreaterThan(0);
        await expect(page.getByRole('tooltip')).toHaveText('Left');
        const gap = () => page.evaluate(() => document.querySelector('#left').getBoundingClientRect().left
            - document.querySelector('[role=tooltip]').getBoundingClientRect().right);
        await expect.poll(gap).toBeGreaterThanOrEqual(0);
        release();
        await page.evaluate(async () => { await document.fonts.ready; });
        await expect.poll(gap).toBeGreaterThanOrEqual(0);
        await expect.poll(gap).toBeLessThan(0.1);
        await expect(page.getByRole('tooltip')).toHaveText('Left');
    } finally {
        release();
    }
});

const chartAndMapChunks = /\/build\/(renderer|maps)-[^/]+\.js$/;
const chartSpec = JSON.stringify({ xAxis: {}, yAxes: [{}], series: [{ name: 'Distance', data: [[1, 2]] }] });
const chartMarkup = `<div style="height:240px" data-runalyze-chart='${chartSpec}'></div>`;
const mapMarkup = '<div id="route" style="height:240px" data-runalyze-map="{}"></div>';

test('chart mutations stay local and preserve charts moved within the page', async ({ page }) => {
    await openFixture(page, '<section>' + chartMarkup + '</section>' + chartMarkup);
    await expect(page.locator('[data-runalyze-chart] canvas')).toHaveCount(2);

    const counts = await page.evaluate(async () => {
        const attribute = 'data-runalyze-chart';
        const selector = '[' + attribute + ']';
        const [chart, peer] = document.querySelectorAll(selector);
        const canvas = chart.querySelector('canvas');
        const section = chart.parentElement;
        const query = document.querySelectorAll.bind(document);
        const read = peer.getAttribute.bind(peer);
        let scans = 0;
        let peerReads = 0;
        document.querySelectorAll = value => {
            if (value === selector) scans++;
            return query(value);
        };
        peer.getAttribute = name => {
            if (name === attribute) peerReads++;
            return read(name);
        };

        for (let i = 0; i < 100; i++) {
            chart.setAttribute(attribute, chart.dataset.runalyzeChart);
            await Promise.resolve();
        }
        document.body.append(section);
        await Promise.resolve();
        const preserved = chart.querySelector('canvas') === canvas;
        section.remove();
        await Promise.resolve();
        const disposed = !chart.querySelector('canvas');
        document.body.append(section);
        return { scans, peerReads, preserved, disposed };
    });
    expect(counts).toEqual({ scans: 0, peerReads: 0, preserved: true, disposed: true });
    await expect(page.locator('section canvas')).toBeVisible();
});

function observeFeatureRequests(page) {
    const requests = [];
    page.on('request', request => {
        const match = new URL(request.url()).pathname.match(chartAndMapChunks);
        if (match) requests.push(match[1]);
    });
    return requests;
}

test('hidden panels load charts and maps independently when opened', async ({ page }) => {
    const requests = observeFeatureRequests(page);
    await openFixture(page, `<div data-runalyze-chart-group>
        <button data-runalyze-chart-tab="plot">Plot</button>
        <button data-runalyze-chart-tab="map">Map</button>
        <div hidden data-runalyze-chart-panel="plot">${chartMarkup}</div>
        <div hidden data-runalyze-chart-panel="map">${mapMarkup}</div>
    </div>`);
    await page.waitForLoadState('networkidle');
    expect(requests).toEqual([]);

    await page.getByRole('button', { name: 'Plot' }).press('Enter');
    await expect(page.locator('canvas')).toBeVisible();
    expect(requests).toEqual(['renderer']);
    await page.getByRole('button', { name: 'Map' }).click();
    await expect(page.locator('#route')).toHaveClass(/leaflet-container/);
    await page.getByRole('button', { name: 'Plot' }).click();
    await expect(page.locator('canvas')).toBeVisible();
    expect(requests).toEqual(['renderer', 'maps']);
});

test('far-off fragments wait for scrolling and removed targets cannot start a download', async ({ page }) => {
    const requests = observeFeatureRequests(page);
    await page.setViewportSize({ width: 390, height: 700 });
    await openFixture(page, '<div style="height:4000px"></div><section></section>');
    await page.locator('section').evaluate((section, markup) => {
        section.innerHTML = markup;
        fixtureApp.reinit();
    }, chartMarkup + mapMarkup);
    await page.waitForLoadState('networkidle');
    expect(requests).toEqual([]);
    await page.locator('section').evaluate(section => {
        section.querySelector('[data-runalyze-chart]').removeAttribute('data-runalyze-chart');
        section.querySelector('#route').remove();
        section.scrollIntoView();
    });
    await page.waitForFunction(() => window.scrollY > 0);
    await page.locator('section > div').evaluate((element, spec) => {
        element.dataset.runalyzeChart = spec;
    }, chartSpec);
    await expect(page.locator('canvas')).toBeVisible();
    expect(requests).toEqual(['renderer']);
    await page.evaluate(markup => {
        window.scrollTo(0, 0);
        document.querySelector('section').insertAdjacentHTML('beforeend', markup);
        fixtureApp.reinit();
    }, mapMarkup);
    await expect(page.locator('#route')).not.toBeInViewport();
    await page.locator('#route').scrollIntoViewIfNeeded();
    await expect(page.locator('#route')).toHaveClass(/leaflet-container/);
    expect(requests).toEqual(['renderer', 'maps']);
});

test('a chart and map just below the fold start loading before scrolling', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 700 });
    await openFixture(page, `<div style="height:820px"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr">${chartMarkup}${mapMarkup}</div>`);
    await expect(page.locator('canvas')).toBeVisible();
    await expect(page.locator('#route')).toHaveClass(/leaflet-container/);
    await expect(page.locator('canvas')).not.toBeInViewport();
    await expect(page.locator('#route')).not.toBeInViewport();
});

test('browsers without IntersectionObserver still initialize charts and maps', async ({ page }) => {
    await page.addInitScript(() => { delete window.IntersectionObserver; });
    await openFixture(page, chartMarkup + mapMarkup);
    await expect(page.locator('canvas')).toBeVisible();
    await expect(page.locator('#route')).toHaveClass(/leaflet-container/);
});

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
        document.querySelector('#main').innerHTML = '<div id="route" style="height:150px" data-runalyze-map="{}"></div><select multiple data-runalyze-multi-select><option value="1">One</option><option value="2">Two</option></select>';
        fixtureApp.reinit();
        fixtureApp.reinit();
    });
    await expect.poll(() => [...requests].sort()).toEqual(['maps', 'multi-select']);
    await page.evaluate(() => {
        window.removedSelect = document.querySelector('select');
        window.removedMap = document.querySelector('#route');
        document.querySelector('#main').innerHTML = '<div id="route" style="height:150px" data-runalyze-map="{}"></div><select multiple data-runalyze-multi-select><option value="1">One</option><option value="2">Two</option></select>';
        fixtureApp.reinit();
    });
    release();
    await page.waitForFunction(() => window.fixtureApp.getMap()?.Routes && document.querySelector('select').tomselect);
    expect(await page.evaluate(() => [typeof window.L, typeof window.RunalyzeLeaflet])).toEqual(['undefined', 'undefined']);
    await expect(page.locator('#route')).toHaveClass(/leaflet-container/);
    expect(await page.evaluate(() => window.removedMap.classList.contains('leaflet-container'))).toBe(false);
    await expect(page.locator('.ts-wrapper')).toHaveCount(1);
    expect(await page.evaluate(() => Boolean(window.removedSelect.tomselect))).toBe(false);

    await page.evaluate(() => {
        window.firstSelect = document.querySelector('select');
        window.firstSelect.tomselect.addItem('1');
        fixtureApp.reinit();
    });
    await expect(page.locator('select')).toHaveValues(['1']);
    await page.evaluate(() => {
        document.querySelector('#main').innerHTML = '<select multiple data-runalyze-multi-select><option value="3">Three</option></select>';
        fixtureApp.reinit();
    });
    await page.waitForFunction(() => !window.firstSelect.tomselect && document.querySelector('select').tomselect);
    await expect(page.locator('.ts-wrapper')).toHaveCount(1);
    expect([...requests].sort()).toEqual(['maps', 'multi-select']);
});

test('failed feature requests keep the native select and upload controls usable', async ({ page }) => {
    await page.route(url => featureChunks.test(url.pathname), route => route.abort());
    await openFixture(page, `
        <div class="loading" style="height:150px" data-runalyze-map="{}" data-map-error="Map unavailable"></div>
        <label for="sports">Sports</label><select id="sports" multiple data-runalyze-multi-select><option value="1">One</option><option value="2">Two</option></select>
        <div data-runalyze-activity-upload data-upload-endpoint="/fixture/upload" data-csrf-token="fixture" data-import-url="/fixture/import" data-upload-error="Upload unavailable"><input type="file" data-extensions=".fit"></div>
    `);
    await expect(page.getByRole('alert')).toHaveText('Map unavailable');
    await expect(page.locator('[data-runalyze-map]')).not.toHaveClass(/loading/);
    await page.getByLabel('Sports').selectOption(['2']);
    await expect(page.getByLabel('Sports')).toHaveValues(['2']);
    await expect(page.locator('.ts-wrapper')).toHaveCount(0);

    const upload = page.locator('input[type=file]');
    await upload.setInputFiles({ name: 'test.fit', mimeType: 'application/octet-stream', buffer: Buffer.from('fixture') });
    await expect(page.getByText('Upload unavailable')).toBeVisible();
    await expect(upload).toBeEnabled();
    await expect(page.locator('[data-runalyze-activity-upload]')).not.toHaveClass(/loading/);
});

test('a failed activity editor module leaves native fields and continuation usable on replacement', async ({ page }) => {
    const requests = [];
    await page.route(/\/build\/activity-form-[^/]+\.js$/, route => {
        requests.push(route.request().url());
        return route.abort();
    });
    const form = id => `<form id="activity" data-activity-form data-activity-form-multi-id="${id}"
        data-activity-form-save-label="Save" data-activity-form-continue-label="Save and continue">
        <p data-activity-form-load-error hidden role="alert">Activity editor unavailable</p>
        <label for="title">Title</label><input id="title" name="title">
        <input type="hidden" id="activity_next-multi-editor" name="next">
        <input type="submit" value="Save"></form>`;
    await openFixture(page, `<div id="multi-editor-navigation"><span class="multi-edit-position"></span>
        <div data-activity="10"><button class="multi-edit-open">First</button></div>
        <div data-activity="20"><button class="multi-edit-open">Second</button></div></div>${form(10)}`);
    await expect(page.getByRole('alert')).toHaveText('Activity editor unavailable');
    await expect(page.locator('#activity')).not.toHaveAttribute('data-activity-form-ready', 'true');
    await expect(page.locator('#activity_next-multi-editor')).toHaveValue('20');
    await expect(page.getByRole('button', { name: 'Save and continue' })).toBeEnabled();
    await page.getByLabel('Title').fill('Still editable');
    await page.evaluate(() => {
        document.querySelector('#activity').addEventListener('submit', event => {
            event.preventDefault();
            window.submittedTitle = new FormData(event.target).get('title');
        });
    });
    await page.getByRole('button', { name: 'Save and continue' }).click();
    expect(await page.evaluate(() => window.submittedTitle)).toBe('Still editable');

    await page.evaluate(markup => {
        document.querySelector('#activity').outerHTML = markup;
        fixtureApp.reinit();
        fixtureApp.reinit();
    }, form(20));
    await expect(page.getByRole('alert')).toHaveText('Activity editor unavailable');
    await expect(page.locator('#activity')).not.toHaveAttribute('data-activity-form-ready', 'true');
    await expect(page.locator('[data-activity="20"]')).toHaveClass(/highlight/);
    await expect(page.locator('#activity_next-multi-editor')).toHaveValue('');
    await expect(page.getByRole('button', { name: 'Save', exact: true })).toBeEnabled();
    expect(requests).toHaveLength(1);
    expect(await page.evaluate(() => typeof fixtureApp.ActivityForm)).toBe('undefined');
});

test('the first chart fragment loads the renderer once and later charts reuse it', async ({ page }) => {
    const requests = [];
    page.on('request', request => {
        if (/\/build\/renderer-[^/]+\.js$/.test(request.url())) {
            requests.push(request.url());
        }
    });
    await openFixture(page);
    expect(requests).toEqual([]);

    const appendChart = () => page.evaluate(() => {
        const chart = document.createElement('div');
        chart.style.height = '300px';
        chart.dataset.runalyzeChart = JSON.stringify({
            xAxis: {}, yAxes: [{}], series: [{ name: 'Distance', data: [[1, 2], [2, 4]] }]
        });
        document.querySelector('#main').append(chart);
    });
    const canvases = page.locator('[data-runalyze-chart] canvas');
    await appendChart();
    await expect(canvases.first()).toBeVisible();
    await appendChart();
    await expect(canvases).toHaveCount(2);
    expect(requests).toHaveLength(1);
});

test('invalid charts report localized errors and recover independently when corrected', async ({ page }) => {
    const valid = JSON.stringify({ xAxis: {}, yAxes: [{}], series: [{ name: 'Distance', data: [[1, 2]] }] });
    await openFixture(page, `
        <div id="broken" class="loading" role="img" aria-label="Distance" style="height:240px"
             data-runalyze-chart="{" data-runalyze-chart-error="Diagramm nicht verfügbar"></div>
        <div id="invalid" style="height:190px" data-runalyze-chart="{}" data-runalyze-chart-error="Graphique indisponible"></div>
        <div id="healthy" style="height:200px" data-runalyze-chart='${valid}'></div>`);

    await expect(page.locator('#healthy canvas')).toBeVisible();
    await expect(page.getByRole('alert')).toHaveText(['Diagramm nicht verfügbar', 'Graphique indisponible']);
    const broken = page.locator('#broken');
    await expect(broken).not.toHaveClass(/loading/);
    await expect(broken).not.toHaveAttribute('aria-label');
    await broken.evaluate((element, data) => { element.dataset.runalyzeChart = data; }, valid);
    await expect(broken.locator('canvas')).toBeVisible();
    await expect(broken).toHaveCSS('height', '240px');
    await expect(broken).toHaveRole('img');
    await expect(broken).toHaveAccessibleName('Distance');
    await expect(page.getByRole('alert')).toHaveText('Graphique indisponible');

    const invalid = page.locator('#invalid');
    await invalid.evaluate(element => element.removeAttribute('data-runalyze-chart'));
    await expect(invalid).toBeEmpty();
    await expect(invalid).not.toHaveAttribute('role');
    await expect(invalid).toHaveCSS('height', '190px');
    await expect(page.locator('canvas')).toHaveCount(2);
});

test('a failed chart renderer shows an error on current and later charts until reload', async ({ page }) => {
    const requests = [];
    let fail = true;
    await page.route(/\/build\/renderer-[^/]+\.js$/, route => {
        requests.push(route.request().url());
        return fail ? route.abort() : route.continue();
    });
    const specification = { xAxis: {}, yAxes: [{}], series: [{ name: 'Distance', data: [[1, 2], [2, 4]] }] };
    const chart = `<div role="img" aria-label="Chart" class="loading" data-runalyze-chart='${JSON.stringify(specification)}' data-runalyze-chart-error="Chart unavailable" style="height:300px"></div>`;
    await openFixture(page, chart);
    await expect(page.getByRole('alert')).toHaveText('Chart unavailable');
    await expect(page.locator('[data-runalyze-chart]')).not.toHaveClass(/loading/);

    await page.evaluate(markup => {
        document.querySelector('#main').innerHTML = markup + markup;
    }, chart);
    await expect(page.getByRole('alert')).toHaveText(['Chart unavailable', 'Chart unavailable']);
    await expect(page.locator('[data-runalyze-chart].loading')).toHaveCount(0);
    expect(requests).toHaveLength(1);

    fail = false;
    await page.reload();
    await expect(page.locator('[data-runalyze-chart] canvas').first()).toBeVisible();
    await expect(page.getByRole('alert')).toHaveCount(0);
    expect(requests).toHaveLength(2);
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

test('retired table sorting stays absent after fragment replacement', async ({ page }) => {
    const requests = [];
    await page.route(/\/build\/table-sorting-[^/]+\.js$/, route => {
        requests.push(route.request().url());
        return route.abort();
    });
    const markup = '<table data-runalyze-tablesorter><thead><tr><th>Number</th></tr></thead><tbody><tr><td>20</td></tr><tr><td>3</td></tr></tbody></table>';
    await openFixture(page, markup);
    await expect(page.locator('tbody tr')).toHaveText(['20', '3']);
    await page.evaluate(markup => {
        document.querySelector('#main').innerHTML = markup;
        fixtureApp.reinit();
        fixtureApp.reinit();
    }, markup);
    await expect(page.locator('tbody tr:visible')).toHaveCount(2);
    expect(await page.evaluate(() => [
        typeof window.jQuery,
        typeof window.$,
        typeof fixtureApp.Tablesorter
    ])).toEqual(Array(3).fill('undefined'));
    expect(requests).toEqual([]);
});

test('a shared widget loads only the map near the viewport and localizes fullscreen', async ({ page }) => {
    const scripts = build.entryPoints.widget.js.map(path => `<script type="module" src="/${path}"></script>`).join('');
    const requests = [];
    page.on('request', request => {
        if (request.resourceType() === 'script') requests.push(new URL(request.url()).pathname);
    });
    await page.route('https://*.openstreetmap.org/**', route => route.fulfill({ body: '' }));
    await page.route('**/widget-fixture', route => route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html>${scripts}
            <div hidden data-runalyze-options data-shared-view="true" data-texts='{"fullscreen":"Vollbild"}'></div>
            <div style="height:300vh"></div>${mapMarkup}`
    }));
    await page.goto('/widget-fixture');
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(requests.some(path => path.includes('/maps-'))).toBe(false);
    await page.locator('#route').scrollIntoViewIfNeeded();
    const fullscreen = page.getByRole('button', { name: 'Vollbild' });
    await fullscreen.click();
    await expect(fullscreen).toHaveAttribute('aria-pressed', 'true');
    expect(requests.filter(path => path.includes('/maps-'))).toHaveLength(1);
    expect(requests.filter(path => /\/(runtime-full|renderer|activity-form|upload)-/.test(path))).toEqual([]);
});

test('the map loads and toggles fullscreen from the keyboard without jQuery', async ({ page }) => {
    await page.route('https://*.openstreetmap.org/**', route => route.fulfill({ body: '' }));
    await openFixture(page);
    await page.evaluate(() => {
        const container = document.createElement('div');
        container.id = 'test-map';
        container.style.cssText = 'height:300px;width:400px';
        container.dataset.runalyzeMap = JSON.stringify({
            routes: [{ id: 1, segments: [[[50, 8], [50.01, 8.01]]] }]
        });
        document.querySelector('#main').append(container);
        fixtureApp.reinit();
    });

    const button = page.locator('#test-map button.leaflet-control-zoom-full');
    await expect(button).toHaveAccessibleName('Fullscreen');
    await expect(button).toHaveAttribute('aria-pressed', 'false');
    await button.press('Enter');
    await expect(button).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('#test-map')).toHaveClass(/fullscreen/);
    await button.press('Space');
    await expect(button).toHaveAttribute('aria-pressed', 'false');
    await expect(page.locator('#test-map')).not.toHaveClass(/fullscreen/);
    expect(await page.evaluate(() => [typeof window.$, typeof window.jQuery])).toEqual(['undefined', 'undefined']);
});

test.describe('map controls on touch screens', () => {
    test.use({ hasTouch: true, viewport: { width: 390, height: 844 } });

    test('fullscreen follows the device theme and respects the account override', async ({ page }) => {
        await page.emulateMedia({ colorScheme: 'light' });
        await page.route('https://*.openstreetmap.org/**', route => route.fulfill({ body: '' }));
        await openFixture(page, '<div id="test-map" class="map" data-runalyze-map="{}"></div>');
        for (const path of build.entryPoints.ui.css) {
            await page.addStyleTag({ url: '/' + path });
        }

        const button = page.locator('#test-map button.leaflet-control-zoom-full');
        const tiles = page.locator('#test-map .leaflet-tile-pane');
        if (await page.evaluate(() => matchMedia('(pointer: coarse)').matches)) {
            await expect(button).toHaveCSS('width', '44px');
            await expect(button).toHaveCSS('height', '44px');
        }
        await expect(button).toHaveCSS('background-color', 'rgb(255, 255, 255)');

        await page.emulateMedia({ colorScheme: 'dark' });
        await expect(button).toHaveCSS('background-color', 'rgb(15, 26, 66)');
        await expect(tiles).toHaveCSS('filter', 'brightness(0.75)');
        await page.evaluate(() => { document.documentElement.dataset.theme = 'runalyze'; });
        await expect(button).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await expect(tiles).toHaveCSS('filter', 'brightness(1)');
        await button.tap();
        await expect(button).toHaveAttribute('aria-pressed', 'true');
        await button.tap();
        await expect(button).toHaveAttribute('aria-pressed', 'false');
    });
});

test('the lazy editor initializes only the current form without legacy adapters', async ({ page }) => {
    const requests = [];
    let release;
    const delayed = new Promise(resolve => { release = resolve; });
    await page.route(/\/build\/activity-form-[^/]+\.js$/, async route => {
        requests.push(route.request().url());
        await delayed;
        await route.continue();
    });
    await openFixture(page);
    expect(requests).toEqual([]);
    const form = `
        <form id="activity" data-activity-form>
            <input type="hidden" name="distance-to-km-factor" value="1">
            <input id="activity_s" value="50:00">
            <input id="activity_distance" value="10">
            <input id="activity_pace">
        </form>`;
    await page.evaluate(markup => {
        document.querySelector('#main').innerHTML = markup;
        fixtureApp.reinit();
    }, form);
    await expect.poll(() => requests.length).toBe(1);
    const previous = await page.locator('#activity').elementHandle();
    await page.evaluate(markup => {
        document.querySelector('#main').innerHTML = markup;
        fixtureApp.reinit();
        fixtureApp.reinit();
    }, form);
    release();
    await expect(page.locator('#activity')).toHaveAttribute('data-activity-form-ready', 'true');
    await expect(page.locator('#activity_pace')).toHaveValue('5:00');
    expect(await previous.evaluate(element => element.hasAttribute('data-activity-form-ready'))).toBe(false);
    expect(requests).toHaveLength(1);
    expect(await page.evaluate(() => [
        'ActivityForm', 'Common', 'Formatter', 'Config', 'Options', 'Overlay', 'Feature'
    ].filter(name => name in window.fixtureApp))).toEqual([]);
    expect(await page.evaluate(() => typeof window.jQuery)).toBe('undefined');
});

test('dashboard replacement keeps the selection and registers each action once', async ({ page }) => {
    const requests = [];
    await page.route('**/activity/42', route => {
        requests.push(route.request().url());
        return route.fulfill({ contentType: 'text/html', body: '<p>Run details</p>' });
    });
    const row = '<tr id="training_42" class="training"><td><a class="training" href="/activity/42" rel="42">Run</a></td></tr>';
    await openFixture(page, `
        <div id="data-browser"><table><tbody>${row}</tbody></table></div>
        <div id="statistics-inner"></div>
        <button data-runalyze-statistics-reload>Reload activity</button>
    `);
    await page.getByRole('link', { name: 'Run' }).press('Enter');
    await expect(page.locator('#statistics-inner')).toHaveText('Run details');
    await page.evaluate(row => {
        document.querySelector('#data-browser tbody').innerHTML = row;
        document.querySelector('#statistics-inner').replaceChildren();
        fixtureApp.init();
        fixtureApp.reinit();
    }, row);
    await expect(page.locator('#training_42')).toHaveClass(/highlight/);
    await page.getByRole('button', { name: 'Reload activity' }).press('Space');
    await expect(page.locator('#statistics-inner')).toHaveText('Run details');
    expect(requests).toHaveLength(2);
    expect(await page.evaluate(() => [
        'Panels', 'DataBrowser', 'Statistics', 'Training'
    ].filter(name => name in window.fixtureApp))).toEqual([]);
});

test('race distances adapt to the available width and year selection changes the visible points', async ({ page }) => {
    const ticks = [0.06, 0.1, 0.2, 0.4, 0.8, 1.5, 3, 5, 10, 21.1, 42.2];
    await page.route('**/results.json', route => route.fulfill({
        json: ticks.map((distance, index) => ({
            sport_id: 1, distance, duration: distance * 240, age_grade: 0.65 + index / 100,
            name: 'Race ' + index, date: (index % 2 ? '2024' : '2025') + '-06-01'
        }))
    }));
    const options = {
        url: '/results.json', sportId: 1, mainDistances: ticks, mainDistanceTicks: ticks,
        ageStandardTimes: [], ageStandardVO2max: [],
        labels: { bestResult: 'Best', date: 'Date', result: 'Result', ageGrade: 'Age grade' }
    };
    await page.setViewportSize({ width: 390, height: 800 });
    await openFixture(page, `<section data-runalyze-race-performance='${JSON.stringify(options)}'>
        <input type="checkbox" data-runalyze-race-pb>
        <input type="checkbox" data-runalyze-race-standard>
        <select data-runalyze-race-value><option value="agegrade">Age grade</option></select>
        <select data-runalyze-race-year><option value="all">All</option><option>2025</option></select>
        <div class="race-performance-chart scatterplot" data-runalyze-race-plot></div>
    </section>`);
    for (const path of build.entryPoints.ui.css) await page.addStyleTag({ url: '/' + path });
    const plot = page.locator('[data-runalyze-race-plot]');
    const labels = plot.locator('.x.axis text');
    await expect(labels).toHaveCount(ticks.length);
    await page.evaluate(() => document.fonts.ready);
    for (const width of [320, 390, 768, 1280, 390]) {
        await page.setViewportSize({ width, height: 800 });
        await expect.poll(() => plot.evaluate(el => Number(el.querySelector('svg').getAttribute('width')) === el.clientWidth)).toBe(true);
        const visible = await labels.evaluateAll(nodes => nodes.filter(node => getComputedStyle(node).visibility !== 'hidden')
            .map(node => ({ text: node.textContent, left: node.getBoundingClientRect().left, right: node.getBoundingClientRect().right })));
        expect(visible[0].text).toBe('60m');
        expect(visible.at(-1).text).toBe('42.2 km');
        if (width >= 768) expect(visible).toHaveLength(ticks.length);
        for (let i = 1; i < visible.length; i++) expect(visible[i].left).toBeGreaterThan(visible[i - 1].right);
    }

    await page.locator('[data-runalyze-race-year]').selectOption('2025');
    const first = plot.getByRole('button', { name: /Race 0,/ });
    const second = plot.getByRole('button', { name: /Race 1,/ });
    await expect(first).toHaveCSS('fill-opacity', '1');
    await expect(first).toHaveClass(/current-year/);
    await expect(second).not.toHaveClass(/current-year/);
    await expect(second).toHaveCSS('fill-opacity', '1');
    await expect(second).toHaveCSS('fill', 'rgb(111, 125, 163)');
    await expect(second).toHaveCSS('r', '2.5px');
    await page.locator('[data-runalyze-race-year]').selectOption('all');
    await expect(second).toHaveCSS('fill-opacity', '1');
    await expect(second).toHaveCSS('r', '3.5px');
    for (const [theme, color] of [['runalyze', 'rgb(11, 21, 56)'], ['runalyze-dark', 'rgb(238, 243, 255)']]) {
        await page.evaluate(name => document.documentElement.dataset.theme = name, theme);
        await expect(plot.locator('.annotation-note-title')).toHaveCSS('fill', color);
    }
    await page.evaluate(() => document.documentElement.removeAttribute('data-theme'));
    await expect(plot.locator('circle[tabindex="0"]')).toHaveCount(1);
    await first.focus();
    await first.press('ArrowRight');
    await expect(second).toBeFocused();
    await second.press('Enter');
    await expect(second).toHaveAttribute('aria-pressed', 'true');
    await expect(plot.locator('#crossbar-info .title')).toHaveText('Race 1');
    await second.press('Escape');
    await expect(plot.locator('#crossbar-info')).toBeHidden();
    await expect(second).toHaveAttribute('aria-pressed', 'false');
    await second.press('Space');
    await expect(second).toHaveAttribute('aria-pressed', 'true');
    await second.press('ArrowLeft');
    await expect(first).toBeFocused();
});

test.describe('climb profiles on touch screens', () => {
    test.use({ hasTouch: true, viewport: { width: 390, height: 844 } });

    test('tapping a climb opens the matching native details and reuses its profile', async ({ page }) => {
        const options = {
            distance: [0, 0.125, 0.25, 0.375, 0.5, 0.625],
            elevation: [100, 100, 125, 150, 175, 200],
            time: [0, 10, 25, 45, 70, 100],
            climbs: [{ indexStart: 0, indexEnd: 3, distanceStart: 0.125, distance: 0.375,
                elevation: 75, gradient: 20, scoreFietsSum: 1.5, category: '4' }],
            units: {
                distance: { conversion: 'factor', multiplier: 1 },
                elevation: { conversion: 'factor', multiplier: 1000 },
                pace: { conversion: 'factor', multiplier: 1 }
            }
        };
        await openFixture(page, `<section data-runalyze-climb-score='${JSON.stringify(options)}'>
            <div id="hill-score-elevation-plot"></div><p data-climb-empty></p><ul id="climb-list"></ul>
            <template data-climb-template><li><details><summary>Climb</summary>
            <div data-climb-profile></div></details></li></template></section>`);
        for (const path of build.entryPoints.ui.css) await page.addStyleTag({ url: '/' + path });
        const badge = page.locator('.climb-badge');
        await expect(badge.locator('circle')).toHaveAttribute('r', '9');
        await expect(badge.locator('text')).toHaveText('4');
        await expect(badge.locator('text')).toHaveCSS('font-size', '12px');
        await expect(badge.locator('text')).toHaveCSS('font-weight', '700');
        await badge.tap();
        await expect(page.locator('details')).toHaveAttribute('open', '');
        await expect(page.locator('[data-climb-profile] svg')).toBeVisible();
        const gradientLabel = page.locator('[data-climb-profile] svg text.c').first();
        for (const [theme, foreground, background, climbColor, badgeColor, badgeText] of [
            ['runalyze', 'rgb(11, 21, 56)', 'rgb(255, 255, 255)', 'rgb(34, 71, 209)', 'rgb(16, 39, 127)', 'rgb(255, 255, 255)'],
            ['runalyze-dark', 'rgb(238, 243, 255)', 'rgb(15, 26, 66)', 'rgb(91, 130, 245)', 'rgb(153, 184, 253)', 'rgb(6, 16, 47)']
        ]) {
            await page.evaluate(name => document.documentElement.dataset.theme = name, theme);
            await expect(gradientLabel).toHaveCSS('fill', foreground);
            await expect(gradientLabel).toHaveCSS('stroke', background);
            await expect(gradientLabel).toHaveCSS('paint-order', 'stroke');
            await expect(badge.locator('circle')).toHaveCSS('fill', badgeColor);
            await expect(badge.locator('text')).toHaveCSS('fill', badgeText);
            await expect(page.locator('.climb-profile')).toHaveCSS('fill', climbColor);
            await expect(page.locator('.climb-gradient').first()).toHaveCSS('fill', climbColor);
        }
        await page.evaluate(() => document.documentElement.removeAttribute('data-theme'));
        await badge.tap();
        await expect(page.locator('[data-climb-profile]')).toBeHidden();
        await page.locator('summary').press('Enter');
        await expect(page.locator('[data-climb-profile] svg')).toHaveCount(1);
        await expect(page.locator('.climb')).toHaveClass(/clicked/);
    });
});
