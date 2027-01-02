import test from 'node:test';
import assert from 'node:assert/strict';
import { formatChartValue } from '../../assets/modules/charts/format-value.mjs';
import { buildChartOptions, transformChartValue } from '../../assets/modules/charts/specification.mjs';
import { interpolatedQuantiles, summarizeBoxplot } from '../../assets/modules/charts/distribution.mjs';
import { createBoxplotSpecification } from '../../assets/modules/charts/boxplot.mjs';
import { createTrendSpecification } from '../../assets/modules/charts/trend.mjs';
import { bestResultAnnotationLayout } from '../../assets/modules/charts/race-performance-annotation.mjs';
import { createD3Plot } from '../../assets/modules/charts/d3-plot.mjs';
import { calculateClimbScore } from '../../assets/modules/charts/climb-score.mjs';
import { prepareClimbProfile, climbDuration, climbProfileSegments } from '../../assets/modules/charts/climb-profile.mjs';
import { createClimbUnitSystem, convertClimbUnit } from '../../assets/modules/charts/climb-units.mjs';
import { createClimbScoreInitializer, registerClimbScoreLifecycle } from '../../assets/modules/charts/climb-score-lifecycle.mjs';
import { prepareRaceResults, prepareAgeStandards, filterRaceResults, bestRacePerDistance, closestRaceDistance } from '../../assets/modules/charts/race-performance-data.mjs';
import { createRacePerformanceInitializer, registerRacePerformanceLifecycle } from '../../assets/modules/charts/race-performance-lifecycle.mjs';
import { themeColor } from '../../assets/modules/charts/theme.mjs';
import { createChartRegistry } from '../../assets/modules/charts/registry.mjs';
import { summarizeChartRange, distanceAtTime } from '../../assets/modules/charts/activity-data.mjs';

const specification = {
    xAxis: { formatter: { kind: 'duration' } },
    yAxes: [
        { min: 240000, max: 720000, transform: 'reciprocal', formatter: { kind: 'duration', unit: 'min/km' } },
        { min: 0, max: 200, formatter: { unit: 'bpm' } }
    ],
    series: [
        { name: 'Pace', data: [[0, 300000], [60000, null], [120000, 0]] },
        { name: 'Heart rate', axis: 1, visible: false, data: [[0, 0], [60000, 120]] }
    ],
    zoom: true
};

test('maps reciprocal axes and keeps original measurements untouched', () => {
    const original = JSON.stringify(specification);
    const options = buildChartOptions(specification);
    assert.equal(options.yAxis[0].min, 1 / 720000);
    assert.equal(options.yAxis[0].max, 1 / 240000);
    assert.deepEqual(options.series[0].data, [[0, 1 / 300000], [60000, null], [120000, null]]);
    assert.equal(options.series[1].data[0][1], 0);
    assert.equal(options.yAxis[0].axisLabel.formatter(1 / 300000), '5:00 min/km');
    assert.equal(options.series[0].tooltip.valueFormatter(1 / 300000), '5:00 min/km');
    assert.equal(options.series[0].tooltip.valueFormatter([60000, 1 / 300000]), '5:00 min/km');
    assert.equal(options.series[0].tooltip.valueFormatter([60000, null]), '-');
    assert.equal(options.series[0].tooltip.valueFormatter('-'), '-');
    assert.equal(options.xAxis.axisLabel.formatter(90000000), '25:00:00');
    assert.equal(options.legend.selected['Heart rate'], false);
    assert.equal(options.dataZoom[0].filterMode, 'none');
    assert.equal(options.tooltip.renderMode, 'richText');
    assert.equal(JSON.stringify(specification), original);
});

test('uses a single-row top legend and the Runalyze palette without overriding explicit colors', () => {
    const options = buildChartOptions({
        xAxis: {}, yAxes: [{}],
        series: [
            { name: 'Laps', type: 'bar', data: [[0, 10]] },
            { name: 'Pace', color: '#000088', visible: false, data: [[0, 20]] }
        ]
    });
    assert.deepEqual(options.color, ['chart-1', 'chart-2', 'chart-3', 'chart-4', 'warning', 'outline']);
    assert.equal(options.series[0].itemStyle, undefined);
    assert.equal(options.series[1].itemStyle.color, '#000088');
    assert.equal(options.legend.type, 'scroll');
    assert.equal(options.legend.orient, 'horizontal');
    assert.equal(options.legend.top, 0);
    assert.equal(options.legend.left, 8);
    assert.equal(options.legend.selected.Pace, false);
    assert.equal(options.grid.top, 26);
});

test('replaces the names of theme colors by their values', () => {
    const element = {
        ownerDocument: { defaultView: { getComputedStyle: () => ({ getPropertyValue: name => name === '--color-zone-5' ? ' #10277f' : '' }) } }
    };
    const options = buildChartOptions({
        xAxis: {}, yAxes: [{}],
        series: [
            { name: 'Zone', color: 'zone-5', data: [[0, 10]],
                markings: [{ axis: 'y', from: 5, to: 10, color: 'zone-5', opacity: 0.2 }] },
            { name: 'Other', color: 'rgb(1,2,3)', data: [[0, 20]] }
        ]
    }, color => themeColor(element, color));

    assert.equal(options.series[0].itemStyle.color, '#10277f');
    assert.deepEqual(options.series[0].markArea.data[0][0].itemStyle, { color: '#10277f', opacity: 0.2 });
    assert.equal(options.series[1].itemStyle.color, 'rgb(1,2,3)');
});

test('activity axes end with the last measurement', () => {
    const { xAxis } = buildChartOptions({
        xAxis: { endsWithData: true }, yAxes: [{}], series: [{ name: 'Pace', data: [[0, 10], [25.6, 12]] }]
    });

    assert.equal(xAxis.max, 'dataMax');
    assert.equal(xAxis.axisLabel.hideOverlap, true);
});

test('formats localized activity tooltips from raw samples including hidden pace series', () => {
    const options = buildChartOptions({
        xAxis: { tooltipLabel: 'bei', formatter: { unit: 'km' } },
        yAxes: [{ transform: 'reciprocal', formatter: { kind: 'duration' } }],
        series: [
            { name: 'Pace', data: [[1.8, 400000], [1.88, 419000], [2, 500000]] },
            { name: 'Gleitender Mittelwert', visible: false, data: [[1.8, 460000], [1.88, 462000]] },
            { name: 'Grade adjusted pace (beta)', visible: false, data: [[1.87, 383000], [2, null]] }
        ]
    });
    assert.equal(options.tooltip.formatter([{ axisValue: 1.88 }]),
        'bei: 1.88 km\nPace: 06:59\nGleitender Mittelwert: 07:42\nGrade adjusted pace (beta): 06:23');
    assert.equal(options.tooltip.formatter([]), '');
    assert.equal(options.tooltip.formatter([{ axisValue: 2 }]),
        'bei: 2 km\nPace: 08:20\nGleitender Mittelwert: 07:42\nGrade adjusted pace (beta): -');
    assert.equal(options.legend.selected['Gleitender Mittelwert'], false);
});

