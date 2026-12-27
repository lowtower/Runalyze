import { defineConfig } from '@playwright/test';

const baseURL = process.env.RUNALYZE_URL ?? 'http://127.0.0.1:8080';

export default defineConfig({
    testDir: 'tests/browser',
    workers: 1,
    use: {
        baseURL,
        channel: 'chrome',
        // The debug toolbar of the development setup covers buttons.
        storageState: {
            cookies: [],
            origins: [{ origin: baseURL, localStorage: [{ name: 'symfony/profiler/toolbar/displayState', value: 'closed' }] }],
        },
        screenshot: 'only-on-failure',
    },
});
