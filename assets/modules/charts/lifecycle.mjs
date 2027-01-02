import { observeElements } from '../observe-elements.mjs';
import { clearChartError, reportChartError } from './error.mjs';

const attribute = 'data-runalyze-chart';

export function createChartLifecycle({
    registry,
    root = document,
    MutationObserverClass = globalThis.MutationObserver,
    onError = reportChartError
}) {
    const mounted = new Map();

    let observer;

    function update(element) {
        const serialized = root.contains(element) ? element.getAttribute(attribute) : null;
        if (mounted.get(element) === serialized) return;

        if (mounted.delete(element)) {
            registry.remove(element);
            clearChartError(element);
        }
        if (serialized === null) return;

        mounted.set(element, serialized);
        try {
            registry.mount(element, JSON.parse(serialized));
        } catch (error) {
            onError(error, element);
        }
    }

    function scan() {
        for (const element of mounted.keys()) {
            if (!root.contains(element) || !element.hasAttribute(attribute)) update(element);
        }
        root.querySelectorAll('[' + attribute + ']').forEach(update);
    }

    function start() {
        observer ??= observeElements(root, attribute, update, MutationObserverClass);
        scan();
    }

    function stop() {
        observer?.disconnect();
        observer = undefined;
        registry.clear();
        for (const element of mounted.keys()) {
            clearChartError(element);
        }
        mounted.clear();
    }

    return { start, stop, scan };
}
