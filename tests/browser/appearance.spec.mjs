import AxeBuilder from '@axe-core/playwright';
import { editedRunTitle, expect, signIn, test, waitForApplication } from './support.mjs';

const luminance = (hex) => {
    const [red, green, blue] = (hex.length === 4 ? hex.replace(/[^#]/g, '$&$&') : hex).match(/[^#]{2}/g)
        .map((channel) => parseInt(channel, 16) / 255)
        .map((channel) => channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);

    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
};

const contrast = (first, second) => {
    const [dark, light] = [luminance(first), luminance(second)].sort((a, b) => a - b);

    return (light + 0.05) / (dark + 0.05);
};

const readableColors = [
    ...['base-100', 'base-200', 'zebra'].flatMap((surface) => [[surface, 'base-content'], [surface, 'muted']]),
    ...['primary', 'secondary', 'accent', 'neutral', 'info', 'success', 'warning', 'error']
        .map((color) => [color, `${color}-content`]),
];

const colorOf = (page, name) => page.evaluate(
    (property) => getComputedStyle(document.documentElement).getPropertyValue(property).trim(),
    `--color-${name}`,
);

const chooseTheme = async (page, theme) => {
    await page.goto('/settings/general');
    await waitForApplication(page);
    await page.locator('select[name="COLOR_THEME"]').selectOption(theme);
    await Promise.all([page.waitForNavigation(), page.locator('main form [type="submit"]').click()]);
};

test('shows the dashboard and an activity', async ({ page }) => {
    await signIn(page);

    await expect(page.locator('body')).toHaveCSS('font-size', '16px');

    await waitForApplication(page);
    await page.locator('#data-browser tr.training').getByText(editedRunTitle, { exact: true }).click();
    await expect(page.locator('#statistics-inner h1')).toBeVisible();
});

for (const [theme, surface] of [['runalyze', '#fff'], ['runalyze-dark', '#0f1a42']]) {
    test(`the theme ${theme} has readable colors`, async ({ page }) => {
        await page.goto('/en/login');
        await page.evaluate((name) => { document.documentElement.dataset.theme = name; }, theme);

        expect(await colorOf(page, 'base-100')).toBe(surface);
        for (const color of ['outline', 'chart-1', 'chart-2', 'chart-3', 'chart-4']) {
            expect(contrast(surface, await colorOf(page, color)), `${color} on base-100`).toBeGreaterThanOrEqual(3);
        }

        expect(contrast(await colorOf(page, 'chart-2'), await colorOf(page, 'secondary-content')),
            'climb-category text on chart-2').toBeGreaterThanOrEqual(4.5);
        for (const [background, text] of readableColors) {
            expect(
                contrast(await colorOf(page, background), await colorOf(page, text)),
                `${text} on ${background}`,
            ).toBeGreaterThanOrEqual(4.5);
        }
    });
}

test('the theme and the logo follow the device by default', async ({ page }) => {
    await page.goto('/en/login');
    const logo = page.getByRole('img', { name: 'Runalyze Next' });

    for (const [colorScheme, surface, file] of [['light', '#fff', /logo\.svg/], ['dark', '#0f1a42', /logo-dark\.svg/]]) {
        await page.emulateMedia({ colorScheme });

        expect(await colorOf(page, 'base-100')).toBe(surface);
        await expect.poll(() => logo.evaluate((image) => image.currentSrc)).toMatch(file);
    }
});

test('the charts change their colors with the device', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'light' });
    await signIn(page);
    await waitForApplication(page);
    const activityResponse = page.waitForResponse(response => response.ok()
        && response.request().resourceType() === 'fetch'
        && /\/activity\/\d+$/.test(new URL(response.url()).pathname));
    await page.locator('#data-browser tr.training').getByText(editedRunTitle, { exact: true }).click();
    await activityResponse;
    await page.locator('#statistics-inner.loading').waitFor({ state: 'detached' });
    await waitForApplication(page);
    const frame = page.locator('article .runalyze-chart-frame').first();
    await frame.scrollIntoViewIfNeeded();
    await frame.scrollIntoViewIfNeeded();
    const chart = frame.locator('canvas');
    await expect(chart).toBeVisible();
    const light = await chart.evaluate((canvas) => canvas.toDataURL());

    await page.emulateMedia({ colorScheme: 'dark' });

    await expect.poll(() => chart.evaluate((canvas) => canvas.toDataURL())).not.toBe(light);
});

test('the account can choose a theme that differs from the device', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'light' });
    await signIn(page);

    try {
        await chooseTheme(page, 'dark');
        expect(await colorOf(page, 'base-100')).toBe('#0f1a42');
    } finally {
        await chooseTheme(page, 'system');
    }
    expect(await colorOf(page, 'base-100')).toBe('#fff');
});

test('delivers the font of the new design', async ({ page }) => {
    await page.goto('/en/login');

    const faces = await page.evaluate(async () => (await document.fonts.load('16px "Archivo Variable"', 'Läufe'))
        .map((face) => face.status));

    expect(faces).toContain('loaded');
});

for (const theme of ['light', 'dark']) {
    test(`the components are accessible in the ${theme} theme`, async ({ page }) => {
        await page.goto(`/_ui?theme=${theme}`);
        await page.locator('details[data-runalyze-menu] > summary[aria-label="Theme"]').click();
        await expect(page.getByRole('link', { name: 'Dark' })).toBeVisible();

        const { violations } = await new AxeBuilder({ page }).include('main').analyze();

        expect(violations).toEqual([]);
    });
}

test('the components fit on a small screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/_ui');

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
});

test('the menu works with the keyboard', async ({ page }) => {
    await page.goto('/_ui');
    const trigger = page.locator('details[data-runalyze-menu] > summary[aria-label="Theme"]');

    await trigger.press('Enter');
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('link', { name: 'Light' })).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('link', { name: 'Dark' })).toBeFocused();
    await page.keyboard.press('ArrowUp');
    await expect(page.getByRole('link', { name: 'Light' })).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(page.getByRole('link', { name: 'Dark' })).toBeHidden();
    await expect(trigger).toBeFocused();

    await trigger.press('ArrowUp');
    await expect(page.getByRole('link', { name: 'Dark' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
});