test('formats time and mixed-axis activity tooltips without inventing missing measurements', () => {
    const options = buildChartOptions({
        xAxis: { tooltipLabel: 'at', formatter: { kind: 'duration' } },
        yAxes: [{ formatter: { unit: 'bpm' } }, { transform: 'reciprocal', formatter: { kind: 'duration' } }],
        series: [
            { name: 'Heart rate', data: [[1000, 0], [3000, 150]] },
            { name: 'Pace', axis: 1, data: [[1000, 0], [3000, 600000]] },
            { name: 'Empty', data: [] }
        ]
    });
    assert.equal(options.tooltip.formatter([{ axisValue: 1000 }]), 'at: 0:01\nHeart rate: 0 bpm\nPace: -');
    assert.equal(options.tooltip.formatter([{ axisValue: 2000 }]), 'at: 0:02\nHeart rate: 150 bpm\nPace: 10:00');
    const scatter = buildChartOptions({
        xAxis: { tooltipLabel: 'at' }, yAxes: [{}],
        series: [{ name: 'HRV', type: 'scatter', data: [[1, 1], [1, 2]] }]
    });
    assert.equal(scatter.tooltip.formatter, undefined);
});

test('formats units, dates and durations without executing server-provided functions', () => {
    assert.equal(formatChartValue(10, { factor: 0.621371192, decimals: 2, unit: 'mi' }), '6.21 mi');
    assert.equal(formatChartValue(0, { unit: '%' }), '0 %');
    assert.equal(formatChartValue(null), '-');
    assert.equal(formatChartValue(0, { kind: 'date', locale: 'de-DE', timeZone: 'UTC' }), '01.01.1970');
    assert.throws(() => formatChartValue(1, { kind: 'function(d){return d;}' }), RangeError);
    assert.throws(() => transformChartValue(Infinity), TypeError);
    assert.throws(() => transformChartValue(1, 'unknown'), RangeError);
});

test('uses readable calendar labels and independent body-value axes', () => {
    const options = buildChartOptions({
        xAxis: {
            type: 'time', minInterval: 86400000, splitNumber: 4,
            formatter: { kind: 'day-month', locale: 'de-DE', timeZone: 'UTC' }
        },
        yAxes: [{ minInterval: 2 }, { position: 'right', min: 67, max: 69, minInterval: 1, splitNumber: 2 }],
        series: [
            { name: 'Gewicht', data: [[0, 70], [86400000, 71.5]] },
            { name: 'Ruhepuls', axis: 1, data: [[0, 68], [86400000, 68]] }
        ]
    });
    assert.equal(options.xAxis.axisLabel.hideOverlap, true);
    assert.equal(options.xAxis.minInterval, 86400000);
    assert.equal(options.xAxis.splitNumber, 4);
    assert.notEqual(options.xAxis.axisLabel.formatter(0), options.xAxis.axisLabel.formatter(86400000));
    assert.equal(options.yAxis[1].min, 67);
    assert.equal(options.yAxis[1].max, 69);
    assert.equal(options.yAxis[1].alignTicks, undefined);
    assert.equal(formatChartValue(70, { unit: 'kg', decimals: 1, trimTrailingZeros: true }), '70 kg');
    assert.equal(formatChartValue(71.54, { unit: 'kg', decimals: 1, trimTrailingZeros: true }), '71.5 kg');
});

test('draws marked areas in a visible theme color', () => {
    const options = buildChartOptions({
        xAxis: { type: 'time' },
        yAxes: [{}],
        series: [{ name: 'CTL', data: [[0, 1]], markings: [{ axis: 'x', from: 1, to: 2 }] }]
    }, color => color === 'outline' ? '#6f7da3' : color);

    assert.deepEqual(options.series[0].markArea.data[0][0].itemStyle, { color: '#6f7da3', opacity: 0.15 });
});

test('maps body-value target markings and calendar labels', () => {
    const options = buildChartOptions({
        xAxis: { type: 'time', formatter: { kind: 'month-year', locale: 'en-US', timeZone: 'UTC' } },
        yAxes: [{ minInterval: 2, formatter: { unit: 'kg', decimals: 1 } }, { alignTicks: true }],
        series: [{ name: 'Weight', data: [[0, 70]], target: 75 }]
    });
    assert.equal(options.series[0].markLine.data[0].yAxis, 75);
    assert.deepEqual(options.series[0].markArea.data, [[{ yAxis: 0 }, { yAxis: 75 }]]);
    assert.equal(options.xAxis.axisLabel.formatter(0), '01/70');
    assert.equal(options.yAxis[0].minInterval, 2);
    assert.equal(options.yAxis[1].alignTicks, true);
});

test('supports singleton points and rejects invalid axes, data and duplicate series names', () => {
    const chart = buildChartOptions({
        xAxis: {}, yAxes: [{}], series: [{ name: 'Weight', data: [[1, 70]] }]
    });
    assert.equal(chart.series[0].showSymbol, true);
    for (const series of [
        [{ name: 'A', axis: 2, data: [] }],
        [{ name: 'A', data: [['1', 2]] }],
        [{ name: 'A', data: [[1, '2']] }],
        [{ name: 'A', data: [] }, { name: 'A', data: [] }]
    ]) {
        assert.throws(() => buildChartOptions({ xAxis: {}, yAxes: [{}], series }), TypeError);
    }
});

test('registry waits for visibility, reuses instances and disposes detached elements', () => {
    let notify;
    const observed = new Set();
    class Observer {
        constructor(callback) { notify = callback; }
        observe(element) { observed.add(element); }
        unobserve(element) { observed.delete(element); }
        disconnect() { observed.clear(); }
    }
    const created = [];
    const disconnected = [];
    const registry = createChartRegistry({
        ResizeObserverClass: Observer,
        connectControls: (element, chart) => () => disconnected.push(chart),
        createChart: (element, options) => {
            const chart = { element, options, resizes: 0, disposed: false,
                resize() { this.resizes++; },
                dispose() { this.disposed = true; }
            };
            created.push(chart);
            return chart;
        }
    });
    const ownerDocument = { defaultView: { getComputedStyle: () => ({ getPropertyValue: name => 'value of ' + name }) } };
    const first = { id: 'plot', clientWidth: 0, clientHeight: 200, isConnected: true, ownerDocument };
    assert.equal(registry.mount(first, specification), null);
    assert.equal(created.length, 0);
    first.clientWidth = 400;
    notify([{ target: first }]);
    const chart = registry.get(first);
    assert.equal(created.length, 1);
    assert.equal(chart.options.color[0], 'value of --color-chart-1');
    assert.equal(registry.mount(first, specification), chart);
    assert.equal(chart.resizes, 1);
    first.isConnected = false;
    const replacement = { ...first, isConnected: true };
    const next = registry.mount(replacement, specification);
    assert.notEqual(next, chart);
    assert.equal(chart.disposed, true);
    assert.equal(observed.has(first), false);
    assert.equal(registry.get(first), null);
    registry.recolor();
    const recolored = registry.get(replacement);
    assert.notEqual(recolored, next);
    assert.equal(next.disposed, true);
    registry.clear();
    assert.equal(recolored.disposed, true);
    assert.deepEqual(disconnected, [chart, next, recolored]);
    assert.equal(observed.size, 0);
});

