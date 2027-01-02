export function createClimbScoreInitializer({ root = document, render, onError = console.error }) {
    const initialized = new WeakSet();
    return async function initialize() {
        const tasks = [];
        for (const element of root.querySelectorAll('[data-runalyze-climb-score]')) {
            if (initialized.has(element)) {
                continue;
            }
            initialized.add(element);
            tasks.push(initializeElement(element));
        }
        await Promise.all(tasks);
    };

    async function initializeElement(element) {
        try {
            const data = JSON.parse(element.getAttribute('data-runalyze-climb-score'));
            const stream = {
                climbs: data.climbs,
                distance: data.distance,
                time: data.time,
                elevation: data.elevation.map(value => Number.isFinite(value) ? value / 1000 : null)
            };
            await render(stream, data.units, data.error_message, element);
        } catch (error) {
            if (element.isConnected === false) {
                return;
            }
            const plot = element.querySelector('[id="hill-score-elevation-plot"]');
            if (plot) {
                plot.classList.remove('loading');
                const message = plot.ownerDocument.createElement('p');
                message.className = 'text';
                message.textContent = element.getAttribute('data-runalyze-climb-error') || 'Plotting failed';
                plot.replaceChildren(message);
            }
            onError(error);
        }
    }
}

export function registerClimbScoreLifecycle({ loadRenderer = () => import('./climb-score-view.mjs') } = {}) {
    const initialize = createClimbScoreInitializer({
        render: async (stream, units, errorMessage, element) => {
            const { renderClimbScore } = await loadRenderer();
            if (element.isConnected) {
                renderClimbScore(stream, units, errorMessage, element);
            }
        }
    });
    initialize();
    return initialize;
}
