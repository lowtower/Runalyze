/*
 * Panels
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createPanels({ $, runalyze }) {
    const self = {};
    let writePending = false;

    const actions = {
        toggle: ($panel) => {
            const $content = $panel.children('.panel-content');
            const hidden = !$content.prop('hidden');

            $content.prop('hidden', hidden);
            $panel.find('[data-runalyze-panel-action="toggle"]').attr('aria-expanded', String(!hidden));
        },
        'move-up': ($panel) => $panel.prev('.panel').before($panel),
        'move-down': ($panel) => $panel.next('.panel').after($panel)
    };

    const idOf = ($panel) => $panel.attr('id').substring('panel-'.length);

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
        }).done(onSuccess).fail(function (response) {
            console.warn('Panel write failed:', response?.status);
        }).always(function () {
            writePending = false;
        });
    }

    self.init = function () {
        const selector = '[data-runalyze-panel-action]';

        $(document).off('click.panels', selector).on('click.panels', selector, function () {
            const $panel = $(this).closest('.panel');
            const action = this.dataset.runalyzePanelAction;

            write(action, idOf($panel), () => {
                actions[action]($panel);

                // Moving an element in the document takes the focus from its menu.
                if (action !== 'toggle') {
                    $panel.find('.panel-heading [data-bs-toggle="dropdown"]').trigger('focus');
                }
            });
        });
    };

    self.load = function (id) {
        $('#panel-' + id).loadDiv('my/plugin/' + id);
    };

    self.reloadAll = function (dontclass) {
        if (typeof dontclass === 'undefined') {
            $('#panels').loadDiv('_internal/plugin/all-panels');
        } else {
            $('#panels').find('div.panel').not('.' + dontclass).each(function () {
                self.load(idOf($(this)));
            });
        }
    };

    return self;
}
