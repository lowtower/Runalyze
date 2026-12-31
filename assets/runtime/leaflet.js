import * as leaflet from 'leaflet/dist/leaflet-src.esm.js';
import markerIcon from 'leaflet/dist/images/marker-icon.png?url';
import markerIconRetina from 'leaflet/dist/images/marker-icon-2x.png?url';
import markerShadow from 'leaflet/dist/images/marker-shadow.png?url';
import { registerLeafletRuntime } from '../modules/leaflet-runtime.mjs';

// Explicit asset URLs work in both the development server and the built module.
// Disable Leaflet's automatic CSS-based path detection for these resolved URLs.
leaflet.Icon.Default.imagePath = '';
leaflet.Icon.Default.mergeOptions({
    imagePath: '',
    iconUrl: markerIcon,
    iconRetinaUrl: markerIconRetina,
    shadowUrl: markerShadow
});

// Retain the global contract for the existing route/layer and chart consumers.
window.L = leaflet;
export const initializeMaps = registerLeafletRuntime({ browser: window, leaflet });
