export function registerMapLoader(browser = window) {
    let maps;
    let loading;
    let failed = false;

    function showError() {
        for (const container of browser.document.querySelectorAll('[data-runalyze-map]')) {
            container.classList.remove('loading');
            container.style.height = 'auto';
            container.setAttribute('role', 'alert');
            container.textContent = container.getAttribute('data-map-error') || 'There was a problem trying to show the map.';
        }
    }

    function initialize() {
        if (maps) {
            maps.initializeMaps();
        } else if (browser.document.querySelector('[data-runalyze-map]')) {
            if (failed) {
                showError();
            } else if (!loading) {
                loading = import('../runtime/maps.js').then(module => {
                    const instance = module.createMaps(browser);
                    instance.initializeMaps();
                    maps = instance;
                }).catch(error => {
                    failed = true;
                    showError();
                    browser.console.error(error);
                });
            }
        }
    }

    return { initialize, getRuntime: () => maps?.runtime };
}
