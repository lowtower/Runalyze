import { request } from './request.mjs';

export function requestJson(browser, url, options = {}) {
    return request(browser, url, { ...options, accept: 'application/json' }, async response => {
        const data = await response.json();
        if (!data || typeof data !== 'object' || Array.isArray(data)) {
            throw new TypeError('Expected a JSON object');
        }
        return data;
    });
}

export function requestNoContent(browser, url, options) {
    return request(browser, url, { ...options, accept: '*/*' }, async response => {
        if (response.status !== 204) {
            await response.text();
        }
        return true;
    });
}
