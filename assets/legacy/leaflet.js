import { registerLeafletRuntime } from '../modules/leaflet-runtime.mjs';

// The classic bundle is served from assets/js, including in subdirectory deployments.
// Vite emits the default marker images under their original names.
window.L.Icon.Default.mergeOptions({
    imagePath: new URL('../../build/leaflet/images/', document.currentScript.src).href
});

registerLeafletRuntime({ browser: window, leaflet: window.L });
