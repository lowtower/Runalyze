import { postConfigurationPreference } from './config-preferences.mjs';
import { setFieldsetExpanded } from './fieldset-controls.mjs';

export function updateMultiEditorContinuation(form, navigation, continueLabel) {
    if (!form.length) {
        return;
    }

    const next = navigation.find('tr.link.highlight').next('tr[data-activity]');
    form.find('#activity_next-multi-editor').val(next.length ? next.data('activity') : '');
    form.find('input[type=submit]').val(next.length ? continueLabel : form[0].dataset.activityFormSaveLabel);
}

export function initializeActivityForm({ $, activityForm }) {
    const form = $('#activity[data-activity-form]');

    if (!form.length) {
        return;
    }

    const { activityFormIsNew, activityFormCalculateCalories, activityFormHeartRateEnergyModel, activityFormLoadWeather, activityFormWeatherReasons, activityFormMultiId, activityFormContinueLabel } = form[0].dataset;

    activityForm.init(form, {
        isNew: activityFormIsNew === 'true',
        calculateCalories: activityFormCalculateCalories === 'true',
        heartRateEnergyModel: activityFormHeartRateEnergyModel ? JSON.parse(activityFormHeartRateEnergyModel) : null,
        loadWeather: activityFormLoadWeather === 'true',
        weatherReasons: activityFormWeatherReasons ? JSON.parse(activityFormWeatherReasons) : {}
    });

    if (activityFormMultiId) {
        const navigation = $('#ajax-navigation');
        navigation.find('tr.link.highlight').removeClass('highlight').addClass('edited');
        navigation.find('tr[data-activity]').filter(function () {
            return this.dataset.activity === activityFormMultiId;
        }).removeClass('edited').addClass('highlight');

        updateMultiEditorContinuation(form, navigation, activityFormContinueLabel);
    }
}

export function registerActivityFormLifecycle() {
    let initializedForm = null;

    const initialize = () => {
        const form = document.querySelector('#activity[data-activity-form]');
        if (!form || form === initializedForm) {
            return;
        }

        const $ = globalThis.jQuery;
        const activityForm = globalThis.Runalyze?.ActivityForm;
        if (typeof $?.fn?.jquery !== 'string' || typeof activityForm?.init !== 'function') {
            return;
        }

        initializeActivityForm({ $, activityForm });
        initializedForm = form;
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

        const runalyze = globalThis.Runalyze;
        if (typeof runalyze?.Options?.isSharedView !== 'function') {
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
                $: globalThis.jQuery,
                url: activityFormVisibilityUrl,
                token: activityFormVisibilityToken,
                data: { key, value: String(expanded) },
                isSharedView: () => runalyze.Options.isSharedView()
            });
        }
    });
}
