import { renderLoadError } from './load-div.mjs';

export function registerLoginRedirect({ $, browser }) {
    let redirecting = false;

    // The final login response after a firewall redirect can also reach
    // JSON requests and fragment loaders that discard the response body.
    $(browser.document).on('ajaxComplete.runalyzeLoginRedirect', (_event, xhr) => {
        if (redirecting) {
            return;
        }

        const path = xhr.getResponseHeader('X-Runalyze-Login-Url');
        if (typeof path !== 'string' || !/^\/(?![\/\\])/.test(path) || /[\u0000-\u0020\\]/.test(path)) {
            return;
        }

        let url;
        try {
            url = new URL(path, browser.location.href);
        } catch {
            return;
        }

        if (url.origin !== browser.location.origin || !['http:', 'https:'].includes(url.protocol)
            || !url.pathname.endsWith('/login') || url.search || url.hash) {
            return;
        }

        redirecting = true;
        browser.location.assign(url.href);
    });
}

export function createReloadOrchestrator({ $, runalyze, browser }) {
    let dashboardToken;

    function reloadPage() {
        browser.location.reload();
    }

    function reloadContent() {
        const container = $("#container");

        if (!container.length) {
            return;
        }

        const token = {};
        dashboardToken = token;
        const isCurrent = () => dashboardToken === token && container[0] === $('#container')[0];
        const e = container.addClass(runalyze.Options.loadingClass());
        let url = (container.data('runalyze-content-url') || 'dashboard') + '?';
        const db = runalyze.DataBrowser.currentTimes();

        if (runalyze.Statistics.showsTraining()) {
            url = url + 'id=' + runalyze.Statistics.currentId();
        } else if (runalyze.Statistics.currentId()) {
            url = url + 'pluginid=' + runalyze.Statistics.currentId();
        }

        if (db.start && db.end) {
            url = url + '&start=' + db.start + '&end=' + db.end;
        }

        if (db.page) {
            url = url + '&page=' + db.page;
        }

        url = url + '#container > *';

        $.ajax({
            url: url
        }).done(function (data) {
            if (!isCurrent()) {
                return;
            }

            // Match loadDiv's fragment selection: do not execute response scripts.
            const content = $('<div>').append($.parseHTML(data)).find('#container > *');
            if (!isCurrent()) {
                return;
            }
            container.html(content);
            if (!isCurrent()) {
                return;
            }

            runalyze.init();
            if (isCurrent()) {
                e.hide().removeClass(runalyze.Options.loadingClass()).fadeIn();
            }
        }).fail(function (xhr) {
            if (isCurrent()) {
                renderLoadError($, container, xhr, runalyze.Options.text('loadError'));
                container.removeClass(runalyze.Options.loadingClass());
            }
        });
    }

    function reloadAllPlugins(id) {
        if (typeof id == "undefined" || id == "") {
            runalyze.Statistics.reload();
            runalyze.Panels.reloadAll();
        } else {
            runalyze.reloadPlugin(id);
        }
    }

    function reloadDataBrowserAndTraining() {
        runalyze.DataBrowser.reload();
        runalyze.Training.reload();
    }

    function reloadPlugin(id) {
        if (runalyze.Statistics.shows(id)) {
            runalyze.Statistics.reload();
        } else {
            runalyze.Panels.load(id);
        }
    }

    return {
        reloadPage,
        reloadContent,
        reloadAllPlugins,
        reloadDataBrowserAndTraining,
        reloadPlugin
    };
}
