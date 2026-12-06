const selector = '[data-runalyze-chart]';

export function createChartLifecycle({
    registry,
    root = document,
    MutationObserverClass = globalThis.MutationObserver,
    onError = error => console.error(error)
}) {
    const mounted = new WeakMap();

    function scan() {
        registry.prune();

        for (const element of root.querySelectorAll(selector)) {
            const serialized = element.getAttribute('data-runalyze-chart');
            if (mounted.get(element) === serialized) {
                continue;
            }

            registry.remove(element);
            mounted.set(element, serialized);

            try {
                registry.mount(element, JSON.parse(serialized));
            } catch (error) {
                onError(error);
            }
        }
    }

    function containsChart(node) {
        return node.nodeType === 1 && (node.matches(selector) || node.querySelector(selector) !== null);
    }

    const observer = new MutationObserverClass(records => {
        for (const record of records) {
            if (record.type === 'attributes') {
                if (!record.target.hasAttribute('data-runalyze-chart')) {
                    registry.remove(record.target);
                    mounted.delete(record.target);
                }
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
        for (const element of root.querySelectorAll(selector)) {
            mounted.delete(element);
        }
    }

    return { start, stop, scan };
}
