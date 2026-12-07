import { createRunalyze } from '../modules/runalyze-core.mjs';
import { registerPageBootstrap } from '../modules/page-bootstrap.mjs';

// Register before the legacy transport and all feature adapters.
window.Runalyze = createRunalyze({
    $: window.jQuery,
    browser: window
});

registerPageBootstrap({
    $: window.jQuery,
    runalyze: window.Runalyze,
    document: window.document
});
