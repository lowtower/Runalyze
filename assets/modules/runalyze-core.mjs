/*
 * Lib for general stuff in Runalyze
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createRunalyze({ $, browser }) {
    const self = {};

    let options = {
        dontReloadForConfigFlag: 'dont-reload-for-config',
        dontReloadForTrainingFlag: 'dont-reload-for-training'
    };

    let $body;

    // Preserve legacy keyed hook ordering and replacement semantics.
    const initHooks = [];
    const loadHooks = [];

    let isReady = false;

    function mergeOptions(newOptions) {
        options = $.extend({}, options, newOptions);
    }

    function initObjects() {
        $body = $("body");
    }

    function runInitHooks() {
        for (const key in initHooks) {
            initHooks[key]();
        }
    }

    function runLoadHooks() {
        browser.document.dispatchEvent(new browser.Event('runalyze:before-load-hooks'));
        for (const key in loadHooks) {
            loadHooks[key]();
        }
    }

    function reloadContentForConfig() {
        self.DataBrowser.reload();
        self.Statistics.reload();
        self.Panels.reloadAll(options.dontReloadForConfigFlag);
    }

    function reloadContentForTraining() {
        self.DataBrowser.reload();
        self.Statistics.reload();
        self.Panels.reloadAll(options.dontReloadForTrainingFlag);
    }

    self.addInitHook = function (key, hook) {
        initHooks[key] = hook;
    };

    self.addLoadHook = function (key, hook) {
        loadHooks[key] = hook;
    };

    self.init = function (newOptions) {
        mergeOptions(newOptions);
        initObjects();

        runInitHooks();
        runLoadHooks();

        isReady = true;
    };

    self.reinit = function () {
        runLoadHooks();
    };

    self.body = function () {
        return $body;
    };

    self.isReady = function () {
        return isReady;
    };

    self.hasContainer = function () {
        return ($("#container, #data-browser, #statistics-inner").length > 0);
    };

    self.toggleFieldset = function (b, c, d, e) {
        b.blur();
        const $c = $("#" + c);

        if (d === true) {
            $c.siblings().addClass("collapsed");
            $c.removeClass("collapsed");
        } else {
            $c.toggleClass("collapsed");
        }

        if (e.length > 0) {
            self.Config.setActivityFormLegend(e, !$c.hasClass("collapsed"));
        }

        return false;
    };

    self.goToNextMultiEditor = function () {
        const $current = $("#ajax-navigation tr.highlight");

        if ($current.next().length) {
            $current.next().click();
        } else {
            const $next = $current.siblings(':not(.edited):first');

            if ($next.length) {
                $next.click();
            } else {
                $current.click();
            }
        }
    };

    self.reloadPage = function () {
        browser.location.reload();
    };

    self.reloadContent = function () {
        const container = $("#container");

        if (!container.length) {
            return;
        }

        const e = container.addClass(self.Options.loadingClass());
        let url = 'index.php?';
        const db = self.DataBrowser.currentTimes();

        if (self.Statistics.showsTraining()) {
            url = url + 'id=' + self.Statistics.currentId();
        } else {
            url = url + 'pluginid=' + self.Statistics.currentId();
        }

        url = url + '&start=' + db.start + '&end=' + db.end + '#container > *';

        $.ajax({
            url: url
        }).done(function (data) {
            const content = $('<div></div>').html(data).find('#container > *');
            container.html(content);

            self.init();
            e.hide().removeClass(self.Options.loadingClass()).fadeIn();
        }).fail(function (xhr) {
            container.html('<p class="error">There was an error: '+ xhr.status +' '+ xhr.statusText +'</p>');
        });
    };

    self.reloadAllPlugins = function (id) {
        if (typeof id == "undefined" || id == "") {
            self.Statistics.reload();
            self.Panels.reloadAll();
        } else {
            self.reloadPlugin(id);
        }
    };

    self.reloadDataBrowserAndTraining = function () {
        self.DataBrowser.reload();
        self.Training.reload();
    };

    self.reloadPlugin = function (id) {
        if (self.Statistics.shows(id)) {
            self.Statistics.reload();
        } else {
            self.Panels.load(id);
        }
    };

    self.try = function (callback, nodeOrCallback, msg) {
        try {
            callback();
        } catch (e) {
            if (typeof nodeOrCallback == "function") {
                nodeOrCallback();
            } else if (nodeOrCallback) {
                nodeOrCallback.html('<p class="text"><em>' + (msg || 'There was a problem.') + '</em></p>');
            }

            (browser.console.error || browser.console.log).call(browser.console, e.stack || e);
        }
    };

    return self;
}
