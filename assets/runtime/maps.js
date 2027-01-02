import * as leaflet from 'leaflet/dist/leaflet-src.esm.js';
import markerIcon from 'leaflet/dist/images/marker-icon.png?url';
import markerIconRetina from 'leaflet/dist/images/marker-icon-2x.png?url';
import markerShadow from 'leaflet/dist/images/marker-shadow.png?url';
import { createConfig } from '../modules/config-preferences.mjs';
import { pageOptions } from '../modules/options.mjs';
import { createLeaflet } from '../modules/leaflet.mjs';
import { createMapLifecycle } from '../modules/map-lifecycle.mjs';

// Explicit asset URLs work in both the development server and the built module.
// Disable Leaflet's automatic CSS-based path detection for these resolved URLs.
leaflet.Icon.Default.imagePath = '';
leaflet.Icon.Default.mergeOptions({
    imagePath: '',
    iconUrl: markerIcon,
    iconRetinaUrl: markerIconRetina,
    shadowUrl: markerShadow
});

export function createMaps(browser) {
    const config = createConfig({ document: browser.document, isSharedView: pageOptions.isSharedView });
    const runtime = createLeaflet({ browser, leaflet, config });
    const initializeMaps = createMapLifecycle({ browser, leaflet, runtime });
    return { runtime, initializeMaps };
}
