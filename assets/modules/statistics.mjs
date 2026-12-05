/*
 * Statistics container
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createStatistics({ $, runalyze }) {

    const self = {};

    const options = {
        selectorMenu:        '#statistics-nav',
        selectorMenuItems:    '#statistics-nav li',
        selectorContent:    '#statistics-inner',
        activeClass:        'active',
        urlStat:            'my/plugin/'
    };

    var $menu;
    var $menuItems;
    var $content;

    var currentUrl;

    function initObjects() {
        $menu = $( options.selectorMenu );
        $menuItems = $( options.selectorMenuItems );
        $content = $( options.selectorContent );

        if (!runalyze.isReady()) {
            self.resetUrl();
        } else {
            $menuItems.removeClass( options.activeClass );
            $menuItems.children("a[href='"+self.currentTabContentUrl+"']").parent().addClass("active");
        }
    }

    function bindLinks() {
        $menuItems.off('click').on('click', function (e) {
            e.preventDefault();

            runalyze.Training.removeHighlighting();
            $menuItems.removeClass( options.activeClass );

            $(this).addClass( options.activeClass );

            self.load( $(this).find('a').attr('href') );

            return false;
        });
    }

    self.init = function () {
        initObjects();
        bindLinks();
    };

    self.currentUrl = function () {
        return currentUrl;
    };

    self.setUrl = function (url) {
        currentUrl = url;
    };

    self.resetUrl = function () {
        currentUrl = $( options.selectorMenuItems + ':first a' ).attr('href');
    };

    self.showsTraining = function () {
        return runalyze.Training.isUrl( currentUrl );
    };

    self.shows = function (id) {
        return (currentUrl == options.urlStat + id.toString()) || (currentUrl.lastIndexOf( options.urlStat + id.toString() + '?', 0 ) === 0);
    };

    self.currentId = function () {
        if (self.showsTraining())
            return currentUrl.substr( runalyze.Training.url('').length );

        return currentUrl.substr(options.urlStat.length).split('?', 1)[0];
    };

    self.reload = function () {
        if (currentUrl != '') {
            var $link = $menuItems.children("a[href='"+self.currentTabContentUrl+"']");

            if ($link.length) {
                runalyze.Training.removeHighlighting();

                $menuItems.removeClass( options.activeClass );
                $link.addClass( options.activeClass );
            }

            self.load( currentUrl );
        }
    };

    self.load = function (url) {
        $content.loadDiv( url );
        currentUrl = url.replace('app_dev.php/', '');
    };

    self.loadTraining = function (url) {
        $menuItems.removeClass( options.activeClass );

        self.load(url);
    };

    return self;
}