test('failed chart updates release their instance and leave other charts usable', () => {
    let notify;
    const errors = [];
    const disposed = [];
    const ownerDocument = { defaultView: { getComputedStyle: () => ({ getPropertyValue: () => 'blue' }) } };
    const element = { clientWidth: 400, clientHeight: 200, isConnected: true, ownerDocument };
    const neighbor = { ...element, id: 'neighbor' };
    const failure = new Error('Renderer unavailable');
    let failOnCreate = false;
    const registry = createChartRegistry({
        ResizeObserverClass: class {
            constructor(callback) { notify = callback; }
            observe() {}
            unobserve() {}
        },
        onError: (error, target) => errors.push([error, target]),
        createChart(target) {
            if (target === element && failOnCreate) throw failure;
            return {
                resize() { if (target === element) throw failure; },
                dispose() { disposed.push(target); }
            };
        }
    });
    registry.mount(element, specification);
    const original = registry.mount(neighbor, specification);
    notify([{ target: element }, { target: neighbor }]);
    assert.equal(registry.get(element), null);
    assert.deepEqual(disposed, [element]);
    assert.deepEqual(errors, [[failure, element]]);
    assert.equal(registry.get(neighbor), original);

    registry.mount(element, specification);
    registry.remove(neighbor);
    const beforeThemeChange = registry.mount(neighbor, specification);
    failOnCreate = true;
    registry.recolor();
    assert.equal(registry.get(element), null);
    assert.deepEqual(errors, [[failure, element], [failure, element]]);
    assert.ok(registry.get(neighbor));
    assert.notEqual(registry.get(neighbor), beforeThemeChange);
});

test('maps categorical training-time bars without escaping series names or dropping zero values', () => {
    const options = buildChartOptions({
        xAxis: { type: 'category', categories: ['Mon', 'Tue'] },
        yAxes: [{ min: 0, max: 3, formatter: { unit: 'h' } }],
        series: [
            { name: 'Run', type: 'bar', stack: 'hours', data: [[0, 2], [1, 0]] },
            { name: 'Ride & <Hill>', type: 'bar', stack: 'hours', data: [[0, 1], [1, 2]] }
        ]
    });
    assert.deepEqual(options.xAxis.data, ['Mon', 'Tue']);
    assert.equal(options.series[0].stack, options.series[1].stack);
    assert.deepEqual(options.series[0].data, [[0, 2], [1, 0]]);
    assert.equal(options.series[1].name, 'Ride & <Hill>');
});

test('maps freezing thresholds and arbitrary time ranges', () => {
    const options = buildChartOptions({
        xAxis: { type: 'time' }, yAxes: [{}],
        series: [{
            name: 'Temperature', data: [[0, 32]],
            markings: [{ axis: 'y', from: 32 }, { axis: 'y', from: -146.2, to: 32 },
                { axis: 'x', from: 1000, to: 2000, color: '#eee' }]
        }]
    });
    assert.equal(options.series[0].markLine.data[0].yAxis, 32);
    assert.equal(options.series[0].markArea.data[0][0].yAxis, -146.2);
    assert.equal(options.series[0].markArea.data[1][1].xAxis, 2000);
});

test('maps filled lines and lets ECharts reserve the space for multiple right axes', () => {
    const options = buildChartOptions({
        xAxis: { type: 'time' },
        yAxes: [{ splitLine: true }, { position: 'right', splitLine: false },
            { position: 'right', offset: 44, splitLine: false }, { position: 'right', offset: 88, splitLine: false }],
        series: [
            { name: 'CTL', fillOpacity: 0.7, data: [[0, 18]] },
            { name: 'TRIMP', type: 'bar', axis: 2, barWidth: 2, z: 4, data: [[0, 50]] },
            { name: 'VO2max', type: 'scatter', axis: 1, symbolSize: 4, z: 5, data: [[0, 46]] }
        ]
    });
    assert.equal(options.series[0].areaStyle.opacity, 0.7);
    assert.equal(options.series[0].emphasis.areaStyle.color, 'inherit');
    assert.equal(options.series[1].emphasis, undefined);
    assert.equal(options.series[1].yAxisIndex, 2);
    assert.equal(options.series[2].yAxisIndex, 1);
    assert.equal(options.grid.right, 8);
    assert.equal(options.grid.outerBoundsMode, 'same');
    assert.equal(options.grid.containLabel, undefined);
    assert.deepEqual(options.yAxis.map(axis => axis.splitLine.show), [true, false, false, false]);
    assert.equal(options.series[1].barWidth, 2);
    assert.equal(options.series[1].z, 4);
    assert.equal(options.series[2].symbolSize, 4);
    assert.equal(options.series[2].z, 5);
});

test('draws bars after the highlighted ones in a light color', () => {
    const options = buildChartOptions({
        xAxis: { type: 'category', categories: ['1 km', '2 km'] }, yAxes: [{}],
        series: [{ name: 'Days', type: 'bar', color: 'chart-1', highlightUntil: 0, data: [[0, 3], [1, 1]] }]
    }, color => 'theme ' + color);
    assert.deepEqual(options.series[0].data, [[0, 3], { value: [1, 1], itemStyle: { color: 'theme zone-1' } }]);
    assert.equal(options.series[0].itemStyle.color, 'theme chart-1');
});

test('starts a numeric axis with bars at its minimum and names its values in the tooltip', () => {
    const { xAxis } = buildChartOptions({
        xAxis: { type: 'value', min: 0, containBars: false, formatter: { decimals: 0, unit: 'km' } }, yAxes: [{}],
        series: [{ name: 'Days', type: 'bar', data: [[1, 3]] }]
    });
    assert.equal(xAxis.min, 0);
    assert.equal(xAxis.containShape, false);
    assert.equal(xAxis.axisPointer.label.formatter({ value: 1 }), '1 km');
});

test('draws dotted lines', () => {
    const options = buildChartOptions({
        xAxis: {}, yAxes: [{}],
        series: [{ name: 'Needed', dotted: true, data: [[0, 0]] }, { name: 'Reached', data: [[0, 0]] }]
    });
    assert.deepEqual(options.series.map(item => item.lineStyle), [{ type: [0, 6], cap: 'round', width: 3 }, undefined]);
});

test('supports readable calendar labels and explicit clock-duration intervals', () => {
    const options = buildChartOptions({
        xAxis: { type: 'time', axisLine: true, splitLine: true,
            formatter: { kind: 'month-short', locale: 'en-GB', timeZone: 'UTC' } },
        yAxes: [{ min: 2400000, max: 5100000, interval: 300000, formatter: { kind: 'duration' } }],
        series: [{ name: 'Prognosis', data: [[Date.UTC(2026, 11, 1), 4800000]] }]
    });
    assert.equal(options.xAxis.axisLabel.formatter(Date.UTC(2026, 11, 1)), 'Dec');
    assert.equal(options.xAxis.axisLine.onZero, false);
    assert.equal(options.xAxis.splitLine.show, true);
    assert.equal(options.yAxis[0].interval, 300000);
    assert.equal(options.yAxis[0].axisLabel.formatter(4800000), '1:20:00');
});

test('keeps the explicit elevation color during emphasis without disabling the tooltip', () => {
    const options = buildChartOptions({
        xAxis: {}, yAxes: [{}],
        series: [
            { name: 'Elevation', color: 'rgb(227,217,187)', fillOpacity: 0.7, data: [[0, 100], [1, 120]] },
            { name: 'Gradient', color: '#777', data: [[0, 1], [1, 2]] }
        ]
    });
    assert.deepEqual(options.series[0].emphasis, {
        areaStyle: { color: 'inherit' },
        lineStyle: { color: 'rgb(227,217,187)' }
    });
    assert.equal(options.series[1].emphasis, undefined);
    assert.equal(options.tooltip.show, true);
    assert.equal(options.tooltip.trigger, 'axis');
});

