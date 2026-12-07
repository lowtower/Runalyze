import { formatChartValue } from './specification.mjs';

export function summarizeChartRange(specification, first, last, selected = {}) {
    if (!Number.isFinite(first) || !Number.isFinite(last)) {
        throw new TypeError('Selection bounds must be finite');
    }

    const from = Math.min(first, last);
    const to = Math.max(first, last);
    return specification.series
        .filter(series => series.auxiliary === true || (selected[series.name] ?? series.visible !== false))
        .map(series => {
            let count = 0;
            let sum = 0;
            const axis = specification.yAxes[series.axis ?? 0];
            for (const [x, y] of series.data) {
                if (x >= from && x <= to && Number.isFinite(y)
                    && (axis.transform !== 'reciprocal' || y > 0)) {
                    sum += y;
                    count++;
                }
            }
            const average = count === 0 ? null : sum / count;
            return {
                name: series.name,
                count,
                average,
                formatted: formatChartValue(average, axis.formatter)
            };
        });
}

export function distanceAtTime(points, timestamp) {
    if (!Number.isFinite(timestamp) || points.length === 0) {
        return null;
    }

    // The activity distance series is ordered by elapsed time, in milliseconds.
    // Use the next recorded distance without interpolating across missing points.
    let low = 0;
    let high = points.length - 1;
    while (low < high) {
        const middle = Math.floor((low + high) / 2);
        if (points[middle][0] < timestamp) {
            low = middle + 1;
        } else {
            high = middle;
        }
    }

    const distance = points[low][1];
    return Number.isFinite(distance) && distance >= 0 ? distance : null;
}
