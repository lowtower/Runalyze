import { loadNearViewport } from './load-near-viewport.mjs';

function showMapError(container) {
    container.classList.remove('loading');
    container.style.height = 'auto';
    container.setAttribute('role', 'alert');
    container.textContent = container.getAttribute('data-map-error') || 'There was a problem trying to show the map.';
}

export function registerMapLoader(browser = window, config) {
    let maps;
    loadNearViewport(browser, 'data-runalyze-map', async () => {
        const { createMaps } = await import('../runtime/maps.js');
        const instance = createMaps(browser, config);
        instance.initializeMaps();
        maps = instance;
    }, showMapError);

    return { initialize: () => maps?.initializeMaps(), getRuntime: () => maps?.runtime };
}
