export function prepareClimbProfile(stream, transformDistance, transformElevation) {
    const { distance, elevation, time } = stream;
    if (!Array.isArray(distance) || !Array.isArray(elevation) || !Array.isArray(time)
        || distance.length !== elevation.length || distance.length !== time.length || distance.length < 4) {
        throw new TypeError('Climb profile requires aligned distance, elevation and time measurements');
    }

    // Preserve the existing endpoint exclusion used by the score calculation.
    const raw = [];
    const display = [];
    const times = [];
    for (let index = 1; index < distance.length - 1; index++) {
        const point = [distance[index], elevation[index] * 1000];
        if (!Number.isFinite(point[0]) || !Number.isFinite(elevation[index]) || !Number.isFinite(point[1])
            || !Number.isFinite(time[index]) || (raw.length && point[0] < raw.at(-1)[0])) {
            throw new RangeError('Invalid climb profile measurement');
        }
        raw.push(point);
        display.push([transformDistance(point[0]), transformElevation(elevation[index])]);
        times.push(time[index]);
    }
    if (raw.at(-1)[0] <= raw[0][0] || !display.every(point => point.every(Number.isFinite))) {
        throw new RangeError('Climb profile requires positive distance and finite display values');
    }
    return { raw, display, times };
}

export function climbDuration(times, climb) {
    const duration = times[climb.indexEnd] - times[climb.indexStart];
    return Number.isFinite(duration) && duration > 0 ? duration : null;
}

export function climbProfileSegments(raw, display) {
    if (raw.length < 2 || raw.length !== display.length) {
        return [];
    }
    const distance = raw.at(-1)[0] - raw[0][0];
    const segmentWidth = Math.max(0.1, Math.ceil(distance / 2) / 10);
    const segments = [];
    let start = 0;
    let end = 0;
    const count = Math.ceil(distance / segmentWidth);
    for (let segment = 0; segment < count && end < raw.length - 1; segment++) {
        const boundary = (segment + 1) * segmentWidth;
        while (end < raw.length - 1 && raw[end][0] - raw[0][0] < boundary) {
            end++;
        }

        const length = raw[end][0] - raw[start][0];
        if (length > 0) {
            const grade = (raw[end][1] - raw[start][1]) / length / 10;
            const alpha = Math.min(1, Math.max(0.1, 0.1 + grade / 20));
            segments.push({
                points: display.slice(start, end + 1),
                grade,
                alpha,
                showLabel: segment < count - 1 || length > 0.8 * segmentWidth
            });
        }
        start = end;
    }
    return segments;
}
