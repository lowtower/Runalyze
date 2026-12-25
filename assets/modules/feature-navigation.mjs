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

                if (target === 'statistics-inner') {
                    runalyze.Statistics.setUrl( href );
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

    function initChangeDiv() {
        $("a.change").each(function () {
            if ($("a.change[target="+$(this).attr("target")+"].triggered").length === 0) {
                $("a.change[target="+$(this).attr("target")+"]:first").addClass('triggered').parent().addClass('triggered');
            } else {
                $("a.change[target="+$(this).attr("target")+"].triggered").parent().addClass('triggered');
            }
        }).off('click').on('click', function (e) {
            e.preventDefault();

            $(this).closest("li.with-submenu").find("span.link").text($(this).text());

            $("a.change[target="+$(this).attr("target")+"]").removeClass('triggered').parent().removeClass('triggered');
            $(this).addClass('triggered').parent().addClass('triggered');

            const target = "#"+$(this).attr("target");
            const $target = $(target);

            const fragment = '#' + $(this).attr('href').split('#').pop();
            const $newDiv = $(target === $(this).attr('href') ? fragment + ' .change' : fragment);

            const $oldDiv = $(target+" > .change:visible, " + target + " > .panel-content > .change:visible, " + target + " > .statistics-container > .change:visible").not($newDiv);

            $target.addClass('loading');

            const fadeInNewDiv = function() {
                $newDiv.fadeTo( runalyze.Options.fadeSpeed(), 1, function () {
                    $target.hide().removeClass( runalyze.Options.loadingClass() ).fadeIn();
                });
            };

            if ($oldDiv.length) {
                $oldDiv.fadeOut( runalyze.Options.fadeSpeed(), fadeInNewDiv);
            } else {
                fadeInNewDiv();
            }

            return false;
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
        const $calendar = $('#widget-calendar');

        if ($calendar.text().trim().length > 0) {
            return;
        }

        const dateStart = new Date(parseInt($("#calendar-start").val(), 10));
        const dateEnd = new Date(parseInt($("#calendar-end").val(), 10));

        $calendar.DatePicker({
            flat: true,
            format: 'd B Y',
            date: [new Date(dateStart.getTime() + dateStart.getTimezoneOffset()*60000), new Date(dateEnd.getTime() + dateEnd.getTimezoneOffset()*60000)],
            current: new Date(dateStart.getTime() + dateStart.getTimezoneOffset()*60000),
            locale:  JSON.parse($("#calendar-locale").val()),
            calendars: 3,
            mode: 'range',
            starts: 1
        });

        $('#calendar-submit').off('click').on('click', function () {
            const dates = $calendar.DatePickerGetDate(),
                start = Math.round(dates[0].getTime()/1000 - dates[0].getTimezoneOffset()*60),
                end = Math.round(dates[1].getTime()/1000 - dates[1].getTimezoneOffset()*60);
            $("#data-browser-inner").loadDiv('call/call.DataBrowser.display.php?start='+start+'&end='+end);
        });
    }

    return { initAjaxLinks, initPostButtons, initToggle, initToolbars, initChangeDiv, initCalendarLink };
}
