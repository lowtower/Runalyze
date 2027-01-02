/*
 * Shows an activity below the list of activities
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createStatistics({ fragmentLoader, document }) {
    let currentUrl = '';

    function currentId() {
        return currentUrl.match(/^activity\/(\d+)(?:[?#]|$)/)?.[1] ?? '';
    }

    function highlight(id) {
        for (const row of document.querySelectorAll('#data-browser tr.training')) {
            row.classList.remove('highlight');
        }
        if (id) {
            document.getElementById('training_' + id)?.classList.add('highlight');
        }
    }

    function synchronizeSelection() {
        const id = currentId();
        if (id) {
            highlight(id);
        }
    }

    function clearSelection() {
        currentUrl = '';
        highlight('');
    }

    function load(url, id = null) {
        const content = document.getElementById('statistics-inner');
        if (!url || !content) {
            return;
        }

        currentUrl = url;
        highlight(id ?? currentId());
        void fragmentLoader.load([content], url, null, {latestOnly: true});
    }

    return { currentId, clearSelection, synchronizeSelection, load, reload: () => load(currentUrl) };
}
