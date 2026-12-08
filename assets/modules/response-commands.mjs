export function executeResponseCommands({ runalyze, document }) {
    for (const element of document.querySelectorAll('template[data-runalyze-command]')) {
        if (!element.isConnected) {
            continue;
        }

        const { runalyzeCommand, runalyzePluginId, runalyzeEditUrl, runalyzeElevationUrl } = element.dataset;
        const source = element.parentElement;
        // Consume before executing: a synchronous reload/reinit must not repeat it.
        element.remove();

        switch (runalyzeCommand) {
            case 'reload-data-browser':
                runalyze.DataBrowser.reload();
                break;
            case 'reload-training':
                runalyze.Training.reload();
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
            case 'refresh-activity-overlay':
                runalyze.Overlay.refreshActivity(source, runalyzeEditUrl, runalyzeElevationUrl);
                break;
            case 'reset-overlay-classes':
                runalyze.Overlay.removeClasses();
                break;
            case 'close-overlay':
                runalyze.Overlay.close();
                break;
        }
    }
}
