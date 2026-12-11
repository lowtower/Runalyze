import { createLeaflet } from './leaflet.mjs';
import { createMapLifecycle } from './map-lifecycle.mjs';

export function registerLeafletRuntime({ browser, leaflet }) {
    const runtime = createLeaflet({
        $: browser.jQuery,
        leaflet,
        runalyze: browser.Runalyze
    });
    browser.RunalyzeLeaflet = runtime;
    browser.Runalyze.addLoadHook('init-maps', createMapLifecycle({
        $: browser.jQuery,
        browser,
        leaflet,
        runtime
    }));
}
