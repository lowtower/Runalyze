import AxeBuilder from '@axe-core/playwright';
import { editedRunTitle, expect, signIn, test } from './support.mjs';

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

test('shows the dashboard and an activity', async ({ page }) => {
    await signIn(page);

    await expect(page.locator('body')).toHaveCSS('font-size', '11px');
    await expect(page.locator('#headline')).toHaveCSS('font-size', '16px');

    await page.waitForFunction(() => window.Runalyze?.isReady());
    await page.locator('#data-browser tr.training').getByText(editedRunTitle, { exact: true }).click();
    await expect(page.locator('#statistics-inner h1')).toBeVisible();
});

test('new styles override the legacy styles', async ({ page }) => {
    await page.goto('/en/login');
    await page.addStyleTag({ content: '@layer utilities { .new-style { padding: 16px; } }' });
    await page.locator('#login-window').evaluate((element) => element.classList.add('new-style'));

    await expect(page.locator('#login-window')).toHaveCSS('padding', '16px');
});

for (const [theme, surface] of [['runalyze', '#fff'], ['runalyze-dark', '#0f1a42']]) {
    test(`the theme ${theme} has readable colors`, async ({ page }) => {
        await page.goto('/en/login');
        await page.evaluate((name) => { document.documentElement.dataset.theme = name; }, theme);

        expect(await colorOf(page, 'base-100')).toBe(surface);
        for (const color of ['outline', 'chart-1', 'chart-2', 'chart-3', 'chart-4']) {
            expect(contrast(surface, await colorOf(page, color)), `${color} on base-100`).toBeGreaterThanOrEqual(3);
        }

        for (const [background, text] of readableColors) {
            expect(
                contrast(await colorOf(page, background), await colorOf(page, text)),
                `${text} on ${background}`,
            ).toBeGreaterThanOrEqual(4.5);
        }
    });
}

test('the light theme is the default, also with a dark system setting', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto('/en/login');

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
        await page.getByRole('button', { name: 'Theme' }).click();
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

test('the legacy styles do not apply to the components', async ({ page }) => {
    await page.goto('/_ui');

    await expect(page.locator('body')).toHaveCSS('font-size', '16px');
    await expect(page.locator('body')).toHaveCSS('padding-top', '0px');
    expect(await page.locator('legend').evaluate((legend) => getComputedStyle(legend, '::before').content)).toBe('none');
});

test('the menu works with the keyboard', async ({ page }) => {
    await page.goto('/_ui');
    const button = page.getByRole('button', { name: 'Theme' });

    await button.press('Enter');
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('link', { name: 'Light' })).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('link', { name: 'Dark' })).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(page.getByRole('link', { name: 'Dark' })).toBeHidden();
    await expect(button).toBeFocused();
});
