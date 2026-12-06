function sortedMeasurements(values) {
    return values.filter(Number.isFinite).sort((a, b) => a - b);
}

function quantileSorted(values, probability) {
    if (!Number.isFinite(probability) || probability < 0 || probability > 1) {
        throw new RangeError('Quantile probability must be between zero and one');
    }
    if (values.length === 0) {
        return null;
    }

    const index = (values.length - 1) * probability;
    const lower = Math.floor(index);
    const upper = Math.ceil(index);
    return values[lower] + (values[upper] - values[lower]) * (index - lower);
}

export function interpolatedQuantiles(values, probabilities) {
    const sorted = sortedMeasurements(values);
    return probabilities.map(probability => quantileSorted(sorted, probability));
}

export function summarizeBoxplot(values) {
    const sorted = sortedMeasurements(values);
    if (sorted.length === 0) {
        return null;
    }

    const q1 = quantileSorted(sorted, 0.25);
    const median = quantileSorted(sorted, 0.5);
    const q3 = quantileSorted(sorted, 0.75);
    const iqr = q3 - q1;
    const lowerFence = q1 - 1.5 * iqr;
    const upperFence = q3 + 1.5 * iqr;
    let lower = 0;
    let upper = sorted.length - 1;
    while (sorted[lower] < lowerFence) {
        lower++;
    }
    while (sorted[upper] > upperFence) {
        upper--;
    }

    return {
        box: [sorted[lower], q1, median, q3, sorted[upper]],
        outliers: [...sorted.slice(0, lower), ...sorted.slice(upper + 1)]
    };
}
