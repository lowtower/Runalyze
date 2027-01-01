import { markCurrentActivity, updateMultiEditorContinuation } from './activity-form-initializer.mjs';

export function registerMultiEditorLifecycle(fragmentLoader) {
    const initialized = new WeakSet();

    const initialize = () => {
        const overlay = globalThis.Runalyze?.Overlay;
        const nativeContainer = document.getElementById('multi-editor-form');
        const navigation = document.querySelector(nativeContainer
            ? '#multi-editor-navigation[data-multi-editor]' : '#ajax-navigation[data-multi-editor]');
        const container = nativeContainer || overlay?.container()?.[0];
        const outer = document.getElementById('ajax-outer');
        if (!navigation || initialized.has(navigation) || container == null || (!nativeContainer && !outer)) {
            return;
        }

        initialized.add(navigation);
        if (!nativeContainer) {
            outer.append(navigation);
        }
        navigation.hidden = false;

        // Above the form, the open list would push the form out of the screen.
        const closeListOnSmallScreens = () => {
            if (globalThis.matchMedia('(width < 64rem)').matches) {
                for (const details of navigation.querySelectorAll('details')) {
                    details.open = false;
                }
            }
        };
        closeListOnSmallScreens();

        const updateContinuation = () => {
            updateMultiEditorContinuation(
                container.querySelector('#activity[data-activity-form]'),
                navigation,
                navigation.dataset.multiEditorContinueLabel
            );
        };

        const onSuccess = () => {
            updateContinuation();
            for (const link of document.querySelectorAll('#ajax-prev, #ajax-next')) {
                link.remove();
            }
        };

        const loadActivity = (url, size) => {
            if (nativeContainer) {
                void fragmentLoader.load([nativeContainer], url + '?multi=1', null, { success: onSuccess, latestOnly: true });
            } else {
                overlay.load(url, { success: onSuccess, size, latestOnly: true });
            }
        };

        navigation.addEventListener('click', event => {
            const remove = event.target.closest('.multi-edit-remove-link');
            if (remove) {
                remove.closest('[data-activity]')?.remove();
                event.stopPropagation();
                updateContinuation();
                return;
            }

            const activity = event.target.closest('[data-edit-url]');
            if (activity) {
                markCurrentActivity(navigation, activity);
                closeListOnSmallScreens();
                loadActivity(activity.dataset.editUrl);
            }
        });

        const first = navigation.querySelector('[data-edit-url]');
        if (first) {
            const placeholder = document.createElement('div');
            placeholder.className = 'panel-content';
            placeholder.style.minHeight = '400px';
            container.append(placeholder);
            loadActivity(first.dataset.editUrl, 'small');
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    initialize();
}
