import AxeBuilder from '@axe-core/playwright';
import { expect, signIn, test, waitForApplication } from './support.mjs';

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

test('the sidebar opens search as a page beside the panels', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await navigation(page).getByText('Configuration').click();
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
            await navigation(page).getByText('Configuration').click();
            await navigation(page).getByRole('link', { name, exact: true }).click();
            await expect(page).toHaveURL(new RegExp(`${path}$`));
            await expect(page.locator('main#page #main [data-runalyze-dashboard-url] > header h1')).toBeVisible();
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

test('the sidebar works with the keyboard', async ({ page }) => {
    await navigation(page).locator('summary', { hasText: 'Tools' }).press('Enter');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Trend analysis' })).toBeFocused();
    await page.keyboard.press('Enter');

    await expect(page).toHaveURL(/\/tools\/trend-analysis$/);
    await expect(page.locator('#main #trend-analysis-form')).toBeVisible();
    await expect(page.locator('#overlay')).toBeHidden();
});

test('a legacy tools URL opens the main page and keeps navigation', async ({ page }) => {
    await page.goto('/my/tools');

    await expect(page.locator('#page')).toContainText('Trend analysis');
    await expect(navigation(page)).toBeVisible();

    await navigation(page).getByRole('link', { name: 'Search' }).click();
    await expect(page.locator('#page')).toContainText('Search for activities');
});

const toolPaths = [
    '/tools',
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
    await page.goto('/tools');
    await waitForApplication(page);
    await page.locator('#main').getByRole('link', { name: /Running tables/ }).click();
    await expect(page).toHaveURL(/\/tools\/tables$/);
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
    await expect(navigation(page)).toBeHidden();
    await expectNoAccessibilityProblems(page, 'nav.fixed');

    await button.press('Enter');
    await expect(navigation(page)).toBeVisible();
    await expect(navigation(page)).toHaveAttribute('role', 'dialog');
    await expect(navigation(page)).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(navigation(page)).toBeHidden();
    await expect(button).toBeFocused();

    await button.click();
    await navigation(page).getByRole('link', { name: 'Search' }).click();
    await expect(navigation(page)).toBeHidden();
    await expect(page).toHaveURL(/\/search$/);
    await expect(page.locator('#main')).toContainText('Search for activities');
    await expect(page.locator('#overlay')).toBeHidden();
});

test('new equipment opens as a page from the mobile add menu', async ({ page }) => {
    await page.setViewportSize(phone);
    await page.getByRole('button', { name: 'Add' }).click();
    await page.getByRole('link', { name: 'New equipment' }).click();
    await expect(page).toHaveURL(/\/settings\/equipment$/);
    await expect(page.locator('main#page').getByRole('heading', { name: 'Your equipment categories' })).toBeVisible();
    await expect(page.locator('#overlay')).toBeHidden();
});

test('an activity can be uploaded on a small screen', async ({ page }) => {
    await page.setViewportSize(phone);
    await page.getByRole('button', { name: 'Add' }).click();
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
        await page.setViewportSize(phone);
        await page.getByRole('navigation', { name: 'Quick navigation' }).getByRole('link', { name }).click();
        // A click has no effect before the scripts are loaded.
        await page.waitForURL(new RegExp(`${path}$`));
        await expect(page.getByText('Select an activity to see its details.')).toBeAttached();

        await page.locator('#data-browser tr.training').first().locator('a.training, td').first().click();

        await expect(page.locator('#statistics-inner h1')).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(phone.width);
    });
}

test('the analysis switches between the statistics', async ({ page }) => {
    await navigation(page).getByRole('link', { name: 'Analysis', exact: true }).click();
    await page.waitForURL('**/analysis');
    await page.locator('#statistics-nav').getByRole('link', { name: 'Race Results' }).click();

    await expect(page.locator('#statistics-nav .active')).toHaveText(/Race Results/i);
    await expect(page.locator('#statistics-inner')).toContainText(/Race Results/i);
    await expect(page.locator('#data-browser')).toHaveCount(0);
});

test('a week of the analysis opens the calendar', async ({ page }) => {
    await page.goto('/analysis');
    await page.locator('#statistics-inner a[rel="week-link"]').first().click();

    await expect(page).toHaveURL(/\/calendar\?/);
    await expect(page.locator('#data-browser-container')).toBeVisible();
});


test('panel analysis pages use the dashboard layout', async ({ page }) => {
    test.setTimeout(120_000);
    await page.setViewportSize(phone);
    for (const path of ['/plugin/prognosis/calculator', '/plugin/prognosis/trend', '/plugin/rechenspiele/shape', '/plugin/rechenspiele/explanation', '/plugin/weather/temperatures', '/plugin/routes/network', '/my/activity-sum?type=month', '/my/raceresult/performance-chart']) {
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
