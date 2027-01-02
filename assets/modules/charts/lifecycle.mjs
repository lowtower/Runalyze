import { clearChartError, reportChartError } from './error.mjs';

const selector = '[data-runalyze-chart]';

export function createChartLifecycle({
    registry,
    root = document,
    MutationObserverClass = globalThis.MutationObserver,
    onError = reportChartError
}) {
    const mounted = new Map();

    function scan() {
        registry.prune();

        for (const element of mounted.keys()) {
            if (!root.contains(element) || !element.hasAttribute('data-runalyze-chart')) {
                registry.remove(element);
                clearChartError(element);
                mounted.delete(element);
            }
        }

        for (const element of root.querySelectorAll(selector)) {
            const serialized = element.getAttribute('data-runalyze-chart');
            if (mounted.get(element) === serialized) {
                continue;
            }

            registry.remove(element);
            clearChartError(element);
            mounted.set(element, serialized);

            try {
                registry.mount(element, JSON.parse(serialized));
            } catch (error) {
                onError(error, element);
            }
        }
    }

    function containsChart(node) {
        return node.nodeType === 1 && (node.matches(selector) || node.querySelector(selector) !== null);
    }

    const observer = new MutationObserverClass(records => {
        for (const record of records) {
            if (record.type === 'attributes') {
                scan();
                return;
            }

            for (const node of [...record.addedNodes, ...record.removedNodes]) {
                if (containsChart(node)) {
                    scan();
                    return;
                }
            }
        }
    });

    function start() {
        observer.observe(root, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['data-runalyze-chart']
        });
        scan();
    }

    function stop() {
        observer.disconnect();
        registry.clear();
        for (const element of mounted.keys()) {
            clearChartError(element);
        }
        mounted.clear();
    }

    return { start, stop, scan };
}
