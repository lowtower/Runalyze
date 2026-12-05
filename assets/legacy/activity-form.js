import { createActivityForm } from '../modules/activity-form.mjs';

window.Runalyze.ActivityForm = createActivityForm({
    $: window.jQuery,
    common: window.Runalyze.Common,
    formatter: window.Runalyze.Formatter
});
