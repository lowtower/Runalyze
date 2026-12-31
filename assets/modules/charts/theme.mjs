/**
 * Returns the value of a theme color such as "base-100", see assets/styles/app.css. Other colors stay as they are.
 */
export function themeColor(element, color) {
    return element.ownerDocument.defaultView.getComputedStyle(element).getPropertyValue('--color-' + color).trim() || color;
}

export function chartTheme(element) {
    const text = themeColor(element, 'muted');
    const line = themeColor(element, 'outline');
    const splitLine = themeColor(element, 'base-300');
    const surface = themeColor(element, 'base-100');
    const content = themeColor(element, 'base-content');
    const axis = {
        axisLine: { lineStyle: { color: line } },
        axisTick: { lineStyle: { color: line } },
        axisLabel: { color: text },
        nameTextStyle: { color: text },
        splitLine: { lineStyle: { color: splitLine } }
    };

    return {
        textStyle: { fontFamily: element.ownerDocument.defaultView.getComputedStyle(element).fontFamily },
        valueAxis: axis,
        timeAxis: axis,
        categoryAxis: { ...axis, splitLine: { show: false } },
        legend: { textStyle: { color: content }, inactiveColor: line, pageIconColor: content, pageTextStyle: { color: text } },
        tooltip: {
            backgroundColor: surface,
            borderColor: line,
            textStyle: { color: content },
            axisPointer: { lineStyle: { color: content }, crossStyle: { color: content } }
        }
    };
}
