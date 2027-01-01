import { fragmentLoader } from './runalyze-core.js';
import { createFeature } from '../modules/feature.mjs';

const runalyze = window.Runalyze;
runalyze.Feature = createFeature({
    $: window.jQuery,
    fragmentLoader,
    runalyze,
    browser: window
});

// Keep the synchronous lifecycle available until legacy-only entry points are retired.
runalyze.addLoadHook('init-feature', runalyze.Feature.init);