test('maps text annotations to the transformed axis without changing raw values', () => {
    const options = buildChartOptions({
        xAxis: {}, yAxes: [{ transform: 'reciprocal' }],
        series: [{
            name: 'Pace', data: [[1000, 300000]],
            annotations: [{ x: 1000, y: 300000, text: 'avg: 5:00', offsetX: 2, offsetY: 3 }]
        }]
    }, color => color);
    assert.deepEqual(options.series[0].markPoint.data, [{
        name: 'avg: 5:00', coord: [1000, 1 / 300000], label: { offset: [2, 3] }
    }]);
    assert.equal(options.series[0].markPoint.label.color, 'primary-content');
    assert.equal(options.series[0].markPoint.label.backgroundColor, 'primary');
    assert.equal(options.series[0].markPoint.label.formatter({ name: '<script>text</script>' }), '<script>text</script>');
});

test('selection averages use the original values and exclude gaps and hidden series', () => {
    const activity = {
        xAxis: {},
        yAxes: [{ transform: 'reciprocal', formatter: { kind: 'duration' } }, { formatter: { unit: 'bpm' } }],
        series: [
            { name: 'Pace', data: [[0, 300000], [1000, 600000], [2000, null], [3000, 0], [4000, 900000]] },
            { name: 'HR', axis: 1, data: [[0, 0], [1000, 120], [2000, null]] },
            { name: 'Hidden', visible: false, data: [[0, 300000]] }
        ]
    };
    const before = JSON.stringify(activity);
    assert.deepEqual(summarizeChartRange(activity, 3000, 0), [
        { name: 'Pace', count: 2, average: 450000, formatted: '7:30' },
        { name: 'HR', count: 2, average: 60, formatted: '60 bpm' }
    ]);
    assert.deepEqual(summarizeChartRange(activity, 6000, 7000, { Hidden: true }), [
        { name: 'Pace', count: 0, average: null, formatted: '-' },
        { name: 'HR', count: 0, average: null, formatted: '-' },
        { name: 'Hidden', count: 0, average: null, formatted: '-' }
    ]);
    assert.equal(JSON.stringify(activity), before);
    assert.throws(() => summarizeChartRange(activity, NaN, 0), TypeError);
});

test('time-to-distance lookup preserves recorded kilometers and handles gaps', () => {
    const points = [[0, 0], [1000, 0.1], [2000, null], [3000, 0.3]];
    assert.equal(distanceAtTime(points, -1), 0);
    assert.equal(distanceAtTime(points, 999), 0.1);
    assert.equal(distanceAtTime(points, 1000), 0.1);
    assert.equal(distanceAtTime(points, 1001), null);
    assert.equal(distanceAtTime(points, 4000), 0.3);
    assert.equal(distanceAtTime([], 1000), null);
    assert.equal(distanceAtTime(points, NaN), null);
});

test('enables range brushing only for eligible numeric charts without zoom', () => {
    const chart = { xAxis: {}, yAxes: [{}], series: [{ name: 'Activity', data: [[0, 1]] }], selection: true };
    assert.equal(buildChartOptions(chart).brush.xAxisIndex, 0);
    assert.equal(buildChartOptions(chart).brush.brushType, false);
    assert.equal(buildChartOptions({ ...chart, zoom: true }).brush, undefined);
    assert.equal(buildChartOptions({ ...chart, xAxis: { type: 'category', categories: ['A'] } }).brush, undefined);
    assert.equal(buildChartOptions({ ...chart, series: [{ ...chart.series[0], type: 'bar' }] }).brush, undefined);
});

test('keeps duplicate Poincare x coordinates in scatter data with named axes', () => {
    const options = buildChartOptions({
        xAxis: { name: 'R-R interval n', formatter: { unit: 'ms' } },
        yAxes: [{ formatter: { unit: 'ms' } }],
        series: [{ name: 'R-R interval n+1', type: 'scatter', symbolSize: 3, data: [[500, 510], [510, 500], [500, 520]] }]
    });
    assert.equal(options.xAxis.name, 'R-R interval n');
    assert.equal(options.grid.bottom, 35);
    assert.deepEqual(options.series[0].data, [[500, 510], [510, 500], [500, 520]]);
    assert.equal(options.series[0].symbolSize, 3);
    assert.equal(options.brush, undefined);
});

test('enables monotonic line smoothing only when requested', () => {
    const options = buildChartOptions({
        xAxis: {}, yAxes: [{}],
        series: [
            { name: 'Temperature', smooth: true, data: [[0, 10], [1, null], [2, 12]] },
            { name: 'Raw', data: [[0, 10], [1, 11], [2, 12]] }
        ]
    });
    assert.equal(options.series[0].smooth, 0.3);
    assert.equal(options.series[0].smoothMonotone, 'x');
    assert.equal(options.series[0].connectNulls, false);
    assert.equal(options.series[1].smooth, undefined);
});

test('scatter colors use strict thresholds without changing the source measurements', () => {
    const data = [[0, 186], [1, 185], [2, 173], [3, 162], [4, 151], [5, null], [6, 0]];
    const spec = {
        xAxis: {}, yAxes: [{ formatter: { unit: 'spm' } }],
        series: [{
            name: 'Cadence', type: 'scatter', data, color: '#2980B9',
            pointColorThresholds: [
                { above: 185, color: '#8E44AD' }, { above: 173, color: '#2980B9' },
                { above: 162, color: '#27AE60' }, { above: 151, color: '#E67E22' }
            ],
            pointColorFallback: '#E74C3C'
        }]
    };
    const original = JSON.stringify(spec);
    const series = buildChartOptions(spec).series[0];
    assert.deepEqual(series.data.map(point => point.itemStyle?.color ?? null),
        ['#8E44AD', '#2980B9', '#27AE60', '#E67E22', '#E74C3C', null, '#E74C3C']);
    assert.deepEqual(series.data.map(point => point.value ?? point), data);
    assert.equal(series.tooltip.valueFormatter(series.data[0].value), '186 spm');
    assert.equal(JSON.stringify(spec), original);
    assert.equal(summarizeChartRange(spec, 0, 6)[0].count, 6);
});

test('auxiliary activity series retain their measurements without a visible legend entry or line', () => {
    const spec = {
        xAxis: { formatter: { kind: 'duration' } },
        yAxes: [{ formatter: { unit: 'W' } }, { show: false, formatter: { kind: 'duration', factor: 1000 } },
            { show: false, formatter: { unit: 'km', decimals: 2 } }],
        series: [
            { name: 'Power', data: [[1000, 100], [2000, 200]] },
            { name: 'Time', auxiliary: true, axis: 1, data: [[1000, 1], [2000, 2]] },
            { name: 'Distance', auxiliary: true, axis: 2, data: [[1000, 0.1], [2000, 0.2]] }
        ],
        selection: true
    };
    const options = buildChartOptions(spec);
    assert.deepEqual(options.legend.data, ['Power']);
    assert.equal(options.legend.show, false);
    assert.equal(options.grid.top, 8);
    assert.equal(options.series[1].lineStyle.opacity, 0);
    assert.equal(options.series[1].showSymbol, false);
    assert.equal(options.series[1].emphasis.disabled, true);
    assert.equal(options.yAxis[1].show, false);
    assert.equal(options.series[1].tooltip.valueFormatter([2000, 2]), '0:02');
    assert.equal(options.series[2].tooltip.valueFormatter([2000, 0.2]), '0.20 km');
    const summary = summarizeChartRange(spec, 1000, 2000, { Power: false });
    assert.deepEqual(summary.map(item => item.name), ['Time', 'Distance']);
    assert.equal(summary[0].average, 1.5);
    assert.equal(summary[1].formatted, '0.15 km');
});

