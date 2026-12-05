import { updateMultiEditorContinuation } from './activity-form-initializer.mjs';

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

        const updateContinuation = () => {
            updateMultiEditorContinuation(
                container.find('#activity[data-activity-form]'),
                navigation,
                navigation[0].dataset.multiEditorContinueLabel
            );
        };

        const onSuccess = () => {
            updateContinuation();
            $('#ajax-prev, #ajax-next').remove();
        };

        navigation.on('click', '.multi-edit-remove-link', function (event) {
            $(this).closest('tr').remove();
            event.stopPropagation();
            updateContinuation();
        });

        navigation.on('click', 'tr.link[data-edit-url]', function () {
            navigation.find('tr.link.highlight').removeClass('highlight').addClass('edited');
            $(this).removeClass('edited').addClass('highlight');
            overlay.load(this.dataset.editUrl, { success: onSuccess, latestOnly: true });
        });

        const first = navigation.find('tr.link[data-edit-url]').first();
        if (first.length) {
            container.append($('<div>').addClass('panel-content').css('min-height', '400px'));
            overlay.load(first[0].dataset.editUrl, { success: onSuccess, size: 'small', latestOnly: true });
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    initialize();
}
