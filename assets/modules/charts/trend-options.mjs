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
