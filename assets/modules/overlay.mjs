/*
 * Overlay (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */

export function createOverlay({ $, runalyze, browser }) {
    const selectors = {
        container: '#ajax',
        background: '#overlay',
        all: '#overlay, #ajax, #ajax-navigation',
        outer: '#ajax-outer',
        navigation: '#ajax-navigation',
        page: '#page'
    };
    const classes = {
        big: 'big-window',
        small: 'small-window',
        fullscreen: 'fullscreen',
        body: 'overlay'
    };
    const adminPage = '[data-runalyze-dashboard-url]';
    const pendingOverlayKey = 'runalyze.dashboard-overlay';

    let $container;
    let $background;
    let $outer;
    let transition = 0;
    let closing = false;

    function hasPageContent() {
        return browser.document.querySelector(`#container, #data-browser, #statistics-inner, [data-runalyze-activity-page], ${adminPage}`) !== null;
    }

    function openOnDashboard(url, size) {
        const path = browser.document.querySelector(adminPage)?.dataset.runalyzeDashboardUrl;
        if (!path || !url || url === '#') {
            return false;
        }

        try {
            const dashboardUrl = new URL(path, browser.location.href);
            const overlayUrl = new URL(url, browser.document.baseURI);
            if (dashboardUrl.origin !== browser.location.origin || overlayUrl.origin !== dashboardUrl.origin) {
                return false;
            }

            browser.sessionStorage.setItem(pendingOverlayKey, JSON.stringify({
                dashboardUrl: dashboardUrl.href,
                overlayUrl: overlayUrl.href,
                size
            }));
            browser.location.assign(dashboardUrl.href);
            return true;
        } catch {
            return false;
        }
    }

    function openPendingOverlay() {
        let pending;
        try {
            pending = JSON.parse(browser.sessionStorage.getItem(pendingOverlayKey));
            if (pending?.dashboardUrl !== browser.location.href) {
                return;
            }
            browser.sessionStorage.removeItem(pendingOverlayKey);
        } catch {
            return;
        }

        if (typeof pending.overlayUrl === 'string' && pending.overlayUrl.startsWith(browser.location.origin + '/')) {
            self.load(pending.overlayUrl, { size: pending.size });
        }
    }

    function wrapPage() {
        if (!$(selectors.outer).length) {
            $(selectors.page).wrapInner('<div id="ajax-outer"><div id="ajax" class="panel"></div></div>');
        }
    }

    function wrapEverything() {
        if (!$(selectors.outer).length) {
            $('body > :not(#copy, #error-toolbar, script)').wrapAll(
                '<div id="ajax-outer"><div id="ajax" class="panel"></div></div>'
            );
            $(browser.document.body).prepend('<div id="overlay"></div>');

            $(selectors.container).css('margin-top', '50px');
            $('#ajax, #overlay').show().fadeTo(runalyze.Options.fadeSpeed(), 1);
        }

        $(browser.document.body).addClass(classes.body);
    }

    function addObjects() {
        if (!$(selectors.outer).length) {
            $(browser.document.body).prepend(
                '<div id="overlay"></div><div id="ajax-outer"><div id="ajax" class="panel"></div></div>'
            );
        }
    }

    function removeSizeClasses() {
        $container.removeClass(classes.small).removeClass(classes.big);
    }

    const self = {
        init() {
            if (hasPageContent()) {
                addObjects();
            } else if ($(selectors.page).length) {
                wrapPage();
            } else {
                wrapEverything();
            }

            $container = $(selectors.container);
            $background = $(selectors.background);
            $outer = $(selectors.outer);

            $(browser.document).off('keyup.overlay').on('keyup.overlay', event => {
                if (event.key === 'Escape' || event.keyCode === 27) {
                    self.close();
                }
            });
            $outer.off('click.overlay').on('click.overlay', event => {
                if (event.target === event.currentTarget) {
                    self.close();
                }
            });

            openPendingOverlay();
            return self;
        },

        bindLinks() {
            // Bind at the existing load-hook position so Feature and Training retain their order.
            $('a.window, #ajax .glossary a:not(.external)').off('click.overlay').on('click.overlay', function (event) {
                event.preventDefault();

                const link = $(this);
                if (link.is('.window')) {
                    const confirmation = link.data('confirm');
                    if (confirmation && !browser.confirm(confirmation)) {
                        return false;
                    }

                    self.load(link.attr('href'), { size: link.attr('data-size') });
                } else {
                    self.load(link.attr('href'));
                }

                return false;
            });
        },

        container() {
            return $container;
        },

        load(url, settings, data) {
            if (data == null && openOnDashboard(url, settings?.size)) {
                return;
            }

            transition++;
            closing = false;
            $(selectors.all).stop(true, false);
            if (!$(selectors.page).has($container).length) {
                $(browser.document.body).addClass(classes.body);
            }

            if (!$background.is(':visible')) {
                removeSizeClasses();
            }

            if (settings?.size) {
                removeSizeClasses();
                if (settings.size === 'small') {
                    $container.addClass(classes.small);
                } else if (settings.size === 'big') {
                    $container.addClass(classes.big);
                }
            }

            $background.show().fadeTo(runalyze.Options.fadeSpeed(), 1);
            $container.addClass(runalyze.Options.loadingClass()).show().fadeTo(runalyze.Options.fadeSpeed(), 1);
            $container.loadDiv(url, data, settings);
        },

        isCurrentContent(source) {
            return !closing && Boolean($container?.is(':visible')) && !$container.hasClass(runalyze.Options.loadingClass())
                && Boolean(source?.isConnected) && $.contains($container[0], source);
        },

        refreshActivity(source, editUrl, elevationUrl) {
            if (!self.isCurrentContent(source) || !source.closest('#gps-results')) {
                return;
            }

            const url = $container.find('#activity').length ? editUrl : elevationUrl;
            if (url) {
                self.load(url, {latestOnly: true});
            }
        },

        addCloseButton() {
            if (!$container.find('#close').length) {
                $('<div id="close" class="black-rounded-icon"><i class="fa fa-fw fa-times"></i></div>')
                    .on('click.overlay', () => self.close())
                    .prependTo($container);
            }
        },

        close() {
            if (!hasPageContent()) {
                return;
            }

            closing = true;
            const current = ++transition;
            $container.invalidateLoadDiv();
            const elements = $(selectors.all);
            elements.stop(true, false).fadeTo(runalyze.Options.fadeSpeed(), 0).promise().done(() => {
                if (current !== transition) {
                    return;
                }

                elements.hide();
                self.removeClasses();
                $(browser.document.body).removeClass(classes.body);
                $(selectors.navigation).remove();
            });
        },

        toggleFullscreen() {
            $container.toggleClass(classes.fullscreen);
        },

        removeClasses() {
            removeSizeClasses();
            $container.removeClass(classes.fullscreen);
        },

        setSmallSize() {
            $container.removeClass(classes.big).removeClass(classes.fullscreen).addClass(classes.small);
        },

        setBigSize() {
            $container.addClass(classes.big).removeClass(classes.fullscreen).removeClass(classes.small);
        }
    };

    return self;
}
