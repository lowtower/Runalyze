import { formatChartValue } from './specification.mjs';

export function convertClimbUnit(value, descriptor) {
    if (!Number.isFinite(value) || !Number.isFinite(descriptor.multiplier) || descriptor.multiplier <= 0) {
        throw new RangeError('Invalid climb unit conversion');
    }
    switch (descriptor.conversion) {
        case 'factor':
            return value * descriptor.multiplier;
        case 'dividend':
            return value === 0 ? 0 : descriptor.multiplier / value;
        default:
            throw new RangeError('Unsupported climb unit conversion');
    }
}

export function createClimbUnitSystem(units) {
    const transformer = {};
    const formatter = {};
    for (const key of ['distance', 'elevation', 'pace']) {
        const descriptor = units[key];
        transformer[key] = value => convertClimbUnit(value, descriptor);
        formatter[key] = value => formatChartValue(value, descriptor);
    }
    return { transformer, formatter };
}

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
                distance: data.distance,
                time: data.time,
                elevation: data.elevation.map(value => Number.isFinite(value) ? value / 1000 : null)
            };
            await render(stream, createClimbUnitSystem(data.units), data.error_message, element);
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

export function registerClimbScoreLifecycle({ loadRenderer = () => import('../../js/views/climb-score-view.js') } = {}) {
    let runtime;
    const register = () => {
        const runalyze = globalThis.Runalyze;
        if (typeof globalThis.jQuery?.fn?.jquery !== 'string'
            || typeof runalyze?.addLoadHook !== 'function' || runtime === runalyze) {
            return;
        }
        runtime = runalyze;
        const initialize = createClimbScoreInitializer({
            render: async (stream, units, errorMessage, element) => {
                const { renderClimbScore } = await loadRenderer();
                if (element.isConnected) {
                    renderClimbScore(stream, units, errorMessage, element);
                }
            }
        });
        runalyze.addLoadHook('init-climb-score', initialize);
        initialize();
    };
    document.addEventListener('runalyze:before-load-hooks', register);
    register();
}
