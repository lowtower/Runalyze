import { PolynomialRegression } from 'ml-regression-polynomial';
import { interpolatedQuantiles } from './distribution.mjs';

export function polynomialTrend(points, from, to) {
    if (new Set(points.map(point => point[0])).size < 5) {
        return [];
    }
    const first = points[0][0];
    const last = points[points.length - 1][0];
    const center = first + (last - first) / 2;
    const scale = (last - first) / 2;
    // Keep the fourth-degree least-squares fit, but avoid large epoch powers.
    const normalized = points.map(([time, value]) => [(time - center) / scale, value]);
    const { coefficients } = new PolynomialRegression(normalized.map(point => point[0]), normalized.map(point => point[1]), 4);
    if (coefficients.length !== 5 || !coefficients.every(Number.isFinite)) {
        return [];
    }

    const result = Array.from({ length: 201 }, (_, index) => {
        const time = index === 200 ? to : from + (to - from) * index / 200;
        const x = (time - center) / scale;
        const value = coefficients.reduceRight((sum, coefficient) => sum * x + coefficient, 0);
        return [time, value];
    });
    return result.every(point => Number.isFinite(point[1])) ? result : [];
}

export function createTrendSpecification(values, range, formatter, labels) {
    if (values === null || typeof values !== 'object') {
        throw new TypeError('Trend analysis requires timestamped measurements');
    }
    const from = range?.from * 1000;
    const to = range?.to * 1000;
    if (!Number.isFinite(from) || !Number.isFinite(to) || from >= to) {
        throw new RangeError('Invalid trend analysis date range');
    }
    const points = Object.entries(values)
        .map(([time, value]) => [Number(time) * 1000, value])
        .filter(([time, value]) => Number.isSafeInteger(time) && time >= from && time <= to && Number.isFinite(value))
        .sort((a, b) => a[0] - b[0]);
    if (points.length === 0) {
        return null;
    }

    const measurements = points.map(point => point[1]);
    const quantiles = interpolatedQuantiles(measurements, [0.1, 0.5, 0.9]);
    const min = measurements.reduce((lowest, value) => Math.min(lowest, value), Infinity);
    const max = measurements.reduce((highest, value) => Math.max(highest, value), -Infinity);
    const padding = min === max ? Math.max(1, Math.abs(min) * 0.05) : (max - min) * 0.05;
    const curve = polynomialTrend(points, from, to);
    return {
        kind: 'trend',
        xAxis: {
            type: 'time', min: from, max: to,
            formatter: { kind: 'date', locale: 'de-DE', timeZone: 'UTC' }
        },
        yAxes: [{ formatter, min: min - padding, max: max + padding }],
        showLegend: false,
        series: [
            {
                name: labels.measurements, type: 'scatter', symbolSize: 6,
                color: 'chart-1', data: points,
                markings: quantiles.map((value, index) => ({
                    axis: 'y', from: value, color: index === 1 ? 'muted' : 'outline'
                }))
            },
            ...(curve.length === 0 ? [] : [{
                name: labels.trend, type: 'line', color: 'chart-2', data: curve
            }])
        ],
        median: labels.median
    };
}

export function buildTrendOptions(specification, buildChartOptions, formatChartValue, colorOf = color => color) {
    const { kind, ...base } = specification;
    const options = buildChartOptions(base);
    options.useUTC = true;
    options.grid = { left: 8, right: 100, top: 8, bottom: 8, containLabel: true };
    options.xAxis.splitNumber = 6;
    options.xAxis.splitLine = { show: true, lineStyle: { color: colorOf('base-300') } };
    options.tooltip = {
        trigger: 'item', renderMode: 'richText',
        formatter: ({ value }) => formatChartValue(value[0], base.xAxis.formatter)
            + ': ' + formatChartValue(value[1], base.yAxes[0].formatter)
    };
    const scatter = options.series[0];
    scatter.z = 3;
    const median = scatter.markLine.data[1];
    median.label = {
        show: true, position: 'end',
        formatter: () => specification.median + '\n' + formatChartValue(median.yAxis, base.yAxes[0].formatter)
    };
    if (options.series.length > 1) {
        const line = options.series[1];
        line.z = 1;
        line.silent = true;
        line.lineStyle = { color: colorOf('chart-2'), width: 3 };
        line.tooltip = { show: false };
    }
    return options;
}