test('explicit pace ticks are transformed into speed coordinates without changing source values', () => {
    const spec = {
        xAxis: {}, yAxes: [{ transform: 'reciprocal', min: 240000, max: 600000,
            ticks: [180000, 240000, 300000, 360000, 480000, 600000],
            formatter: { kind: 'duration' } }],
        series: [{ name: 'Pace', data: [[0, 300000], [1, 600000]] }]
    };
    const options = buildChartOptions(spec);
    const ticks = [600000, 480000, 360000, 300000, 240000].map(value => 1 / value);
    assert.deepEqual(options.yAxis[0].axisTick.customValues, ticks);
    assert.deepEqual(options.yAxis[0].axisLabel.customValues, ticks);
    assert.equal(options.yAxis[0].axisLabel.formatter(1 / 300000), '5:00');
    assert.equal(options.series[0].tooltip.valueFormatter([0, 1 / 300000]), '5:00');
    assert.equal(summarizeChartRange(spec, 0, 1)[0].formatted, '7:30');
    assert.deepEqual(spec.series[0].data, [[0, 300000], [1, 600000]]);
});

test('lower-is-better and balance scatter thresholds preserve strict legacy boundaries', () => {
    const cases = [
        {
            values: [306, 305, 273, 272, 241, 240, 209, 208, 207, null],
            thresholds: [305, 272, 240, 208],
            colors: ['#E74C3C', '#E67E22', '#27AE60', '#2980B9'],
            fallback: '#8E44AD',
            expected: ['#E74C3C', '#E67E22', '#E67E22', '#27AE60', '#27AE60', '#2980B9', '#2980B9', '#8E44AD', '#8E44AD', null]
        },
        {
            values: [52.3, 52.2, 50.8, 50.7, 49.3, 49.2, 47.8, 47.7, null],
            thresholds: [52.2, 50.7, 49.2, 47.7],
            colors: ['#E74C3C', '#E67E22', '#27AE60', '#E67E22'],
            fallback: '#E74C3C',
            expected: ['#E74C3C', '#E67E22', '#E67E22', '#27AE60', '#27AE60', '#E67E22', '#E67E22', '#E74C3C', null]
        }
    ];
    for (const { values, thresholds, colors, fallback, expected } of cases) {
        const data = values.map((value, index) => [index, value]);
        const series = buildChartOptions({
            xAxis: {}, yAxes: [{}],
            series: [{
                name: 'Running dynamics', type: 'scatter', data,
                pointColorThresholds: thresholds.map((above, index) => ({ above, color: colors[index] })),
                pointColorFallback: fallback
            }]
        }).series[0];
        assert.deepEqual(series.data.map(point => point.itemStyle?.color ?? null), expected);
        assert.deepEqual(series.data.map(point => point.value ?? point), data);
    }
});

test('interpolates sorted quantiles using the legacy D3 rank convention', () => {
    const values = [10, 0, 30, 20];
    assert.deepEqual(interpolatedQuantiles(values, [0, 0.1, 0.25, 0.5, 0.75, 0.9, 1]),
        [0, 3.0000000000000004, 7.5, 15, 22.5, 27, 30]);
    assert.deepEqual(values, [10, 0, 30, 20]);
    assert.deepEqual(interpolatedQuantiles([5], [0.1, 0.5, 0.9]), [5, 5, 5]);
    assert.deepEqual(interpolatedQuantiles([], [0.1, 0.5, 0.9]), [null, null, null]);
    for (const probability of [-0.1, 1.1, NaN, Infinity]) {
        assert.throws(() => interpolatedQuantiles([1], [probability]), RangeError);
    }
});

test('Tukey boxplots retain actual whisker measurements and repeated outliers', () => {
    const values = [6, 2, 0, -4, 2, 0, 6, 0, 2, -4];
    assert.deepEqual(summarizeBoxplot(values), {
        box: [0, 0, 1, 2, 2], outliers: [-4, -4, 6, 6]
    });
    assert.deepEqual(values, [6, 2, 0, -4, 2, 0, 6, 0, 2, -4]);
    assert.deepEqual(summarizeBoxplot([-3, 0, 0, 0, 2, 2, 2, 5]), {
        box: [-3, 0, 1, 2, 5], outliers: []
    });
});

test('boxplots preserve singleton and zero-width distributions without inventing measurements', () => {
    assert.deepEqual(summarizeBoxplot([0]), { box: [0, 0, 0, 0, 0], outliers: [] });
    assert.deepEqual(summarizeBoxplot([2, 2, 2, 2, 10]), {
        box: [2, 2, 2, 2, 2], outliers: [10]
    });
    assert.deepEqual(summarizeBoxplot([1.25, 2.75]), {
        box: [1.25, 1.625, 2, 2.375, 2.75], outliers: []
    });
    assert.equal(summarizeBoxplot([]), null);
});

test('distribution calculations exclude missing and nonfinite values but preserve genuine zero', () => {
    const values = [null, NaN, Infinity, -Infinity, 0, 2, undefined];
    assert.deepEqual(interpolatedQuantiles(values, [0, 0.5, 1]), [0, 1, 2]);
    assert.deepEqual(summarizeBoxplot(values), { box: [0, 0.5, 1, 1.5, 2], outliers: [] });
    assert.equal(summarizeBoxplot([null, NaN, Infinity]), null);
});

test('native horizontal boxplots preserve group order, empty rows and duplicate labels', () => {
    const groups = [
        { label: 'A', data: [6, 2, 0, -4, 2, 0, 6, 0, 2, -4] },
        { label: 'Empty', data: [] },
        { label: 'A', data: [0] }
    ];
    const specification = createBoxplotSpecification(groups, { unit: 'W' },
        { median: 'Median', quartiles: 'Quartiles', outliers: 'Outliers' });
    const options = buildChartOptions(specification);
    assert.equal(options.yAxis.type, 'category');
    assert.equal(options.yAxis.inverse, true);
    assert.equal(options.xAxis.position, 'top');
    assert.equal(options.xAxis.axisLine.show, true);
    assert.equal(options.xAxis.axisTick.show, true);
    assert.equal(options.xAxis.axisLabel.hideOverlap, true);
    assert.equal(options.yAxis.axisTick.alignWithLabel, true);
    assert.deepEqual(options.yAxis.data, ['0', '1', '2']);
    assert.equal(options.yAxis.axisLabel.formatter('1'), 'Empty');
    assert.equal(options.yAxis.axisLabel.formatter('2'), 'A');
    assert.deepEqual(options.series[0].data, [[0, 0, 0, 1, 2, 2], [2, 0, 0, 0, 0, 0]]);
    assert.deepEqual(options.series[1].data, [[-4, 0], [-4, 0], [6, 0], [6, 0]]);
    assert.ok(options.xAxis.min < -4);
    assert.ok(options.xAxis.max > 6);
    assert.equal(options.series[0].itemStyle.color, 'zone-2');
    assert.equal(options.series[0].itemStyle.borderColor, 'base-content');
    assert.equal(options.series[0].emphasis.itemStyle.color, 'zone-3');
    assert.equal(options.series[0].emphasis.itemStyle.borderWidth, 1);
    assert.equal(options.series[0].emphasis.itemStyle.shadowBlur, 0);
    assert.equal(options.series[1].symbol, 'emptyCircle');
    assert.equal(options.series[0].tooltip.formatter({ value: options.series[0].data[0] }),
        'A\nMedian: 1 W\nQuartiles: 0 W – 2 W');
    assert.equal(options.tooltip.renderMode, 'richText');
    assert.equal(createBoxplotSpecification([{ label: 'Empty', data: [] }], {}, {}), null);
    assert.equal(createBoxplotSpecification([], {}, {}), null);
    assert.throws(() => createBoxplotSpecification({}, {}, {}), TypeError);
});

