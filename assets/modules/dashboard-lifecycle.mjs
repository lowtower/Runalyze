export function initializeDashboardStatistics($, runalyze) {
    runalyze.Statistics.init();

    $('[data-runalyze-statistics-reload]').off('click.statistics').on('click.statistics', function (event) {
        event.preventDefault();
        runalyze.Statistics.reload();
    });

    const pluginReloadSelector = '[data-runalyze-plugin-reload]';
    $(document).off('click.statistics', pluginReloadSelector).on('click.statistics', pluginReloadSelector, function (event) {
        event.preventDefault();

        const id = this.dataset.runalyzePluginReload;
        if (/^[1-9]\d*$/.test(id) && Number.isSafeInteger(Number(id))) {
            runalyze.reloadPlugin(id);
        }
    });

    const removed = $('[data-runalyze-activity-removed]');
    if (removed.length) {
        removed.each(function () {
            this.removeAttribute('data-runalyze-activity-removed');
            const multiEditorId = this.getAttribute('data-runalyze-multi-editor-id');
            if (multiEditorId) {
                this.ownerDocument.getElementById('multi-edit-' + multiEditorId)?.remove();
            }
        });
        runalyze.Statistics.resetUrl();
        runalyze.reloadContent();
    }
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
