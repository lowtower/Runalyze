/*
 * Training
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
import { requestNoContent } from './request-json.mjs';

export function createTraining({ runalyze, browser }) {
    const self = {};
    const document = browser.document;
    let initialized = false;
    const activityPage = () => document.querySelector('[data-runalyze-activity-page]');

    function writeRequest(action, id) {
        const template = document.querySelector('meta[name="runalyze-activity-' + action + '-url"]')?.content;
        const token = document.querySelector('meta[name="runalyze-activity-' + action + '-token"]')?.content;

        if (!template || !token || !/^\d+$/.test(String(id)) || runalyze.Options.isSharedView()) {
            return null;
        }

        const url = template.replace(/\/0\/(delete|privacy)$/, '/' + id + '/$1');
        if (url === template && String(id) !== '0') {
            return null;
        }

        return { url, data: { _token: token } };
    }

    async function writeActivity(request, settings = {}) {
        settings.beforeSend?.();
        let saved;
        try {
            saved = await requestNoContent(browser, request.url, {
                method: 'POST',
                body: new URLSearchParams(request.data)
            });
        } catch (error) {
            settings.error?.(error);
            return;
        }

        if (saved) {
            settings.success?.();
        } else {
            // The session has expired; remove pending UI state before navigation.
            settings.error?.();
        }
    }

    function handleClick(event) {
        const action = event.target.closest('[data-runalyze-activity-action]');
        if (action) {
            event.preventDefault();
            const { activityid: id, runalyzeActivityAction: type } = action.dataset;
            if (type === 'delete') {
                self.deleteActivity(id, action.dataset.confirm, { useOverlay: true });
            } else if (type === 'privacy') {
                self.changePrivacyOfActivity(id, {
                    success() {
                        self.reload();
                        runalyze.DataBrowser.reload();
                    }
                });
            }
            return;
        }

        const link = event.target.closest('a.training');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
            || event.shiftKey || event.altKey || link.hasAttribute('download')
            || (link.target && link.target !== '_self')) {
            return;
        }

        const id = link.getAttribute('rel');
        if (!id || !/^\d+$/.test(id)) {
            return;
        }

        if (link.hasAttribute('data-runalyze-close-overlay')) {
            runalyze.Overlay.close();
        }

        // Real links already target the activity page outside a dashboard list.
        if (link.hasAttribute('href') && (activityPage() || !document.querySelector('#statistics-inner'))) {
            return;
        }

        event.preventDefault();
        self.load(id, link.dataset.runalyzeTrainingUrl);
    }

    self.initLinks = function () {
        if (!initialized) {
            document.addEventListener('click', handleClick);
            initialized = true;
        }
    };

    self.load = function (id, sharedUrl) {
        const inner = document.getElementById('statistics-inner');
        if (activityPage() || !inner) {
            browser.location.assign(new URL(sharedUrl || self.url(id), document.baseURI).href);
            return;
        }

        if (inner.getBoundingClientRect().top > browser.innerHeight) {
            const stats = document.getElementById('statistics') || inner;
            browser.scrollTo({
                top: browser.scrollY + stats.getBoundingClientRect().top - 43,
                behavior: browser.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'
            });
        }

        runalyze.Statistics.load(sharedUrl || self.url(id));
        self.removeHighlighting();
        self.addHighlighting(id);
    };

    self.reload = function () {
        if (activityPage()) {
            browser.location.reload();
        } else if (runalyze.Statistics.showsTraining()) {
            runalyze.Statistics.reload();
        }
    };

    self.isUrl = function (urlToCheck) {
        return typeof urlToCheck === 'string' && urlToCheck.startsWith('activity/');
    };

    self.url = function (id) {
        return 'activity/' + id.toString();
    };

    self.removeHighlighting = function () {
        for (const row of document.querySelectorAll('#data-browser tr.training')) {
            row.classList.remove('highlight');
        }
    };

    self.addHighlighting = function (id) {
        document.getElementById('training_' + id)?.classList.add('highlight');
    };

    self.deleteActivity = function (id, confirmMsg, settings) {
        const request = writeRequest('delete', id);
        if (!request || (confirmMsg && !browser.confirm(confirmMsg))) {
            return false;
        }

        settings = { size: 'small', useOverlay: false, ...settings };
        if (settings.useOverlay) {
            runalyze.Overlay.load(request.url, settings, request.data);
            return false;
        }

        return writeActivity(request, settings);
    };

    self.changePrivacyOfActivity = function (id, settings) {
        const request = writeRequest('privacy', id);
        if (request) {
            return writeActivity(request, settings);
        }
    };

    return self;
}
