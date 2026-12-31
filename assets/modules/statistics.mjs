/*
 * Shows an activity below the list of activities
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createStatistics({ $, runalyze }) {
    const self = {};
    const content = '#statistics-inner';
    let currentUrl = '';

    function synchronizeSelection() {
        if (self.showsTraining()) {
            runalyze.Training.removeHighlighting();
            runalyze.Training.addHighlighting(self.currentId());
        }
    }

    self.init = synchronizeSelection;

    self.currentUrl = function () {
        return currentUrl;
    };

    self.resetUrl = function () {
        currentUrl = '';
    };

    self.showsTraining = function () {
        return runalyze.Training.isUrl(currentUrl);
    };

    self.currentId = function () {
        return self.showsTraining() ? currentUrl.split(/[?#]/, 1)[0].slice(runalyze.Training.url('').length) : '';
    };

    self.reload = function () {
        self.load(currentUrl);
    };

    self.load = function (url) {
        const $content = $(content);
        if (!url || !$content.length) {
            return;
        }

        currentUrl = url;
        synchronizeSelection();
        $content.loadDiv(url, null, {latestOnly: true});
    };

    return self;
}
