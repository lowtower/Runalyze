import '../js/jquery-legacy-compat.js';
import 'tablesorter/dist/js/jquery.tablesorter.js';
import '../legacy/tablesorter.js';

const initializedSelectors = new WeakMap();

export function initializeTables() {
    const $ = window.jQuery;
    for (const table of document.querySelectorAll('table[data-runalyze-tablesorter]')) {
        if (!table.hasInitialized) {
            $(table).tablesorterAutosort();
        }
    }

    for (const marker of document.querySelectorAll('[data-runalyze-tablesorter-selector]')) {
        let tables = initializedSelectors.get(marker);
        if (!tables) {
            tables = new WeakSet();
            initializedSelectors.set(marker, tables);
        }

        // Preserve legacy jQuery selectors, including grouped selectors and positional filters.
        $(document).find(marker.dataset.runalyzeTablesorterSelector).filter('table').each(function () {
            if (!tables.has(this) || !this.hasInitialized) {
                $(this).tablesorterAutosort();
                tables.add(this);
            }
        });
    }
}
