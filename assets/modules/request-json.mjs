import { beginTrackedRequest } from './request-progress.mjs';
import { redirectToLogin } from './reload-orchestrator.mjs';

export async function requestJson(browser, url, { method = 'GET', body, signal } = {}) {
    const document = browser.document;
    const target = new URL(url, document.baseURI);
    if (target.origin !== browser.location.origin || target.protocol !== browser.location.protocol) {
        throw new TypeError('Expected a same-origin request');
    }

    const finish = beginTrackedRequest(document, url);
    try {
        const response = await browser.fetch(url, {
            method,
            body,
            signal,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (redirectToLogin(browser, response.headers.get('X-Runalyze-Login-Url'))) {
            return undefined;
        }
        if (!response.ok || response.redirected) {
            throw new Error('Request failed: ' + response.status);
        }

        const data = await response.json();
        if (!data || typeof data !== 'object' || Array.isArray(data)) {
            throw new TypeError('Expected a JSON object');
        }
        return data;
    } finally {
        finish();
    }
}
