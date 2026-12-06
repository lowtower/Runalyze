import { createBoxplotSpecification } from './boxplot.mjs';

export function registerAnovaForm() {
    const pending = new WeakMap();
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches?.('[data-runalyze-anova]')) {
            return;
        }
        event.preventDefault();
        const plot = form.parentElement.querySelector('[data-runalyze-anova-result]');
        if (!plot) {
            return;
        }

        pending.get(form)?.abort();
        const controller = new AbortController();
        pending.set(form, controller);
        const current = () => !controller.signal.aborted && form.isConnected && plot.isConnected;
        const showMessage = message => {
            const paragraph = document.createElement('p');
            paragraph.className = 'text';
            const emphasis = document.createElement('em');
            emphasis.textContent = message;
            paragraph.append(emphasis);
            plot.replaceChildren(paragraph);
        };
        const title = form.querySelector('#anova_valueToLookAt')?.selectedOptions[0]?.textContent ?? '';
        plot.classList.add('loading');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                signal: controller.signal
            });
            if (!response.ok) {
                throw new Error('ANOVA request failed');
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
                const specification = createBoxplotSpecification(json.groups, json.formatter, {
                    median: plot.dataset.median,
                    quartiles: plot.dataset.quartiles,
                    outliers: plot.dataset.outliers
                });
                if (specification === null) {
                    showMessage(plot.dataset.empty);
                    return;
                }
                const heading = document.createElement('p');
                heading.className = 'c small';
                heading.textContent = title;
                const chart = document.createElement('div');
                chart.className = 'runalyze-chart';
                chart.style.width = '810px';
                chart.style.maxWidth = '100%';
                chart.style.height = (80 + 30 * specification.rows.length) + 'px';
                chart.setAttribute('role', 'img');
                chart.setAttribute('aria-label', title);
                chart.setAttribute('data-runalyze-chart', JSON.stringify(specification));
                plot.replaceChildren(heading, chart);
            } catch (error) {
                console.error(error);
                showMessage(plot.dataset.plotError);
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
