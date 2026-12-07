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

use([
    BarChart, BoxplotChart, LineChart, ScatterChart, BrushComponent, DataZoomComponent, GridComponent,
    LegendComponent, MarkAreaComponent, MarkLineComponent, MarkPointComponent, TooltipComponent,
    CanvasRenderer
]);

export function createChart(element, options) {
    const chart = init(element, null, { renderer: 'canvas' });

    try {
        chart.setOption(options);
        return chart;
    } catch (error) {
        chart.dispose();
        throw error;
    }
}
