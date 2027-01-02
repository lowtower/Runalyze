import { createDataBrowser } from './databrowser.mjs';
import { createPanels } from './panels.mjs';
import { createStatistics } from './statistics.mjs';
import { createTraining } from './training.mjs';

export function registerDashboardLifecycle({ browser, runalyze, fragmentLoader }) {
    const { document } = browser;
    const panels = createPanels({ document, fragmentLoader });
    const dataBrowser = createDataBrowser({ document });
    const statistics = createStatistics({ document, fragmentLoader });
    const training = createTraining({
        browser,
        statistics,
        reloadDataBrowser: dataBrowser.reload,
        reloadContent: () => runalyze.reloadContent()
    });

    panels.init();
    runalyze.addInitHook('init-databrowser', () => dataBrowser.init(training));
    runalyze.addLoadHook('init-statistics', statistics.synchronizeSelection);
    runalyze.addLoadHook('init-training-links', training.initLinks);

    document.addEventListener('click', event => {
        if (event.defaultPrevented) {
            return;
        }

        const action = event.target.closest('[data-runalyze-statistics-reload], [data-runalyze-plugin-reload]');
        if (!action || action.disabled) {
            return;
        }

        event.preventDefault();
        if (action.hasAttribute('data-runalyze-statistics-reload')) {
            training.reload();
        } else {
            const id = action.dataset.runalyzePluginReload;
            if (/^[1-9]\d*$/.test(id) && Number.isSafeInteger(Number(id))) {
                panels.load(id);
            }
        }
    });

    return { dataBrowser, panels, statistics, training };
}
