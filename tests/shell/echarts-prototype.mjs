import { drawBestResultAnnotation } from '../../assets/modules/charts/race-performance-annotation.mjs';
import { renderClimbScore } from '../../assets/modules/charts/climb-score-view.mjs';
import { renderRacePerformance } from '../../assets/modules/charts/race-performance-chart-view.mjs';
import { createChart } from '../../assets/modules/charts/renderer.mjs';
import { createChartRegistry } from '../../assets/modules/charts/registry.mjs';
import { connectChartControls, downloadChart } from '../../assets/modules/charts/controls.mjs';
import { connectRouteMarker } from '../../assets/modules/charts/activity-interactions.mjs';
import { buildChartOptions } from '../../assets/modules/charts/specification.mjs';
import { createClimbScoreInitializer } from '../../assets/modules/charts/climb-score-lifecycle.mjs';
import { createBoxplotSpecification } from '../../assets/modules/charts/boxplot.mjs';
import { createTrendSpecification } from '../../assets/modules/charts/trend.mjs';
import { createChartLifecycle } from '../../assets/modules/charts/lifecycle.mjs';
import { selectChartTab } from '../../assets/modules/charts/register.mjs';

function equal(actual, expected) {
    if (actual !== expected) {
        throw new Error(JSON.stringify({ actual, expected }));
    }
}

function assert(condition, message) {
    if (!condition) {
        throw new Error(message);
    }
}

function container() {
    const element = document.createElement('div');
    element.style.cssText = 'width:800px;height:400px;position:relative';
    document.body.append(element);
    return element;
}

function measure(callback) {
    const start = performance.now();
    callback();
    return Math.round((performance.now() - start) * 100) / 100;
}

function benchmark(count) {
    const data = Array.from({ length: count }, (_, index) => [
        index, 145 + 20 * Math.sin(index / 100) + 5 * Math.cos(index / 17)
    ]);
    const echartsElement = container();
    let chart;

    try {
        const echartsInitial = measure(() => {
            chart = createChart(echartsElement, {
                animation: false,
                xAxis: { type: 'value', min: 0, max: count - 1 },
                yAxis: { type: 'value', scale: true },
                series: [{ type: 'line', data, showSymbol: false, sampling: 'none' }]
            });
            chart.getZr().flush();
        });
        const echartsResize = measure(() => {
            chart.resize({ width: 780, height: 390 });
            chart.getZr().flush();
        });
        equal(chart.getOption().series[0].data.length, count);
        assert(echartsElement.querySelector('canvas'), 'Missing ECharts canvas');
        return { count, echartsInitial, echartsResize };
    } finally {
        chart?.dispose();
        echartsElement.remove();
    }
}

function checkMixedChart() {
    const element = container();
    const pace = [300000, 400000, 600000];
    const options = {
        animation: false,
        grid: { left: 60, right: 180, top: 45, bottom: 45 },
        legend: { data: ['Pace', 'Heart rate', 'Load', 'Result'], selected: { Result: false } },
        tooltip: { trigger: 'axis' },
        xAxis: { type: 'value', min: 0, max: 180000 },
        yAxis: [
            { type: 'value', min: 1 / 720000, max: 1 / 240000,
                axisLabel: { formatter: value => String(Math.round(1 / value / 1000)) } },
            { type: 'value', min: 0, max: 200, position: 'right' },
            { type: 'value', min: 0, max: 100, position: 'right', offset: 50 },
            { type: 'value', min: 0, max: 100, position: 'right', offset: 100 }
        ],
        dataZoom: [{ type: 'inside', xAxisIndex: 0, filterMode: 'none' }],
        series: [
            { name: 'Pace', type: 'line', data: pace.map((value, index) => [index * 60000, 1 / value]),
                showSymbol: false, markLine: { data: [{ yAxis: 1 / 400000 }] },
                markArea: { data: [[{ xAxis: 30000 }, { xAxis: 90000 }]] } },
            { name: 'Heart rate', type: 'line', yAxisIndex: 1,
                data: [[0, 120], [60000, null], [120000, 160]], connectNulls: false },
            { name: 'Load', type: 'bar', yAxisIndex: 2, data: [[0, 0], [60000, 20], [120000, 30]] },
            { name: 'Result', type: 'scatter', yAxisIndex: 3, data: [[60000, 80]] }
        ]
    };
    try {
        for (let iteration = 0; iteration < 3; iteration++) {
            const chart = createChart(element, options);
            try {
                chart.getZr().flush();
                equal(chart.getOption().yAxis.length, 4);
                equal(chart.getOption().series[1].data[1][1], null);
                equal(chart.getOption().series[2].data[0][1], 0);
                equal(chart.getOption().legend[0].selected.Result, false);
                const positions = pace.map(value => chart.convertToPixel({ yAxisIndex: 0 }, 1 / value));
                assert(positions.every(Number.isFinite), 'Invalid pace coordinates');
                assert(positions[0] < positions[2], 'Pace orientation changed');
                assert(Math.abs(positions[1] - (positions[0] + positions[2]) / 2) < 0.01,
                    'Reciprocal pace scale changed');
                const roundTrip = chart.convertFromPixel({ yAxisIndex: 0 }, positions[1]);
                equal(Math.round(1 / roundTrip), 400000);
                chart.dispatchAction({ type: 'legendSelect', name: 'Result' });
                equal(chart.getOption().legend[0].selected.Result, true);
                chart.dispatchAction({ type: 'dataZoom', start: 20, end: 80 });
                equal(chart.getOption().dataZoom[0].start, 20);
                equal(chart.getOption().dataZoom[0].end, 80);
                assert(chart.getDataURL({ type: 'png', backgroundColor: '#ffffff' })
                    .startsWith('data:image/png;base64,'), 'Invalid PNG');
            } finally {
                chart.dispose();
            }
            equal(chart.isDisposed(), true);
            equal(element.querySelectorAll('canvas').length, 0);
        }
    } finally {
        element.remove();
    }
}

