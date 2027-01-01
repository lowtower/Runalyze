import { pageOptions } from './options.mjs';
import { fetchFragment, renderLoadError, replaceFragment } from './fragment-loader.mjs';
export { redirectToLogin, registerLoginRedirect } from './login-redirect.mjs';

export function createReloadOrchestrator({ $, runalyze, browser }) {
    let dashboardToken;

    function reloadPage() {
        browser.location.reload();
    }

    async function reloadContent() {
        const document = browser.document;
        const container = document.getElementById('container');
        if (!container) {
            return;
        }

        const token = {};
        dashboardToken = token;
        const isCurrent = () => dashboardToken === token && container === document.getElementById('container');
        container.classList.add(pageOptions.loadingClass());
        const url = new URL(container.dataset.runalyzeContentUrl || 'dashboard', document.baseURI);
        const db = runalyze.DataBrowser.currentTimes();

        if (runalyze.Statistics.showsTraining()) {
            url.searchParams.set('id', runalyze.Statistics.currentId());
        }
        if (db.start && db.end) {
            url.searchParams.set('start', db.start);
            url.searchParams.set('end', db.end);
        }
        if (db.page) {
            url.searchParams.set('page', db.page);
        }

        let nodes;
        try {
            nodes = await fetchFragment(browser, url.href, null, '#container > *');
        } catch (error) {
            if (isCurrent()) {
                renderLoadError(container, error, pageOptions.text('loadError'));
                container.classList.remove(pageOptions.loadingClass());
            }
            return;
        }
        if (!isCurrent()) {
            return;
        }
        if (nodes === undefined) {
            container.classList.remove(pageOptions.loadingClass());
            return;
        }
        replaceFragment(container, nodes);
        runalyze.init();
        if (isCurrent()) {
            container.classList.remove(pageOptions.loadingClass());
            $(container).hide().fadeIn();
        }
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
        runalyze.Panels.load(id);
    }

    return {
        reloadPage,
        reloadContent,
        reloadAllPlugins,
        reloadDataBrowserAndTraining,
        reloadPlugin
    };
}
