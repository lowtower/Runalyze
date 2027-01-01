import * as commonModule from './common.mjs';
import { createFormatter } from './formatter.mjs';
import { initializeActivityLaps } from './activity-laps.mjs';
import { requestJson } from './request-json.mjs';

export function createActivityForm({ common = commonModule, formatter = createFormatter({ common }) } = {}) {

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
        return value('weatherid', weather) === '1' &&
            Array.from(weather?.querySelectorAll('input') ?? []).every(input => input.value.trim() === '');
    }

    function findId(name, root = form) {
        return root?.querySelector('#' + options.baseId + '_' + name);
    }

    function value(name, root = form) {
        return findId(name, root)?.value ?? '';
    }

    function setValue(name, inputValue, root = form) {
        const field = findId(name, root);
        if (field) {
            field.value = inputValue ?? '';
        }
    }

    function setHidden(root, selector, hidden) {
        for (const element of root?.querySelectorAll(selector) ?? []) {
            element.hidden = hidden;
        }
    }

    function initialUpdates() {
        updateRaceDependentVisibilities();
        updateAvailableEquipmentWithRespectToDate();
        updateVisibilitiesAndDefaultValuesForSport(findId('sport')?.selectedOptions[0], true);

        updatePace();

        if (!(parseInt(value('kcal')) > 0)) {
            updateCalories();
        }

        if (isWeatherEmpty()) {
            if (isNewActivity() && options.canLoadWeather && options.loadWeather) {
                tryToLoadWeatherData();
            } else {
                hideAndUnsetWeatherInputs();
            }
        } else {
            updateWeatherAttribution(value('weatherSource'));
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
                updateVisibilitiesAndDefaultValuesForSport(field.selectedOptions[0]);
                if (options.calculateCalories) {
                    updateCalories();
                }
                updatePace();
                break;
            case 'time_date':
                updateAvailableEquipmentWithRespectToDate();
                if (options.loadWeather && value('weatherSource').length) {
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
                setValue('kcalSource', 'manual');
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

        if (weather?.contains(button)) {
            if (button.matches('.weatherdata-button-load')) {
                tryToLoadWeatherData();
            } else if (button.matches('.weatherdata-button-edit')) {
                setHidden(weather, '.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove', false);
                setHidden(weather, '.weatherdata-none-text, .weatherdata-button-edit', true);
            } else if (button.matches('.weatherdata-button-remove')) {
                hideAndUnsetWeatherInputs();
            }
        } else if (button.matches('.route-name-load')) {
            loadRouteName(button);
        }
    }

    async function loadRouteName(button) {
        const status = form.querySelector('.route-name-status');
        const routeName = findId('routename');
        const notes = findId('notes');
        const { url, csrfToken, loadingText, errorText } = button.dataset;
        if (!url || !csrfToken || !status || !notes || !routeName) {
            return;
        }

        button.disabled = true;
        notes.readOnly = true;
        status.textContent = loadingText;

        try {
            const data = await requestJson(button.ownerDocument.defaultView, url, {
                method: 'POST',
                body: new URLSearchParams({ _token: csrfToken, notes: notes.value })
            });
            if (!data) {
                return;
            }

            if (data.routeName) {
                routeName.value = data.routeName;
            }
            if (data.notes) {
                notes.value = data.notes;
            }
            status.textContent = data.message ?? '';
        } catch {
            status.textContent = errorText;
        } finally {
            button.disabled = false;
            notes.readOnly = false;
        }
    }

    function updateVisibilitiesAndDefaultValuesForSport(option, initial = false) {
        if (!option) {
            return;
        }

        const sportId = option.value;
        const data = option.dataset;
        const type = findId('type');
        const kcal = Number.parseInt(data.energy, 10);
        if (kcal > 0) {
            caloriesPerHour = kcal;
        }
        currentPaceUnit = Number(data.speed);

        setHidden(form, '.only-running', data.internal !== '1');
        setHidden(form, '.only-not-running', data.internal === '1');
        setHidden(form, '.only-power', data.power !== '1');
        setHidden(form, '.only-outside', data.outside !== '1');
        setHidden(form, '.only-distances', data.distances !== '1');

        for (const control of form.querySelectorAll('.only-specific-sports')) {
            const available = control.classList.contains('only-sport-' + sportId);
            control.toggleAttribute('disabled', !available);
            control.hidden = !available;
        }

        if (type) {
            for (const entry of type.options) {
                if (entry.value !== '') {
                    const available = entry.dataset.sport === sportId;
                    entry.disabled = !available;
                    entry.hidden = !available;
                }
            }
            if (type.selectedOptions[0]?.disabled) {
                type.value = '';
            }
            if (type.parentElement) {
                type.parentElement.hidden = !Array.from(type.options).some(entry => entry.value !== '' && !entry.disabled);
            }
            if (options.isNew) {
                const defaultType = Array.from(type.options).find(entry => entry.value === data.activityType && !entry.disabled);
                type.value = defaultType?.value ?? '';
            }
        }

        if (!initial) {
            const privacy = findId('is_public');
            if (privacy) {
                privacy.checked = data.privacy !== '1';
            }
        }

        if (equipment) {
            const equipmentTypes = JSON.parse(data.equipmentTypes || '[]');
            for (const category of findId('equipment', equipment)?.children ?? []) {
                category.hidden = true;
            }
            for (const id of equipmentTypes) {
                const category = findId('equipment_' + id, equipment)?.parentElement;
                if (category) {
                    category.hidden = false;
                }
            }
            equipment.hidden = equipmentTypes.length === 0;
        }
    }

    function updateAvailableEquipmentWithRespectToDate() {
        const date = common.parseDate(value('time_date'), 'yyyy-mm-dd').getTime();
        for (const control of form.querySelectorAll('.depends-on-date option, .depends-on-date input')) {
            const { start, end } = control.dataset;
            const available = date === 0 || !(
                (start && common.parseDate(start) > date) ||
                (end && common.parseDate(end) < date)
            );
            control.disabled = !available;
            control.hidden = !available;
            if (control.matches('option')) {
                if (!available) {
                    control.selected = false;
                }
            } else {
                control.parentElement.hidden = !available;
                if (!available) {
                    control.checked = false;
                }
            }
        }
    }

    function updateCalories() {
        setValue('kcalSource', 'estimated');
        setValue('kcal', estimateCaloriesFromHeartRate() || Math.round(Number(caloriesPerHour) * getTimeInHours()));
    }

    function estimateCaloriesFromHeartRate() {
        const heartRate = Number(value('pulseAvg'));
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

        if (elem) {
            elem.value = paceObject.string;
            if (elem.nextElementSibling) {
                elem.nextElementSibling.textContent = paceObject.shortAppendix;
            }
        }
    }

    function updateWeatherAttribution(id, locationDetails = []) {
        const target = weather?.querySelector('.weatherdata-source');
        if (!target) {
            return;
        }
        target.replaceChildren();
        const template = Array.from(weather.querySelectorAll('template[data-weather-attribution]'))
            .find(element => element.dataset.weatherAttribution === String(id));
        if (template) {
            target.append(template.content.cloneNode(true));
            if (locationDetails.length > 0) {
                target.append(' (' + locationDetails.join(', ') + ')');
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

            setValue('weatherid', data.weatherid, weather);
            setValue('temperature', Math.round(findId('temperature', weather)?.dataset.isFahrenheit === '1' ? data.temperature * 1.8 + 32.0 : data.temperature), weather);
            setValue('wind_speed', Math.round(data.wind_speed / Number(findId('wind_speed', weather)?.dataset.baseUnitFactor)), weather);
            setValue('wind_deg', data.wind_deg, weather);
            setValue('humidity', data.humidity, weather);
            setValue('pressure', data.pressure, weather);
            updateWeatherAttribution(data.source.id, locationDetails);
            setValue('weatherSource', data.source.id, weather);
        }
    }

    function updateRaceDependentVisibilities(val) {
        if (typeof val === "undefined") {
            val = findId('is_race')?.checked;
        }

        setHidden(form, '.only-race', !val);
    }
    function buildWeatherDiagnostics(sources) {
        if (!sources || !sources.length) {
            return null;
        }

        const document = form.ownerDocument;
        const list = document.createElement('ul');
        list.className = 'weatherdata-diagnostics';
        for (const entry of sources) {
            const item = document.createElement('li');
            const label = document.createElement('strong');
            label.textContent = weatherSourceLabels[entry.source] || entry.source;
            item.append(label, ': ' + (options.weatherReasons[entry.reason] || entry.reason));
            list.append(item);
        }
        return list;
    }

    function clearWeatherDiagnostics() {
        for (const diagnostics of weather?.querySelectorAll('.weatherdata-none-text .weatherdata-diagnostics') ?? []) {
            diagnostics.remove();
        }
    }

    async function tryToLoadWeatherData(hideIfRequestFails = true) {
        const requestVersion = ++weatherRequestVersion;
        clearWeatherDiagnostics();

        setHidden(weather, '.weatherdata-loading-text', false);
        setHidden(weather, '.weatherdata-none-text', true);

        var args = [];

        let date = new Date(value('time_date') + 'T' + value('time_time'));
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

        var startCoords = value('start-coordinates');

        if (startCoords && startCoords.length) {
            args.push('latlng=' + startCoords);
        }

        try {
            const data = await requestJson(form.ownerDocument.defaultView, '_internal/service/weather?' + args.join('&'));
            if (requestVersion !== weatherRequestVersion) {
                return;
            }
            if (!data) {
                setHidden(weather, '.weatherdata-loading-text', true);
                return;
            }

            if (!data.empty) {
                updateWeatherDataFrom(data);

                setHidden(weather, '.weatherdata-none-text, .weatherdata-button-edit, .weatherdata-loading-text', true);
                setHidden(weather, '.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove', false);
            } else {
                setHidden(weather, '.weatherdata-loading-text', true);

                const diagnostics = buildWeatherDiagnostics(data.sources);
                if (diagnostics) {
                    weather.querySelector('.weatherdata-none-text')?.append(diagnostics);
                }

                if (hideIfRequestFails) {
                    setHidden(weather, '.weatherdata-none-text, .weatherdata-button-edit', false);
                    setHidden(weather, '.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove', true);
                }
            }
        } catch {
            if (requestVersion !== weatherRequestVersion) {
                return;
            }

            setHidden(weather, '.weatherdata-loading-text', true);

            if (hideIfRequestFails) {
                setHidden(weather, '.weatherdata-none-text, .weatherdata-button-edit', false);
                setHidden(weather, '.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove', true);
            }
        }
    }

    function hideAndUnsetWeatherInputs() {
        ++weatherRequestVersion;
        clearWeatherDiagnostics();
        setHidden(weather, '.weatherdata-loading-text', true);
        setHidden(weather, '.weatherdata-fields, .weatherdata-source, .weatherdata-button-remove', true);
        setHidden(weather, '.weatherdata-none-text, .weatherdata-button-edit', false);

        setValue('weatherid', '1', weather);
        for (const input of weather?.querySelectorAll('input') ?? []) {
            input.value = '';
        }
        weather?.querySelector('.weatherdata-source')?.replaceChildren();
    }

    function hideSelectedDataSeriesAfterSubmit() {
        for (const input of form.querySelectorAll('#fieldset-remove-data-series input:checked')) {
            input.parentElement.hidden = true;
        }
    }

    function getDistance() {
        return stringToDistance(value('distance'));
    }

    function getTimeInHours() {
        return (getTimeInSeconds() / 3600);
    }

    function getTimeInSeconds() {
        return common.stringToSeconds(value('s'));
    }

    function stringToDistance(string) {
        return Number(string.replace(',', '.')) * Number(form.querySelector('input[name=distance-to-km-factor]')?.value);
    }

    // Public Methods

    self.setOptions = function(opt) {
        options = { ...options, ...opt };
    };

    self.init = function(elem, opt) {
        ++weatherRequestVersion;
        form = elem;
        weather = elem.querySelector('#fieldset-weather');
        equipment = elem.querySelector('#fieldset-equipment');
        self.setOptions(opt);

        formHandlers?.abort();
        formHandlers = new AbortController();
        const signal = formHandlers.signal;
        elem.addEventListener('change', handleFieldChange, { signal });
        elem.addEventListener('click', handleFormClick, { signal });
        initializeActivityLaps({
            fieldset: elem.querySelector('#fieldset-splits'),
            baseId: options.baseId,
            distanceToKilometers: stringToDistance,
            timeToSeconds: common.stringToSeconds,
            onSum(distance, duration) {
                setValue('s', common.secondsToString(duration));
                setValue('distance', distance.toFixed(2));
                updatePace();
            },
            signal
        });

        options.canLoadWeather = Boolean(weather?.querySelector('.weatherdata-button-load'));

        initialUpdates();
    };

    return self;
}
