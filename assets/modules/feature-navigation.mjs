/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
export function createFeatureNavigation({ $, runalyze, browser }) {
    function initAjaxLinks() {
        $('a.ajax').off('click').on('click', function (e) {
            e.preventDefault();

            if ($(this).data('confirm')) {
                if (!browser.confirm($(this).data('confirm'))) {
                    return false;
                }
            }

            const href = $(this).attr('href');
            const target = $(this).attr('target');

            if (href !== '#') {
                if (this.hasAttribute('data-runalyze-restart-pace')) {
                    browser.Pace?.restart();
                }

                $('#'+target).loadDiv(href, $(this).attr("data-size"));
            }

            return false;
        });
    }

    function initPostButtons() {
        $('button[data-runalyze-post-url]').off('click.post').on('click.post', function () {
            const { runalyzePostUrl, target, csrfToken } = this.dataset;

            $('#' + target).loadDiv(runalyzePostUrl, { _token: csrfToken });
        });
    }

    function initToggle() {
        $(".toggle").off('click').on('click', function (e) {
            e.preventDefault();
            $("#"+$(this).attr("rel")).animate({opacity: 'toggle'});
        });
    }

    function initToolbars() {
        $(".toolbar-opener").off('click').on('click', function () {
            $(this).parent().parent().toggleClass('open');
        });
    }

    function initCalendarLink() {
        $('#calendar-link').off('click').on('click', function () {
            const $e = $('#data-browser-calendar');

            $e.toggle();

            if ($e.is(':visible')) {
                initCalendar();
            }
        });
    }

    function initCalendar() {
        $('#calendar-submit').off('click').on('click', function () {
            const days = ['#calendar-start', '#calendar-end'].map((selector) => $(selector)[0].valueAsNumber / 1000);

            if (days.some(Number.isNaN)) {
                return;
            }

            const start = Math.min(...days), end = Math.max(...days) + 86399;
            $("#data-browser-inner").loadDiv('databrowser?start='+start+'&end='+end);
        });
    }

    return { initAjaxLinks, initPostButtons, initToggle, initToolbars, initCalendarLink };
}
