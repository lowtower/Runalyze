export function createReloadOrchestrator({ $, runalyze, browser }) {
    function reloadPage() {
        browser.location.reload();
    }

    function reloadContent() {
        const container = $("#container");

        if (!container.length) {
            return;
        }

        const e = container.addClass(runalyze.Options.loadingClass());
        let url = 'index.php?';
        const db = runalyze.DataBrowser.currentTimes();

        if (runalyze.Statistics.showsTraining()) {
            url = url + 'id=' + runalyze.Statistics.currentId();
        } else {
            url = url + 'pluginid=' + runalyze.Statistics.currentId();
        }

        url = url + '&start=' + db.start + '&end=' + db.end + '#container > *';

        $.ajax({
            url: url
        }).done(function (data) {
            const content = $('<div></div>').html(data).find('#container > *');
            container.html(content);

            runalyze.init();
            e.hide().removeClass(runalyze.Options.loadingClass()).fadeIn();
        }).fail(function (xhr) {
            container.html('<p class="error">There was an error: '+ xhr.status +' '+ xhr.statusText +'</p>');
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
