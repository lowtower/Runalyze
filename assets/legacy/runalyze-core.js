import { createRunalyze } from '../modules/runalyze-core.mjs';
import { registerPageBootstrap } from '../modules/page-bootstrap.mjs';
import { registerRequestProgress } from '../modules/request-progress.mjs';
import { registerLoginRedirect } from '../modules/reload-orchestrator.mjs';

// Register before the legacy transport and all feature adapters.
export const { runalyze, fragmentLoader } = createRunalyze({
    $: window.jQuery,
    browser: window
});
window.Runalyze = runalyze;

// Preserve the legacy touch-feedback workaround without an inline script.
window.document.addEventListener('touchstart', () => {}, true);

registerLoginRedirect({ $: window.jQuery, browser: window });
registerRequestProgress({ $: window.jQuery, document: window.document });

registerPageBootstrap({
    $: window.jQuery,
    runalyze: window.Runalyze,
    document: window.document
});
