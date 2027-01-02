import { init, use } from 'echarts/core';
import { BarChart, BoxplotChart, LineChart, ScatterChart } from 'echarts/charts';
import {
    BrushComponent,
    DataZoomComponent,
    GridComponent,
    LegendComponent,
    MarkAreaComponent,
    MarkLineComponent,
    MarkPointComponent,
    TooltipComponent
} from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { createChartLifecycle } from './lifecycle.mjs';
import { createChartRegistry } from './registry.mjs';
import { connectChartControls } from './controls.mjs';
import { chartTheme } from './theme.mjs';

use([
    BarChart, BoxplotChart, LineChart, ScatterChart, BrushComponent, DataZoomComponent, GridComponent,
    LegendComponent, MarkAreaComponent, MarkLineComponent, MarkPointComponent, TooltipComponent,
    CanvasRenderer
]);

export function createChart(element, options) {
    const chart = init(element, chartTheme(element), { renderer: 'canvas' });

    try {
        chart.setOption(options);
        return chart;
    } catch (error) {
        chart.dispose();
        throw error;
    }
}

export function startChartLifecycle(getLeaflet) {
    const registry = createChartRegistry({
        createChart,
        // The lifecycle already observes removals.
        pruneOnMount: false,
        connectControls: (element, chart, specification) => connectChartControls(element, chart, specification, { getLeaflet })
    });
    createChartLifecycle({ registry }).start();
    // A canvas does not follow the theme by itself.
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', registry.recolor);
}
