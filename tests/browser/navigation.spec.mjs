import AxeBuilder from '@axe-core/playwright';
import { expect, requestFixtureFragment, signIn, test, waitForApplication } from './support.mjs';

const phone = { width: 320, height: 640 };
const navigation = (page) => page.locator('#navigation');

const expectNoAccessibilityProblems = async (page, selector) => {
    const { violations } = await new AxeBuilder({ page }).include(selector).analyze();

    expect(violations).toEqual([]);
};

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.waitForURL('**/dashboard');
    await waitForApplication(page);
});

test('the curves of the logo stay in place when the menu opens and the name moves next to them', async ({ page }) => {
    const box = part => navigation(page).locator(`.logo use[href$="#${part}"]`).evaluate(element => {
        const { x, y, width, height } = element.getBoundingClientRect();

        return { x, y, width, height };
    });
    await page.mouse.move(900, 500);
    await expect.poll(async () => (await box('runalyze')).x).toBeLessThan(20);
    const [curves, name] = [await box('curves'), await box('runalyze')];
    expect(name.y).toBeGreaterThan(curves.y + curves.height / 2);

    await navigation(page).getByRole('link', { name: 'Calendar', exact: true }).hover();
    await expect.poll(async () => (await navigation(page).boundingBox()).width).toBe(256);
    await expect(navigation(page).locator('.logo-runalyze')).toHaveCSS('transform', 'none');
    await expect.poll(async () => (await box('runalyze')).x).toBeGreaterThan(60);
    expect(await box('curves')).toEqual(curves);
});

test('the login page shows the logo in one line', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto('/en/login');

    expect((await page.getByAltText('Runalyze Next').boundingBox()).width).toBe(208);
});

test('the sidebar opens search as a page beside the panels', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await navigation(page).locator('summary', { hasText: 'Configuration' }).click();
    await expect(navigation(page).getByRole('link', { name: 'Dataset' })).toBeVisible();
    await expect.poll(async () => (await navigation(page).boundingBox()).width).toBe(256);
    await expectNoAccessibilityProblems(page, '#navigation');
    await expectNoAccessibilityProblems(page, '#headline');
    await navigation(page).getByRole('link', { name: 'Search', exact: true }).click();
    await expect(page).toHaveURL(/\/search$/);
    await expect(page.locator('#main')).toContainText('Search for activities');
    await expect(page.locator('#overlay')).toBeHidden();

    await waitForApplication(page);
    await expect(page.locator('#panels > .panel').first()).toBeVisible();
    const [mainBox, panelsBox] = await Promise.all([page.locator('#main').boundingBox(), page.locator('#panels').boundingBox()]);
    expect(panelsBox.x).toBeGreaterThanOrEqual(mainBox.x + mainBox.width - 1);
    // The space belongs to the content, a second one of the panels would double it.
    await expect(page.locator('#panels')).toHaveCSS('padding-inline-start', '0px');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(1280);
    await page.goBack();
    await expect(page.locator('#data-browser')).toBeVisible();
});

const configurationPages = [
    ['/settings/general', 'General settings'],
    ['/settings/plugins', 'Plugins'],
    ['/settings/dataset', 'Dataset'],
    ['/settings/sport', 'Sport types'],
    ['/settings/tags', 'Activity tags'],
    ['/settings/equipment', 'Equipment'],
];

for (const [device, size] of [['phones', phone], ['wide screens', { width: 1280, height: 800 }]]) {
    for (const [path, name] of configurationPages) {
        test(`${name} opens in main on ${device}`, async ({ page }) => {
            await page.setViewportSize(size);
            const panelIds = await page.locator('#panels > .panel').evaluateAll(panels => panels.map(panel => panel.id));
            expect(panelIds.length).toBeGreaterThan(0);
            if (device === 'phones') {
                await page.getByRole('button', { name: 'Menu', exact: true }).click();
            }
            await navigation(page).locator('summary', { hasText: 'Configuration' }).click();
            await navigation(page).getByRole('link', { name, exact: true }).click();
            await expect(page).toHaveURL(new RegExp(`${path}$`));
            await expect(page.locator('main#page #main[data-runalyze-dashboard-url] header h1')).toBeVisible();
            await waitForApplication(page);
            await expect(page.locator('#panels > .panel')).toHaveCount(panelIds.length);
            await expect(page.locator('#panels')).toBeVisible();
            expect(await page.locator('#panels > .panel').evaluateAll(panels => panels.map(panel => panel.id))).toEqual(panelIds);
            const [mainBox, panelsBox] = await Promise.all([page.locator('#main').boundingBox(), page.locator('#panels').boundingBox()]);
            if (device === 'phones') {
                expect(panelsBox.y).toBeGreaterThanOrEqual(mainBox.y + mainBox.height - 1);
            } else {
                expect(panelsBox.x).toBeGreaterThanOrEqual(mainBox.x + mainBox.width - 1);
            }
            await expect(page.locator('#ajax')).toBeHidden();
            await expect(page.locator('#overlay')).toBeHidden();
            await expect(navigation(page).locator('[aria-current="page"]')).toHaveAttribute('href', path);
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(size.width);
            await page.goBack();
            await expect(page).toHaveURL(/\/dashboard$/);
        });
    }
}

