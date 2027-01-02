import { fragmentLoader, runalyze, training } from './runalyze-core.js';
import { createFeature } from '../modules/feature.mjs';

runalyze.Feature = createFeature({
    $: window.jQuery,
    fragmentLoader,
    training,
    browser: window
});

// Keep the synchronous lifecycle available until legacy-only entry points are retired.
runalyze.addLoadHook('init-feature', runalyze.Feature.init);
