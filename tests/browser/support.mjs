import { expect, test as base } from '@playwright/test';

export { expect };

export const test = base.extend({
    page: async ({ page, baseURL }, use) => {
        // Map tiles come from other servers.
        await page.route((url) => url.origin !== new URL(baseURL).origin, (route) => route.fulfill({ body: '' }));

        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));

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