function checkDeclarativeLifecycle() {
    const registry = createChartRegistry({ createChart });
    const root = document.createElement('section');
    document.body.append(root);
    const errors = [];
    const lifecycle = createChartLifecycle({ registry, root, onError: error => errors.push(error) });
    const spec = {
        xAxis: { type: 'time', formatter: { kind: 'date', timeZone: 'UTC' } },
        yAxes: [{ formatter: { unit: 'kg' } }, { position: 'right', formatter: { unit: 'bpm' } }],
        series: [
            { name: 'Weight', data: [[1700000000000, 70]] },
            { name: 'Heart rate', axis: 1, data: [[1700000000000, 50]] }
        ]
    };
    const make = specification => {
        const element = document.createElement('div');
        element.id = 'body-values';
        element.style.cssText = 'width:480px;height:190px';
        element.setAttribute('data-runalyze-chart', JSON.stringify(specification));
        return element;
    };

    try {
        const group = document.createElement('div');
        group.setAttribute('data-runalyze-chart-group', '');
        group.innerHTML = '<button data-runalyze-chart-tab="one"></button><button data-runalyze-chart-tab="two"></button>' +
            '<div data-runalyze-chart-panel="one"></div><div data-runalyze-chart-panel="two" hidden></div>';
        root.append(group);
        const first = make(spec);
        group.querySelector('[data-runalyze-chart-panel="one"]').append(first);
        const hidden = make(spec);
        hidden.id = 'hidden-body-values';
        group.querySelector('[data-runalyze-chart-panel="two"]').append(hidden);
        lifecycle.start();
        const chart = registry.get(first);
        assert(chart, 'Missing declarative chart');
        equal(chart.getOption().series[0].showSymbol, true);
        equal(registry.get(hidden), null);
        selectChartTab(group.querySelector('[data-runalyze-chart-tab="two"]'));
        registry.mount(hidden, spec);
        assert(registry.get(hidden), 'Hidden chart did not initialize after tab selection');
        selectChartTab(group.querySelector('[data-runalyze-chart-tab="one"]'));
        lifecycle.scan();
        equal(registry.get(first), chart);

        const replacement = make(spec);
        first.replaceWith(replacement);
        lifecycle.scan();
        equal(chart.isDisposed(), true);
        assert(registry.get(replacement), 'Missing replacement chart');

        const secondChart = registry.get(replacement);
        replacement.setAttribute('data-runalyze-chart', '{invalid');
        lifecycle.scan();
        equal(secondChart.isDisposed(), true);
        equal(errors.length, 1);
        equal(registry.get(replacement), null);

        replacement.setAttribute('data-runalyze-chart', JSON.stringify(spec));
        lifecycle.scan();
        assert(registry.get(replacement), 'Failed to recover after invalid JSON');
        const beforeDetach = registry.get(replacement);
        replacement.remove();
        lifecycle.scan();
        equal(beforeDetach.isDisposed(), true);
        root.append(replacement);
        lifecycle.scan();
        assert(registry.get(replacement), 'Failed to remount reinserted element');
        const finalChart = registry.get(replacement);
        lifecycle.stop();
        equal(finalChart.isDisposed(), true);
        lifecycle.start();
        assert(registry.get(replacement), 'Failed to restart lifecycle');
    } finally {
        lifecycle.stop();
        root.remove();
    }
}

