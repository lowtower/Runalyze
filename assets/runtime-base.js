import './runtime/jquery.js';
import './modules/navigation.mjs';
import { createRunalyze } from './modules/runalyze-core.mjs';
import { registerRequestProgress } from './modules/request-progress.mjs';
import { registerLoginRedirect } from './modules/login-redirect.mjs';
import { initializeOptions, pageOptions } from './modules/options.mjs';

export const { runalyze, fragmentLoader, training } = createRunalyze({
    $: window.jQuery,
    browser: window
});
window.Runalyze = runalyze;

initializeOptions(pageOptions, document);

// Preserve the legacy touch-feedback workaround without an inline script.
document.addEventListener('touchstart', () => {}, true);

registerLoginRedirect({ $: window.jQuery, browser: window });
registerRequestProgress({ $: window.jQuery, document });
