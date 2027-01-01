import { secondsToString } from '../common.mjs';
import { buildBoxplotOptions } from './boxplot.mjs';
import { buildTrendOptions } from './trend-options.mjs';

export function formatChartValue(value, formatter = {}) {
    if (value === null || !Number.isFinite(value)) {
        return '-';
    }

    const { kind = 'number', decimals, factor = 1, unit = '' } = formatter;
    let text;

    switch (kind) {
        case 'number': {
            const converted = value * factor;
            text = decimals === undefined ? String(Math.round(converted * 100) / 100) : converted.toFixed(decimals);
            if (formatter.trimTrailingZeros === true) {
                text = String(Number(text));
            }
            break;
        }
        case 'pace-seconds': {
            const seconds = Math.round(value * factor);
            text = (seconds < 0 ? '-' : '') + Math.floor(Math.abs(seconds) / 60) + ':'
                + String(Math.abs(seconds) % 60).padStart(2, '0');
            break;
        }
        case 'duration':
            text = secondsToString(value * factor / 1000, true);
            break;
        case 'month-short':
            text = new Intl.DateTimeFormat(formatter.locale, {
                month: 'short', timeZone: formatter.timeZone
            }).format(new Date(value));
            break;
        case 'month-year':
            text = new Intl.DateTimeFormat(formatter.locale, {
                year: '2-digit', month: '2-digit', timeZone: formatter.timeZone
            }).format(new Date(value));
            break;
        case 'day-month':
            text = new Intl.DateTimeFormat(formatter.locale, {
                month: '2-digit', day: '2-digit', timeZone: formatter.timeZone
            }).format(new Date(value));
            break;
        case 'date':
            text = new Intl.DateTimeFormat(formatter.locale, {
                year: 'numeric', month: '2-digit', day: '2-digit',
                timeZone: formatter.timeZone
            }).format(new Date(value));
            break;
        default:
            throw new RangeError('Unsupported chart formatter: ' + kind);
    }

    return unit === '' ? text : text + ' ' + unit;
}

export function transformChartValue(value, transform = 'identity') {
    if (value === null) {
        return null;
    }

    if (!Number.isFinite(value)) {
        throw new TypeError('Chart values must be finite numbers or null');
    }

    switch (transform) {
        case 'identity':
            return value;
        case 'reciprocal':
            return value > 0 ? 1 / value : null;
        default:
            throw new RangeError('Unsupported chart transform: ' + transform);
    }
}

function axisOptions(axis) {
    const { type = 'value', transform = 'identity', formatter, min, max } = axis;

    if (!['value', 'time', 'category'].includes(type)) {
        throw new RangeError('Unsupported chart axis type: ' + type);
    }

    if (!['identity', 'reciprocal'].includes(transform)) {
        throw new RangeError('Unsupported chart transform: ' + transform);
    }

    if (transform !== 'identity' && (type !== 'value' || axis.inverse)) {
        throw new RangeError('Transformed axes require a non-inverted value axis');
    }

    if (type === 'category') {
        if (!Array.isArray(axis.categories) || !axis.categories.every(label => typeof label === 'string')) {
            throw new TypeError('Category axes require a list of labels');
        }
        return { type, data: axis.categories.slice(), axisLabel: { fontSize: 11 }, show: axis.show !== false };
    }

    const lower = transformChartValue(transform === 'reciprocal' ? max ?? null : min ?? null, transform);
    const upper = transformChartValue(transform === 'reciprocal' ? min ?? null : max ?? null, transform);

    const ticks = axis.ticks === undefined ? undefined : axis.ticks
        .map(value => transformChartValue(value, transform))
        .filter(value => value !== null && (lower === null || value >= lower) && (upper === null || value <= upper))
        .sort((a, b) => a - b);

    return {
        type,
        scale: true,
        ...(axis.name === undefined ? {} : { name: axis.name, nameLocation: 'middle', nameGap: 25 }),
        ...(lower === null ? {} : { min: lower }),
        ...(upper === null ? {} : { max: upper }),
        ...(axis.endsWithData === true ? { max: 'dataMax' } : {}),
        ...(axis.position === undefined ? {} : { position: axis.position }),
        ...(axis.offset === undefined ? {} : { offset: axis.offset }),
        ...(axis.minInterval === undefined ? {} : { minInterval: axis.minInterval }),
        ...(axis.interval === undefined ? {} : { interval: axis.interval }),
        ...(axis.splitNumber === undefined ? {} : { splitNumber: axis.splitNumber }),
        ...(axis.alignTicks === true ? { alignTicks: true } : {}),
        inverse: axis.inverse === true,
        show: axis.show !== false,
        ...(axis.axisLine === true ? { axisLine: { show: true, onZero: false } } : {}),
        ...(axis.splitLine === undefined ? {} : { splitLine: { show: axis.splitLine } }),
        ...(ticks === undefined ? {} : { axisTick: { show: true, customValues: ticks }, splitLine: { show: false } }),
        axisLabel: {
            fontSize: 11,
            ...(type === 'time' || axis.endsWithData === true ? { hideOverlap: true } : {}),
            ...(ticks === undefined ? {} : { customValues: ticks, hideOverlap: true }),
            formatter: value => formatChartValue(transformChartValue(value, transform), formatter)
        }
    };
}

