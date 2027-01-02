import { loadNearViewport } from '../load-near-viewport.mjs';
import { showChartError } from './error.mjs';
import { registerAnalysisForms } from './analysis-form.mjs';
import { registerRacePerformanceLifecycle } from './race-performance-lifecycle.mjs';
import { registerClimbScoreLifecycle } from './climb-score-lifecycle.mjs';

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

    loadNearViewport(window, 'data-runalyze-chart', async () => {
        const { startChartLifecycle } = await import('./renderer.mjs');
        startChartLifecycle(getLeaflet);
    }, showChartError);

    return () => {
        climbs();
        races();
    };
}