test('all pages have the panels and a title of the same size at the same place', async ({ page }) => {
    await page.setViewportSize({ width: 1536, height: 900 });
    const layout = () => page.evaluate(() => {
        const title = document.querySelector('#main h1');
        const { fontSize, fontWeight, fontStretch } = getComputedStyle(title);
        const panels = document.querySelector('#panels').getBoundingClientRect();
        const { left, top } = title.getBoundingClientRect();
        return { fontSize, fontWeight, fontStretch, left: left - document.querySelector('#main').getBoundingClientRect().left, top: Math.round(top), panelsLeft: panels.left, panelsTop: panels.top };
    });
    const overview = await layout();
    const activity = await page.locator('#data-browser a.training').first().getAttribute('rel');

    for (const path of ['/calendar', '/activities', '/activity-sum', '/analysis', '/search', '/tools/tables', '/activity/new', '/activity/upload', '/settings/general', '/body-values/table', '/dashboard/help', '/glossary/', '/admin', `/activity/${activity}`]) {
        await page.goto(path);
        expect(await layout(), path).toEqual(overview);
        await waitForApplication(page);
    }
});

test('the menu only shows the entries of the item below the mouse', async ({ page }) => {
    const width = async () => (await navigation(page).boundingBox()).width;
    const heading = name => navigation(page).locator('nav > * .navigation-label').getByText(name, { exact: true });
    const contentLeft = async () => (await page.locator('#main').boundingBox()).x;
    await page.mouse.move(900, 500);
    await expect.poll(width).toBe(72);
    await expect(heading('Calendar')).toHaveCSS('opacity', '0');
    const left = await contentLeft();

    await navigation(page).locator('summary', { hasText: 'Tools' }).hover();
    await expect.poll(width).toBe(256);
    await expect(heading('Tools')).toHaveCSS('opacity', '1');
    await expect(navigation(page).getByRole('link', { name: 'ANOVA' })).toBeVisible();
    await expect(navigation(page).getByRole('link', { name: 'Glossary' })).toBeHidden();
    await expectNoAccessibilityProblems(page, '#navigation');
    expect(await contentLeft()).toBe(left);

    await navigation(page).locator('nav > a[href="/calendar"]').hover();
    await expect(heading('Calendar')).toHaveCSS('opacity', '1');
    await expect(heading('Tools')).toHaveCSS('opacity', '0');
    await expect(navigation(page).getByRole('link', { name: 'ANOVA' })).toBeHidden();

    await page.mouse.move(900, 500);
    await expect.poll(width).toBe(72);
});

test('the menu stays open next to the page if one of its sub-entries is selected', async ({ page }) => {
    const box = selector => page.locator(selector).boundingBox();

    for (const path of ['/tools/anova', '/settings/sport', '/glossary/rpe', '/admin']) {
        await page.goto(path);
        await waitForApplication(page);
        await page.mouse.move(900, 500);
        await expect(navigation(page).locator('details[open] [aria-current="page"]'), path).toBeVisible();
        const [menu, main] = await Promise.all([box('#navigation'), box('#main')]);
        expect(menu.width, path).toBe(256);
        expect(main.x, path).toBe(256);
    }

    await page.goto('/settings/sport');
    await waitForApplication(page);
    const entry = name => navigation(page).getByRole('link', { name });
    await navigation(page).locator('summary', { hasText: 'Help' }).hover();
    await expect(entry('Glossary')).toBeVisible();
    await expect(entry('Dataset')).toBeHidden();
    await page.mouse.move(900, 500);
    await expect(entry('Dataset')).toBeVisible();
    await expect(entry('Glossary')).toBeHidden();

    await page.goto('/calendar');
    await waitForApplication(page);
    await expect.poll(async () => (await box('#main')).x).toBe(72);
});

test('the names in the menu are visible with a touchscreen', async ({ page, browser, browserName }) => {
    test.skip(browserName !== 'chromium', 'Only Chromium can emulate a device that cannot hover');
    const context = await browser.newContext({ hasTouch: true, isMobile: true, viewport: { width: 1366, height: 1024 }, storageState: await page.context().storageState() });
    const tablet = await context.newPage();
    try {
        await tablet.goto(page.url());
        await expect(navigation(tablet).getByText('Calendar', { exact: true })).toHaveCSS('opacity', '1');
    } finally {
        await context.close();
    }
});

test('the panels stay collapsed on the next page', async ({ page }) => {
    const toggle = page.getByRole('button', { name: 'Panels', exact: true });
    const mainWidth = async () => (await page.locator('#main').boundingBox()).width;
    const width = await mainWidth();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');

    await expect(toggle.locator('path')).not.toHaveCSS('fill', 'none');
    await toggle.click();
    await expect(toggle.locator('path')).toHaveCSS('fill', 'none');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(page.locator('#panels')).toBeHidden();
    expect(await mainWidth()).toBeGreaterThan(width);

    await page.goto('/tools/tables');
    await waitForApplication(page);
    await expect(page.locator('#panels > .panel')).not.toHaveCount(0);
    await expect(page.locator('#panels')).toBeHidden();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');

    await toggle.click();
    await expect(page.locator('#panels')).toBeVisible();
    await page.goto('/calendar');
    await expect(page.locator('#panels')).toBeVisible();
    await waitForApplication(page);
});

