import { expect, test as base } from '@playwright/test';

export { expect };

export const editedRunTitle = 'Edited run';

const loadingScripts = new WeakMap();

export const test = base.extend({
    page: async ({ page, baseURL }, use) => {
        // Map tiles come from other servers.
        await page.route((url) => url.origin !== new URL(baseURL).origin, (route) => route.fulfill({ body: '' }));

        const errors = [];
        const scripts = new Set();
        page.on('request', (request) => request.resourceType() === 'script' && scripts.add(request));
        page.on('requestfinished', (request) => scripts.delete(request));
        page.on('requestfailed', (request) => scripts.delete(request));
        loadingScripts.set(page, scripts);
        page.on('pageerror', (error) => errors.push(error.message));
        // The debug toolbar asks again until Symfony has written the profile of a large page.
        const isToolbarRetry = (message) => message.location().url.includes('/_wdt/') && message.text().includes('404');
        page.on('console', (message) => message.type() === 'error' && !isToolbarRetry(message) && errors.push(message.text()));

        await use(page);

        expect(errors).toEqual([]);
    },
});

export const submitLogin = async (page, password) => {
    const username = process.env.RUNALYZE_USERNAME;
    await page.goto('/en/login');
    const userField = page.getByLabel('Username');
    const passwordField = page.getByLabel('Password');
    // WebKit can apply autofocus after the load event and move the password into the username field.
    await expect(userField).toBeFocused();
    await userField.fill(username);
    await passwordField.fill(password);
    await passwordField.blur();

    // Compare booleans so assertion failures never print the credentials or form body.
    expect(await userField.inputValue() === username, 'Username changed before submission').toBe(true);
    expect(await passwordField.inputValue() === password, 'Password changed before submission').toBe(true);

    const action = new URL('login_check', page.url()).href;
    const [request] = await Promise.all([
        page.waitForRequest(request => request.method() === 'POST' && request.url() === action),
        page.getByRole('button', { name: 'Login' }).click()
    ]);
    const fields = new URLSearchParams(request.postData());
    expect(fields.get('_username') === username, 'Username changed during submission').toBe(true);
    expect(fields.get('_password') === password, 'Password changed during submission').toBe(true);
    expect(Boolean(fields.get('_csrf_token')), 'Missing login CSRF token').toBe(true);
};

export const signIn = async page => {
    await submitLogin(page, process.env.RUNALYZE_PASSWORD);
    await page.waitForLoadState();
    await expect(page, 'Expected the dashboard after submitting the configured credentials').toHaveURL(/\/dashboard$/);
};

// A native page navigation can finish before the application or web fonts are ready.
export const waitForApplication = async page => {
    await page.locator('[data-runalyze-bootstrap][data-runalyze-ready]').first().waitFor({ state: 'attached' });
    await page.locator('#panels.loading').waitFor({ state: 'detached' });
    // Wait until the panel response commands have completed.
    await page.waitForFunction(() => {
        const panels = document.querySelector('#panels');
        return !panels || (getComputedStyle(panels).opacity === '1' && !panels.querySelector('template[data-runalyze-command="reload-plugins"]'));
    });
    await page.evaluate(async () => { await document.fonts.ready; });
    // Leaving the page while a lazy module is still loading logs an error in WebKit.
    await expect.poll(() => loadingScripts.get(page)?.size ?? 0).toBe(0);
};

export const expectChartsToRender = async root => {
    const charts = root.locator('[data-runalyze-chart]:visible');
    if (await charts.count()) {
        await charts.first().scrollIntoViewIfNeeded();
    }
    await expect(charts.filter({ hasNot: root.page().locator('canvas') })).toHaveCount(0);
};

// Leaving a page while its multi-selects are still being created logs an error in Firefox.
export const waitForForm = async page => {
    await waitForApplication(page);
    await expect(page.locator('select[data-runalyze-multi-select]:not(.tomselected)')).toHaveCount(0);
};

export const requestFixtureFragment = (page, url, target) => page.evaluate(({ url, target }) => {
    const container = document.createElement('div');
    container.id = target;
    document.body.append(container);
    const link = document.createElement('a');
    link.className = 'ajax';
    link.setAttribute('href', url);
    link.dataset.target = target;
    document.body.append(link);
    link.click();
    link.remove();
}, { url, target });
