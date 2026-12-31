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
            // A real target would open a new window where scripts are not available.
            const target = this.dataset.target ?? $(this).attr('target');

            if (href !== '#') {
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

    function select(link) {
        $('a.change[target=' + $(link).attr('target') + ']').removeAttr('aria-current').removeClass('triggered').parent().removeClass('triggered');
        $(link).attr('aria-current', 'true').addClass('triggered').parent().addClass('triggered');
    }

    function initChangeDiv() {
        $("a.change").each(function () {
            if ($("a.change[target="+$(this).attr("target")+"].triggered").length === 0) {
                $("a.change[target="+$(this).attr("target")+"]:first").each((index, link) => select(link));
            } else {
                $("a.change[target="+$(this).attr("target")+"].triggered").parent().addClass('triggered');
            }
        }).off('click').on('click', function (e) {
            e.preventDefault();

            $(this).closest("li.with-submenu").find("span.link").text($(this).text());

            select(this);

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

    return { initAjaxLinks, initPostButtons, initToggle, initToolbars, initChangeDiv };
}