test('the sidebar works with the keyboard', async ({ page }) => {
    await navigation(page).locator('summary', { hasText: 'Tools' }).press('Enter');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Trend analysis' })).toBeFocused();
    await page.keyboard.press('Enter');

    await expect(page).toHaveURL(/\/tools\/trend-analysis$/);
    await expect(page.locator('#main #trend-analysis-form')).toBeVisible();
    await expect(page.locator('#overlay')).toBeHidden();
});

const toolPaths = [
    '/tools/anova',
    '/tools/trend-analysis',
    '/tools/vo2max-analysis',
    '/tools/tables',
    '/tools/tables/vo2max-pace',
    '/tools/tables/general-pace',
    '/tools/poster',
    '/tools/backup',
    '/tools/backup-import',
    '/tools/cleanup',
];

for (const [device, size] of [['phones', phone], ['wide screens', { width: 1280, height: 800 }]]) {
    test('tools pages fit in main on ' + device, async ({ page }) => {
        test.setTimeout(120_000);
        await page.setViewportSize(size);
        const panelIds = await page.locator('#panels > .panel').evaluateAll(panels => panels.map(panel => panel.id));
        expect(panelIds.length).toBeGreaterThan(0);
        for (const path of toolPaths) {
            await page.goto(path);
            await waitForApplication(page);
            await expect(page.locator('#main #tools-page'), path).toBeVisible();
            await expect(page.locator('#panels > .panel'), path).toHaveCount(panelIds.length);
            await expect(page.locator('#overlay'), path).toBeHidden();
            const [mainBox, panelsBox] = await Promise.all([page.locator('#main').boundingBox(), page.locator('#panels').boundingBox()]);
            if (device === 'phones') {
                expect(panelsBox.y, path).toBeGreaterThanOrEqual(mainBox.y + mainBox.height - 1);
            } else {
                expect(panelsBox.x, path).toBeGreaterThanOrEqual(mainBox.x + mainBox.width - 1);
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth), path).toBe(size.width);
        }
    });
}

test('running table links navigate between full tools pages', async ({ page }) => {
    await page.goto('/tools/tables');
    await waitForApplication(page);
    await page.locator('#main').getByRole('link', { name: /General pace table/ }).click();
    await expect(page).toHaveURL(/\/tools\/tables\/general-pace$/);
    await expect(page.locator('#main table')).toBeVisible();
    await waitForApplication(page);
    await expect(page.locator('#overlay')).toBeHidden();
});

test('account and privacy settings keep the dashboard sidebar', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    const panelIds = await page.locator('#panels > .panel').evaluateAll(panels => panels.map(panel => panel.id));
    expect(panelIds.length).toBeGreaterThan(0);
    for (const [path, title] of [['/settings/account', 'Account settings'], ['/settings/privacy', 'Privacy settings']]) {
        await page.goto(path);
        await waitForApplication(page);
        await expect(page.locator('#panels > .panel')).toHaveCount(panelIds.length);
        await expect(page.locator('#panels')).toBeVisible();
        await expect(page.locator('main#page #main').getByRole('heading', { name: title, exact: true })).toBeVisible();
        expect(await page.locator('#panels > .panel').evaluateAll(panels => panels.map(panel => panel.id))).toEqual(panelIds);
        const [mainBox, panelsBox] = await Promise.all([page.locator('#main').boundingBox(), page.locator('#panels').boundingBox()]);
        expect(panelsBox.x).toBeGreaterThanOrEqual(mainBox.x + mainBox.width - 1);
    }
});