function checkChartControls() {
    const frame = document.createElement('div');
    frame.setAttribute('data-runalyze-chart-frame', '');
    frame.innerHTML = '<div data-runalyze-chart-toolbar hidden>' +
        '<button data-runalyze-chart-action="fullscreen"></button><button data-runalyze-chart-action="save"></button>' +
        '<button data-runalyze-chart-action="legend"></button><button data-runalyze-chart-action="crosshair"></button>' +
        '<button data-runalyze-chart-action="annotations"></button><button data-runalyze-chart-action="selection" hidden></button>' +
        '<span data-runalyze-chart-status hidden></span></div><div data-runalyze-chart-summary hidden></div>';
    document.body.append(frame);
    const element = container();
    element.id = 'export-test';
    frame.append(element);
    const specification = {
        xAxis: {}, yAxes: [{}],
        selection: true,
        series: [
            { name: 'Visible', data: [[0, 10], [1, 20]], annotations: [{ x: 1, y: 20, text: 'Maximum' }] },
            { name: 'Hidden', visible: false, data: [[0, 1], [1, 2]] }
        ]
    };
    const errors = [];
    let exported = 0;
    const registry = createChartRegistry({
        createChart,
        connectControls: (element, chart, spec) => connectChartControls(element, chart, spec, {
            download: (element, chart) => {
                const original = HTMLAnchorElement.prototype.click;
                try {
                    HTMLAnchorElement.prototype.click = function () {
                        equal(this.download, 'export-test.png');
                        assert(this.href.startsWith('data:image/png;base64,'), 'Invalid exported PNG');
                        exported++;
                    };
                    downloadChart(element, chart);
                } finally {
                    HTMLAnchorElement.prototype.click = original;
                }
            },
            onError: error => errors.push(error)
        })
    });
    try {
        const chart = registry.mount(element, specification);
        const toolbar = frame.querySelector('[data-runalyze-chart-toolbar]');
        const legend = toolbar.querySelector('[data-runalyze-chart-action="legend"]');
        const crosshair = toolbar.querySelector('[data-runalyze-chart-action="crosshair"]');
        const save = toolbar.querySelector('[data-runalyze-chart-action="save"]');
        const annotations = toolbar.querySelector('[data-runalyze-chart-action="annotations"]');
        const selection = toolbar.querySelector('[data-runalyze-chart-action="selection"]');
        const summary = frame.querySelector('[data-runalyze-chart-summary]');
        const assertLegendAboveGrid = () => {
            chart.getZr().flush();
            const top = chart.getModel().getComponent('grid').coordinateSystem.getRect().y;
            const labels = chart.getZr().storage.getDisplayList().filter(item =>
                ['Visible', 'Hidden'].includes(item.style?.text));
            equal(labels.length, 2);
            for (const label of labels) {
                const bounds = label.getBoundingRect().clone();
                const transform = label.getComputedTransform();
                if (transform) bounds.applyTransform(transform);
                assert(bounds.y >= 0 && bounds.y + bounds.height <= top,
                    'Legend label overlaps the plotting area or is clipped');
            }
        };
        equal(toolbar.hidden, false);
        assertLegendAboveGrid();
        legend.click();
        equal(chart.getOption().legend[0].show, false);
        equal(legend.getAttribute('aria-pressed'), 'false');
        legend.click();
        equal(chart.getOption().legend[0].show, true);
        equal(chart.getOption().legend[0].selected.Hidden, false);
        assertLegendAboveGrid();
        crosshair.click();
        equal(chart.getOption().tooltip[0].show, false);
        crosshair.click();
        equal(chart.getOption().tooltip[0].show, true);
        equal(chart.getOption().series[0].markPoint.data[0].name, 'Maximum');
        annotations.click();
        equal(chart.getOption().series[0].markPoint.data.length, 0);
        annotations.click();
        equal(chart.getOption().series[0].markPoint.data[0].name, 'Maximum');
        equal(selection.hidden, false);
        selection.click();
        equal(selection.getAttribute('aria-pressed'), 'true');
        chart.dispatchAction({ type: 'brush', areas: [{ brushType: 'lineX', xAxisIndex: 0, coordRange: [0, 1] }] });
        chart.dispatchAction({ type: 'brushEnd', areas: [{ brushType: 'lineX', xAxisIndex: 0, coordRange: [0, 1] }] });
        equal(summary.hidden, false);
        assert(summary.textContent.includes('Visible: Ø 15'), 'Missing selection average');
        assert(!summary.textContent.includes('Hidden:'), 'Hidden series included');
        chart.dispatchAction({ type: 'legendToggleSelect', name: 'Hidden' });
        assert(summary.textContent.includes('Hidden: Ø 1.5'), 'Selection did not follow legend');
        chart.dispatchAction({ type: 'brush', areas: [] });
        equal(summary.hidden, true);
        selection.click();
        equal(selection.getAttribute('aria-pressed'), 'false');
        save.click();
        equal(exported, 1);
        equal(errors.length, 0);
        registry.remove(element);
        equal(toolbar.hidden, true);
        equal(chart.isDisposed(), true);
        save.click();
        equal(exported, 1);
        registry.mount(element, specification);
        save.click();
        equal(exported, 2);
    } finally {
        registry.clear();
        frame.remove();
    }
}