test('boxplot axes follow measured values, include outliers and keep constant groups visible', () => {
    const labels = { median: 'Median', quartiles: 'Quartiles', outliers: 'Outliers' };
    const options = buildChartOptions(createBoxplotSpecification([
        { label: 'June', data: [6, 6, 7, 7, 8, 8, 24] },
        { label: 'Empty', data: [] }
    ], { unit: 'km/h' }, labels));
    assert.ok(options.xAxis.min > 0);
    assert.ok(options.xAxis.min < 6);
    assert.ok(options.xAxis.max > 24);
    assert.deepEqual(options.series[1].data, [[24, 0]]);
    assert.equal(options.xAxis.axisLabel.formatter(8), '8 km/h');

    for (const value of [0, 68, -5]) {
        const constant = buildChartOptions(createBoxplotSpecification([
            { label: 'Constant', data: [value, value] }
        ], {}, labels));
        assert.ok(Number.isFinite(constant.xAxis.min) && constant.xAxis.min < value);
        assert.ok(Number.isFinite(constant.xAxis.max) && constant.xAxis.max > value);
        assert.deepEqual(constant.series[0].data, [[0, value, value, value, value, value]]);
    }
});

test('formats already converted statistical pace without changing units or wrapping at an hour', () => {
    assert.equal(formatChartValue(299.8, { kind: 'pace-seconds', unit: 'min/km' }), '5:00 min/km');
    assert.equal(formatChartValue(3601, { kind: 'pace-seconds', unit: 'min/mi' }), '60:01 min/mi');
    assert.equal(formatChartValue(1.25, { decimals: 1, unit: 'h' }), '1.3 h');
});

const trendLabels = { measurements: 'Activities', trend: 'Trend', median: 'Median' };

test('trend analysis fits a fourth-degree polynomial with real epoch timestamps', () => {
    const start = 1767225600;
    const day = 86400;
    const polynomial = x => 20 + 2 * x - 3 * x ** 2 + x ** 3 + 4 * x ** 4;
    const values = Object.fromEntries(Array.from({ length: 9 }, (_, i) =>
        [start + day * i, polynomial((i - 4) / 4)]));
    const before = JSON.stringify(values);
    const range = { from: start - day, to: start + 9 * day };
    const specification = createTrendSpecification(values, range, { unit: 'W' }, trendLabels);
    assert.equal(specification.series[0].data.length, 9);
    const curve = specification.series[1].data;
    assert.equal(curve.length, 201);
    assert.equal(curve[0][0], range.from * 1000);
    assert.equal(curve.at(-1)[0], range.to * 1000);
    for (const [time, value] of curve) {
        const x = (time / 1000 - start - 4 * day) / (4 * day);
        assert.ok(Math.abs(value - polynomial(x)) < 1e-8);
    }
    assert.equal(JSON.stringify(values), before);
});

test('trend analysis preserves selected UTC range, measurement tooltip and quantile markers', () => {
    const range = { from: 0, to: 86400 };
    const specification = createTrendSpecification({ 20: 30, 0: 0, 10: 10, 30: 20, 40: null, 50: Infinity, 90000: 100 },
        range, { unit: 'W' }, trendLabels);
    assert.deepEqual(specification.series[0].data, [[0, 0], [10000, 10], [20000, 30], [30000, 20]]);
    assert.equal(specification.series.length, 1);
    const options = buildChartOptions(specification);
    assert.equal(options.useUTC, true);
    assert.equal(options.xAxis.min, 0);
    assert.equal(options.xAxis.max, 86400000);
    assert.equal(options.xAxis.axisLabel.formatter(0), '01.01.1970');
    assert.equal(options.tooltip.trigger, 'item');
    assert.equal(options.tooltip.formatter({ value: [0, 0] }), '01.01.1970: 0 W');
    assert.deepEqual(options.series[0].markLine.data.map(line => line.yAxis), [3.0000000000000004, 15, 27]);
    assert.equal(options.series[0].markLine.data[1].label.formatter(), 'Median\n15 W');
    assert.ok(options.yAxis[0].min < 0 && options.yAxis[0].max > 30);
});

test('trend analysis handles empty, constant, undersampled and singular data without invalid chart values', () => {
    const range = { from: 0, to: 60 };
    assert.equal(createTrendSpecification({}, range, {}, trendLabels), null);
    assert.equal(createTrendSpecification({ 0: null, 1: Infinity }, range, {}, trendLabels), null);
    const singleton = createTrendSpecification({ 0: 0 }, range, {}, trendLabels);
    assert.equal(singleton.series.length, 1);
    assert.ok(singleton.yAxes[0].min < 0 && singleton.yAxes[0].max > 0);
    const values = { 0: 7, 1: 7, 2: 7, 3: 7, 4: 7 };
    const constant = createTrendSpecification(values, range, {}, trendLabels);
    assert.ok(constant.series[1].data.every(point => Math.abs(point[1] - 7) < 1e-6));
    const overflowing = createTrendSpecification({ 0: 1e308, 1: 1e308, 2: 1e308, 3: 1e308, 4: 1e308 }, range, {}, trendLabels);
    assert.equal(overflowing.series.length, 1);
    assert.throws(() => createTrendSpecification(values, { from: 60, to: 0 }, {}, trendLabels), RangeError);
});

test('best result annotation places labels toward the plot center and away from the top edge', () => {
    assert.deepEqual(bestResultAnnotationLayout(100, 40, 800), {
        dx: 0.1, dy: 30, anchor: 'start', textX: 4.1, titleY: 42, labelY: 56
    });
    assert.deepEqual(bestResultAnnotationLayout(600, 160, 800), {
        dx: -0.1, dy: -30, anchor: 'end', textX: -4.1, titleY: -46, labelY: -32
    });
    assert.equal(bestResultAnnotationLayout(400, 65, 800).anchor, 'end');
    assert.equal(bestResultAnnotationLayout(400, 65, 800).dy, -30);
});

test('D3 plot configuration is independent for each plot', () => {
    const first = createD3Plot({}, []);
    const second = createD3Plot({}, []);
    assert.deepEqual(first.size(), [690, 200]);
    assert.equal(first.margin({ left: 70 }), first);
    assert.equal(first.size(800, 400), first);
    assert.deepEqual(first.size(), [720, 400]);
    assert.equal(first.width(500), first);
    assert.equal(first.height(300), first);
    assert.deepEqual(first.size(), [420, 300]);
    assert.deepEqual(second.size(), [690, 200]);
    assert.equal(second.margin().left, 50);
});