test('the menu opens and closes on a small screen', async ({ page }) => {
    await page.setViewportSize(phone);
    const button = page.getByRole('button', { name: 'Menu', exact: true });
    const dialog = page.locator('#navigation-dialog');
    await expect(navigation(page)).toBeHidden();
    await expect(button).toHaveAttribute('aria-expanded', 'false');
    await expectNoAccessibilityProblems(page, 'nav.fixed');

    await button.press('Enter');
    await expect(dialog).toHaveJSProperty('open', true);
    await expect(dialog).toHaveAccessibleName('Menu');
    await expect(dialog.locator('#navigation')).toBeVisible();
    await expect(page.locator('[data-runalyze-navigation-open]')).toHaveAttribute('aria-expanded', 'true');
    await expect(dialog.getByRole('button', { name: 'Close menu' })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect.poll(() => dialog.evaluate(element => element.contains(document.activeElement))).toBe(true);
    await page.locator('[data-runalyze-navigation-open]').evaluate(element => element.focus());
    await expect.poll(() => dialog.evaluate(element => element.contains(document.activeElement))).toBe(true);
    await expectNoAccessibilityProblems(page, '#navigation-dialog');
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveJSProperty('open', false);
    await expect(navigation(page)).toBeHidden();
    await expect(button).toHaveAttribute('aria-expanded', 'false');
    await expect(button).toBeFocused();

    await button.click();
    await page.mouse.click(phone.width - 5, 100);
    await expect(dialog).toHaveJSProperty('open', false);
    await expect(button).toBeFocused();
    await button.click();
    await dialog.getByRole('button', { name: 'Close menu' }).click();
    await expect(dialog).toHaveJSProperty('open', false);
    await expect(button).toBeFocused();

    await button.click();
    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(dialog).toHaveJSProperty('open', false);
    await expect(navigation(page)).toBeVisible();
    await expect(dialog.locator('#navigation')).toHaveCount(0);
    await expect(navigation(page)).toHaveCount(1);
    await page.setViewportSize(phone);
    await expect(navigation(page)).toBeHidden();

    await button.click();
    await navigation(page).getByRole('link', { name: 'Search' }).click();
    await expect(navigation(page)).toBeHidden();
    await expect(page).toHaveURL(/\/search$/);
    await expect(page.locator('#main')).toContainText('Search for activities');
    await expect(page.locator('#overlay')).toBeHidden();
});

test('mobile navigation links work without JavaScript', async ({ page, browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), baseURL: new URL(page.url()).origin, viewport: phone });
    try {
        const plain = await context.newPage();
        await plain.goto('/dashboard');
        await expect(navigation(plain)).toBeHidden();
        await plain.getByRole('link', { name: 'Menu', exact: true }).press('Enter');
        await expect(navigation(plain)).toBeVisible();
        await navigation(plain).getByRole('link', { name: 'Close menu' }).click();
        await expect(navigation(plain)).toBeHidden();
        await plain.getByRole('link', { name: 'Menu', exact: true }).press('Enter');
        await navigation(plain).getByRole('link', { name: 'Search', exact: true }).click();
        await expect(plain).toHaveURL(/\/search$/);
        await expect(plain.locator('#main')).toContainText('Search for activities');
    } finally {
        await context.close();
    }
});

test('new equipment opens as a page from the mobile add menu', async ({ page }) => {
    await page.setViewportSize(phone);
    await page.locator('nav[aria-label="Quick navigation"] details[data-runalyze-menu] > summary').click();
    await page.getByRole('link', { name: 'New equipment' }).click();
    await expect(page).toHaveURL(/\/settings\/equipment$/);
    await expect(page.locator('main#page').getByRole('heading', { name: 'Your equipment categories' })).toBeVisible();
    await expect(page.locator('#overlay')).toBeHidden();
});

test('an activity can be uploaded on a small screen', async ({ page }) => {
    await page.setViewportSize(phone);
    await page.locator('nav[aria-label="Quick navigation"] details[data-runalyze-menu] > summary').click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(phone.width);
    await page.getByRole('link', { name: 'Activity upload' }).click();

    await expect(page).toHaveURL(/\/activity\/upload$/);
    await waitForApplication(page);
    await expect(page.locator('#main input[type=file]')).toBeAttached();
    await expect(page.locator('#overlay')).toBeHidden();
    await expect(page.getByRole('link', { name: 'Activity upload' })).toBeHidden();
});

for (const [path, name] of [['/calendar', 'Calendar'], ['/activities', 'Activities']]) {
    test(`${name} opens an activity below the list on a small screen`, async ({ page }) => {
        let activityDate;
        if (path === '/calendar') {
            const activity = page.locator('#data-browser tr.training a.training').first();
            const activityUrl = await activity.evaluate(element => element.href);
            await page.goto(activityUrl + '/edit');
            activityDate = await page.locator('#activity_time_date').inputValue();
            await page.waitForLoadState('networkidle');
            await page.goto('/dashboard');
            await waitForApplication(page);
        }
        await page.setViewportSize(phone);
        await page.getByRole('navigation', { name: 'Quick navigation' }).getByRole('link', { name }).click();
        // A click has no effect before the scripts are loaded.
        await page.waitForURL(new RegExp(`${path}$`));
        await expect(page.getByText('Select an activity to see its details.')).toBeAttached();

        await waitForApplication(page);
        if (activityDate) {
            await page.locator('#data-browser-calendar summary').click();
            await page.getByLabel('Start', { exact: true }).fill(activityDate);
            await page.getByLabel('End', { exact: true }).fill(activityDate);
            await page.getByRole('button', { name: 'Show selection' }).click();
            await waitForApplication(page);
        }
        const row = page.locator('#data-browser .training[id]').first();
        const id = await row.getAttribute('id');
        await row.locator('a.training').first().press('Enter');

        await expect(page.locator('#statistics-inner h1')).toBeVisible();
        await expect(page.locator('#' + id)).toHaveClass(/highlight/);
        const previousRow = await page.locator('#' + id).elementHandle();
        await page.locator('#refreshDataBrowser').click();
        await expect.poll(() => previousRow.evaluate(element => element.isConnected)).toBe(false);
        await expect(page.locator('#data-browser-inner.loading')).toHaveCount(0);
        await expect(page.locator('#' + id)).toHaveClass(/highlight/);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(phone.width);
    });
}

