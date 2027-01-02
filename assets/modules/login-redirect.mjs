const redirectingBrowsers = new WeakSet();

export function redirectToLogin(browser, path) {
    if (redirectingBrowsers.has(browser)) {
        return true;
    }

    if (typeof path !== 'string' || !/^\/(?![\/\\])/.test(path) || /[\u0000-\u0020\\]/.test(path)) {
        return false;
    }

    let url;
    try {
        url = new URL(path, browser.location.href);
    } catch {
        return false;
    }

    if (url.origin !== browser.location.origin || !['http:', 'https:'].includes(url.protocol)
        || !url.pathname.endsWith('/login') || url.search || url.hash) {
        return false;
    }

    redirectingBrowsers.add(browser);
    browser.location.assign(url.href);
    return true;
}
