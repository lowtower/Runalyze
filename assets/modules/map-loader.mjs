export function registerMapLoader(browser = window) {
    let initializeMaps;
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
        if (initializeMaps) {
            initializeMaps();
        } else if (browser.document.querySelector('[data-runalyze-map]')) {
            if (failed) {
                showError();
            } else if (!loading) {
                loading = import('../runtime/maps.js').then(module => {
                    const maps = module.createMaps(browser);
                    browser.Runalyze.Maps = maps.runtime;
                    initializeMaps = maps.initializeMaps;
                    initializeMaps();
                }).catch(error => {
                    failed = true;
                    showError();
                    browser.console.error(error);
                });
            }
        }
    }

    browser.Runalyze.addLoadHook('init-maps', initialize);
    if (browser.Runalyze.isReady()) {
        initialize();
    }
}