test('the activity list privacy menu reloads the row after a confirmed write', async ({ page }) => {
    await page.goto('/activities');
    await waitForApplication(page);
    const row = page.locator('#data-browser .training[id]').filter({ has: page.locator('[data-action="privacy"]') }).first();
    const id = await row.getAttribute('id');
    const activity = page.locator('#' + id);
    const menu = activity.locator('details:has([data-action="privacy"]) > summary');
    const privacy = activity.locator('[data-action="privacy"]');
    await menu.click();
    const before = (await privacy.textContent()).trim();
    const changePrivacy = async () => {
        const response = page.waitForResponse(response => response.request().method() === 'POST' && response.url().endsWith('/privacy'));
        await privacy.click();
        const saved = await response;
        expect(saved.ok()).toBe(true);
        expect(saved.request().resourceType()).toBe('fetch');
        expect(saved.request().headers()['x-requested-with']).toBe('XMLHttpRequest');
        expect(new URLSearchParams(saved.request().postData()).get('_token')).toBeTruthy();
    };
    await changePrivacy();
    await expect(privacy).not.toHaveText(before);
    await expect(page).toHaveURL(/\/activities$/);
    await waitForApplication(page);
    await menu.click();
    await changePrivacy();
    await expect(privacy).toHaveText(before);
});

test('the analysis switches between the statistics', async ({ page }) => {
    const statistics = page.locator('#statistics-nav');
    await statistics.locator('summary', { hasText: 'Analysis' }).click();
    await statistics.getByRole('link', { name: 'Statistics' }).click();
    await waitForApplication(page);
    await statistics.getByRole('link', { name: 'Race results' }).click();

    await expect(page).toHaveURL(/\/plugin\/\d+$/);
    await expect(statistics.getByRole('link', { name: 'Race results' })).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('#statistic header h1')).toHaveText('Race results');
    await waitForApplication(page);
    await expect(page.locator('#statistic [data-runalyze-chart]:visible').filter({ hasNot: page.locator('canvas') })).toHaveCount(0);

    await page.goBack();
    await expect(statistics.getByRole('link', { name: 'Statistics' })).toHaveAttribute('aria-current', 'page');
    await waitForApplication(page);
});

test('a week of the analysis opens the calendar', async ({ page }) => {
    await page.goto('/analysis');
    await page.locator('#statistic a[rel="week-link"]').first().click();

    await expect(page).toHaveURL(/\/calendar\?/);
    await expect(page.locator('#data-browser-container')).toBeVisible();
});

test('the statistics fit on phones and their filters open with the keyboard', async ({ page }) => {
    await page.setViewportSize(phone);
    await page.goto('/analysis');
    const period = page.locator('[data-filter="jahr"]');
    const sport = page.locator('[data-filter="sport"]');

    await period.locator('summary').press('Enter');
    await expect(period.getByRole('link', { name: 'Year on year' })).toBeVisible();
    await sport.locator('summary').press('Enter');
    await expect(sport.getByRole('link', { name: 'All sports', exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(phone.width);
    await expectNoAccessibilityProblems(page, '#main');

    await sport.getByRole('link', { name: 'All sports', exact: true }).press('Enter');
    await expect(sport.locator('summary')).toContainText('All sports');
    await expect(page.locator('#statistic header h1')).toHaveText('Statistics: Last 6 months');
});

test('every statistic is accessible and fits on phones', async ({ page }) => {
    test.setTimeout(120_000);
    await page.setViewportSize(phone);
    await page.goto('/analysis');
    const paths = new Set(await page.locator('#statistics-nav a').evaluateAll((links) => links.map((link) => link.pathname)));
    expect(paths.size).toBeGreaterThan(9);

    for (const path of paths) {
        await page.goto(path);
        await waitForApplication(page);
        await expect(page.locator('#statistic .statistics-container > *').first(), path).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth), path).toBe(phone.width);
        await expectNoAccessibilityProblems(page, '#statistic');
    }
});

test('the statistics work without JavaScript', async ({ page, browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), baseURL: new URL(page.url()).origin });
    const plain = await context.newPage();

    await plain.goto('/analysis');
    await plain.locator('#statistics-nav').getByRole('link', { name: 'Race results' }).click();
    await plain.locator('[data-filter="view"] summary').click();
    await plain.getByRole('link', { name: 'All race results' }).click();

    await expect(plain).toHaveURL(/view=all/);
    await expect(plain.locator('#all-competitions-table')).toBeVisible();

    await plain.locator('#statistics-nav').getByRole('link', { name: 'Elevation', exact: true }).click();
    await plain.locator('[data-filter="dat"] summary').click();
    await plain.getByRole('link', { name: 'Steepest routes' }).click();
    await expect(plain).toHaveURL(/dat=grade/);
    await expect(plain.locator('#elevation-ranking h2')).toHaveText('Steepest routes');
    await context.close();
});