function nearestChartValue(points, coordinate) {
    // Activity series are sorted by their original time or distance coordinate.
    let low = 0;
    let high = points.length;
    while (low < high) {
        const middle = Math.floor((low + high) / 2);
        if (points[middle][0] <= coordinate) {
            low = middle + 1;
        } else {
            high = middle;
        }
    }

    const before = points[low - 1];
    const after = points[low];
    if (!before) {
        return after?.[1] ?? null;
    }
    return after && after[0] - coordinate <= coordinate - before[0] ? after[1] : before[1];
}

function activityLineTooltip({ xAxis, yAxes, series }) {
    return params => {
        const coordinate = params[0]?.axisValue;
        if (!Number.isFinite(coordinate)) {
            return '';
        }

        const lines = [xAxis.tooltipLabel + ': ' + formatChartValue(coordinate, xAxis.formatter)];
        for (const item of series) {
            if (item.data.length === 0) {
                continue;
            }

            const axis = yAxes[item.axis ?? 0];
            const value = nearestChartValue(item.data, coordinate);
            const formatted = formatChartValue(
                axis.transform === 'reciprocal' && value <= 0 ? null : value,
                axis.formatter
            );
            const text = axis.formatter?.kind === 'duration' && /^\d:\d{2}$/.test(formatted)
                ? '0' + formatted : formatted;
            lines.push(item.name + ': ' + text);
        }
        return lines.join('\n');
    };
}

// Theme colors of series without a color of their own, neighbors are easy to tell apart.
export const seriesColors = ['chart-1', 'chart-2', 'chart-3', 'chart-4', 'warning', 'outline'];

