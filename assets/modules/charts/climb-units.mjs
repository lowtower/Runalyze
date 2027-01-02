import { formatChartValue } from './format-value.mjs';

export function convertClimbUnit(value, descriptor) {
    if (!Number.isFinite(value) || !Number.isFinite(descriptor.multiplier) || descriptor.multiplier <= 0) {
        throw new RangeError('Invalid climb unit conversion');
    }
    switch (descriptor.conversion) {
        case 'factor':
            return value * descriptor.multiplier;
        case 'dividend':
            return value === 0 ? 0 : descriptor.multiplier / value;
        default:
            throw new RangeError('Unsupported climb unit conversion');
    }
}

export function createClimbUnitSystem(units) {
    const transformer = {};
    const formatter = {};
    for (const key of ['distance', 'elevation', 'pace']) {
        const descriptor = units[key];
        transformer[key] = value => convertClimbUnit(value, descriptor);
        formatter[key] = value => formatChartValue(value, descriptor);
    }
    return { transformer, formatter };
}