test('panel analysis pages use the dashboard layout', async ({ page }) => {
    test.setTimeout(120_000);
    await page.setViewportSize(phone);
    for (const path of ['/plugin/prognosis/calculator', '/plugin/prognosis/trend', '/plugin/rechenspiele/shape', '/plugin/rechenspiele/explanation', '/plugin/weather/temperatures', '/plugin/routes/network', '/activity-sum?type=month', '/race-results/performance-chart']) {
        await page.goto(path);
        await waitForApplication(page);
        await expect(page.locator('#main h1').first(), path).toBeVisible();
        await expect(page.locator('#panels > .panel').first(), path).toBeVisible();
        await expect(page.locator('#overlay'), path).toBeHidden();
        await expect(page.locator('#main .loading')).toHaveCount(0);
        await expect(page.locator('#main [data-runalyze-chart]:visible').filter({ hasNot: page.locator('canvas') })).toHaveCount(0);
        expect(await page.evaluate(() => document.documentElement.scrollWidth), path).toBe(phone.width);
    }
});


test('help and notifications open as native pages on a phone', async ({ page }) => {
    await page.setViewportSize(phone);
    for (const path of ['/glossary/', '/glossary/training-effect', '/dashboard/help', '/dashboard/help-calculations', '/notifications']) {
        await page.goto(path);
        await waitForApplication(page);
        await expect(page.locator('#main h1').first(), path).toBeVisible();
        await expect(page.locator('#panels > .panel').first(), path).toBeVisible();
        await expect(page.locator('#overlay'), path).toBeHidden();
        expect(await page.evaluate(() => document.documentElement.scrollWidth), path).toBe(phone.width);
    }
});

test('notification reads use native requests and wait for confirmation', async ({ page }) => {
    let poll;
    const writes = [];
    await page.route('**/_internal/notifications?last_request=1', route => {
        if (poll) return route.fulfill({ json: [] });
        poll = route;
    });
    await page.route('**/_internal/notifications/read/*', route => { writes.push(route); });
    await page.goto('/dashboard');
    await waitForApplication(page);
    await expect.poll(() => Boolean(poll)).toBe(true);
    expect(poll.request().resourceType()).toBe('fetch');
    expect(poll.request().headers()['x-requested-with']).toBe('XMLHttpRequest');
    await expect(page.locator('[data-runalyze-request-progress]')).toBeHidden();

    await poll.fulfill({ json: [
        { id: 21, link: '', text: 'Read this notification', internal: false, createdAt: 10 },
        { id: 22, link: '/notifications', text: 'Open notifications', internal: true, createdAt: 10 }
    ] });
    const menu = page.locator('#new-notifications-menu');
    const badge = menu.locator('.new-notifications-indicator');
    await expect(badge).toBeVisible();
    await menu.locator('summary').click();

    const row = menu.locator('[data-id="21"]');
    await row.click();
    await expect.poll(() => writes.length).toBe(1);
    expect(writes[0].request().method()).toBe('POST');
    expect(writes[0].request().resourceType()).toBe('fetch');
    expect(new URLSearchParams(writes[0].request().postData()).get('_token'))
        .toBe(await page.locator('meta[name="runalyze-notifications-read-token"]').getAttribute('content'));
    await expect(row).toHaveClass(/is-new/);
    await writes[0].fulfill({ json: {} });
    await expect(row).not.toHaveClass(/is-new/);

    const link = menu.getByRole('link', { name: 'Open notifications', exact: true });
    await link.evaluate(element => { element.dataset.size = 'big'; });
    const destination = page.waitForRequest(request => new URL(request.url()).pathname === '/notifications');
    await link.click();
    await expect.poll(() => writes.length).toBe(2);
    await expect(page).toHaveURL(/\/dashboard$/);
    await expect(page.locator('#overlay')).toBeHidden();
    await writes[1].fulfill({ json: {} });
    expect((await destination).isNavigationRequest()).toBe(true);
    await expect(page).toHaveURL(/\/notifications$/);
    await waitForApplication(page);
    await expect(page.locator('#main #full-notifications-list')).toBeVisible();
});

test('a former window link opens the VO2max analysis as a normal page', async ({ page }) => {
    await page.setViewportSize(phone);
    await page.locator('script[type="module"][src*="runtime-full"]').first().evaluate(async script => {
        const { application } = await import(script.src);
        const link = document.createElement('a');
        link.className = 'window';
        link.dataset.size = 'big';
        link.href = '/tools/vo2max-analysis';
        link.textContent = 'Former analysis window';
        document.querySelector('#container').prepend(link);
        application.reinit();
    });
    const destination = page.waitForRequest(request => new URL(request.url()).pathname === '/tools/vo2max-analysis');
    await page.getByRole('link', { name: 'Former analysis window' }).click();
    expect((await destination).isNavigationRequest()).toBe(true);
    await expect(page).toHaveURL(/\/tools\/vo2max-analysis$/);
    await waitForApplication(page);
    await expect(page.locator('#main #tools-page')).toBeVisible();
    await expect(page.locator('#overlay')).toBeHidden();
});

