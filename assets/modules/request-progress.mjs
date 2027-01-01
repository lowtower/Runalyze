const trackers = new WeakMap();
const noop = () => {};

export function createRequestProgress({ indicator, schedule, cancel }) {
    let active = 0;
    let timer;

    return function begin() {
        if (++active === 1) {
            timer = schedule(() => {
                timer = undefined;
                if (active > 0) {
                    indicator.hidden = false;
                }
            }, 150);
        }

        let finished = false;
        return () => {
            if (finished) {
                return;
            }

            finished = true;
            if (--active === 0) {
                if (timer !== undefined) {
                    cancel(timer);
                    timer = undefined;
                }
                indicator.hidden = true;
            }
        };
    };
}

export function tracksRequest(url, base) {
    if (typeof url !== 'string') {
        return false;
    }

    try {
        const request = new URL(url, base);
        return request.origin === new URL(base).origin
            && !/\/(?:_internal\/notifications|_wdt)(?:\/|$)/.test(request.pathname);
    } catch {
        return false;
    }
}

export function beginTrackedRequest(document, url) {
    if (!tracksRequest(url, document.baseURI)) {
        return noop;
    }

    return trackers.get(document)?.() ?? noop;
}

export function registerRequestProgress({ $, document }) {
    const indicator = document.querySelector('[data-runalyze-request-progress]');
    if (!indicator || trackers.has(document)) {
        return;
    }

    const begin = createRequestProgress({
        indicator,
        schedule: (callback, delay) => document.defaultView.setTimeout(callback, delay),
        cancel: id => document.defaultView.clearTimeout(id)
    });
    trackers.set(document, begin);

    const pending = new WeakMap();

    $(document).on('ajaxSend.requestProgress', (_event, xhr, settings) => {
        pending.set(xhr, beginTrackedRequest(document, settings.url));
    }).on('ajaxComplete.requestProgress', (_event, xhr) => {
        pending.get(xhr)?.();
        pending.delete(xhr);
    });
}
