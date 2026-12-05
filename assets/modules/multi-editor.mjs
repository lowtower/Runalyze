export function registerMultiEditorLifecycle() {
    const initialized = new WeakSet();

    const initialize = () => {
        const $ = globalThis.jQuery;
        const overlay = globalThis.Runalyze?.Overlay;
        if (typeof $?.fn?.jquery !== 'string' || typeof overlay?.container !== 'function') {
            return;
        }

        const navigation = $('#ajax-navigation[data-multi-editor]');
        const container = overlay.container();
        const outer = $('#ajax-outer');
        if (!navigation.length || initialized.has(navigation[0]) || !container?.length || !outer.length) {
            return;
        }

        initialized.add(navigation[0]);
        navigation.appendTo(outer).removeClass('hide');

        const onSuccess = () => {
            const next = navigation.find('.highlight + tr');
            if (next.length) {
                $('#activity_next-multi-editor').val(next.data('activity'));
                $('#activity').find('input[type=submit]').val(navigation[0].dataset.multiEditorContinueLabel);
            }

            $('#ajax-prev, #ajax-next').remove();
        };

        navigation.on('click', '.multi-edit-remove-link', function (event) {
            $(this).closest('tr').remove();
            event.stopPropagation();
        });

        navigation.on('click', 'tr.link[data-edit-url]', function () {
            navigation.find('tr.link.highlight').removeClass('highlight').addClass('edited');
            $(this).removeClass('edited').addClass('highlight');
            overlay.load(this.dataset.editUrl, { success: onSuccess });
        });

        const first = navigation.find('tr.link[data-edit-url]').first();
        if (first.length) {
            container.append($('<div>').addClass('panel-content').css('min-height', '400px'));
            overlay.load(first[0].dataset.editUrl, { success: onSuccess, size: 'small' });
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    initialize();
}
