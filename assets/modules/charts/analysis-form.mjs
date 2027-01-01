import { createBoxplotSpecification } from './boxplot.mjs';

export function registerAnalysisForms() {
    const pending = new WeakMap();
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches?.('[data-runalyze-anova], [data-runalyze-trend]')) {
            return;
        }
        event.preventDefault();
        const anova = form.hasAttribute('data-runalyze-anova');
        const plot = form.parentElement.querySelector(anova ? '[data-runalyze-anova-result]' : '[data-runalyze-trend-result]');
        if (!plot) {
            return;
        }

        pending.get(form)?.abort();
        const controller = new AbortController();
        pending.set(form, controller);
        const current = () => !controller.signal.aborted && form.isConnected && plot.isConnected;
        const showMessage = message => {
            const paragraph = document.createElement('p');
            paragraph.textContent = message;
            plot.replaceChildren(paragraph);
        };
        const title = form.querySelector(anova ? '#anova_valueToLookAt' : '#trend_analysis_valueToLookAt')
            ?.selectedOptions[0]?.textContent ?? '';
        plot.classList.add('loading');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                signal: controller.signal
            });
            if (!response.ok) {
                throw new Error('Analysis request failed');
            }
            const json = await response.json();
            if (!current()) {
                return;
            }
            if (json.status) {
                showMessage(plot.dataset.plotError);
                return;
            }
            try {
                const { createTrendSpecification } = anova ? {} : await import('./trend.mjs');
                if (!current()) {
                    return;
                }
                const specification = anova
                    ? createBoxplotSpecification(json.groups, json.formatter, {
                        median: plot.dataset.median,
                        quartiles: plot.dataset.quartiles,
                        outliers: plot.dataset.outliers
                    })
                    : createTrendSpecification(json.values, json.range, json.formatter, {
                        median: plot.dataset.median,
                        measurements: plot.dataset.measurements,
                        trend: plot.dataset.trend
                    });
                if (specification === null) {
                    showMessage(plot.dataset.empty);
                    return;
                }
                const heading = document.createElement('p');
                heading.className = 'text-center text-xs text-muted';
                heading.textContent = title;
                const chart = document.createElement('div');
                chart.className = 'runalyze-chart';
                chart.style.height = (anova ? 60 + 30 * specification.rows.length : 260) + 'px';
                chart.setAttribute('role', 'img');
                chart.setAttribute('aria-label', title);
                chart.setAttribute('data-runalyze-chart', JSON.stringify(specification));
                chart.dataset.runalyzeChartError = plot.dataset.plotError;
                plot.replaceChildren(heading, chart);
            } catch (error) {
                if (current()) {
                    console.error(error);
                    showMessage(plot.dataset.plotError);
                }
            }
        } catch (error) {
            if (current()) {
                console.error(error);
                showMessage(plot.dataset.requestError);
            }
        } finally {
            if (pending.get(form) === controller) {
                pending.delete(form);
                if (current()) {
                    plot.classList.remove('loading');
                }
            }
        }
    });
}
