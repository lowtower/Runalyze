import { requestText } from './request.mjs';

function formBody(data) {
    const fields = Array.isArray(data) ? data.map(({ name, value }) => [name, value]) : Object.entries(data);
    const body = new URLSearchParams();
    for (const [name, value] of fields) {
        body.append(name, value ?? '');
    }
    return body;
}

export async function fetchFragment(browser, url, data, selector = '') {
    const target = new URL(url, browser.document.baseURI);
    const post = data && typeof data === 'object';
    if (!post && typeof data === 'string' && data) {
        target.search += (target.search ? '&' : '?') + data;
    }
    const html = await requestText(browser, target.href, post ? { method: 'POST', body: formBody(data) } : {});
    if (html == null) {
        return html;
    }

    const template = browser.document.createElement('template');
    template.innerHTML = html;
    for (const script of template.content.querySelectorAll('script')) {
        script.remove();
    }
    return selector ? [...template.content.querySelectorAll(selector)] : [...template.content.childNodes];
}

export function replaceFragment(target, nodes) {
    if (nodes !== null) {
        target.replaceChildren(...nodes.map(node => node.cloneNode(true)));
    }
}

export function renderLoadError(target, error, message) {
    const paragraph = target.ownerDocument.createElement('p');
    paragraph.className = 'error';
    paragraph.textContent = message + ': ' + (error.status ?? 0) + ' ' + (error.statusText || 'error');
    target.replaceChildren(paragraph);
}

export function createFragmentLoader({ browser, runalyze, reveal }) {
    const loadTokens = new WeakMap();

    function invalidate(target) {
        loadTokens.delete(target);
        target.classList.remove(runalyze.Options.loadingClass());
    }

    async function load(targets, url, data, settings) {
        if (url === '#' || !targets.length) {
            return;
        }

        const token = {};
        for (const target of targets) {
            loadTokens.set(target, token);
            target.classList.add(runalyze.Options.loadingClass());
        }
        const guarded = settings?.latestOnly && data == null && targets.length === 1;
        const isCurrent = () => !guarded || (targets[0].isConnected && loadTokens.get(targets[0]) === token);
        const separator = url.indexOf(' ');
        const selector = separator < 0 ? '' : url.slice(separator).trim();
        const requestUrl = separator < 0 ? url : url.slice(0, separator);
        let nodes;
        let failure;
        try {
            nodes = await fetchFragment(browser, requestUrl, data, selector);
        } catch (error) {
            failure = error;
        }
        if (!isCurrent()) {
            return;
        }
        if (!failure && nodes === undefined) {
            // Authentication is being restored by a full navigation, not a fragment.
            for (const target of targets) {
                target.classList.remove(runalyze.Options.loadingClass());
            }
            return;
        }

        for (const target of targets) {
            if (failure) {
                renderLoadError(target, failure, runalyze.Options.text('loadError'));
            } else {
                replaceFragment(target, nodes);
            }
        }
        // The legacy callback is a completion callback, including on HTTP errors.
        for (const target of targets) {
            runalyze.reinit();
            if (!isCurrent()) {
                return;
            }
            target.classList.remove(runalyze.Options.loadingClass());
            if (target.id === 'ajax') {
                runalyze.Overlay.addCloseButton();
            } else {
                reveal(target);
            }
            settings?.success?.();
        }
    }

    return { load, invalidate };
}

export function installLoadDiv({ $, runalyze, browser }) {
    const loader = createFragmentLoader({ browser, runalyze, reveal: target => $(target).hide().fadeIn() });
    $.fn.extend({
        invalidateLoadDiv() {
            return this.each(function () {
                loader.invalidate(this);
            });
        },
        loadDiv(url, data, settings) {
            void loader.load(this.toArray(), url, data, settings);
            return this;
        }
    });
}
