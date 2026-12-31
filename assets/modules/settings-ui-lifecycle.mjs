export function registerSettingsUiLifecycle() {
    let initializeTables;
    let loading;

    const initialize = () => {
        const $ = globalThis.jQuery;
        const sport = globalThis.Runalyze?.Sport;
        if (typeof $?.fn?.jquery !== 'string' || typeof sport?.init !== 'function') {
            return;
        }

        sport.init(document);

        if (initializeTables) {
            initializeTables();
        } else if (document.querySelector('table[data-runalyze-tablesorter], [data-runalyze-tablesorter-selector], [data-runalyze-tablesorter-target]')) {
            loading ??= import('../runtime/table-sorting.js').then(module => {
                initializeTables = module.initializeTables;
                initializeTables();
            }).catch(error => console.error(error));
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    if (globalThis.Runalyze?.isReady?.() === true) {
        initialize();
    }
}
