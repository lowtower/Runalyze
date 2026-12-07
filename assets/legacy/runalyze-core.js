import { createRunalyze } from '../modules/runalyze-core.mjs';

// Register before the legacy transport and all feature adapters.
window.Runalyze = createRunalyze({
    $: window.jQuery,
    browser: window
});
