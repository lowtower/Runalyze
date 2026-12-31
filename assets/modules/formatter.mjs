import * as commonModule from './common.mjs';

export function createFormatter({ common = commonModule } = {}) {

    var paceUnits = [
        { appendix: 'min/km', factor: 1.0, isDecimal: false },
        { appendix: 'min/mi', factor: 1.0 / 0.621371192, isDecimal: false },
        { appendix: 'min/500m', factor: 0.5, isDecimal: false },
        { appendix: 'min/500y', factor: 0.5 / 1.0936133, isDecimal: false },
        { appendix: 'min/100m', factor: 0.1, isDecimal: false },
        { appendix: 'min/100y', factor: 0.1 / 1.0936133, isDecimal: false },
        { appendix: 'km/h', factor: 1.0 / 3600, isDecimal: true },
        { appendix: 'mph', factor: 1.0 / 3600 / 0.621371192, isDecimal: true },
        { appendix: 'm/s', factor: 1.0 / 1000, isDecimal: true }
    ];

    var self = {};

    self.formatValue = function(value, decimals, unit) {
        if (decimals !== false) {
            value = value.toFixed(decimals);
        }

        if (unit !== false && '' !== unit) {
            return value + '' + unit;
        }

        return value + '';
    };

    self.formatDate = function(date) {
        return date ? date.toLocaleDateString("de-DE", {day: "2-digit", month: "2-digit", year: "numeric"}) : "-";
    };

    self.formatKilometer = function(distance, decimals, withUnit) {
        decimals = decimals || 2;
        withUnit = withUnit || true;

        return self.formatValue(distance, decimals, withUnit ? ' km' : '');
    };

    self.formatRaceDistance = function(kilometer, isTrack) {
        // TODO: support miles
        return isTrack ? (kilometer * 1000).toFixed(0) + "m" : kilometer.toFixed(1) + " km";
    };

    self.formatRaceDuration = function(s) {
        if (!Number.isFinite(s) || s < 0) {
            return '-';
        }

        const pad = value => String(value).padStart(2, '0');
        if (s >= 600) {
            const seconds = Math.round(s);
            const minutes = Math.floor(seconds / 60);
            return s >= 3600
                ? Math.floor(minutes / 60) + ':' + pad(minutes % 60) + ':' + pad(seconds % 60)
                : pad(minutes) + ':' + pad(seconds % 60);
        }

        // Preserve the race display's millisecond rounding and truncated hundredths.
        const milliseconds = Math.round(s * 1000);
        const seconds = Math.floor(milliseconds / 1000);
        const hundredths = pad(Math.floor(milliseconds % 1000 / 10));
        return s >= 60
            ? Math.floor(seconds / 60) + ':' + pad(seconds % 60) + '.' + hundredths
            : seconds + '.' + hundredths + 's';
    };

    self.formatPace = function(secondsPerKilometer, internalUnitEnum, withUnit) {
        var pace = self.getPaceObject(secondsPerKilometer, internalUnitEnum);

        if (withUnit === "short") {
            return pace.string + pace.shortAppendix;
        } else if (withUnit) {
            return pace.string + pace.appendix;
        }

        return pace.string;
    };

    self.getPaceObject = function(secondsPerKilometer, internalUnitEnum) {
        if (typeof paceUnits[internalUnitEnum] !== "object") {
            internalUnitEnum = 0;
        }

        var paceUnit = paceUnits[internalUnitEnum];
        var value = secondsPerKilometer * paceUnit.factor;

        if (paceUnit.isDecimal && value > 0) {
            value = 1 / value;
        }

        return {
            value: value,
            string: value == 0 ? (paceUnit.isDecimal ? '-' : '-:--') : (
                paceUnit.isDecimal ? value.toFixed(1) : common.secondsToString(value, true)
            ),
            appendix: paceUnit.appendix,
            shortAppendix: paceUnit.appendix.substr(0, 4) === "min/" ? paceUnit.appendix.substr(3) : paceUnit.appendix,
            isDecimal: paceUnit.isDecimal
        };
    };

    return self;
}