function checkRouteMarker() {
    const element = container();
    const mapContainer = document.createElement('div');
    mapContainer.id = 'map-42';
    document.body.append(mapContainer);
    const specification = {
        xAxis: { min: 0, max: 2000, formatter: { kind: 'duration' } },
        yAxes: [{ min: 0, max: 200 }],
        series: [{ name: 'HR', data: [[0, 100], [1000, 120], [2000, 140]] }],
        route: { activityId: 42, mode: 'time', distanceByTime: [[0, 0], [1000, 0.1], [2000, 0.2]] }
    };
    const chart = createChart(element, buildChartOptions(specification));
    const markerPositions = [];
    let clears = 0;
    const map = { getContainer: () => mapContainer };
    const leaflet = {
        map: () => map,
        Routes: { movePosMarker: value => markerPositions.push(value), unsetPosMarker: () => clears++ }
    };
    const marker = connectRouteMarker(element, chart, specification, { getLeaflet: () => leaflet });
    try {
        const zr = chart.getZr();
        const pixel = chart.convertToPixel({ seriesIndex: 0 }, [500, 120]);
        zr.trigger('mousemove', { offsetX: pixel[0], offsetY: pixel[1] });
        equal(markerPositions[0], 0.1);
        zr.trigger('globalout', {});
        equal(clears, 1);
        marker.setEnabled(false);
        zr.trigger('mousemove', { offsetX: pixel[0], offsetY: pixel[1] });
        equal(markerPositions.length, 1);
        marker.setEnabled(true);
        mapContainer.id = 'map-99';
        zr.trigger('mousemove', { offsetX: pixel[0], offsetY: pixel[1] });
        equal(markerPositions.length, 1);
        mapContainer.id = 'map-42';
        zr.trigger('mousemove', { offsetX: pixel[0], offsetY: pixel[1] });
        equal(markerPositions.length, 2);
    } finally {
        marker.dispose();
        chart.dispose();
        element.remove();
        mapContainer.remove();
    }
    equal(clears, 2);
}

function checkShapeChart() {
    const element = container();
    const chart = createChart(element, buildChartOptions({
        xAxis: { type: 'time', min: 1760000000000, max: 1760172800000 },
        yAxes: [{ min: 0, max: 100, splitLine: true }, { position: 'right', splitLine: false },
            { position: 'right', offset: 44, min: 0, max: 100, splitLine: false },
            { position: 'right', offset: 88, min: 0, max: 100, splitLine: false, formatter: { unit: '%' } }],
        series: [
            { name: 'CTL', fillOpacity: 0.7, data: [[1760000000000, 18], [1760086400000, 24]],
                markings: [{ axis: 'x', from: 1760086400000, to: 1760172800000 }] },
            { name: 'TRIMP', type: 'bar', axis: 2, barWidth: 2, z: 4, data: [[1760086400000, 50]] },
            { name: 'VO2max', type: 'scatter', axis: 1, symbolSize: 4, z: 5, data: [[1760086400000, 46]] },
            { name: 'Shape', axis: 3, data: [[1760000000000, 70]] }
        ]
    }));
    try {
        chart.getZr().flush();
        equal(chart.getOption().yAxis.length, 4);
        equal(chart.getOption().series[0].areaStyle.opacity, 0.7);
        equal(chart.getOption().series[0].markArea.data[0][1].xAxis, 1760172800000);
        assert(Number.isFinite(chart.convertToPixel({ yAxisIndex: 3 }, 70)), 'Invalid shape axis');
        // Time-axis bars can extend the coordinate mapping beyond the configured time range.
        // Measure the laid-out grid itself, not the distance between two data coordinates.
        const gridRect = chart.getModel().getComponent('grid', 0).coordinateSystem.getRect();
        assert(gridRect.width > element.clientWidth * 0.7,
            `Shape axes leave too little plotting space: ${gridRect.width}/${element.clientWidth}px`);
        equal(chart.getOption().yAxis.slice(1).every(axis => !axis.splitLine.show), true);
        equal(chart.getOption().series[1].barWidth, 2);
        equal(chart.getOption().series[2].symbolSize, 4);
    } finally {
        chart.dispose();
        element.remove();
    }
}

function checkStackedCategories() {
    const element = container();
    const chart = createChart(element, buildChartOptions({
        xAxis: { type: 'category', categories: ['Mon', 'Tue'] },
        yAxes: [{ min: 0, max: 3 }],
        series: [
            { name: 'Run', type: 'bar', stack: 'hours', data: [[0, 2], [1, 0]] },
            { name: 'Ride & <Hill>', type: 'bar', stack: 'hours', data: [[0, 1], [1, 2]] }
        ]
    }, color => color === 'chart-1' ? '#2247d1' : color));
    try {
        chart.getZr().flush();
        const first = chart.convertToPixel({ xAxisIndex: 0 }, 0);
        const second = chart.convertToPixel({ xAxisIndex: 0 }, 1);
        assert(Number.isFinite(first) && second > first, 'Invalid category coordinates');
        equal(chart.getOption().series[0].stack, chart.getOption().series[1].stack);
        equal(chart.getModel().getSeriesByIndex(0).getData().getVisual('style').fill, '#2247d1');
        equal(chart.getOption().series[1].name, 'Ride & <Hill>');
    } finally {
        chart.dispose();
        element.remove();
    }
}

function checkThresholdScatter() {
    const element = container();
    const chart = createChart(element, buildChartOptions({
        xAxis: {}, yAxes: [{}],
        series: [{
            name: 'Cadence', type: 'scatter', data: [[0, 186], [1, 185], [2, null], [3, 151]],
            pointColorThresholds: [{ above: 185, color: '#8E44AD' }, { above: 151, color: '#2980B9' }],
            pointColorFallback: '#E74C3C'
        }]
    }));
    try {
        chart.getZr().flush();
        const data = chart.getOption().series[0].data;
        equal(data[0].itemStyle.color, '#8E44AD');
        equal(data[1].itemStyle.color, '#2980B9');
        equal(data[2][1], null);
        equal(data[3].itemStyle.color, '#E74C3C');
        assert(Number.isFinite(chart.convertToPixel({ yAxisIndex: 0 }, 186)), 'Invalid cadence axis');
    } finally {
        chart.dispose();
        element.remove();
    }
}

