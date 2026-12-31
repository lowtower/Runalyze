/*
 * DataBrowser
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createDataBrowser({ $, runalyze }) {

    const self = {};

    const options = {
        selectorContainer:    '#statistics-nav',
        selectorReload:        '#refreshDataBrowser'
    };

    var $container;

    function initObjects() {
        $container = $( options.selectorContainer );
    }

    function initInlineDropdownLinksForActivities() {
        $('#data-browser').find('.submenu [data-action]').off('click').on('click', function (e){
            e.stopPropagation();

            if ($(this).data('action') == 'delete') {
                runalyze.Training.deleteActivity($(this).data('activityid'), $(this).data('confirm'), {
                    useOverlay: true
                });
            } else if ($(this).data('action') == 'privacy') {
                runalyze.Training.changePrivacyOfActivity($(this).data('activityid'), {
                    beforeSend: function () {
                        $("#data-browser-inner").addClass('loading');
                    },
                    success: self.reload,
                    error: function () {
                        $("#data-browser-inner").removeClass('loading');
                    }
                });
            }
        });
    }

    self.init = function () {
        initObjects();
        initInlineDropdownLinksForActivities();
    };

    self.reinit = function () {
        initInlineDropdownLinksForActivities();
    };

    self.reload = function () {
        $( options.selectorReload ).trigger('click');
    };

    self.currentTimes = function () {
        var href = $( options.selectorReload ).attr('href');
        var params;
        var start;
        var end;
        var page;

        if (!href || !href.includes('?')) {
            return {start, end};
        }

        href = href.substr(href.indexOf('?')+1);
        params = href.split('&');

        for (var i = 0; i < params.length; i++) {
            var val = params[i].split('=');

            if (val[0] == 'start') {
                start = val[1];
            } else if (val[0] == 'end') {
                end = val[1];
            } else if (val[0] == 'page') {
                page = val[1];
            }
        }

        return {
            start: start,
            end: end,
            page: page
        };
    };

    return self;
}
