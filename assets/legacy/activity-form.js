import { createActivityForm } from '../modules/activity-form.mjs';
import { initializeActivityForm } from '../modules/activity-form-initializer.mjs';

window.Runalyze.ActivityForm = createActivityForm({
    $: window.jQuery,
    common: window.Runalyze.Common,
    formatter: window.Runalyze.Formatter
});

window.Runalyze.initializeActivityForm = function () {
    initializeActivityForm({
        $: window.jQuery,
        activityForm: window.Runalyze.ActivityForm
    });
};
