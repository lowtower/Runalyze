/*
 * Panels
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
import { pageOptions } from './options.mjs';
import { requestNoContent } from './request-json.mjs';

export function createPanels({ fragmentLoader, document }) {
    const self = {};
    let writePending = false;
    let initialized = false;

    const actions = {
        toggle(panel) {
            const content = panel.querySelector(':scope > .panel-content');
            if (!content) {
                return;
            }

            content.hidden = !content.hidden;
            for (const toggle of panel.querySelectorAll('[data-runalyze-panel-action="toggle"]')) {
                toggle.setAttribute('aria-expanded', String(!content.hidden));
            }
        },
        'move-up'(panel) {
            const previous = panel.previousElementSibling;
            if (previous?.matches('.panel')) {
                previous.before(panel);
            }
        },
        'move-down'(panel) {
            const next = panel.nextElementSibling;
            if (next?.matches('.panel')) {
                next.after(panel);
            }
        }
    };

    const idOf = panel => panel.id.match(/^panel-([1-9]\d*)$/)?.[1];

    async function write(action, id, onSuccess) {
        const url = document.querySelector('meta[name="runalyze-panel-' + action + '-url"]')?.content;
        const token = document.querySelector('meta[name="runalyze-panel-write-token"]')?.content;

        if (writePending || !url || !token || !id || pageOptions.isSharedView()) {
            return;
        }

        writePending = true;
        try {
            const saved = await requestNoContent(document.defaultView, url.replace('panel-id', encodeURIComponent(String(id))), {
                method: 'POST',
                body: new URLSearchParams({ _token: token })
            });
            if (saved) {
                onSuccess();
            }
        } catch (error) {
            console.warn('Panel write failed:', error.status ?? 0);
        } finally {
            writePending = false;
        }
    }

    function handleClick(event) {
        if (event.defaultPrevented) {
            return;
        }

        const button = event.target.closest('[data-runalyze-panel-action]');
        const panel = button?.closest('#panels .panel');
        const action = button?.dataset.runalyzePanelAction;
        if (!panel || button.disabled || !Object.hasOwn(actions, action)) {
            return;
        }

        event.preventDefault();
        write(action, idOf(panel), () => {
            if (!panel.isConnected) {
                return;
            }

            actions[action](panel);

            // Moving an element in the document takes the focus from its menu.
            if (action !== 'toggle') {
                panel.querySelector('.panel-heading [data-runalyze-menu] > summary')?.focus();
            }
        });
    }

    self.init = function () {
        if (!initialized) {
            document.addEventListener('click', handleClick);
            initialized = true;
        }
    };

    self.load = function (id) {
        const panel = document.getElementById('panel-' + id);
        if (panel) {
            void fragmentLoader.load([panel], 'plugin/' + id, null, {latestOnly: true});
        }
    };

    self.reloadAll = function (dontclass) {
        const container = document.getElementById('panels');
        if (!container) {
            return;
        }

        if (typeof dontclass === 'undefined') {
            void fragmentLoader.load([container], '_internal/plugin/all-panels', null, {latestOnly: true});
        } else {
            for (const panel of container.querySelectorAll('div.panel')) {
                const id = idOf(panel);
                if (id && !panel.classList.contains(dontclass)) {
                    self.load(id);
                }
            }
        }
    };

    return self;
}
