import * as commonModule from './common.mjs';
import { createFormatter } from './formatter.mjs';
import { initializeActivityLaps } from './activity-laps.mjs';
import { requestJson } from './request-json.mjs';

export function createActivityForm({ $ = globalThis.jQuery, common = commonModule, formatter = createFormatter({ common }) } = {}) {

    // Public

    var self = {};

    // Private

    var form = null;
    var weather = null;
    var equipment = null;
    var caloriesPerHour = 0;
    var currentPaceUnit = 0;
    let weatherRequestVersion = 0;
    let formHandlers;

    var options = {
        baseId: 'activity',
        isNew: true,
        calculateCalories: true,
        heartRateEnergyModel: null,
        canLoadWeather: true,
        loadWeather: true,
        weatherReasons: {}
    };

    var weatherSourceLabels = {
        darksky: 'Dark Sky',
        openweathermap: 'OpenWeatherMap',
        meteostatnet: 'meteostat.net',
        openmeteo: 'open-meteo.com'
    };

    // Private Methods
    function isNewActivity() {
        return options.isNew;
    }

    function isWeatherEmpty() {
        var isConditionUnknown = '1' === findId('weatherid', weather).val();
        var inputsAreEmpty = weather.find('input').length === weather.find('input').filter(function(){return String($(this).val() ?? '').trim().length === 0;}).length;

        return isConditionUnknown && inputsAreEmpty;
    }

    function find(selector, baseElement) {
        return (baseElement || form).find(selector);
    }

    function findInput(name, baseElement) {
        return find('input[name="' + options.baseId + '[' + name + ']"]', baseElement);
    }

    function findId(name, baseElement) {
        return find('#' + options.baseId + '_' + name, baseElement);
    }

    function initialUpdates() {
        updateRaceDependentVisibilities();
        updateAvailableEquipmentWithRespectToDate();
        updateVisibilitiesAndDefaultValuesForSport(findId('sport').find(':selected:first'), true);

        updatePace();

        if (!(parseInt(findInput('kcal').val()) > 0)) {
            updateCalories();
        }

        if (isWeatherEmpty()) {
            if (isNewActivity() && options.canLoadWeather && options.loadWeather) {
                tryToLoadWeatherData();
            } else {
                hideAndUnsetWeatherInputs();
            }
        } else {
            updateWeatherAttribution(findId('weatherSource').val());
        }

        hideSelectedDataSeriesAfterSubmit();
    }

    function handleFieldChange(event) {
        const field = event.target;
        const prefix = options.baseId + '_';
        if (!field.id?.startsWith(prefix)) {
            return;
        }

        switch (field.id.slice(prefix.length)) {
            case 'sport':
                if (!field.selectedOptions?.length) {
                    return;
                }
                updateVisibilitiesAndDefaultValuesForSport($(field.selectedOptions[0]));
                if (options.calculateCalories) {
                    updateCalories();
                }
                updatePace();
                break;
            case 'time_date':
                updateAvailableEquipmentWithRespectToDate();
                if (options.loadWeather && findInput('weatherSource').val()?.length) {
                    tryToLoadWeatherData(false);
                }
                break;
            case 'is_race':
                updateRaceDependentVisibilities(field.checked);
                break;
            case 'distance':
            case 's':
                updatePace();
                if (options.calculateCalories) {
                    updateCalories();
                }
                break;
            case 'pulseAvg':
                if (options.calculateCalories && options.heartRateEnergyModel) {
                    updateCalories();
                }
                break;
            case 'kcal':
                findId('kcalSource').val('manual');
                break;
        }
    }

    function handleFormClick(event) {
        if (event.defaultPrevented) {
            return;
        }

        const button = event.target.closest('button');
        if (!button || button.disabled) {
            return;
        }

        if (weather[0]?.contains(button)) {
            if (button.matches('.weatherdata-button-load')) {
                tryToLoadWeatherData();
            } else if (button.matches('.weatherdata-button-edit')) {
                weather.find('.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove').prop('hidden', false);
                weather.find('.weatherdata-none-text, .weatherdata-button-edit').prop('hidden', true);
            } else if (button.matches('.weatherdata-button-remove')) {
                hideAndUnsetWeatherInputs();
            }
        } else if (button.matches('.route-name-load')) {
            loadRouteName($(button));
        }
    }

    async function loadRouteName(button) {
        const status = form.find('.route-name-status');
        const routeName = findId('routename');
        const notes = findId('notes');

        const url = button.data('url');
        const token = button.data('csrf-token');
        if (!url || !token) {
            return;
        }

        button.prop('disabled', true);
        notes.prop('readonly', true);
        status.text(button.data('loading-text'));

        try {
            const data = await requestJson(button[0].ownerDocument.defaultView, url, {
                method: 'POST',
                body: new URLSearchParams({ _token: token, notes: notes.val() ?? '' })
            });
            if (!data) {
                return;
            }

            if (data.routeName) {
                routeName.val(data.routeName);
            }

            if (data.notes) {
                notes.val(data.notes);
            }

            status.text(data.message);
        } catch {
            status.text(button.data('error-text'));
        } finally {
            button.prop('disabled', false);
            notes.prop('readonly', false);
        }
    }

    function updateVisibilitiesAndDefaultValuesForSport(elem, initial) {
        var sportId = elem.val(),
            elemType = findId('type'),
            kcal = parseInt(elem.data('energy')) || false,
            internal = parseInt(elem.data('internal')) || false,
            equipmentTypes = elem.data('equipment-types');

        if (kcal > 0)
            caloriesPerHour = kcal;

        currentPaceUnit = elem.data('speed');

        form.find('.only-running').toggle(internal === 1);
        form.find('.only-not-running').toggle(internal !== 1);
        form.find('.only-power').toggle(elem.data('power') === 1);
        form.find('.only-outside').toggle(elem.data('outside') === 1);
        form.find('.only-distances').toggle(elem.data('distances') === 1);

        elemType.find('option:not([value=""])').attr('disabled', true).hide();
        elemType.find('option[data-sport=' + sportId + ']').attr('disabled', false).show();
        form.find('.only-specific-sports:not(.only-sport-' + sportId + ')').attr('disabled', true).hide();
        $('.only-specific-sports.only-sport-' + sportId).attr('disabled', false).show();

        if (elemType.find('option:selected').attr('disabled')) {
            elemType.find('option:selected').attr('selected', false);
            elemType.find('option[data-sport=all]').attr('selected', false);
        }

        if (!initial) {
            findId('is_public').prop('checked', !parseInt(elem.data('privacy')));
        }

        elemType.parent().toggle(elemType.find('option[value!=""]:not(:disabled)').length > 0);

        updateDefaultType(elemType, elem.attr('data-activity-type'));

        if (equipmentTypes.length) {
            equipment.find('#' + options.baseId + '_equipment > *').hide();

            equipmentTypes.forEach(function (id) {
                equipment.find('#' + options.baseId + '_equipment_' + id).parent().show();
            });

            equipment.show();
        } else {
            equipment.hide();
        }
    }

    function updateDefaultType(elemType, defaultId) {
        if (options.isNew) {
            elemType.find('option:selected').attr('selected', false);
            elemType.find('option[value="' + defaultId + '"]').prop('selected', true);
        }
    }

    function updateAvailableEquipmentWithRespectToDate() {
        var date = common.parseDate(findId('time_date').val(), 'yyyy-mm-dd').getTime();

        form.find('.depends-on-date option, .depends-on-date input').each(function(){
            var available = date == 0 || (
                    !($(this).data('start') && common.parseDate($(this).data('start')) > date) &&
                    !($(this).data('end') && common.parseDate($(this).data('end')) < date)
                );

            $(this).attr('disabled', !available).toggle(available);
            $(this).attr('hidden', !available).toggle(available);

            if (!$(this).is('option')) {
                $(this).parent().toggle(available);
            }

            if (!available) {
                if ($(this).is('option')) {
                    $(this).prop('selected', false);
                } else {
                    $(this).prop('checked', false);
                }
            }
        });
    }

    function updateCalories() {
        findId('kcalSource').val('estimated');
        findId('kcal').val(estimateCaloriesFromHeartRate() || Math.round(Number(caloriesPerHour) * getTimeInHours()));
    }

    function estimateCaloriesFromHeartRate() {
        const heartRate = Number(findId('pulseAvg').val());
        const model = options.heartRateEnergyModel;

        if (!model || !(heartRate > 0)) {
            return 0;
        }

        return Math.max(0, Math.round((model.offset + model.slope * heartRate) * getTimeInHours()));
    }

    function updatePace() {
        var d = getDistance(),
            s = getTimeInSeconds(),
            elem = findId('pace');

        var paceObject = formatter.getPaceObject(d > 0.0 ? s / d : 0.0, currentPaceUnit);

        elem.val(paceObject.string);
        elem.next().text(paceObject.shortAppendix);
    }

    function updateWeatherAttribution(id, locationDetails = []) {
        const target = weather.find('.weatherdata-source').empty();
        const template = weather.find('template[data-weather-attribution]').toArray()
            .find(element => element.dataset.weatherAttribution === String(id));
        if (template) {
            target.append(template.content.cloneNode(true));
            if (locationDetails.length > 0) {
                target.append(template.ownerDocument.createTextNode(' (' + locationDetails.join(', ') + ')'));
            }
        }
    }

    function updateWeatherDataFrom(data) {
        if (data && !data.empty) {
            var locationDetails = [];

            if (data.location) {
                if (data.location.name) {
                    locationDetails.push(data.location.name);
                } else if (Number.isFinite(data.location.lat) && Number.isFinite(data.location.lng)) {
                    locationDetails.push(Math.abs(data.location.lat).toFixed(2) + ' °' + (data.location.lat >= 0 ? 'N' : 'S') + ', ' + Math.abs(data.location.lng).toFixed(2) + ' °' + (data.location.lng >= 0 ? 'E' : 'W'));
                }

                if (data.location.date && !isNaN(Date.parse(data.location.date))) {
                    locationDetails.push((new Date(data.location.date)).toLocaleString());
                }
            }

            findId('weatherid', weather).val('' + data.weatherid);
            findId('temperature', weather).val(Math.round('1' == findId('temperature', weather).data('is-fahrenheit') ? data.temperature * 1.8 + 32.0 : data.temperature));
            findId('wind_speed', weather).val(Math.round(data.wind_speed / findId('wind_speed', weather).data('base-unit-factor')));
            findId('wind_deg', weather).val(data.wind_deg);
            findId('humidity', weather).val(data.humidity);
            findId('pressure', weather).val(data.pressure);
            updateWeatherAttribution(data.source.id, locationDetails);
            findId('weatherSource', weather).val(data.source.id);
        }
    }

    function updateRaceDependentVisibilities(val) {
        if (typeof val === "undefined") {
            val = findId('is_race').prop('checked');
        }

        form.find('.only-race').toggle(val);
    }
    function buildWeatherDiagnostics(sources) {
        if (!sources || !sources.length) {
            return null;
        }

        const list = $('<ul>').addClass('weatherdata-diagnostics');
        sources.forEach(function(entry) {
            var sourceLabel = weatherSourceLabels[entry.source] || entry.source;
            var reasonLabel = options.weatherReasons[entry.reason] || entry.reason;

            $('<li>').append($('<strong>').text(sourceLabel), document.createTextNode(': ' + reasonLabel)).appendTo(list);
        });

        return list;
    }

    function clearWeatherDiagnostics() {
        weather.find('.weatherdata-none-text .weatherdata-diagnostics').remove();
    }

    async function tryToLoadWeatherData(hideIfRequestFails = true) {
        const requestVersion = ++weatherRequestVersion;
        clearWeatherDiagnostics();

        weather.find('.weatherdata-loading-text').prop('hidden', false);
        weather.find('.weatherdata-none-text').prop('hidden', true);

        var args = [];

        let date = new Date(findId('time_date').val() + 'T' + findId('time_time').val());
        if (Number.isNaN(date.getTime())) {
            date = new Date();
        } else {
            const duration = getTimeInSeconds();
            if (Number.isFinite(duration) && duration >= 0) {
                const midpoint = new Date(date.getTime() + duration * 500);
                if (!Number.isNaN(midpoint.getTime())) {
                    date = midpoint;
                }
            }
        }

        // Preserve the weather API's local date parameter and minute precision.
        args.push('date=' + date.getFullYear() + '-' + (date.getMonth() + 1) + '-' + date.getDate() + 'T' + date.getHours() + ':' + date.getMinutes());

        var startCoords = findId('start-coordinates').val();

        if (startCoords && startCoords.length) {
            args.push('latlng=' + startCoords);
        }

        try {
            const data = await requestJson(form[0].ownerDocument.defaultView, '_internal/service/weather?' + args.join('&'));
            if (requestVersion !== weatherRequestVersion) {
                return;
            }
            if (!data) {
                weather.find('.weatherdata-loading-text').prop('hidden', true);
                return;
            }

            if (!data.empty) {
                updateWeatherDataFrom(data);

                weather.find('.weatherdata-none-text, .weatherdata-button-edit, .weatherdata-loading-text').prop('hidden', true);
                weather.find('.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove').prop('hidden', false);
            } else {
                weather.find('.weatherdata-loading-text').prop('hidden', true);

                const diagnostics = buildWeatherDiagnostics(data.sources);
                if (diagnostics) {
                    weather.find('.weatherdata-none-text').append(diagnostics);
                }

                if (hideIfRequestFails) {
                    weather.find('.weatherdata-none-text, .weatherdata-button-edit').prop('hidden', false);
                    weather.find('.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove').prop('hidden', true);
                }
            }
        } catch {
            if (requestVersion !== weatherRequestVersion) {
                return;
            }

            weather.find('.weatherdata-loading-text').prop('hidden', true);

            if (hideIfRequestFails) {
                weather.find('.weatherdata-none-text, .weatherdata-button-edit').prop('hidden', false);
                weather.find('.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove').prop('hidden', true);
            }
        }
    }

    function hideAndUnsetWeatherInputs() {
        ++weatherRequestVersion;
        clearWeatherDiagnostics();
        weather.find('.weatherdata-loading-text').prop('hidden', true);
        weather.find('.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove').prop('hidden', true);
        weather.find('.weatherdata-none-text, .weatherdata-button-edit').prop('hidden', false);

        findId('weatherid', weather).val('1');
        weather.find('input').val('');
        weather.find('.weatherdata-source').empty();
    }

    function hideSelectedDataSeriesAfterSubmit() {
        form.find("#fieldset-remove-data-series input:checked").each(function(){
            $(this).parent().hide();
        });
    }

    function getDistance() {
        return stringToDistance(findId('distance').val());
    }

    function getTimeInHours() {
        return (getTimeInSeconds() / 3600);
    }

    function getTimeInSeconds() {
        return common.stringToSeconds(findId('s').val());
    }

    function stringToDistance(string) {
        return Number(string.replace(',', '.')) * form.find('input[name=distance-to-km-factor]').val();
    }

    // Public Methods

    self.setOptions = function(opt) {
        options = $.extend({}, options, opt);
    };

    self.init = function(elem, opt) {
        ++weatherRequestVersion;
        form = elem;
        weather = elem.find('#fieldset-weather');
        equipment = elem.find('#fieldset-equipment');
        self.setOptions(opt);

        formHandlers?.abort();
        formHandlers = new AbortController();
        const signal = formHandlers.signal;
        elem[0].addEventListener('change', handleFieldChange, { signal });
        elem[0].addEventListener('click', handleFormClick, { signal });
        initializeActivityLaps({
            fieldset: elem[0].querySelector('#fieldset-splits'),
            baseId: options.baseId,
            distanceToKilometers: stringToDistance,
            timeToSeconds: common.stringToSeconds,
            onSum(distance, duration) {
                findId('s').val(common.secondsToString(duration));
                findId('distance').val(distance.toFixed(2));
                updatePace();
            },
            signal
        });

        options.canLoadWeather = weather.find('.weatherdata-button-load').length > 0;

        initialUpdates();
    };

    return self;
}
