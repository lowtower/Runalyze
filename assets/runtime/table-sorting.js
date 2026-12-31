import '../js/jquery-legacy-compat.js';
import 'tablesorter/dist/js/jquery.tablesorter.js';
import 'tablesorter/dist/js/extras/jquery.tablesorter.pager.min.js';
import '../legacy/tablesorter.js';

const initializedSelectors = new WeakMap();
const initializedPagers = new WeakMap();

export function initializeTables() {
    const $ = window.jQuery;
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
                    if (this.hasInitialized) {
                        marker.hidden = false;
                    }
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
}
