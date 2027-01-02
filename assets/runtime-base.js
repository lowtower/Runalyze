import './modules/navigation.mjs';
import { registerRequestProgress } from './modules/request-progress.mjs';
import { initializeOptions, pageOptions } from './modules/options.mjs';

initializeOptions(pageOptions, document);

// Preserve the legacy touch-feedback workaround without an inline script.
document.addEventListener('touchstart', () => {}, true);

registerRequestProgress({ document });
