import { createLeaflet } from '../modules/leaflet.mjs';
import { createMapLifecycle } from '../modules/map-lifecycle.mjs';

// The classic bundle is served from assets/js, including in subdirectory deployments.
// Vite emits the default marker images under their original names.
window.L.Icon.Default.mergeOptions({
    imagePath: new URL('../../build/leaflet/images/', document.currentScript.src).href
});

// The classic layer and route extensions register on this same runtime.
window.RunalyzeLeaflet = createLeaflet({
    $: window.jQuery,
    leaflet: window.L,
    runalyze: window.Runalyze
});

window.Runalyze.addLoadHook('init-maps', createMapLifecycle({
    $: window.jQuery,
    browser: window,
    leaflet: window.L,
    runtime: window.RunalyzeLeaflet
}));
