import { secondsToString } from '../common.mjs';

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
