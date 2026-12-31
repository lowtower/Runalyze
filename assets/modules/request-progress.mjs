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

export function registerRequestProgress({ $, document }) {
    const indicator = document.querySelector('[data-runalyze-request-progress]');
    if (!indicator) {
        return;
    }

    const begin = createRequestProgress({
        indicator,
        schedule: (callback, delay) => window.setTimeout(callback, delay),
        cancel: id => window.clearTimeout(id)
    });
    const pending = new WeakMap();

    $(document).on('ajaxSend.requestProgress', (_event, xhr, settings) => {
        if (tracksRequest(settings.url, document.baseURI)) {
            pending.set(xhr, begin());
        }
    }).on('ajaxComplete.requestProgress', (_event, xhr) => {
        pending.get(xhr)?.();
        pending.delete(xhr);
    });
}
