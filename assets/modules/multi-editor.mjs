import { markCurrentActivity, updateMultiEditorContinuation } from './activity-form-initializer.mjs';

export function registerMultiEditorLifecycle() {
    const initialized = new WeakSet();

    const initialize = () => {
        const $ = globalThis.jQuery;
        const overlay = globalThis.Runalyze?.Overlay;
        if (typeof $?.fn?.jquery !== 'string' || typeof overlay?.container !== 'function') {
            return;
        }

        const navigation = $('#ajax-navigation[data-multi-editor], #multi-editor-navigation[data-multi-editor]');
        const nativeContainer = $('#multi-editor-form');
        const container = nativeContainer.length ? nativeContainer : overlay.container();
        const outer = $('#ajax-outer');
        if (!navigation.length || initialized.has(navigation[0]) || !container?.length || (!nativeContainer.length && !outer.length)) {
            return;
        }

        initialized.add(navigation[0]);
        if (!nativeContainer.length) {
            navigation.appendTo(outer);
        }
        navigation.prop('hidden', false);

        // Above the form, the open list would push the form out of the screen.
        const closeListOnSmallScreens = () => {
            if (globalThis.matchMedia('(width < 64rem)').matches) {
                navigation.find('details').prop('open', false);
            }
        };
        closeListOnSmallScreens();

        const updateContinuation = () => {
            updateMultiEditorContinuation(
                container[0].querySelector('#activity[data-activity-form]'),
                navigation[0],
                navigation[0].dataset.multiEditorContinueLabel
            );
        };

        const onSuccess = () => {
            updateContinuation();
            $('#ajax-prev, #ajax-next').remove();
        };

        const loadActivity = (url, size) => {
            if (nativeContainer.length) {
                nativeContainer.loadDiv(url + '?multi=1', null, { success: onSuccess, latestOnly: true });
            } else {
                overlay.load(url, { success: onSuccess, size, latestOnly: true });
            }
        };

        navigation.on('click', '.multi-edit-remove-link', function (event) {
            $(this).closest('[data-activity]').remove();
            event.stopPropagation();
            updateContinuation();
        });

        navigation.on('click', '[data-edit-url]', function () {
            markCurrentActivity(navigation[0], this);
            closeListOnSmallScreens();
            loadActivity(this.dataset.editUrl);
        });

        const first = navigation.find('[data-edit-url]').first();
        if (first.length) {
            container.append($('<div>').addClass('panel-content').css('min-height', '400px'));
            loadActivity(first[0].dataset.editUrl, 'small');
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    initialize();
}