function checkPowerWithAuxiliarySeries() {
    const element = container();
    const chart = createChart(element, buildChartOptions({
        xAxis: { formatter: { kind: 'duration' } },
        yAxes: [{ min: 50, max: 150 }, { show: false }, { position: 'right' },
            { show: false, formatter: { kind: 'duration', factor: 1000 } }, { show: false }],
        series: [
            { name: 'Elevation', color: 'rgb(227,217,187)', fillOpacity: 0.7, data: [[1000, 90], [2000, 110]] },
            { name: 'Gradient', auxiliary: true, axis: 1, data: [[1000, 1], [2000, 2]] },
            { name: 'Power', axis: 2, data: [[1000, 180], [2000, 250]] },
            { name: 'Time', auxiliary: true, axis: 3, data: [[1000, 1], [2000, 2]] },
            { name: 'Distance', auxiliary: true, axis: 4, data: [[1000, 0.1], [2000, 0.2]] }
        ],
        selection: true
    }));
    try {
        chart.getZr().flush();
        const option = chart.getOption();
        equal(option.series.length, 5);
        equal(option.legend[0].data.join(','), 'Elevation,Power');
        const display = chart.getZr().storage.getDisplayList();
        const polygon = display.find(item => item.type === 'ec-polygon');
        const elevationLine = display.find(item => item.type === 'ec-polyline'
            && item.style.stroke === polygon?.style.fill);
        assert(polygon && elevationLine, 'Missing elevation area or outline');
        equal(polygon.stateProxy('emphasis', ['emphasis']).style.fill, polygon.style.fill);
        equal(elevationLine.stateProxy('emphasis', ['emphasis']).style.stroke, elevationLine.style.stroke);
        equal(option.series[1].lineStyle.opacity, 0);
        equal(option.series[3].data[1][1], 2);
        equal(option.yAxis[4].show, false);
        assert(Number.isFinite(chart.convertToPixel({ yAxisIndex: 2 }, 200)), 'Invalid power axis');
        chart.dispatchAction({ type: 'legendUnSelect', name: 'Elevation' });
        equal(chart.getOption().legend[0].selected.Elevation, false);
        equal(chart.getOption().series[1].data[0][1], 1);
    } finally {
        chart.dispose();
        element.remove();
    }
}

function checkExplicitPaceTicks() {
    const element = container();
    const chart = createChart(element, buildChartOptions({
        xAxis: { tooltipLabel: 'bei', formatter: { unit: 'km' } },
        yAxes: [{ transform: 'reciprocal', min: 240000, max: 600000,
            ticks: [240000, 300000, 360000, 480000, 600000], formatter: { kind: 'duration' } }],
        series: [{ name: 'Pace', data: [[0, 300000], [1, 600000]] },
            { name: 'Moving average', visible: false, data: [[0, 300000], [1, 450000]] }]
    }));
    try {
        chart.getZr().flush();
        const axis = chart.getOption().yAxis[0];
        equal(axis.axisLabel.customValues.length, 5);
        equal(axis.axisLabel.formatter(1 / 300000), '5:00');
        const labels = chart.getZr().storage.getDisplayList().map(item => item.style?.text);
        assert(labels.includes('5:00'), 'Custom pace label was not rendered');
        const fast = chart.convertToPixel({ yAxisIndex: 0 }, 1 / 240000);
        const middle = chart.convertToPixel({ yAxisIndex: 0 }, 1 / 300000);
        const slow = chart.convertToPixel({ yAxisIndex: 0 }, 1 / 600000);
        assert(fast < middle && middle < slow, 'Invalid reciprocal pace order');
        assert(Math.abs((middle - fast) / (slow - fast) - (1 / 240000 - 1 / 300000) / (1 / 240000 - 1 / 600000)) < 0.001, 'Invalid reciprocal pace spacing');
        equal(chart.getOption().legend[0].selected['Moving average'], false);
        const tooltip = chart.getOption().tooltip[0].formatter;
        equal(tooltip([{ axisValue: 1 }]), 'bei: 1 km\nPace: 10:00\nMoving average: 07:30');
        chart.dispatchAction({ type: 'showTip', seriesIndex: 0, dataIndex: 1 });
        chart.getZr().flush();
        assert(chart.getZr().storage.getDisplayList().some(item => item.style?.text?.includes?.('Moving average: 07:30')),
            'Hidden pace average is missing from the rendered tooltip');
        chart.dispatchAction({ type: 'hideTip' });
        chart.dispatchAction({ type: 'legendSelect', name: 'Moving average' });
        equal(chart.getOption().legend[0].selected['Moving average'], true);
    } finally {
        chart.dispose();
        element.remove();
    }
}

