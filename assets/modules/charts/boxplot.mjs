import { summarizeBoxplot } from './distribution.mjs';

export function createBoxplotSpecification(groups, formatter, labels) {
    if (!Array.isArray(groups)) {
        throw new TypeError('Boxplots require a list of groups');
    }
    const rows = groups.map(group => {
        if (typeof group.label !== 'string' || !Array.isArray(group.data)) {
            throw new TypeError('Invalid boxplot group');
        }
        return { label: group.label, summary: summarizeBoxplot(group.data) };
    });
    if (!rows.some(row => row.summary !== null)) {
        return null;
    }
    return { kind: 'boxplot', rows, formatter, labels };
}

export function buildBoxplotOptions(specification, formatChartValue, colorOf = color => color) {
    const { rows, formatter, labels } = specification;
    const boxes = [];
    const outliers = [];
    let minimum = Infinity;
    let maximum = -Infinity;
    rows.forEach(({ summary }, index) => {
        if (summary === null) {
            return;
        }
        boxes.push([index, ...summary.box]);
        minimum = Math.min(minimum, summary.box[0]);
        maximum = Math.max(maximum, summary.box[4]);
        for (const value of summary.outliers) {
            outliers.push([value, index]);
            minimum = Math.min(minimum, value);
            maximum = Math.max(maximum, value);
        }
    });
    const format = value => formatChartValue(value, formatter);
    const padding = maximum > minimum
        ? (maximum - minimum) * 0.025
        : Math.max(Math.abs(minimum) * 0.05, 1);
    const axisColor = colorOf('outline');
    const labelColor = colorOf('muted');
    const boxColor = colorOf('zone-2');
    const hoverColor = colorOf('zone-3');
    const outlineColor = colorOf('base-content');

    return {
        animation: false,
        grid: { left: 8, right: 24, top: 18, bottom: 8, containLabel: true },
        xAxis: {
            type: 'value', position: 'top', scale: true,
            min: minimum - padding,
            max: maximum + padding,
            splitNumber: 8,
            axisLine: { show: true, lineStyle: { color: axisColor } },
            axisTick: { show: true, lineStyle: { color: axisColor } },
            axisLabel: { fontSize: 10, color: labelColor, hideOverlap: true, formatter: format },
            splitLine: { show: false }
        },
        yAxis: {
            type: 'category', inverse: true, data: rows.map((row, index) => String(index)),
            axisLine: { show: false },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: axisColor } },
            axisLabel: {
                fontSize: 10, color: labelColor, width: 110, overflow: 'truncate', interval: 0,
                formatter: index => rows[Number(index)]?.label ?? ''
            }
        },
        tooltip: { trigger: 'item', renderMode: 'richText' },
        series: [
            {
                type: 'boxplot', name: labels.quartiles, layout: 'horizontal',
                dimensions: ['group', 'low', 'q1', 'median', 'q3', 'high'],
                encode: { y: 0, x: [1, 2, 3, 4, 5] },
                data: boxes, boxWidth: [6, 20],
                itemStyle: { color: boxColor, borderColor: outlineColor, borderWidth: 1 },
                emphasis: {
                    itemStyle: { color: hoverColor, borderColor: outlineColor, borderWidth: 1, shadowBlur: 0 }
                },
                tooltip: {
                    formatter: ({ value }) => [
                        rows[value[0]].label,
                        labels.median + ': ' + format(value[3]),
                        labels.quartiles + ': ' + format(value[2]) + ' – ' + format(value[4])
                    ].join('\n')
                }
            },
            {
                type: 'scatter', name: labels.outliers, data: outliers, symbol: 'emptyCircle', symbolSize: 4,
                itemStyle: { color: outlineColor, borderWidth: 1, opacity: 1 },
                tooltip: { formatter: ({ value }) => rows[value[1]].label + '\n' + format(value[0]) }
            }
        ]
    };
}
