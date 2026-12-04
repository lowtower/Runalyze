export function parseDate(input, format) {
    format = format || 'yyyy-mm-dd';
    var parts = input.match(/(\d+)/g), i = 0, fmt = {};

    if (null === parts) {
        return new Date();
    }

    format.replace(/(yyyy|dd|mm)/g, function(part) { fmt[part] = i++; });

    return new Date(parts[fmt['yyyy']], parts[fmt['mm']]-1, parts[fmt['dd']]);
}

export function stringToSeconds(string) {
    const [whole, fraction] = string.split(/[,.]/);
    const days = whole.split('d ');
    const dayCount = days.length > 1 ? Number(days[0]) : 0;
    const time = days.length > 1 ? days[1] : days[0];
    const parts = time.split(':').map(Number);
    const fractionalSeconds = fraction === undefined ? 0 : Number('0.' + fraction);

    let seconds = 0;
    for (const part of parts) {
        seconds = seconds * 60 + part;
    }

    return dayCount * 86400 + seconds + fractionalSeconds;
}

export function secondsToString(seconds, short) {
    const rounded = Math.round(seconds);
    if (!Number.isFinite(rounded)) {
        return 'Invalid ';
    }

    const sign = rounded < 0 ? '-' : '';
    const absolute = Math.abs(rounded);
    const hours = Math.floor(absolute / 3600);
    const minutes = Math.floor(absolute / 60) % 60;
    const remainder = absolute % 60;
    const pad = value => String(value).padStart(2, '0');

    if (short && hours === 0) {
        return sign + minutes + ':' + pad(remainder);
    }

    return sign + (short ? String(hours) : pad(hours)) + ':' + pad(minutes) + ':' + pad(remainder);
}
