/*
 * Panels
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createPanels({ $, runalyze, getPlot }) {
    const self = {};
    let writePending = false;

    function write(action, id, onSuccess) {
        const url = $('meta[name="runalyze-panel-' + action + '-url"]').attr('content');
        const token = $('meta[name="runalyze-panel-write-token"]').attr('content');

        if (writePending || !url || !token || !id || runalyze.Options.isSharedView()) {
            return;
        }

        writePending = true;
        $.ajax({
            url: url.replace('panel-id', encodeURIComponent(String(id))),
            type: 'POST',
            data: { _token: token }
        }).done(onSuccess).always(function () {
            writePending = false;
        });
    }

    function bindConfigLinks() {
        $('#panels .clap').off('click.panels').on('click.panels', function () {
            const $panel = $(this).closest('.panel');
            write('toggle', $(this).attr('rel'), function () {
                $panel.find('.panel-content').toggle(runalyze.Options.fadeSpeed(), function () {
                    $(this).closest('.content').find('.flot').each(function () {
                        getPlot().resize($(this).attr('id'));
                    });
                });
            });
        });
    }

    function bindMoveLinks() {
        $('#panels .up, #panels .down').off('click.panels').on('click.panels', function () {
            const $panel = $(this).closest('.panel');
            const up = $(this).hasClass('up');
            write(up ? 'move-up' : 'move-down', $(this).attr('rel'), function () {
                if (up) {
                    $panel.after($panel.prev('.panel'));
                } else {
                    $panel.next('.panel').after($panel);
                }
            });
        });
    }

    self.init = function () {
        bindConfigLinks();
        bindMoveLinks();
    };

    self.load = function (id) {
        $('#panel-' + id).loadDiv('my/plugin/' + id);
    };

    self.reloadAll = function (dontclass) {
        if (typeof dontclass === 'undefined') {
            $('#panels').loadDiv('_internal/plugin/all-panels');
        } else {
            $('#panels').find('div.panel').not('.' + dontclass).each(function () {
                self.load($(this).attr('id').substring(6));
            });
        }
    };

    return self;
}