function checkCompositePaceChart() {
    const element = container();
    const chart = createChart(element, buildChartOptions({
        xAxis: { formatter: { kind: 'duration' } },
        yAxes: [
            { position: 'left', min: 50, max: 150, formatter: { unit: 'm' } },
            { position: 'right', formatter: { unit: '%' } },
            { position: 'right', offset: 55, min: 100, max: 200, formatter: { unit: 'bpm' } },
            { position: 'right', offset: 110, transform: 'reciprocal', min: 240000, max: 600000,
                ticks: [240000, 300000, 360000, 480000, 600000], formatter: { kind: 'duration' } }
        ],
        series: [
            { name: 'Elevation', fillOpacity: 0.7, data: [[1000, 90], [2000, 110]] },
            { name: 'Gradient', axis: 1, visible: false, data: [[1000, 1], [2000, 2]] },
            { name: 'Heartrate', axis: 2, data: [[1000, 140], [2000, 160]],
                markings: [{ axis: 'y', from: 160, to: 180, color: 'rgba(255,100,100,0.2)' }] },
            { name: 'Pace', axis: 3, data: [[1000, 300000], [2000, 600000]] },
            { name: 'Grade adjusted pace (beta)', axis: 3, visible: false, data: [[1000, 300000], [2000, 480000]] }
        ],
        selection: true
    }));
    try {
        chart.getZr().flush();
        const option = chart.getOption();
        equal(option.yAxis.length, 4);
        equal(option.series[3].yAxisIndex, 3);
        equal(option.series[4].yAxisIndex, 3);
        equal(option.legend[0].selected.Gradient, false);
        equal(option.legend[0].selected['Grade adjusted pace (beta)'], false);
        equal(option.series[2].markArea.data[0][0].yAxis, 160);
        chart.dispatchAction({ type: 'legendSelect', name: 'Gradient' });
        chart.dispatchAction({ type: 'legendSelect', name: 'Grade adjusted pace (beta)' });
        equal(chart.getOption().legend[0].selected.Gradient, true);
        equal(chart.getOption().legend[0].selected['Grade adjusted pace (beta)'], true);
        const pace = chart.convertToPixel({ yAxisIndex: 3 }, 1 / 300000);
        assert(Number.isFinite(pace), 'Invalid shared pace axis');
        equal(chart.getOption().series[4].tooltip.valueFormatter([1000, 1 / 300000]), '5:00');
    } finally {
        chart.dispose();
        element.remove();
    }
}


function checkAnalysisCharts() {
    const box = container();
    const trend = container();
    let boxChart;
    let trendChart;
    try {
        boxChart = createChart(box, buildChartOptions(createBoxplotSpecification([
            { label: 'First', data: [5, 5, 5, 6, 7, 7, 7, 15] },
            { label: 'Empty', data: [] },
            { label: 'Last', data: [8, 9, 10] }
        ], { unit: 'W' }, { median: 'Median', quartiles: 'Quartiles', outliers: 'Outliers' })));
        boxChart.getZr().flush();
        equal(boxChart.getOption().series[0].type, 'boxplot');
        equal(boxChart.getOption().series[0].data.length, 2);
        equal(boxChart.getOption().series[1].data.length, 1);
        assert(box.querySelector('canvas'), 'Missing boxplot canvas');
        const boxData = boxChart.getModel().getSeriesByIndex(0).getData();
        assert(boxData.getItemGraphicEl(0), 'First box was not rendered');
        assert(boxData.getItemGraphicEl(1), 'Last box was not rendered');
        equal(boxData.getVisual('style').fill, 'zone-2');
        equal(boxChart.getOption().series[0].emphasis.itemStyle.color, 'zone-3');
        const [minimum, maximum] = boxChart.getModel().getComponent('xAxis', 0).axis.scale.getExtent();
        assert(minimum > 0 && minimum < 5 && maximum > 15, 'Boxplot axis lost its measured extent or an outlier');
        const plotLeft = boxChart.convertToPixel({ xAxisIndex: 0 }, minimum);
        const plotRight = boxChart.convertToPixel({ xAxisIndex: 0 }, maximum);
        const outlier = boxChart.convertToPixel({ xAxisIndex: 0 }, 15);
        assert(outlier > plotLeft && outlier < plotRight, 'Boxplot outlier is clipped');

        const labels = { measurements: 'Activities', trend: 'Trend', median: 'Median' };
        const range = { from: 1767225600, to: 1767657600 };
        const values = Object.fromEntries(Array.from({ length: 6 }, (_, index) => [range.from + 86400 * index, 10 + index]));
        const specification = createTrendSpecification(values, range, { unit: 'W' }, labels);
        trendChart = createChart(trend, buildChartOptions(specification));
        trendChart.getZr().flush();
        equal(trendChart.getOption().series[0].data.length, 6);
        equal(trendChart.getOption().series[1].data.length, 201);
        equal(trendChart.getOption().series[0].markLine.data.length, 3);
        assert(trend.querySelector('canvas'), 'Missing trend canvas');
        assert(Number.isFinite(trendChart.convertToPixel({ xAxisIndex: 0 }, range.from * 1000)), 'Invalid trend time axis');
        assert(trendChart.getZr().storage.getDisplayList().some(item => item.style?.text?.includes?.('Median')), 'Median label not rendered');
    } finally {
        boxChart?.dispose();
        trendChart?.dispose();
        box.remove();
        trend.remove();
    }
}


