import { createFeature } from '../modules/feature.mjs';

const runalyze = window.Runalyze;
runalyze.Feature = createFeature({
    $: window.jQuery,
    runalyze,
    browser: window,
    getPlot: () => window.RunalyzePlot
});

// Keep the synchronous lifecycle available until legacy-only entry points are retired.
runalyze.addLoadHook('init-feature', runalyze.Feature.init);
