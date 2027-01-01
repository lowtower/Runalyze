import { beginTrackedRequest } from './request-progress.mjs';
import { redirectToLogin } from './login-redirect.mjs';

export async function request(browser, url, { method = 'GET', body, signal, accept, allowRedirects = false, allowNotModified = false }, read) {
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
            mode: 'same-origin',
            headers: { Accept: accept, 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (redirectToLogin(browser, response.headers.get('X-Runalyze-Login-Url'))) {
            return undefined;
        }
        if ((!response.ok && !(allowNotModified && response.status === 304)) || (response.redirected && !allowRedirects)) {
            const error = new Error('Request failed: ' + response.status);
            error.status = response.status;
            error.statusText = response.statusText;
            throw error;
        }

        return await read(response);
    } finally {
        finish();
    }
}

export function requestText(browser, url, options = {}) {
    return request(browser, url, {
        ...options,
        accept: 'text/html, */*; q=0.01',
        allowRedirects: true,
        allowNotModified: true
    }, response => response.status === 204 || response.status === 304 ? null : response.text());
}