async function checkClimbProfile() {
    const element = document.createElement('div');
    element.innerHTML = '<div id="hill-score-elevation-plot"></div>'
        + '<p data-climb-empty></p><ul id="climb-list"></ul><template data-climb-template><li><details><summary>'
        + ['start', 'elevation', 'length', 'gradient', 'category', 'fiets', 'duration', 'pace', 'vertical_pace']
            .map(key => '<span data-climb-value="' + key + '"></span>').join('')
        + '</summary><div data-climb-profile></div></details></li></template>';
    document.body.append(element);
    try {
        element.setAttribute('data-runalyze-climb-score', JSON.stringify({
            climbs: [{ indexStart: 0, indexEnd: 3, distanceStart: 0.125, distance: 0.375,
                elevation: 75, gradient: 20, scoreFietsSum: 1.5, category: '4' }],
            distance: [0, 0.125, 0.25, 0.375, 0.5, 0.625],
            elevation: [100, 100, 125, 150, 175, 200],
            time: [0, 10, 25, 45, 70, 100],
            units: {
                distance: { kind: 'number', unit: 'mi', conversion: 'factor', multiplier: 0.621371192 },
                elevation: { kind: 'number', unit: 'ft', conversion: 'factor', multiplier: 3280.84 },
                pace: { kind: 'pace-seconds', unit: 'min/km', conversion: 'factor', multiplier: 1 }
            },
            error_message: 'Error'
        }));
        const initialize = createClimbScoreInitializer({ render: renderClimbScore });
        initialize();
        initialize();
        equal(element.querySelectorAll('#hill-score-elevation-plot svg').length, 1);
        const row = element.querySelector('#climb-list > li');
        assert(row, 'Missing climb details');
        const climbValue = name => row.querySelector('[data-climb-value="' + name + '"]').textContent;
        equal(climbValue('start'), '0.08 mi');
        equal(climbValue('elevation'), '246.06 ft');
        equal(climbValue('length'), '0.23 mi');
        equal(climbValue('duration'), '1:00');
        equal(climbValue('vertical_pace'), '14763.78 ft/h');
        equal(element.querySelector('[data-climb-empty]').hidden, true);
        const climbMark = element.querySelector('#hill-score-elevation-plot svg .climb');
        assert(climbMark, 'Missing climb overlay');
        row.dispatchEvent(new MouseEvent('mouseenter'));
        assert(climbMark.classList.contains('hover'), 'Missing climb hover');
        row.dispatchEvent(new MouseEvent('mouseleave'));
        const summary = row.querySelector('summary');
        summary.focus();
        assert(climbMark.classList.contains('hover'), 'Keyboard focus must highlight the climb');
        summary.blur();
        assert(!climbMark.classList.contains('hover'), 'The highlight must clear on blur');
        const toggle = async () => {
            const toggled = new Promise(resolve => row.querySelector('details').addEventListener('toggle', resolve, { once: true }));
            row.querySelector('summary').click();
            await toggled;
        };
        await toggle();
        assert(climbMark.classList.contains('clicked'), 'Opened climb is not marked');
        assert(row.querySelector('[data-climb-profile] svg path.area'), 'Missing colored gradient segment');
        const clips = [...document.querySelectorAll('svg clipPath[id^="clip-runalyze-d3-"]')];
        assert(clips.length >= 3, 'Expected race, climb and detail plot clip paths');
        const ids = clips.map(clip => clip.id);
        equal(new Set(ids).size, ids.length);
        for (const clip of clips) {
            const svg = clip.closest('svg');
            equal(svg.querySelectorAll('[clip-path="url(#' + clip.id + ')"]').length, 2);
        }
        await toggle();
        assert(!element.querySelector('#hill-score-elevation-plot svg .climb.clicked'), 'Climb selection did not close');
    } finally {
        element.remove();
    }
}


function checkNativeAnnotation() {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('width', '800');
    svg.setAttribute('height', '400');
    document.body.append(svg);
    try {
        for (const [x, y, dx, dy, title] of [
            [100, 40, 0.1, 30, 'Best result: 85.0%'],
            [600, 160, -0.1, -30, 'Best result: 55.2']
        ]) {
            const group = drawBestResultAnnotation(svg, { x, y, width: 800, title, label: '10 km: 40:00' });
            equal(group.querySelector('.annotation').getAttribute('transform'), 'translate(' + x + ',' + y + ')');
            equal(group.querySelector('.annotation-subject path').getAttribute('d'), 'M' + (-x) + ',0L' + (800 - x) + ',0');
            equal(group.querySelector('.annotation-connector path').getAttribute('d'), 'M0,0L' + dx + ',' + dy);
            equal(group.querySelector('.annotation-note-title').textContent, title);
            equal(group.querySelector('.annotation-note-label').textContent, '10 km: 40:00');
            assert(group.querySelector('.connector-dot'), 'Missing connector dot');
            equal(group.getAttribute('pointer-events'), 'none');
            const note = group.querySelector('.annotation-note');
            equal(note.getAttribute('text-anchor'), dx > 0 ? 'start' : 'end');
            const bounds = note.getBBox();
            assert(x + bounds.x >= 0 && x + bounds.x + bounds.width <= 800, 'Annotation clipped horizontally');
            assert(y + bounds.y >= 0 && y + bounds.y + bounds.height <= 400, 'Annotation clipped vertically');
            group.remove();
        }
    } finally {
        svg.remove();
    }
}