// Colors can be names of theme colors, colorOf returns their values.
export function buildChartOptions(specification, colorOf = color => color) {
    if (specification.kind === 'boxplot') {
        return buildBoxplotOptions(specification, formatChartValue, colorOf);
    }
    if (specification.kind === 'trend') {
        return buildTrendOptions(specification, base => buildChartOptions(base, colorOf), formatChartValue, colorOf);
    }

    const { xAxis, yAxes, series } = specification;

    if (!xAxis || xAxis.transform && xAxis.transform !== 'identity'
        || !Array.isArray(yAxes) || yAxes.length === 0 || !Array.isArray(series)) {
        throw new TypeError('A chart requires an untransformed x-axis, y-axes and series');
    }

    const names = new Set();
    const legendSeries = series.filter(item => item.auxiliary !== true);
    const useActivityTooltip = typeof xAxis.tooltipLabel === 'string'
        && xAxis.show !== false && (xAxis.type === undefined || xAxis.type === 'value')
        && series.every(item => (item.type ?? 'line') === 'line');
    const allowSelection = specification.selection === true && specification.zoom !== true
        && xAxis.type !== 'category' && series.some(item => item.type !== 'bar');

    const result = series.map(item => {
        const { name, type = 'line', axis = 0, data } = item;
        const seriesColor = item.color === undefined ? undefined : colorOf(item.color);
        if (typeof name !== 'string' || name === '' || names.has(name)
            || !['line', 'scatter', 'bar'].includes(type)
            || !Number.isInteger(axis) || !yAxes[axis] || !Array.isArray(data)) {
            throw new TypeError('Invalid chart series');
        }
        names.add(name);

        const transform = yAxes[axis].transform ?? 'identity';
        const target = item.target === undefined ? null : transformChartValue(item.target, transform);
        const lines = [];
        const areas = [];
        if (target !== null) {
            lines.push({ yAxis: target });
            areas.push([{ yAxis: 0 }, { yAxis: target }]);
        }
        for (const marking of item.markings ?? []) {
            if (!['x', 'y'].includes(marking.axis)) {
                throw new RangeError('Unsupported marking axis');
            }
            const key = marking.axis + 'Axis';
            const convert = value => transformChartValue(value, marking.axis === 'y' ? transform : 'identity');
            const from = convert(marking.from);
            const to = marking.to === undefined ? from : convert(marking.to);
            if (from === null || to === null) {
                continue;
            }
            if (from === to) {
                lines.push({ [key]: from, lineStyle: { color: colorOf(marking.color ?? 'base-content') } });
            } else {
                areas.push([
                    { [key]: Math.min(from, to), itemStyle: {
                        color: colorOf(marking.color ?? 'outline'),
                        opacity: marking.opacity ?? 0.15
                    } },
                    { [key]: Math.max(from, to) }
                ]);
            }
        }

        const annotations = (item.annotations ?? []).map(annotation => {
            if (!Number.isFinite(annotation.x) || typeof annotation.text !== 'string') {
                throw new TypeError('Invalid chart annotation');
            }
            const y = transformChartValue(annotation.y, transform);
            if (y === null) {
                return null;
            }
            return {
                name: annotation.text,
                coord: [annotation.x, y],
                label: {
                    offset: [annotation.offsetX ?? 0, annotation.offsetY ?? 0],
                    ...(annotation.align === undefined ? {} : { align: annotation.align })
                }
            };
        }).filter(annotation => annotation !== null);

        return {
            name, type, yAxisIndex: axis,
            data: data.map(point => {
                if (!Array.isArray(point) || point.length !== 2 || !Number.isFinite(point[0])) {
                    throw new TypeError('Chart points must contain a numeric x-coordinate and a value');
                }
                if (xAxis.type === 'category' && (!Number.isInteger(point[0]) || point[0] < 0 || point[0] >= xAxis.categories.length)) {
                    throw new RangeError('Chart category index is out of range');
                }
                const value = [point[0], transformChartValue(point[1], transform)];
                if (type === 'bar' && point[0] > item.highlightUntil) {
                    return { value, itemStyle: { color: colorOf('zone-1') } };
                }
                if (type !== 'scatter' || point[1] === null || !item.pointColorThresholds?.length) {
                    return value;
                }
                const color = item.pointColorThresholds.find(threshold => point[1] > threshold.above)?.color
                    ?? item.pointColorFallback ?? item.color;
                return { value, itemStyle: { color: colorOf(color) } };
            }),
            ...(seriesColor === undefined ? {} : { itemStyle: { color: seriesColor } }),
            ...(item.symbolSize === undefined ? {} : { symbolSize: item.symbolSize }),
            ...(type !== 'bar' || item.barWidth === undefined ? {} : { barWidth: item.barWidth }),
            ...(item.z === undefined ? {} : { z: item.z }),
            ...(type === 'line' ? {
                showSymbol: item.showPoints === true || data.length === 1,
                connectNulls: false,
                ...(item.smooth === true ? { smooth: 0.3, smoothMonotone: 'x' } : {}),
                step: item.step === true ? 'end' : false,
                ...(item.dotted === true ? { lineStyle: { type: [0, 6], cap: 'round', width: 3 } } : {}),
                ...(item.fillOpacity === undefined ? {} : {
                    areaStyle: { opacity: item.fillOpacity },
                    emphasis: {
                        areaStyle: { color: 'inherit' },
                        ...(seriesColor === undefined ? {} : { lineStyle: { color: seriesColor } })
                    }
                })
            } : {}),
            ...(item.auxiliary === true ? {
                showSymbol: false,
                silent: true,
                lineStyle: { opacity: 0 },
                itemStyle: { opacity: 0, color: seriesColor },
                emphasis: { disabled: true }
            } : {}),
            ...(item.stack === undefined ? {} : { stack: item.stack }),
            ...(lines.length === 0 ? {} : {
                markLine: { silent: true, symbol: 'none', label: { show: false },
                    lineStyle: { color: colorOf('base-content'), type: 'solid' }, data: lines }
            }),
            ...(areas.length === 0 ? {} : {
                markArea: { silent: true, itemStyle: { color: 'rgba(255,255,255,0.2)' }, data: areas }
            }),
            ...(annotations.length === 0 ? {} : {
                markPoint: {
                    silent: true,
                    symbol: 'circle',
                    symbolSize: 1,
                    tooltip: { show: false },
                    label: {
                        show: true,
                        position: 'top',
                        color: colorOf('primary-content'),
                        backgroundColor: colorOf('primary'),
                        borderRadius: 8,
                        padding: [3, 7],
                        fontSize: 11,
                        formatter: params => params.name
                    },
                    data: annotations
                }
            }),
            tooltip: {
                valueFormatter: value => {
                    const measurement = Array.isArray(value) ? value[1] : value;
                    return formatChartValue(
                        transformChartValue(measurement === '-' || measurement === undefined ? null : measurement, transform),
                        yAxes[axis].formatter
                    );
                }
            }
        };
    });

    return {
        animation: false,
        color: seriesColors.map(colorOf),
        grid: { left: 8, right: 8, top: specification.showLegend === false || legendSeries.length <= 1 ? 8 : 26,
            bottom: xAxis.name === undefined ? 8 : 35, outerBoundsMode: 'same', outerBoundsContain: 'axisLabel' },
        xAxis: {
            ...axisOptions(xAxis),
            // Bars would move the start of a numeric axis away from the y-axis.
            ...(xAxis.containBars === false ? { containShape: false } : {}),
            ...(xAxis.type === 'value' && xAxis.formatter !== undefined ? {
                axisPointer: { label: { formatter: ({ value }) => formatChartValue(Number(value), xAxis.formatter) } }
            } : {})
        },
        yAxis: yAxes.map(axisOptions),
        series: result,
        legend: {
            show: specification.showLegend !== false && legendSeries.length > 1,
            type: 'scroll',
            orient: 'horizontal',
            top: 0,
            left: 8,
            right: 8,
            padding: 2,
            itemHeight: 10,
            pageIconSize: 10,
            pageTextStyle: { fontSize: 11 },
            textStyle: { fontSize: 11 },
            data: legendSeries.map(item => item.name),
            selected: Object.fromEntries(legendSeries.map(item => [item.name, item.visible !== false]))
        },
        tooltip: {
            trigger: 'axis', renderMode: 'richText', show: specification.crosshair !== false,
            axisPointer: { type: specification.crosshair === false ? 'none' : 'line' },
            ...(useActivityTooltip ? { formatter: activityLineTooltip(specification), textStyle: { fontSize: 11 } } : {})
        },
        ...(allowSelection ? {
            brush: { toolbox: [], xAxisIndex: 0, brushMode: 'single', brushType: false,
                removeOnClick: true, outOfBrush: { opacity: 1 }, inBrush: { opacity: 1 } }
        } : {}),
        ...(specification.zoom === true ? {
            dataZoom: [{ type: 'inside', xAxisIndex: 0, filterMode: 'none' }]
        } : {})
    };
}
