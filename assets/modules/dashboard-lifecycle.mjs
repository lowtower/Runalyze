const dashboardRuntimes = new WeakMap();

function registerDashboardActions(document, runalyze) {
    if (!dashboardRuntimes.has(document)) {
        document.addEventListener('click', event => {
            if (event.defaultPrevented) {
                return;
            }

            const runtime = dashboardRuntimes.get(document);
            const action = event.target.closest('[data-runalyze-statistics-reload], [data-runalyze-plugin-reload]');
            if (!action || action.disabled) {
                return;
            }

            event.preventDefault();
            if (action.hasAttribute('data-runalyze-statistics-reload')) {
                runtime.Training.reload();
            } else {
                const id = action.dataset.runalyzePluginReload;
                if (/^[1-9]\d*$/.test(id) && Number.isSafeInteger(Number(id))) {
                    runtime.reloadPlugin(id);
                }
            }
        });
    }

    dashboardRuntimes.set(document, runalyze);
}

export function initializeDashboardStatistics(document, runalyze) {
    registerDashboardActions(document, runalyze);
    runalyze.Statistics.init();

    const removed = document.querySelectorAll('[data-runalyze-activity-removed]');
    if (removed.length === 0) {
        return;
    }

    for (const element of removed) {
        element.removeAttribute('data-runalyze-activity-removed');
        const multiEditorId = element.dataset.runalyzeMultiEditorId;
        if (multiEditorId) {
            document.getElementById('multi-edit-' + multiEditorId)?.remove();
        }
    }

    runalyze.Statistics.resetUrl();
    runalyze.reloadContent();
}

export function registerDashboardLifecycle() {
    let registeredRuntime;

    const register = () => {
        const runalyze = globalThis.Runalyze;
        if (typeof runalyze?.Statistics?.init !== 'function'
            || typeof runalyze.addLoadHook !== 'function' || registeredRuntime === runalyze) {
            return;
        }

        // Retain the existing Statistics instance and its selection across AJAX loads.
        runalyze.addLoadHook('init-statistics', () => initializeDashboardStatistics(document, runalyze));
        registeredRuntime = runalyze;

        if (runalyze.isReady?.()) {
            initializeDashboardStatistics(document, runalyze);
        }
    };

    document.addEventListener('runalyze:before-load-hooks', register);
    register();
}
