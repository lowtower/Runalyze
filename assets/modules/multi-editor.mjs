import { markCurrentActivity, updateMultiEditorContinuation } from './activity-form-initializer.mjs';

export function registerMultiEditorLifecycle(fragmentLoader) {
    const initialized = new WeakSet();

    const initialize = () => {
        const container = document.getElementById('multi-editor-form');
        const navigation = document.querySelector('#multi-editor-navigation[data-multi-editor]');
        if (!navigation || initialized.has(navigation) || !container) {
            return;
        }

        initialized.add(navigation);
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

        const loadActivity = url => {
            void fragmentLoader.load([container], url + '?multi=1', null, { success: updateContinuation, latestOnly: true });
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
            loadActivity(first.dataset.editUrl);
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    initialize();
}
