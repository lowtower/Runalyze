export function executeResponseCommands({ runalyze, document }) {
    const rangeChanges = [];

    for (const element of document.querySelectorAll('template[data-runalyze-command]')) {
        if (!element.isConnected) {
            continue;
        }

        const { runalyzeCommand, runalyzePluginId, runalyzeEditUrl, runalyzeElevationUrl, runalyzeRange, runalyzeBackground } = element.dataset;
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
            case 'change-data-browser-range':
                if (runalyzeRange === 'week' || runalyzeRange === 'month') {
                    rangeChanges.push(runalyzeRange);
                }
                break;
            case 'set-background-image': {
                const prefix = 'assets/v2.x/img/backgrounds/';
                if (runalyzeBackground?.startsWith(prefix)) {
                    const filename = runalyzeBackground.slice(prefix.length);
                    if (filename && filename !== '.' && filename !== '..' && !/[\/\\\\]/.test(filename)) {
                        document.body.style.backgroundImage = 'url("' + prefix + encodeURIComponent(filename) + '")';
                    }
                }
                break;
            }
            case 'set-overlay-big-size':
                if (source?.closest('#ajax')) {
                    runalyze.Overlay.setBigSize();
                }
                break;
            case 'reset-overlay-classes':
                runalyze.Overlay.removeClasses();
                break;
            case 'close-overlay':
                runalyze.Overlay.close();
                break;
        }
    }

    // The former ready callback ran after the synchronous reload commands.
    for (const range of rangeChanges) {
        for (const link of document.querySelectorAll('#data-browser .panel-heading a[rel="' + range + '-link"]')) {
            link.click();
        }
    }
}
