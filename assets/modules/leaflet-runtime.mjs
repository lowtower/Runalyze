import { createLeaflet } from './leaflet.mjs';
import { createMapLifecycle } from './map-lifecycle.mjs';

export function registerLeafletRuntime({ browser, leaflet }) {
    const runtime = createLeaflet({
        $: browser.jQuery,
        leaflet,
        runalyze: browser.Runalyze
    });
    browser.RunalyzeLeaflet = runtime;
    const initializeMaps = createMapLifecycle({ browser, leaflet, runtime });
    return initializeMaps;
}