test('climb scoring preserves rightmost indices for repeated distances and all score variants', () => {
    const profile = [[0, 100], [0, 100], [0.25, 125], [0.5, 150], [1, 200], [1, 200]];
    const score = calculateClimbScore(profile);
    assert.deepEqual(score.reducedProfile, [[0, 100], [1, 200]]);
    assert.equal(score.percentageFlat, 0);
    assert.equal(score.percentageHilly, 100);
    assert.equal(score.gradientHistogram[10], 1);
    assert.deepEqual(score.climbs, [{
        indexStart: 1, indexEnd: 5, reducedStartIndex: 0, distanceStart: 0,
        elevation: 100, altitudeTop: 200, distance: 1, gradient: 10, category: '4',
        scoreFietsSum: 1, scoreFiets: 1, scoreCbb: 31, scoreSalite: 100, scoreCodifava: 5
    }]);
    assert.equal(score.totalScore.sum, 0);
    assert.equal(score.totalScore.weightedSum, 2 * Math.log2(1.1));
    assert.equal(score.totalScore.weightedSumClimbs, 2 * Math.log2(2.5));
});

test('climb scoring distinguishes flat, ascending and descending distances', () => {
    const score = calculateClimbScore([[0, 100], [0.5, 150], [1, 100], [1.5, 100]]);
    assert.equal(score.climbs.length, 1);
    assert.equal(score.climbs[0].indexStart, 0);
    assert.equal(score.climbs[0].indexEnd, 1);
    assert.equal(score.climbs[0].scoreFietsSum, 0.5);
    assert.equal(score.climbs[0].category, '4');
    assert.equal(score.gradientHistogram[10], 0.5);
    assert.equal(score.gradientHistogram[-10], 0.5);
    assert.equal(score.gradientHistogram[0], 0.5);
    assert.equal(score.percentageFlat, 100 / 3);
    assert.equal(score.percentageHilly, 200 / 3);

    const flat = calculateClimbScore([[0, 100], [0.5, 100], [1, 100]]);
    assert.deepEqual(flat.climbs, []);
    assert.equal(flat.percentageFlat, 100);
    assert.equal(flat.percentageHilly, 0);
    assert.deepEqual(flat.totalScore, { sum: 0, weightedSum: 0, weightedSumClimbs: 0 });
});

test('climb profile keeps trimmed samples and durations aligned with the scoring indices', () => {
    const stream = { distance: [0, 0.1, 0.2, 0.3, 0.4], elevation: [0.1, 0.11, 0.12, 0.14, 0.15], time: [0, 10, 25, 50, 90] };
    const profile = prepareClimbProfile(stream, value => value, value => value * 1000);
    assert.deepEqual(profile.raw, [[0.1, 110], [0.2, 120], [0.3, 140]]);
    assert.deepEqual(profile.display, profile.raw);
    assert.equal(climbDuration(profile.times, { indexStart: 0, indexEnd: 2 }), 40);
    assert.equal(climbDuration(profile.times, { indexStart: 0, indexEnd: 0 }), null);
    assert.equal(climbDuration(profile.times, { indexStart: 0, indexEnd: 10 }), null);
    assert.throws(() => prepareClimbProfile({ ...stream, time: [] }, Number, Number), TypeError);
    assert.throws(() => prepareClimbProfile({ ...stream, distance: [0, 0.3, 0.2, 0.4, 0.5] }, Number, Number), RangeError);
});

test('climb segment gradients and color weights are independent of display units', () => {
    const raw = [[0, 100], [0.125, 110], [0.25, 135], [0.375, 130]];
    const imperial = raw.map(([distance, elevation]) => [distance * 0.621371192, elevation * 3.28084]);
    const metricSegments = climbProfileSegments(raw, raw);
    const imperialSegments = climbProfileSegments(raw, imperial);
    assert.deepEqual(metricSegments.map(segment => segment.grade), [8, 20, -4]);
    assert.deepEqual(metricSegments.map(segment => segment.alpha), [0.5, 1, 0.1]);
    assert.deepEqual(imperialSegments.map(segment => [segment.grade, segment.alpha, segment.showLabel]),
        metricSegments.map(segment => [segment.grade, segment.alpha, segment.showLabel]));
    assert.deepEqual(imperialSegments[1].points, imperial.slice(1, 3));
    assert.deepEqual(climbProfileSegments([[0, 100], [0, 110]], [[0, 100], [0, 110]]), []);
});

test('declarative climb units convert base measurements without executing source code', () => {
    const units = createClimbUnitSystem({
        distance: { kind: 'number', unit: 'mi', conversion: 'factor', multiplier: 0.621371192 },
        elevation: { kind: 'number', unit: 'ft', conversion: 'factor', multiplier: 3280.84 },
        pace: { kind: 'number', unit: 'km/h', decimals: 1, conversion: 'dividend', multiplier: 3600 }
    });
    assert.equal(units.formatter.distance(units.transformer.distance(1)), '0.62 mi');
    assert.equal(units.formatter.elevation(units.transformer.elevation(0.1)), '328.08 ft');
    assert.equal(units.formatter.pace(units.transformer.pace(300)), '12.0 km/h');
    assert.equal(units.transformer.pace(0), 0);
    assert.throws(() => convertClimbUnit(1, { conversion: 'eval', multiplier: 1 }), RangeError);
    assert.throws(() => convertClimbUnit(1, { conversion: 'factor', multiplier: 0 }), RangeError);
    assert.throws(() => convertClimbUnit(NaN, { conversion: 'factor', multiplier: 1 }), RangeError);
});

test('climb initializer mounts each declarative element once and handles newly inserted elements', async () => {
    const data = { distance: [0, 1], time: [0, 60], elevation: [100, 200], units: {
        distance: { conversion: 'factor', multiplier: 1 },
        elevation: { conversion: 'factor', multiplier: 1000 },
        pace: { conversion: 'factor', multiplier: 1 }
    }, error_message: 'Error' };
    const element = () => ({ getAttribute: () => JSON.stringify(data) });
    const first = element();
    const elements = [first];
    const calls = [];
    const initialize = createClimbScoreInitializer({
        root: { querySelectorAll: () => elements },
        render: (...args) => calls.push(args)
    });
    await initialize();
    await initialize();
    const second = element();
    elements.push(second);
    await initialize();
    assert.equal(calls.length, 2);
    assert.deepEqual(calls[0][0], { distance: [0, 1], time: [0, 60], elevation: [0.1, 0.2] });
    assert.deepEqual(calls[0][1], data.units);
    assert.equal(calls[0][3], first);
    assert.equal(calls[1][3], second);
});

const raceOptions = { sportId: 1, mainDistances: [0.4, 5, 10], ageStandardTimes: [60, 1200, 2500],
    ageStandardVO2max: [99, 50, null], ageStandardLabel: 'Age standard' };
const raceResult = (distance, duration, extra = {}) => ({
    sport_id: 1, date: '2025-01-01T10:00:00Z', distance, duration,
    age_grade: 0.75, vo2max_by_time: 42, name: 'Race', ...extra
});

test('race preparation excludes fun races, other sports and invalid log coordinates, retaining official PB ties', () => {
    const races = prepareRaceResults([
        raceResult(5, 1300), raceResult(5, 1200), raceResult(5, 1200),
        raceResult(4.999, 1100), raceResult(0.4, 60), raceResult(0, 100),
        raceResult(5, 0), raceResult(10, null), raceResult(5, 1000, { is_fun: true }),
        raceResult(5, 1000, { sport_id: 2 })
    ], 1, raceOptions.mainDistances);
    assert.deepEqual(races.map(race => race.distance), [0.4, 4.999, 5, 5, 5]);
    assert.deepEqual(races.map(race => race.isPb), [true, false, true, true, false]);
    assert.equal(races[2].pace, 240);
    assert.equal(bestRacePerDistance(races)[1].duration, 1100);
    assert.equal(closestRaceDistance(4.8, [0.4, 5, 10]), 5);
    assert.equal(closestRaceDistance(1, []), undefined);
});

