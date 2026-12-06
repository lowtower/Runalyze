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

export function buildBoxplotOptions(specification, formatChartValue) {
    const { rows, formatter, labels } = specification;
    const boxes = [];
    const outliers = [];
    rows.forEach(({ summary }, index) => {
        if (summary === null) {
            return;
        }
        boxes.push([index, ...summary.box]);
        for (const value of summary.outliers) {
            outliers.push([value, index]);
        }
    });
    const format = value => formatChartValue(value, formatter);
    return {
        animation: false,
        grid: { left: 8, right: 24, top: 28, bottom: 8, containLabel: true },
        xAxis: {
            type: 'value', position: 'top', scale: true,
            axisLabel: { fontSize: 10, formatter: format },
            splitLine: { show: false }
        },
        yAxis: {
            type: 'category', inverse: true, data: rows.map((row, index) => String(index)),
            axisLabel: {
                fontSize: 10, width: 110, overflow: 'truncate', interval: 0,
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
                itemStyle: { color: '#dce6ef', borderColor: '#555' },
                tooltip: {
                    formatter: ({ value }) => [
                        rows[value[0]].label,
                        labels.median + ': ' + format(value[3]),
                        labels.quartiles + ': ' + format(value[2]) + ' – ' + format(value[4])
                    ].join('\n')
                }
            },
            {
                type: 'scatter', name: labels.outliers, data: outliers, symbolSize: 4,
                itemStyle: { color: '#555' },
                tooltip: { formatter: ({ value }) => rows[value[1]].label + '\n' + format(value[0]) }
            }
        ]
    };
}
