export function registerSettingsUiLifecycle() {
    const initializedTables = new WeakSet();
    const initializedPagers = new WeakSet();

    const initialize = () => {
        const $ = globalThis.jQuery;
        const sport = globalThis.Runalyze?.Sport;
        if (typeof $?.fn?.jquery !== 'string' || typeof sport?.init !== 'function') {
            return;
        }

        sport.init(document);

        for (const table of document.querySelectorAll('table[data-runalyze-tablesorter]')) {
            if (!initializedTables.has(table)) {
                $(table).tablesorterAutosort();
                initializedTables.add(table);
            }
        }

        for (const pager of document.querySelectorAll('[data-runalyze-tablesorter-target]')) {
            const table = document.querySelector(pager.dataset.runalyzeTablesorterTarget);
            if (table && !initializedPagers.has(pager)) {
                $(table).tablesorterWithPager(undefined, pager);
                initializedPagers.add(pager);
            }
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    if (globalThis.Runalyze?.isReady?.() === true) {
        initialize();
    }
}
