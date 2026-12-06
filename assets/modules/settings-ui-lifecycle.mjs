export function registerSettingsUiLifecycle() {
    const initializedSelectors = new WeakMap();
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

        function initializeTargets(marker, selector, initialized, withPager) {
            let tables = initialized.get(marker);
            if (!tables) {
                tables = new WeakSet();
                initialized.set(marker, tables);
            }

            // Preserve legacy jQuery selectors, including grouped selectors and positional filters.
            $(document).find(selector).filter('table').each(function () {
                if (!tables.has(this) || !this.hasInitialized) {
                    if (withPager) {
                        $(this).tablesorterWithPager(undefined, marker);
                    } else {
                        $(this).tablesorterAutosort();
                    }
                    tables.add(this);
                }
            });
        }

        for (const marker of document.querySelectorAll('[data-runalyze-tablesorter-selector]')) {
            initializeTargets(marker, marker.dataset.runalyzeTablesorterSelector, initializedSelectors, false);
        }

        for (const pager of document.querySelectorAll('[data-runalyze-tablesorter-target]')) {
            initializeTargets(pager, pager.dataset.runalyzeTablesorterTarget, initializedPagers, true);
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    if (globalThis.Runalyze?.isReady?.() === true) {
        initialize();
    }
}
