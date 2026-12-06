function measurement(value) {
    return value === null || value === undefined || value === '' || !Number.isFinite(Number(value))
        ? NaN : Number(value);
}

export function prepareRaceResults(raceData, sportId, mainDistances) {
    if (!Array.isArray(raceData)) {
        throw new TypeError('Race performance requires a list of results');
    }
    const races = raceData.filter(race => Number(race.sport_id) === Number(sportId) && !Number(race.is_fun))
        .map(race => {
            const distance = measurement(race.distance);
            const duration = measurement(race.duration);
            return {
                date: race.date ? new Date(race.date) : null,
                distanceKey: distance.toFixed(2),
                distance,
                duration,
                pace: duration / distance,
                vo2maxByHr: race.vo2max ? measurement(race.vo2max) : NaN,
                vo2maxByTime: race.vo2max_by_time ? measurement(race.vo2max_by_time) : NaN,
                name: race.name ?? '',
                ageGrade: measurement(race.age_grade),
                isPb: false
            };
        })
        .filter(race => Number.isFinite(race.distance) && race.distance > 0
            && Number.isFinite(race.duration) && race.duration > 0 && Number.isFinite(race.pace))
        .sort((a, b) => a.distance - b.distance || a.duration - b.duration);

    const bestTimes = new Map();
    for (const race of races) {
        if (mainDistances.includes(race.distance)) {
            bestTimes.set(race.distance, Math.min(bestTimes.get(race.distance) ?? Infinity, race.duration));
        }
    }
    for (const race of races) {
        race.isPb = race.duration === bestTimes.get(race.distance);
    }
    return races;
}

export function bestRacePerDistance(races) {
    const best = new Map();
    for (const race of races) {
        if (!best.has(race.distanceKey) || race.duration < best.get(race.distanceKey).duration) {
            best.set(race.distanceKey, race);
        }
    }
    return [...best.values()];
}

export function prepareAgeStandards(options) {
    return options.mainDistances.map((distance, index) => {
        const duration = measurement(options.ageStandardTimes[index]);
        return {
            date: null,
            distanceKey: distance.toFixed(2),
            distance,
            duration,
            pace: duration / distance,
            vo2maxByHr: NaN,
            vo2maxByTime: distance >= 1 ? measurement(options.ageStandardVO2max[index]) : NaN,
            name: options.ageStandardLabel,
            ageGrade: 1,
            isPb: false
        };
    }).filter(race => Number.isFinite(race.distance) && race.distance > 0
        && Number.isFinite(race.duration) && race.duration > 0 && Number.isFinite(race.pace));
}

export function filterRaceResults(races, mode, onlyPb, compareStandards, ageStandards) {
    const candidates = onlyPb ? races.filter(race => race.isPb) : races;
    if (mode === 'agegrade') {
        return candidates.filter(race => Number.isFinite(race.ageGrade));
    }
    if (mode === 'vo2max') {
        const standardKeys = new Set(ageStandards.filter(race => Number.isFinite(race.vo2maxByTime))
            .map(race => race.distanceKey));
        return candidates.filter(race => race.distance >= 1 && Number.isFinite(race.vo2maxByTime)
            && (!compareStandards || standardKeys.has(race.distanceKey)));
    }
    return candidates;
}

export function closestRaceDistance(distance, candidates) {
    return candidates.reduce((closest, candidate) => closest === undefined
        || Math.abs(candidate - distance) < Math.abs(closest - distance) ? candidate : closest, undefined);
}
