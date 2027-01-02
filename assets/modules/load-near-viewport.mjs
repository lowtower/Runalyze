import { observeElements } from './observe-elements.mjs';

// The feature takes over the current document once its module has loaded.
export function loadNearViewport(browser, attribute, load, showError) {
    const { document } = browser;
    const selector = '[' + attribute + ']';
    let started = false;
    let failed = false;

    async function start() {
        if (started) return;
        started = true;
        viewport?.disconnect();
        try {
            await load();
            changes.disconnect();
        } catch (error) {
            failed = true;
            document.querySelectorAll(selector).forEach(showError);
            browser.console.error(error);
        }
    }

    const viewport = browser.IntersectionObserver && new browser.IntersectionObserver(entries => {
        for (const { target, isIntersecting } of entries) {
            if (!target.isConnected || !target.matches(selector)) {
                viewport.unobserve(target);
            } else if (isIntersecting && target.getClientRects().length) {
                start();
                return;
            }
        }
    }, { rootMargin: '300px 0px' });

    function track(element) {
        if (!element.isConnected || !element.matches(selector)) {
            viewport?.unobserve(element);
        } else if (failed) {
            showError(element);
        } else if (!started) {
            if (viewport) viewport.observe(element);
            else start();
        }
    }

    const changes = observeElements(document, attribute, track, browser.MutationObserver);
    document.querySelectorAll(selector).forEach(track);
}
