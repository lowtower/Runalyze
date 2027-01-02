import { expect, test as base } from '@playwright/test';

export { expect };

export const editedRunTitle = 'Edited run';

export const test = base.extend({
    page: async ({ page, baseURL }, use) => {
        // Map tiles come from other servers.
        await page.route((url) => url.origin !== new URL(baseURL).origin, (route) => route.fulfill({ body: '' }));

        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        // The debug toolbar asks again until Symfony has written the profile of a large page.
        const isToolbarRetry = (message) => message.location().url.includes('/_wdt/') && message.text().includes('404');
        page.on('console', (message) => message.type() === 'error' && !isToolbarRetry(message) && errors.push(message.text()));

        await use(page);

        expect(errors).toEqual([]);
    },
});

export const signIn = async (page, password = process.env.RUNALYZE_PASSWORD) => {
    await page.goto('/en/login');
    await page.getByLabel('Username').fill(process.env.RUNALYZE_USERNAME);
    await page.getByLabel('Password').fill(password);
    await page.getByRole('button', { name: 'Login' }).click();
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
