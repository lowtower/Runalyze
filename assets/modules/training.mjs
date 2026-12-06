/*
 * Training
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createTraining({ $, runalyze, browser }) {

    const self = {};

    const options = {
        url:                'activity/',
        urlSaveTCX:            '_internal/upload/tcx',
        highlightClass:        'highlight'
    };

    self.initLinks = function () {
        $("a.training").off("click").on('click', function (e){
            e.preventDefault();
            self.load($(this).attr("rel"));
            return false;
        });
    };

    self.load = function (id, sharedUrl, event) {
        if (event) {
            event.stopPropagation();
        }

        var $w = $(browser);
        var $inner = $("#statistics-inner");
        var $stats = $("#statistics");

        if ($inner.length && $w.scrollTop() + $w.height() < $inner.offset().top) {
            $('html, body').stop().animate({
                scrollTop: ($stats.length ? $stats : $inner).offset().top - 43
            }, 1000);
        }

        runalyze.Statistics.load( sharedUrl || self.url(id) );

        self.removeHighlighting();
        self.addHighlighting(id);
    };

    self.reload = function () {
        if (runalyze.Statistics.showsTraining())
            runalyze.Statistics.reload();
    };

    self.isUrl = function (urlToCheck) {
        return typeof urlToCheck === 'string' && urlToCheck.startsWith(options.url);
    };

    self.url = function (id) {
        return options.url + id.toString();
    };

    self.removeHighlighting = function () {
        $("#data-browser").find("tr.training").removeClass( options.highlightClass );
    };

    self.addHighlighting = function (id) {
        $("#training_"+id).addClass( options.highlightClass );
    };

    self.saveTcx = function (xml, activityId, index, total, activities) {
        $.post(options.urlSaveTCX, {'activityId': activityId, 'data': xml}, function (){
            if (index == total) {
                self.loadSavedTcxs(activities);
            }
        });
    };

    self.loadSavedTcxs = function (activityIds) {
        runalyze.Overlay.container().loadDiv($("form#training").attr("action"), {'activityIds': activityIds, 'data': 'FINISHED'});
    };

    self.loadXML = function (xml) {
        runalyze.Overlay.container().loadDiv($("form#training").attr("action"), {'data': xml});
    };

    self.deleteActivity = function (id, confirmMsg, settings) {
        if (confirmMsg) {
            if (!browser.confirm(confirmMsg)) {
                return false;
            }
        }

        settings = $.extend({}, {size:'small', useOverlay: false}, settings);

        if (settings.useOverlay) {
            runalyze.Overlay.load(
                runalyze.Training.url(id) + "?action=delete",
                settings
            );

            return false;
        }

        $.ajax(self.url(id) + "?action=delete", settings);
    };

    self.changePrivacyOfActivity = function (id, settings) {
        $.ajax(self.url(id) + "?action=changePrivacy&silent=true", settings);
    };

    return self;
}