test('native notification polling handles an expired session', async ({ page }) => {
    let poll;
    await page.route('**/_internal/notifications?last_request=1', route => {
        if (poll) return route.fulfill({ json: [] });
        poll = route;
    });
    await page.route('**/en/login', route => route.fulfill({ body: 'Session expired' }));
    await page.goto('/dashboard');
    await waitForApplication(page);
    await expect.poll(() => Boolean(poll)).toBe(true);
    await expect(page).toHaveURL(/\/dashboard$/);
    expect(poll.request().resourceType()).toBe('fetch');

    await poll.fulfill({
        headers: { 'X-Runalyze-Login-Url': '/en/login' },
        body: 'Login required'
    });
    await expect(page).toHaveURL(/\/en\/login$/);
    await expect(page.getByText('Session expired')).toBeVisible();
});

test('request progress follows concurrent native requests and ignores background polling', async ({ page }) => {
    expect(await page.evaluate(() => [typeof window.jQuery, typeof window.$])).toEqual(['undefined', 'undefined']);
    const progress = page.locator('[data-runalyze-request-progress]');
    await expect(progress).toHaveCount(1);
    await expect(progress).toBeHidden();
    expect(await progress.getAttribute('value')).toBeNull();

    const pending = new Map();
    await page.route('**/progress-fixture/*', route => {
        pending.set(new URL(route.request().url()).pathname.split('/').pop(), route);
    });
    for (const name of ['first', 'second', 'third']) {
        await requestFixtureFragment(page, 'progress-fixture/' + name, 'progress-' + name);
    }
    await expect.poll(() => pending.size).toBe(3);
    const indicator = page.getByRole('progressbar', { name: 'Loading', exact: true });
    await expect(indicator).toBeVisible();

    for (const name of ['first', 'second']) {
        expect(pending.get(name).request().resourceType()).toBe('fetch');
        await pending.get(name).fulfill({ body: '<p>' + name + '</p>' });
        await expect(page.locator('#progress-' + name)).toHaveText(name);
        await expect(indicator).toBeVisible();
    }
    await pending.get('third').fulfill({ body: '<p>third</p>' });
    await expect(page.locator('#progress-third')).toHaveText('third');
    await expect(progress).toBeHidden();
    expect(await page.evaluate(() => [typeof window.jQuery, typeof window.$])).toEqual(['undefined', 'undefined']);

    let poll;
    await page.route('**/_internal/notifications?last_request=*', route => {
        if (poll) return route.fulfill({ json: [] });
        poll = route;
    });
    await page.goto('/dashboard');
    await waitForApplication(page);
    await expect.poll(() => Boolean(poll)).toBe(true);
    expect(poll.request().resourceType()).toBe('fetch');
    await page.waitForTimeout(300);
    await expect(progress).toBeHidden();
    await poll.fulfill({ json: [] });
    await expect(progress).toBeHidden();
});

test('fragment Fetch retains the latest response, form fields and shared progress', async ({ page }) => {
    expect(await page.evaluate(() => [typeof window.jQuery, typeof window.$])).toEqual(['undefined', 'undefined']);
    const pending = new Map();
    await page.route('**/fragment-fixture/*', route => {
        pending.set(new URL(route.request().url()).pathname.split('/').pop(), route);
    });
    const target = page.locator('#statistics-inner');
    const progress = page.locator('[data-runalyze-request-progress]');
    await page.evaluate(() => {
        const link = document.createElement('a');
        link.className = 'training';
        link.rel = '42';
        document.body.append(link);
        for (const url of ['fragment-fixture/old', 'fragment-fixture/current .selected']) {
            link.dataset.runalyzeTrainingUrl = url;
            link.click();
        }
        link.remove();
    });
    await requestFixtureFragment(page, 'fragment-fixture/parallel', 'parallel-fragment');
    await expect.poll(() => pending.size).toBe(3);
    for (const name of ['old', 'current', 'parallel']) {
        expect(pending.get(name).request().resourceType()).toBe('fetch');
        expect(pending.get(name).request().headers()['x-requested-with']).toBe('XMLHttpRequest');
    }
    await expect(progress).toBeVisible();
    await pending.get('current').fulfill({contentType: 'text/html', body: '<p class="selected">Current</p><p>Excluded</p><script>window.fragmentScriptExecuted = true</script>'});
    await expect(target).toHaveText('Current');
    await expect(target).not.toHaveClass(/loading/);
    await expect(progress).toBeVisible();
    await pending.get('old').fulfill({contentType: 'text/html', body: '<p>Stale</p>'});
    await expect(progress).toBeVisible();
    await pending.get('parallel').fulfill({body: '<p>Done</p>'});
    await expect(page.locator('#parallel-fragment')).toHaveText('Done');
    await expect(progress).toBeHidden();
    await expect(target).toHaveText('Current');
    expect(await page.evaluate(() => window.fragmentScriptExecuted)).toBeUndefined();

    await page.evaluate(() => {
        const editor = document.createElement('div');
        editor.id = 'multi-editor-form';
        editor.innerHTML = '<form id="activity" data-activity-form action="fragment-fixture/post"><input name="_token" value="fixture token"><input name="tag" value="A &amp; B"><input name="tag" value="C"></form>';
        document.body.append(editor);
        const form = editor.querySelector('form');
        form.requestSubmit();
        form.removeAttribute('data-activity-form');
    });
    await expect.poll(() => pending.has('post')).toBe(true);
    const request = pending.get('post').request();
    expect(request.method()).toBe('POST');
    expect(request.resourceType()).toBe('fetch');
    expect(request.headers()['content-type']).toContain('application/x-www-form-urlencoded');
    expect([...new URLSearchParams(request.postData())]).toEqual([['_token', 'fixture token'], ['tag', 'A & B'], ['tag', 'C'], ['submit', 'submit']]);
    await pending.get('post').fulfill({status: 204});
    await expect(target).not.toHaveClass(/loading/);
    await expect(target).toHaveText('Current');
    await expect(page.locator('#multi-editor-form')).not.toHaveClass(/loading/);
    await expect(page.locator('#multi-editor-form form input[name=tag]').first()).toHaveValue('A & B');
});

