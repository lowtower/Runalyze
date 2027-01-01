import { pageOptions } from './options.mjs';
export function executeResponseCommands({ runalyze, dashboard, document, fragmentLoader }) {
    const rangeChanges = [];

    for (const element of document.querySelectorAll('template[data-runalyze-command]')) {
        if (!element.isConnected) {
            continue;
        }

        const { runalyzeCommand, runalyzePluginId, runalyzeEditUrl, runalyzeRange } = element.dataset;
        const source = element.parentElement;
        // Consume before executing: a synchronous reload/reinit must not repeat it.
        element.remove();

        switch (runalyzeCommand) {
            case 'reload-data-browser':
                dashboard.dataBrowser.reload();
                break;
            case 'reload-training':
                dashboard.training.reload();
                break;
            case 'reload-data-browser-and-training':
                runalyze.reloadDataBrowserAndTraining();
                break;
            case 'reload-plugins':
                if (runalyzePluginId === undefined) {
                    runalyze.reloadAllPlugins();
                } else if (/^-?\d+$/.test(runalyzePluginId) && Number.isSafeInteger(Number(runalyzePluginId))) {
                    runalyze.reloadAllPlugins(Number(runalyzePluginId));
                }
                break;
            case 'reload-content':
                runalyze.reloadContent();
                break;
            case 'reload-page':
                runalyze.reloadPage();
                break;
            case 'refresh-activity': {
                const multiEditor = source?.closest('#multi-editor-form');
                if (multiEditor) {
                    // A correction from the previous activity must not interrupt a new selection.
                    if (!multiEditor.classList.contains(pageOptions.loadingClass()) && source.closest('#gps-results')) {
                        void fragmentLoader.load([multiEditor], runalyzeEditUrl + '?multi=1', null, {latestOnly: true});
                    }
                } else if (source?.closest('#main[data-runalyze-dashboard-url]') && source.closest('#gps-results')) {
                    document.defaultView.location.reload();
                }
                break;
            }
            case 'change-data-browser-range':
                if (runalyzeRange === 'week' || runalyzeRange === 'month') {
                    rangeChanges.push(runalyzeRange);
                }
                break;
        }
    }

    // The former ready callback ran after the synchronous reload commands.
    for (const range of rangeChanges) {
        for (const link of document.querySelectorAll('#data-browser a[rel="' + range + '-link"]')) {
            link.click();
        }
    }
}
