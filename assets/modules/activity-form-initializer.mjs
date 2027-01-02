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

function prepareMultiEditor(form, document) {
    const { activityFormMultiId, activityFormContinueLabel } = form.dataset;
    if (activityFormMultiId) {
        const navigation = document.getElementById('multi-editor-navigation');
        markCurrentActivity(navigation, Array.from(navigation?.querySelectorAll('[data-activity]') ?? [])
            .find(activity => activity.dataset.activity === activityFormMultiId));
        updateMultiEditorContinuation(form, navigation, activityFormContinueLabel);
    }
}

function initializeEnhancements(form, activityForm) {
    const { activityFormIsNew, activityFormCalculateCalories, activityFormHeartRateEnergyModel, activityFormLoadWeather, activityFormWeatherReasons } = form.dataset;

    activityForm.init(form, {
        isNew: activityFormIsNew === 'true',
        calculateCalories: activityFormCalculateCalories === 'true',
        heartRateEnergyModel: activityFormHeartRateEnergyModel ? JSON.parse(activityFormHeartRateEnergyModel) : null,
        loadWeather: activityFormLoadWeather === 'true',
        weatherReasons: activityFormWeatherReasons ? JSON.parse(activityFormWeatherReasons) : {}
    });
}

export function initializeActivityForm({ document = globalThis.document, activityForm }) {
    const form = document.querySelector('#activity[data-activity-form]');
    if (form) {
        prepareMultiEditor(form, document);
        initializeEnhancements(form, activityForm);
    }
}

export function registerActivityFormLifecycle() {
    let preparedForm = null;
    let initializedForm = null;
    let activityForm;
    let loading;
    let failed = false;

    const showError = form => {
        const alert = form.querySelector('[data-activity-form-load-error]');
        if (alert) {
            alert.hidden = false;
        }
    };

    const initialize = () => {
        const form = document.querySelector('#activity[data-activity-form]');
        if (!form || form === initializedForm) {
            return;
        }

        if (form !== preparedForm) {
            prepareMultiEditor(form, document);
            preparedForm = form;
        }

        if (!activityForm) {
            if (failed) {
                showError(form);
            } else {
                loading ??= import('./activity-form.mjs').then(({ createActivityForm }) => {
                    activityForm = createActivityForm();
                    initialize();
                }).catch(error => {
                    failed = true;
                    console.error(error);
                    initialize();
                });
            }
            return;
        }

        initializedForm = form;
        try {
            initializeEnhancements(form, activityForm);
            form.dataset.activityFormReady = 'true';
        } catch (error) {
            showError(form);
            console.error(error);
        }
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
