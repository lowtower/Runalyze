import { createLeaflet } from '../modules/leaflet.mjs';

// The classic layer and route extensions register on this same runtime.
window.RunalyzeLeaflet = createLeaflet({
    $: window.jQuery,
    leaflet: window.L,
    runalyze: window.Runalyze
});