test('a dashboard reload uses Fetch without changing the page URL', async ({ page }) => {
    const container = page.locator('#container');
    const old = await container.locator(':scope > *').first().elementHandle();
    const request = page.waitForRequest(request => request.resourceType() === 'fetch' && new URL(request.url()).pathname === '/dashboard');
    await page.locator('script[type="module"][src*="runtime-full"]').first().evaluate(async script => {
        const { application } = await import(script.src);
        void application.reloadContent();
    });
    expect((await request).headers()['x-requested-with']).toBe('XMLHttpRequest');
    await expect.poll(() => old.evaluate(element => element.isConnected)).toBe(false);
    await expect(container).not.toHaveClass(/loading/);
    await expect(page).toHaveURL(/\/dashboard$/);
    await waitForApplication(page);
    await expect(page.locator('#panels > .panel').first()).toBeVisible();
});

test('the calendar works without JavaScript', async ({ page, browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), baseURL: new URL(page.url()).origin });
    const plain = await context.newPage();

    await plain.goto('/calendar');
    await plain.locator('#data-browser-calendar summary').click();
    await plain.getByLabel('Start', { exact: true }).fill('2024-03-01');
    await plain.getByLabel('End', { exact: true }).fill('2024-03-31');
    await plain.getByRole('button', { name: 'Show selection' }).click();

    await expect(plain.locator('#data-browser-calendar')).toBeVisible();
    await expect(plain.locator('#calendar-start')).toHaveValue('2024-03-01');
    await expect(plain.locator('#calendar-end')).toHaveValue('2024-03-31');

    await plain.getByRole('navigation', { name: 'Time range' }).getByRole('link', { name: 'next' }).click();
    await expect(plain.locator('#calendar-start')).toHaveValue('2024-04-01');
    await context.close();
});

for (const width of [320, 1280]) {
    test(`the calendar menus are accessible at ${width} px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/calendar');

        for (const summary of [page.locator('#data-browser-calendar > summary'), page.locator('#main summary', { hasText: 'More' })]) {
            await summary.focus();
            await page.keyboard.press('Enter');
            await expect(summary.locator('..')).toHaveAttribute('open', '');
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
            await expectNoAccessibilityProblems(page, '#main');
        }
    });
}

test('native application menus close on Escape, outside clicks and selection', async ({ page }) => {
    await page.setViewportSize(phone);
    const add = page.locator('nav[aria-label="Quick navigation"] details[data-runalyze-menu]');
    const notification = page.locator('#new-notifications-menu');
    const trigger = add.locator('summary');
    await trigger.press('Enter');
    await expect(add).toHaveAttribute('open', '');
    await expect(add.getByRole('link', { name: 'Activity upload' })).toBeInViewport();
    await expectNoAccessibilityProblems(page, 'nav[aria-label="Quick navigation"]');
    await page.keyboard.press('Tab');
    await expect(add.getByRole('link', { name: 'Activity upload' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(add).not.toHaveAttribute('open', '');
    await expect(trigger).toBeFocused();

    await trigger.click();
    await notification.locator('summary').click();
    await expect(add).not.toHaveAttribute('open', '');
    await expect(notification).toHaveAttribute('open', '');
    await expect(notification.getByRole('link', { name: 'Show all notifications' })).toBeInViewport();
    await page.locator('#headline').click({ position: { x: 1, y: 1 } });
    await expect(notification).not.toHaveAttribute('open', '');

    await trigger.press('Enter');
    await add.getByRole('link', { name: 'New equipment' }).click();
    await expect(page).toHaveURL(/\/settings\/equipment$/);
});

test('native mobile add and notification menus work without JavaScript', async ({ page, browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), viewport: phone });
    try {
        const plain = await context.newPage();
        await plain.goto(page.url());
        const notification = plain.locator('#new-notifications-menu');
        await notification.locator('summary').press('Enter');
        await expect(notification.getByRole('link', { name: 'Show all notifications' })).toBeInViewport();
        await notification.locator('summary').press('Enter');
        const add = plain.locator('nav[aria-label="Quick navigation"] details[data-runalyze-menu]');
        await add.locator('summary').press('Enter');
        await expect(add.getByRole('link', { name: 'New equipment' })).toBeInViewport();
        await add.getByRole('link', { name: 'New equipment' }).click();
        await expect(plain).toHaveURL(/\/settings\/equipment$/);
    } finally {
        await context.close();
    }
});
