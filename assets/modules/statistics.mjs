/*
 * Statistics container
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createStatistics({ $, runalyze }) {
    const self = {};
    const menuItems = '#statistics-nav li';
    const content = '#statistics-inner';
    const pluginPrefix = 'my/plugin/';
    let currentUrl = '';

    function normalizeUrl(url) {
        return typeof url === 'string' ? url.replace(/^app_dev\.php\//, '') : '';
    }

    function path(url) {
        return normalizeUrl(url).split(/[?#]/, 1)[0];
    }

    function synchronizeSelection() {
        const $items = $(menuItems);
        $items.removeClass('active');

        if (path(currentUrl).startsWith(pluginPrefix)) {
            $items.children('a').filter(function () {
                return path($(this).attr('href')) === path(currentUrl);
            }).parent().addClass('active');
            runalyze.Training.removeHighlighting();
        } else if (self.showsTraining()) {
            runalyze.Training.removeHighlighting();
            runalyze.Training.addHighlighting(self.currentId());
        }
    }

    self.init = function () {
        if (!currentUrl) {
            self.resetUrl();
        }

        synchronizeSelection();
        $(menuItems).off('click.statistics').on('click.statistics', function (event) {
            const url = $(this).find('a').attr('href');
            if (!url || !$(content).length) {
                return;
            }

            event.preventDefault();
            self.load(url);
            return false;
        });
    };

    self.currentUrl = function () {
        return currentUrl;
    };

    self.setUrl = function (url) {
        currentUrl = normalizeUrl(url);
    };

    self.resetUrl = function () {
        self.setUrl($(menuItems + ':first a').attr('href'));
    };

    self.showsTraining = function () {
        return runalyze.Training.isUrl(currentUrl);
    };

    self.shows = function (id) {
        return path(currentUrl) === pluginPrefix + String(id);
    };

    self.currentId = function () {
        const currentPath = path(currentUrl);
        if (self.showsTraining()) {
            return currentPath.slice(runalyze.Training.url('').length);
        }

        return currentPath.startsWith(pluginPrefix) ? currentPath.slice(pluginPrefix.length) : '';
    };

    self.reload = function () {
        self.load(currentUrl);
    };

    self.load = function (url) {
        const $content = $(content);
        if (!normalizeUrl(url) || !$content.length) {
            return;
        }

        self.setUrl(url);
        synchronizeSelection();
        $content.loadDiv(url, null, {latestOnly: true});
    };

    self.loadTraining = function (url) {
        self.load(url);
    };

    return self;
}