async function checkRacePerformance() {
    const element = document.createElement('div');
    element.innerHTML = '<input type="checkbox" data-runalyze-race-pb>'
        + '<input type="checkbox" data-runalyze-race-standard checked>'
        + '<select data-runalyze-race-value><option value="agegrade">Age grade</option><option value="vo2max">VO2max</option><option value="pace">Pace</option></select>'
        + '<select data-runalyze-race-year><option value="all">All</option><option value="2025">2025</option></select>'
        + '<div data-runalyze-race-plot></div>';
    document.body.append(element);
    try {
        const race = (distance, duration, date) => ({ sport_id: 1, distance, duration, date, name: 'Race',
            age_grade: 0.75, vo2max_by_time: 42, is_fun: false });
        renderRacePerformance(element, [
            race(0.4, 60, '2025-01-01T12:00:00Z'), race(5, 1200, '2025-01-01T12:00:00Z'),
            race(5, 1300, '2024-01-01T12:00:00Z'), race(10, 2500, '2024-01-01T12:00:00Z')
        ], { sportId: 1, mainDistances: [0.4, 5, 10], mainDistanceTicks: [0.4, 5, 10],
            ageStandardTimes: [60, 1200, 2500], ageStandardVO2max: [null, 50, 48],
            ageStandardLabel: 'Age standard', labels: { ageGrade: 'Age grade', bestResult: 'Best result', date: 'Date', pace: 'Pace', result: 'Result' },
            noDataMessage: 'No races', errorMessage: 'Error' });
        const plot = element.querySelector('[data-runalyze-race-plot]');
        assert(plot.querySelector('svg'), 'Missing race SVG');
        equal(plot.querySelectorAll('.race circle').length, 4);
        equal(plot.querySelector('.annotation-note-title').textContent, 'Best result: 75.0%');
        equal(plot.querySelectorAll('.annotation-group').length, 1);
        const first = plot.querySelector('.race.pb-main-distances circle');
        const last = plot.querySelector('.race.pb-main-distances circle:last-child');
        const middle = plot.querySelectorAll('.race.pb-main-distances circle')[1];
        const spacing = (Number(middle.getAttribute('cx')) - Number(first.getAttribute('cx')))
            / (Number(last.getAttribute('cx')) - Number(first.getAttribute('cx')));
        assert(Math.abs(spacing - Math.log(5 / 0.4) / Math.log(10 / 0.4)) < 0.001, 'Race distance axis is not logarithmic');
        const pb = element.querySelector('[data-runalyze-race-pb]');
        pb.click();
        equal(plot.querySelectorAll('.race circle').length, 3);
        const year = element.querySelector('[data-runalyze-race-year]');
        year.value = '2025';
        year.dispatchEvent(new Event('change'));
        equal(plot.querySelectorAll('.race circle.current-year').length, 2);
        const showValue = value => {
            const select = element.querySelector('[data-runalyze-race-value]');
            select.value = value;
            select.dispatchEvent(new Event('change'));
        };
        showValue('vo2max');
        equal(plot.querySelectorAll('.race circle').length, 2);
        equal(plot.querySelectorAll('.age-standards circle').length, 2);
        equal(plot.querySelector('.annotation-note-title').textContent, 'Best result: 42.0');
        equal(plot.querySelectorAll('.annotation-group').length, 1);
        showValue('pace');
        equal(plot.querySelectorAll('.race circle').length, 3);
        equal(plot.querySelectorAll('.age-standards circle').length, 3);
        equal(plot.querySelectorAll('.annotation-group').length, 0);
        const point = plot.querySelector('.race circle');
        point.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        assert(point.classList.contains('clicked'), 'Race result was not pinned');
        equal(plot.querySelector('#crossbar-info .title').textContent, 'Race');
        assert(plot.querySelector('#crossbar-info').style.display !== 'none', 'Pinned race tooltip is hidden');
        plot.querySelector('svg').querySelector('g').dispatchEvent(new MouseEvent('click', { bubbles: true }));
        assert(!point.classList.contains('clicked'), 'Pinned result was not cleared');
        await checkClimbProfile();
    } finally {
        element.remove();
    }
}

try {
    equal(typeof window.Runalyze, 'undefined');
    equal(typeof window.RunalyzePlot, 'undefined');
    equal(typeof window.jQuery, 'undefined');
    equal(typeof window.$, 'undefined');
    equal(typeof window.d3, 'undefined');
    checkNativeAnnotation();
    await checkRacePerformance();
    checkAnalysisCharts();
    checkCompositePaceChart();
    checkExplicitPaceTicks();
    checkPowerWithAuxiliarySeries();
    checkThresholdScatter();
    checkChartControls();
    checkRouteMarker();
    checkShapeChart();
    checkStackedCategories();
    checkDeclarativeLifecycle();
    checkMixedChart();
    const timings = [10000, 100000].map(benchmark);
    document.getElementById('result').textContent = JSON.stringify({ timings });
} catch (error) {
    document.getElementById('result').textContent = JSON.stringify({ error: error.stack || String(error) });
}
