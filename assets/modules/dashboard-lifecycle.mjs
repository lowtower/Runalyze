export function initializeDashboardStatistics($, runalyze) {
    runalyze.Statistics.init();

    $('[data-runalyze-statistics-reload]').off('click.statistics').on('click.statistics', function (event) {
        event.preventDefault();
        runalyze.Statistics.reload();
    });
}

export function registerDashboardLifecycle() {
    let registeredRuntime;

    const register = () => {
        const $ = globalThis.jQuery;
        const runalyze = globalThis.Runalyze;
        if (typeof $?.fn?.jquery !== 'string' || typeof runalyze?.Statistics?.init !== 'function'
            || typeof runalyze.addLoadHook !== 'function' || registeredRuntime === runalyze) {
            return;
        }

        // Retain the existing Statistics instance and its selection across AJAX loads.
        runalyze.addLoadHook('init-statistics', () => initializeDashboardStatistics($, runalyze));
        registeredRuntime = runalyze;

        if (runalyze.isReady?.()) {
            initializeDashboardStatistics($, runalyze);
        }
    };

    document.addEventListener('runalyze:before-load-hooks', register);
    register();
}
