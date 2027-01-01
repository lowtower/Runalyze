import { pageOptions } from './options.mjs';
import { postConfigurationPreference } from './config-preferences.mjs';
import { setFieldsetExpanded } from './fieldset-controls.mjs';

export function markCurrentActivity(navigation, current) {
    for (const activity of navigation?.querySelectorAll('.highlight') ?? []) {
        activity.classList.remove('highlight');
        activity.classList.add('edited');
        for (const element of activity.querySelectorAll('[aria-current]')) {
            element.removeAttribute('aria-current');
        }
    }
    if (current) {
        current.classList.remove('edited');
        current.classList.add('highlight');
        current.querySelector('.multi-edit-open')?.setAttribute('aria-current', 'true');
    }
}

export function updateMultiEditorContinuation(form, navigation, continueLabel) {
    const activities = Array.from(navigation?.querySelectorAll('[data-activity]') ?? []);
    const position = activities.findIndex(activity => activity.classList.contains('highlight')) + 1;
    const label = navigation?.querySelector('.multi-edit-position');
    if (label) {
        label.textContent = position > 0 ? `${position} / ${activities.length}` : String(activities.length);
    }

    if (!form) {
        return;
    }

    const next = position > 0 ? activities[position] : null;
    const nextField = form.querySelector('#activity_next-multi-editor');
    if (nextField) {
        nextField.value = next?.dataset.activity ?? '';
    }
    for (const submit of form.querySelectorAll('input[type=submit]')) {
        submit.value = next ? continueLabel : form.dataset.activityFormSaveLabel;
    }
}

export function initializeActivityForm({ document = globalThis.document, activityForm }) {
    const form = document.querySelector('#activity[data-activity-form]');
    if (!form) {
        return;
    }

    const { activityFormIsNew, activityFormCalculateCalories, activityFormHeartRateEnergyModel, activityFormLoadWeather, activityFormWeatherReasons, activityFormMultiId, activityFormContinueLabel } = form.dataset;

    activityForm.init(form, {
        isNew: activityFormIsNew === 'true',
        calculateCalories: activityFormCalculateCalories === 'true',
        heartRateEnergyModel: activityFormHeartRateEnergyModel ? JSON.parse(activityFormHeartRateEnergyModel) : null,
        loadWeather: activityFormLoadWeather === 'true',
        weatherReasons: activityFormWeatherReasons ? JSON.parse(activityFormWeatherReasons) : {}
    });

    if (activityFormMultiId) {
        const navigation = document.getElementById('multi-editor-navigation');
        markCurrentActivity(navigation, Array.from(navigation?.querySelectorAll('[data-activity]') ?? [])
            .find(activity => activity.dataset.activity === activityFormMultiId));
        updateMultiEditorContinuation(form, navigation, activityFormContinueLabel);
    }
}

export function registerActivityFormLifecycle() {
    let initializedForm = null;
    let activityForm;
    let loading;

    const initialize = () => {
        const form = document.querySelector('#activity[data-activity-form]');
        if (!form || form === initializedForm) {
            return;
        }

        if (!activityForm) {
            loading ??= import('./activity-form.mjs').then(({ createActivityForm }) => {
                activityForm = createActivityForm();
                initialize();
            }).catch(error => {
                loading = null;
                console.error(error);
            });
            return;
        }

        initializeActivityForm({ document, activityForm });
        initializedForm = form;
        form.dataset.activityFormReady = 'true';
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    initialize();
}

export function registerActivityFieldsetControls(root = document) {
    root.addEventListener('click', event => {
        const legend = event.target instanceof Element
            ? event.target.closest('legend[data-activity-fieldset-toggle]')
            : null;
        const fieldset = legend?.parentElement;
        if (!fieldset?.matches('fieldset[id]') || !fieldset.closest('#activity[data-activity-form]')) {
            return;
        }

        event.preventDefault();
        legend.blur();
        const expanded = fieldset.classList.contains('collapsed');
        setFieldsetExpanded(fieldset, expanded);

        const key = legend.dataset.activityFieldsetToggle;
        const form = fieldset.closest('#activity[data-activity-form]');
        const { activityFormVisibilityUrl, activityFormVisibilityToken } = form.dataset;
        if (key) {
            postConfigurationPreference({
                browser: form.ownerDocument.defaultView,
                url: activityFormVisibilityUrl,
                token: activityFormVisibilityToken,
                data: { key, value: String(expanded) },
                isSharedView: pageOptions.isSharedView
            });
        }
    });
}
