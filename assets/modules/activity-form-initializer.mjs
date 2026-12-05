export function initializeActivityForm({ $, activityForm }) {
    const form = $('#activity[data-activity-form]');

    if (!form.length) {
        return;
    }

    const { activityFormIsNew, activityFormCalculateCalories, activityFormLoadWeather, activityFormMultiId, activityFormContinueLabel } = form[0].dataset;

    activityForm.init(form, {
        isNew: activityFormIsNew === 'true',
        calculateCalories: activityFormCalculateCalories === 'true',
        loadWeather: activityFormLoadWeather === 'true'
    });

    if (activityFormMultiId) {
        const navigation = $('#ajax-navigation');
        navigation.find('tr.link.highlight').removeClass('highlight').addClass('edited');
        navigation.find('tr[data-activity]').filter(function () {
            return this.dataset.activity === activityFormMultiId;
        }).removeClass('edited').addClass('highlight');

        const next = navigation.find('.highlight + tr');
        if (next.length) {
            form.find('#activity_next-multi-editor').val(next.data('activity'));
            form.find('input[type=submit]').val(activityFormContinueLabel);
        }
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
