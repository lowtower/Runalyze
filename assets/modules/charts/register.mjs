import { registerAnalysisForms } from './analysis-form.mjs';
import { registerRacePerformanceLifecycle } from './race-performance-lifecycle.mjs';
import { registerClimbScoreLifecycle } from './climb-score-lifecycle.mjs';
import { createChartLifecycle } from './lifecycle.mjs';
import { createChartRegistry } from './registry.mjs';
import { connectChartControls } from './controls.mjs';

export function selectChartTab(button) {
    const group = button.closest('[data-runalyze-chart-group]');
    if (!group) {
        return;
    }

    const selected = button.dataset.runalyzeChartTab;
    const label = group.querySelector('[data-runalyze-chart-selection]');
    if (label) {
        label.textContent = button.textContent;
    }
    for (const tab of group.querySelectorAll('[data-runalyze-chart-tab]')) {
        const active = tab.dataset.runalyzeChartTab === selected;
        tab.setAttribute('aria-pressed', String(active));
        tab.classList.toggle('unimportant', !active);
    }
    for (const panel of group.querySelectorAll('[data-runalyze-chart-panel]')) {
        panel.hidden = panel.dataset.runalyzeChartPanel !== selected;
    }
}

export function registerChartLifecycle(getLeaflet) {
    registerAnalysisForms();
    const climbs = registerClimbScoreLifecycle();
    const races = registerRacePerformanceLifecycle();
    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-runalyze-chart-tab]');
        if (button) {
            selectChartTab(button);
        }
    });

    const selector = '[data-runalyze-chart]';
    const reported = new WeakSet();
    let loading;
    let failed = false;

    function showErrors() {
        for (const element of document.querySelectorAll(selector)) {
            if (reported.has(element)) {
                continue;
            }

            reported.add(element);
            element.classList.remove('loading');
            element.style.height = 'auto';
            element.setAttribute('role', 'alert');
            element.removeAttribute('aria-label');
            element.textContent = element.dataset.runalyzeChartError || 'There is an unknown problem with this plot.';
        }
    }

    const observer = new MutationObserver(loadWhenNeeded);
    function loadWhenNeeded() {
        if (!document.querySelector(selector)) {
            return;
        }

        if (failed) {
            showErrors();
            return;
        }

        loading ??= import('./renderer.mjs').then(({ createChart }) => {
            const registry = createChartRegistry({
                createChart,
                connectControls: (element, chart, specification) => connectChartControls(element, chart, specification, { getLeaflet })
            });
            createChartLifecycle({ registry }).start();
            // A canvas does not follow the theme by itself.
            matchMedia('(prefers-color-scheme: dark)').addEventListener('change', registry.recolor);
            observer.disconnect();
        }).catch(error => {
            failed = true;
            showErrors();
            console.error(error);
        });
    }

    observer.observe(document, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-runalyze-chart'] });
    loadWhenNeeded();
    return () => {
        climbs();
        races();
    };
}
