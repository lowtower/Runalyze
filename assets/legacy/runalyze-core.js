import { createRunalyze } from '../modules/runalyze-core.mjs';
import { registerPageBootstrap } from '../modules/page-bootstrap.mjs';
import { registerLoginRedirect } from '../modules/reload-orchestrator.mjs';

// Register before the legacy transport and all feature adapters.
window.Runalyze = createRunalyze({
    $: window.jQuery,
    browser: window
});

// Preserve the legacy touch-feedback workaround without an inline script.
window.document.addEventListener('touchstart', () => {}, true);

registerLoginRedirect({ $: window.jQuery, browser: window });

registerPageBootstrap({
    $: window.jQuery,
    runalyze: window.Runalyze,
    document: window.document
});
