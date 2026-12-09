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

    function writeRequest(action, id) {
        const template = $('meta[name="runalyze-activity-' + action + '-url"]').attr('content');
        const token = $('meta[name="runalyze-activity-' + action + '-token"]').attr('content');

        if (!template || !token || !/^\d+$/.test(String(id)) || runalyze.Options.isSharedView()) {
            return null;
        }

        const url = template.replace(/\/0\/(delete|privacy)$/, '/' + id + '/$1');
        if (url === template && String(id) !== '0') {
            return null;
        }

        return { url, data: { _token: token } };
    }

    self.initLinks = function () {
        $("a.training").off("click").on('click', function (e){
            e.preventDefault();
            if (this.hasAttribute('data-runalyze-close-overlay')) {
                runalyze.Overlay.close();
            }
            self.load($(this).attr("rel"));
            return false;
        });

        $('[data-runalyze-stop-propagation]').off('click.training').on('click.training', function (event) {
            event.stopPropagation();
        });

        $('[data-runalyze-training-id]').off('click.training').on('click.training', function (event) {
            browser.Pace?.restart();
            self.load(this.dataset.runalyzeTrainingId, this.dataset.runalyzeTrainingUrl, event);
        });

        $('[data-runalyze-activity-action]').off('click.training').on('click.training', function (event) {
            event.preventDefault();
            const element = $(this);
            const id = element.data('activityid');

            if (element.data('runalyze-activity-action') === 'delete') {
                self.deleteActivity(id, element.data('confirm'), { useOverlay: true });
            } else if (element.data('runalyze-activity-action') === 'privacy') {
                self.changePrivacyOfActivity(id, {
                    success: function () {
                        runalyze.Statistics.reload();
                        runalyze.DataBrowser.reload();
                    }
                });
            }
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
        const request = writeRequest('delete', id);
        if (!request || (confirmMsg && !browser.confirm(confirmMsg))) {
            return false;
        }

        settings = $.extend({}, {size:'small', useOverlay: false}, settings);

        if (settings.useOverlay) {
            runalyze.Overlay.load(request.url, settings, request.data);
            return false;
        }

        $.ajax(request.url, $.extend({}, settings, { type: 'POST', data: request.data }));
    };

    self.changePrivacyOfActivity = function (id, settings) {
        const request = writeRequest('privacy', id);
        if (request) {
            $.ajax(request.url, $.extend({}, settings, { type: 'POST', data: request.data }));
        }
    };

    return self;
}
