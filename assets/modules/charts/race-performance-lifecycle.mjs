export function createRacePerformanceInitializer({ root = document, render, request = globalThis.fetch, onError = console.error }) {
    const initialized = new WeakSet();
    const pending = new Map();

    function showError(element, error) {
        if (!element.isConnected) {
            return;
        }
        const plot = element.querySelector('[data-runalyze-race-plot]');
        if (plot) {
            const paragraph = plot.ownerDocument.createElement('p');
            paragraph.className = 'text';
            paragraph.textContent = element.getAttribute('data-runalyze-race-error') || 'Plotting failed';
            plot.replaceChildren(paragraph);
            plot.classList.remove('loading');
        }
        onError(error);
    }

    async function initializeElement(element, controller) {
        try {
            const options = JSON.parse(element.getAttribute('data-runalyze-race-performance'));
            const response = await request(options.url, { signal: controller.signal });
            if (!response.ok) {
                throw new Error('Race results request failed');
            }
            const races = await response.json();
            if (element.isConnected && !controller.signal.aborted) {
                await render(element, races, options, controller.signal);
            }
        } catch (error) {
            if (!controller.signal.aborted) {
                showError(element, error);
            }
        } finally {
            pending.delete(element);
        }
    }

    return function initialize() {
        for (const [element, controller] of pending) {
            if (!element.isConnected) {
                controller.abort();
                pending.delete(element);
            }
        }
        const tasks = [];
        for (const element of root.querySelectorAll('[data-runalyze-race-performance]')) {
            if (initialized.has(element)) {
                continue;
            }
            initialized.add(element);
            const controller = new AbortController();
            pending.set(element, controller);
            tasks.push(initializeElement(element, controller));
        }
        return Promise.all(tasks);
    };
}

export function registerRacePerformanceLifecycle({ loadRenderer = () => import('../../js/views/race-performance-chart-view.js') } = {}) {
    let runtime;
    const register = () => {
        const runalyze = globalThis.Runalyze;
        if (typeof globalThis.jQuery?.fn?.jquery !== 'string'
            || typeof runalyze?.addLoadHook !== 'function' || runtime === runalyze) {
            return;
        }
        runtime = runalyze;
        const initialize = createRacePerformanceInitializer({
            render: async (element, races, options, signal) => {
                const { renderRacePerformance } = await loadRenderer();
                if (element.isConnected && !signal.aborted) {
                    renderRacePerformance(element, races, options);
                }
            }
        });
        runalyze.addLoadHook('init-race-performance', initialize);
        initialize();
    };
    document.addEventListener('runalyze:before-load-hooks', register);
    register();
}
