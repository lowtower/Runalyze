import { reportChartError } from './error.mjs';
import { buildChartOptions } from './specification.mjs';
import { themeColor } from './theme.mjs';

export function createChartRegistry({
    createChart,
    pruneOnMount = true,
    connectControls = () => () => {},
    onError = reportChartError,
    ResizeObserverClass = globalThis.ResizeObserver
}) {
    const entries = new Map();

    function update(element) {
        const entry = entries.get(element);

        if (!entry || !element.isConnected || element.clientWidth === 0 || element.clientHeight === 0) {
            return;
        }

        if (entry.chart) {
            entry.chart.resize();
            return;
        }

        entry.chart = createChart(element, entry.options);
        entry.disconnectControls = connectControls(element, entry.chart, entry.specification);
    }

    const observer = new ResizeObserverClass(changes => {
        for (const { target } of changes) {
            if (!target.isConnected) {
                remove(target);
            } else {
                try {
                    update(target);
                } catch (error) {
                    remove(target);
                    onError(error, target);
                }
            }
        }
    });

    function remove(element) {
        const entry = entries.get(element);
        if (!entry) {
            return;
        }
        observer.unobserve(element);
        entries.delete(element);
        try {
            entry.disconnectControls?.();
        } finally {
            entry.chart?.dispose();
        }
    }

    function prune() {
        for (const element of entries.keys()) {
            if (!element.isConnected) {
                remove(element);
            }
        }
    }

    function mount(element, specification) {
        if (pruneOnMount) prune();

        if (!element.isConnected) {
            return null;
        }

        if (!entries.has(element)) {
            const options = buildChartOptions(specification, color => themeColor(element, color));
            entries.set(element, { options, specification, chart: null });
            observer.observe(element);
        }
        try {
            update(element);
        } catch (error) {
            remove(element);
            throw error;
        }
        return entries.get(element).chart;
    }

    /** Draws all charts again with the colors of the current theme. */
    function recolor() {
        for (const [element, { specification }] of [...entries]) {
            remove(element);
            try {
                mount(element, specification);
            } catch (error) {
                onError(error, element);
            }
        }
    }

    function clear() {
        for (const element of entries.keys()) {
            remove(element);
        }
        observer.disconnect();
    }

    return { mount, remove, prune, recolor, clear, get: element => entries.get(element)?.chart ?? null };
}
