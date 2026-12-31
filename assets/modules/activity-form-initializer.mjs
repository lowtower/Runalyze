import { postConfigurationPreference } from './config-preferences.mjs';
import { setFieldsetExpanded } from './fieldset-controls.mjs';

export function markCurrentActivity(navigation, current) {
    navigation.find('.highlight').removeClass('highlight').addClass('edited').find('[aria-current]').removeAttr('aria-current');
    current.removeClass('edited').addClass('highlight').find('.multi-edit-open').attr('aria-current', 'true');
}

export function updateMultiEditorContinuation(form, navigation, continueLabel) {
    const activities = navigation.find('[data-activity]');
    const position = activities.index(activities.filter('.highlight')) + 1;
    navigation.find('.multi-edit-position').text(position > 0 ? `${position} / ${activities.length}` : String(activities.length));

    if (!form.length) {
        return;
    }

    const next = activities.filter('.highlight').next('[data-activity]');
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
        const navigation = $('#ajax-navigation, #multi-editor-navigation');
        markCurrentActivity(navigation, navigation.find('[data-activity]').filter(function () {
            return this.dataset.activity === activityFormMultiId;
        }));

        updateMultiEditorContinuation(form, navigation, activityFormContinueLabel);
    }
}

export function registerActivityFormLifecycle() {
    let initializedForm = null;
    let loading;

    const initialize = () => {
        const form = document.querySelector('#activity[data-activity-form]');
        if (!form || form === initializedForm) {
            return;
        }

        const $ = globalThis.jQuery;
        const activityForm = globalThis.Runalyze?.ActivityForm;
        if (typeof $?.fn?.jquery !== 'string') {
            return;
        }
        if (!activityForm) {
            loading ??= import('../legacy/activity-form.js').then(initialize).catch(error => console.error(error));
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
