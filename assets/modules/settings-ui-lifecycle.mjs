export function registerSettingsUiLifecycle() {
    const initializedPagers = new WeakMap();

    const initialize = () => {
        const $ = globalThis.jQuery;
        const sport = globalThis.Runalyze?.Sport;
        if (typeof $?.fn?.jquery !== 'string' || typeof sport?.init !== 'function') {
            return;
        }

        sport.init(document);

        for (const table of document.querySelectorAll('table[data-runalyze-tablesorter]')) {
            if (!table.hasInitialized) {
                $(table).tablesorterAutosort();
            }
        }

        for (const pager of document.querySelectorAll('[data-runalyze-tablesorter-target]')) {
            const table = document.querySelector(pager.dataset.runalyzeTablesorterTarget);
            if (table && (initializedPagers.get(pager) !== table || !table.hasInitialized)) {
                $(table).tablesorterWithPager(undefined, pager);
                initializedPagers.set(pager, table);
            }
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    if (globalThis.Runalyze?.isReady?.() === true) {
        initialize();
    }
}