test('race modes respect missing age grades, minimum VO2max distance, official standards and PB filter', () => {
    const standards = prepareAgeStandards(raceOptions);
    const races = prepareRaceResults([
        raceResult(0.4, 60), raceResult(5, 1200, { age_grade: null }),
        raceResult(5, 1300), raceResult(7, 1800), raceResult(10, 2500)
    ], 1, raceOptions.mainDistances);
    assert.equal(standards.length, 3);
    assert.ok(Number.isNaN(standards[0].vo2maxByTime));
    assert.deepEqual(filterRaceResults(races, 'agegrade', true, true, standards).map(race => race.distance), [0.4, 10]);
    assert.deepEqual(filterRaceResults(races, 'vo2max', false, true, standards).map(race => race.distance), [5, 5]);
    assert.deepEqual(filterRaceResults(races, 'vo2max', false, false, standards).map(race => race.distance), [5, 5, 7, 10]);
    assert.equal(filterRaceResults(races, 'pace', false, true, standards).length, 5);
});

test('race initialization ignores a pending request after removal and mounts each replacement once', async () => {
    const element = () => ({ isConnected: true, getAttribute: () => JSON.stringify({ url: '/races' }) });
    const first = element();
    const second = element();
    let elements = [first];
    const requests = [];
    const rendered = [];
    const initialize = createRacePerformanceInitializer({
        root: { querySelectorAll: () => elements },
        request: (url, options) => new Promise(resolve => requests.push({ ...options, resolve })),
        render: element => rendered.push(element)
    });
    const original = initialize();
    await initialize();
    assert.equal(requests.length, 1);
    first.isConnected = false;
    elements = [second];
    const replacement = initialize();
    assert.equal(requests[0].signal.aborted, true);
    for (const request of requests) {
        request.resolve({ ok: true, json: async () => [] });
    }
    await Promise.all([original, replacement]);
    assert.deepEqual(rendered, [second]);
});

function deferredRenderer() {
    let resolve;
    let reject;
    const promise = new Promise((ok, fail) => {
        resolve = ok;
        reject = fail;
    });
    return { promise, resolve, reject };
}

function lifecycleFixture(t) {
    const elements = [];
    const errors = [];
    const globals = { document: { querySelectorAll: () => elements } };
    for (const [key, value] of Object.entries(globals)) {
        const original = Object.getOwnPropertyDescriptor(globalThis, key);
        Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
        t.after(() => {
            if (original) {
                Object.defineProperty(globalThis, key, original);
            } else {
                delete globalThis[key];
            }
        });
    }
    t.mock.method(console, 'error', error => errors.push(error));
    return { elements, errors };
}

function lifecycleElement(attribute, data, errorMessage) {
    const children = [];
    const removedClasses = [];
    const plot = {
        ownerDocument: { createElement: tagName => ({ tagName }) },
        classList: { remove: name => removedClasses.push(name) },
        replaceChildren: (...nodes) => children.splice(0, children.length, ...nodes)
    };
    return {
        isConnected: true,
        getAttribute: name => name === attribute ? JSON.stringify(data) : errorMessage,
        querySelector: () => plot,
        children,
        removedClasses
    };
}

test('climb lifecycle defers its renderer, ignores removed elements and reports rejected imports', async t => {
    const { elements, errors } = lifecycleFixture(t);
    const imports = [];
    const rendered = [];
    const initialize = registerClimbScoreLifecycle({
        loadRenderer: () => {
            const pending = deferredRenderer();
            imports.push(pending);
            return pending.promise;
        }
    });
    assert.equal(typeof initialize, 'function');
    assert.equal(imports.length, 0);

    const data = {
        distance: [0, 1], time: [0, 60], elevation: [100, 200],
        units: {
            distance: { conversion: 'factor', multiplier: 1 },
            elevation: { conversion: 'factor', multiplier: 1000 },
            pace: { conversion: 'factor', multiplier: 1 }
        },
        error_message: 'Insufficient data'
    };
    const element = () => lifecycleElement('data-runalyze-climb-score', data, 'Climb chart unavailable');
    const first = element();
    const second = element();
    elements.push(first, second);
    const pending = initialize();
    await initialize();
    assert.equal(imports.length, 2);
    first.isConnected = false;
    elements.shift();
    const renderer = { renderClimbScore: (...args) => rendered.push(args) };
    imports[0].resolve(renderer);
    imports[1].resolve(renderer);
    await pending;
    assert.equal(rendered.length, 1);
    assert.equal(rendered[0][3], second);
    assert.deepEqual(rendered[0][0].elevation, [0.1, 0.2]);

    const failing = element();
    elements.push(failing);
    const failure = initialize();
    const error = new Error('Climb renderer import failed');
    imports[2].reject(error);
    await failure;
    assert.deepEqual(failing.children, [{ tagName: 'p', className: 'text', textContent: 'Climb chart unavailable' }]);
    assert.deepEqual(failing.removedClasses, ['loading']);
    assert.deepEqual(errors, [error]);
    await initialize();
    assert.equal(imports.length, 3);
});

test('race lifecycle aborts a pending renderer after removal and handles import failures', async t => {
    const { elements, errors } = lifecycleFixture(t);
    const requests = [];
    const imports = [];
    const rendered = [];
    let importStarted = deferredRenderer();
    t.mock.method(globalThis, 'fetch', async (url, { signal }) => {
        requests.push({ url, signal });
        return { ok: true, json: async () => [{ distance: 5 }] };
    });
    const initialize = registerRacePerformanceLifecycle({
        loadRenderer: () => {
            const pending = deferredRenderer();
            imports.push(pending);
            importStarted.resolve();
            return pending.promise;
        }
    });
    assert.equal(typeof initialize, 'function');
    assert.equal(imports.length, 0);
    assert.equal(requests.length, 0);

    const element = () => lifecycleElement('data-runalyze-race-performance', { url: '/races' }, 'Race chart unavailable');
    const first = element();
    elements.push(first);
    const original = initialize();
    await importStarted.promise;
    await initialize();
    assert.equal(imports.length, 1);
    assert.equal(requests.length, 1);
    first.isConnected = false;
    elements.pop();
    await initialize();
    assert.equal(requests[0].signal.aborted, true);
    imports[0].resolve({ renderRacePerformance: (...args) => rendered.push(args) });
    await original;
    assert.deepEqual(rendered, []);
    assert.deepEqual(errors, []);

    const second = element();
    elements.push(second);
    importStarted = deferredRenderer();
    const replacement = initialize();
    await importStarted.promise;
    imports[1].resolve({ renderRacePerformance: (...args) => rendered.push(args) });
    await replacement;
    assert.deepEqual(rendered, [[second, [{ distance: 5 }], { url: '/races' }]]);
    assert.equal(requests[1].signal.aborted, false);

    const failing = element();
    elements.push(failing);
    importStarted = deferredRenderer();
    const failure = initialize();
    await importStarted.promise;
    const error = new Error('Race renderer import failed');
    imports[2].reject(error);
    await failure;
    assert.deepEqual(failing.children, [{ tagName: 'p', className: 'text', textContent: 'Race chart unavailable' }]);
    assert.deepEqual(failing.removedClasses, ['loading']);
    assert.deepEqual(errors, [error]);
    await initialize();
    assert.equal(imports.length, 3);
    assert.equal(requests.length, 3);
});
