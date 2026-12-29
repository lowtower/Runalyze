import { defineConfig } from '@playwright/test';

const baseURL = process.env.RUNALYZE_URL ?? 'http://127.0.0.1:8080';

// The official Playwright image includes Chromium, but not Google Chrome.
const chrome = process.env.RUNALYZE_PLAYWRIGHT_BUNDLED_CHROMIUM === '1'
    ? { browserName: 'chromium' }
    : { browserName: 'chromium', channel: 'chrome' };

export default defineConfig({
    testDir: 'tests/browser',
    workers: 1,
    use: {
        baseURL,
        // The debug toolbar of the development setup covers buttons.
        storageState: {
            cookies: [],
            origins: [{ origin: baseURL, localStorage: [{ name: 'symfony/profiler/toolbar/displayState', value: 'closed' }] }],
        },
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'application', use: chrome, testMatch: 'application.spec.mjs' },
        // These tests need the activity that the application tests have imported.
        ...Object.entries({ chrome, firefox: { browserName: 'firefox' }, webkit: { browserName: 'webkit' } })
            .map(([name, use]) => ({ name, use, testMatch: /(activity|appearance|forms|navigation|overview)\.spec\.mjs$/, dependencies: ['application'] })),
    ],
});
