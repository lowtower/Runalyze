"""Verify activity form APIs and lifecycle with the production Vite runtime."""
import json
import os
import subprocess
import sys
import tempfile
from pathlib import Path

from stylesheet_browser_fixture import application_script, run_dom_result_fixture

from native_dom_fixture import DOM_HELPERS

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<form id="activity" data-activity-form="true" data-activity-form-is-new="true"
 data-activity-form-calculate-calories="true" data-activity-form-load-weather="false"
 data-activity-form-weather-reasons='{"no_data": "keine Daten verfügbar", "rate_limited": "Abfragelimit überschritten"}'
 data-activity-form-save-label="Save"
 data-activity-form-visibility-url="/settings/activity-form/field-visibility"
 data-activity-form-visibility-token="fixture-csrf-token">
<select id="activity_sport"><option value="1" data-energy="600" data-internal="1"
 data-equipment-types="[1]" data-speed="0" data-power="0" data-outside="1"
 data-distances="1" data-privacy="0" data-activity-type="11">Running</option></select>
<div class="w50"><select id="activity_type"><option value="">None</option><option value="11" data-sport="1">Run type</option><option value="12" data-sport="1">Other run type</option><option value="21" data-sport="2">Bike type</option></select></div>
<input id="activity_is_public" type="checkbox"><input id="run-specific" class="only-specific-sports only-sport-1"><input id="bike-specific" class="only-specific-sports only-sport-2">
<div class="only-running">Running only</div><div class="only-not-running">Not running</div><div class="only-power">Power</div>
<input id="activity_time_date" value="2025-02-13">
<input id="activity_time_time" value="10:00">
<input id="activity_distance" value="10">
<input name="distance-to-km-factor" value="1">
<input id="activity_s" value="50:00">
<input id="activity_kcal" name="activity[kcal]" value="">
<input id="activity_kcalSource" name="activity[kcalSource]" value="">
<input id="activity_pulseAvg" value="">
<input id="activity_pace"><span id="pace-unit"></span>
<input id="activity_is_race" type="checkbox">
<div class="only-race">Race</div>
<fieldset id="fieldset-equipment"><legend data-activity-fieldset-toggle=""><button type="button" aria-expanded="true" aria-controls="fieldset-equipment">Equipment</button></legend><div id="activity_equipment" class="depends-on-date"><div id="run-equipment-wrapper"><div id="activity_equipment_1"><label><input type="checkbox">Shoes</label></div></div><div id="bike-equipment-wrapper"><select id="activity_equipment_2"><option value="">None</option><option value="2" data-end="2025-02-13">Bike</option></select></div></div></fieldset>
<input id="activity_routename" value="Old name">
<textarea id="activity_notes">My note</textarea>
<button type="button" class="route-name-load" data-url="/activity/1/route-name" data-csrf-token="route-token"
 data-loading-text="Searching" data-error-text="Failed">Find</button><small class="route-name-status"></small>
<fieldset id="fieldset-weather"><legend data-activity-fieldset-toggle="WEATHER"><button type="button" aria-expanded="true" aria-controls="fieldset-weather"><span>Weather</span></button></legend>
<select id="activity_weatherid"><option value="1">Unknown</option><option value="2">Sunny</option></select>
<input id="activity_weatherSource" name="activity[weatherSource]">
<div class="weatherdata-fields"><input id="activity_temperature" data-is-fahrenheit="0"><input id="activity_wind_speed" data-base-unit-factor="0.5"><input id="activity_wind_deg"><input id="activity_humidity"><input id="activity_pressure"></div>
<span class="weatherdata-source"></span>
<template data-weather-attribution="1">Source of weather data: © <a href="https://openweathermap.org/">OpenWeather</a> (ODbL)</template>
<template data-weather-attribution="2">Source of weather data: internal database</template>
<template data-weather-attribution="3">Source of weather data: Powered by Dark Sky</template>
<template data-weather-attribution="4">Source of weather data: <a href="https://meteostat.net/">Meteostat</a> (CC BY 4.0)</template>
<template data-weather-attribution="5">Source of weather data: <a href="https://open-meteo.com/">Open-Meteo</a> (CC BY 4.0)</template>
<button type="button" class="weatherdata-button-edit">Edit</button>
<button type="button" class="weatherdata-button-remove">Remove</button>
<button type="button" class="weatherdata-button-load">Load</button>
<span class="weatherdata-loading-text" hidden></span>
<div class="weatherdata-none-text" hidden><p><em>No weather data present</em></p></div>
</fieldset>
<fieldset id="fieldset-splits">
<ul class="splits"></ul>
<template class="split-prototype"><li class="flex">
<div class="split-distance"><label for="activity_splits___name___distance">Distance</label><input id="activity_splits___name___distance" name="activity[splits][__name__][distance]"></div>
<div class="split-duration"><input name="activity[splits][__name__][duration]"></div>
<div class="split-intensity"><select name="activity[splits][__name__][intensity]"><option value="">Active</option><option value="R">Rest</option></select></div>
<button type="button" class="split-copy">Copy</button>
<button type="button" class="split-remove">Remove</button>
</li></template>
<button type="button" class="add-split">Add</button>
<button type="button" class="sum-splits">Sum</button>
<button type="button" class="round-splits">Round</button>
<button type="button" class="active-splits">Active</button>
<button type="button" class="rest-splits">Rest</button>
<button type="button" class="alternate-splits-active">Alternate active</button>
<button type="button" class="alternate-splits-rest">Alternate rest</button>
</fieldset>
<fieldset id="fieldset-remove-data-series"><label><input id="remove-checked" type="checkbox" checked>Removed</label><label><input id="remove-unchecked" type="checkbox">Retained</label></fieldset>
<input type="hidden" id="activity_next-multi-editor" value="">
<input type="submit" value="Save">
</form>
<pre id="result">pending</pre>
"""

SCRIPT = (DOM_HELPERS + r"""
try {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    let request;
    let response = {empty: true, sources: [{source: 'darksky', reason: 'no_data'}]};
    let networkFailure = false;
    const flush = async () => {
        for (let i = 0; i < 12; i++) await Promise.resolve();
    };
    const jsonResponse = data => ({ok: true, redirected: false, headers: new Headers(), json: async () => data});
    const checkHeaders = options => {
        const headers = new Headers(options.headers);
        equal(headers.get('X-Requested-With'), 'XMLHttpRequest');
        equal(headers.get('Accept'), 'application/json');
        equal(options.credentials, 'same-origin');
    };
    window.fetch = (url, options) => {
        request = url;
        equal(options.method ?? 'GET', 'GET');
        checkHeaders(options);
        return networkFailure ? Promise.reject(new TypeError('Network failure')) : Promise.resolve(jsonResponse(response));
    };
    const activityForm = createActivityForm();
    equal(Object.keys(activityForm).sort().join(','), 'init,setOptions');
    const activityFormTemplate = selectElements('#activity').map(element => element.cloneNode(true));
    const initialize = () => initializeActivityForm({ document, activityForm });
    setControlValue(selectElements('#activity_temperature'), '  ');
    equal([...new FormData(document.getElementById('activity')).keys()].some(name => name.includes('__name__')), false);
    equal(typeof window.jQuery, 'undefined');
    equal(typeof window.$, 'undefined');
    initialize();
    equal(readControlValue(selectElements('#activity_temperature')[0]), '');
    equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], false);
    equal(readControlValue(selectElements('#activity_pace')[0]), '5:00');
    equal(selectElements('#pace-unit').map(element => element.textContent).join(''), 'min/km');
    equal(readControlValue(selectElements('#activity_kcal')[0]), '500');
    equal(readControlValue(selectElements('#activity_kcalSource')[0]), 'estimated');
    equal(document.getElementById('activity_type').value, '11');
    equal(document.querySelector('option[value="21"]').disabled, true);
    equal(document.getElementById('run-equipment-wrapper').hidden, false);
    equal(document.getElementById('bike-equipment-wrapper').hidden, true);
    equal(document.getElementById('run-specific').disabled, false);
    equal(document.getElementById('bike-specific').disabled, true);
    equal(document.getElementById('remove-checked').parentElement.hidden, true);
    equal(document.getElementById('remove-checked').disabled, false);
    equal(document.getElementById('remove-unchecked').parentElement.hidden, false);
    const change = element => element.dispatchEvent(new Event('change', {bubbles: true}));
    const originalCalories = document.getElementById('activity_kcal');
    const replacementCalories = originalCalories.cloneNode(true);
    originalCalories.replaceWith(replacementCalories);
    replacementCalories.value = '510';
    change(replacementCalories);
    equal(readControlValue(selectElements('#activity_kcalSource')[0]), 'manual');
    change(setControlValue(selectElements('#activity_s'), '1:00:00')[0]);
    equal(readControlValue(selectElements('#activity_pace')[0]), '6:00');
    const externalDuration = document.createElement('input');
    externalDuration.id = 'activity_s';
    externalDuration.value = '3:00:00';
    document.body.append(externalDuration);
    change(externalDuration);
    equal(readControlValue(selectElements('#activity_pace')[0]), '6:00');
    externalDuration.remove();
    equal(readControlValue(selectElements('#activity_kcal')[0]), '600');
    equal(readControlValue(selectElements('#activity_kcalSource')[0]), 'estimated');
    const sport = document.getElementById('activity_sport');
    const bike = new Option('Biking', '2');
    Object.assign(bike.dataset, {energy: '400', internal: '2', equipmentTypes: '[2]', speed: '6',
        power: '1', outside: '1', distances: '1', privacy: '1', activityType: '21'});
    sport.add(bike);
    const externalSportControl = document.createElement('input');
    externalSportControl.className = 'only-specific-sports only-sport-2';
    externalSportControl.disabled = true;
    externalSportControl.style.display = 'none';
    document.body.append(externalSportControl);
    sport.value = '2';
    change(sport);
    equal(externalSportControl.disabled, true);
    equal(getComputedStyle(externalSportControl).display, 'none');
    externalSportControl.remove();
    equal(document.getElementById('activity_type').value, '21');
    equal(document.querySelector('option[value="11"]').disabled, true);
    equal(document.querySelector('option[value="21"]').disabled, false);
    equal(document.getElementById('run-specific').disabled, true);
    equal(document.getElementById('bike-specific').disabled, false);
    equal(document.querySelector('.only-running').hidden, true);
    equal(document.querySelector('.only-not-running').hidden, false);
    equal(document.querySelector('.only-power').hidden, false);
    equal(document.getElementById('run-equipment-wrapper').hidden, true);
    equal(document.getElementById('bike-equipment-wrapper').hidden, false);
    equal(document.getElementById('activity_is_public').checked, false);
    const bikeEquipment = document.getElementById('activity_equipment_2');
    bikeEquipment.value = '2';
    change(setControlValue(selectElements('#activity_time_date'), '2025-02-14')[0]);
    equal(bikeEquipment.options[1].disabled, true);
    equal(bikeEquipment.value, '');
    change(setControlValue(selectElements('#activity_time_date'), '2025-02-13')[0]);
    equal(bikeEquipment.options[1].disabled, false);
    equal(bikeEquipment.value, '');
    equal(readControlValue(selectElements('#activity_pace')[0]), '10.0');
    equal(selectElements('#pace-unit').map(element => element.textContent).join(''), 'km/h');
    equal(readControlValue(selectElements('#activity_kcal')[0]), '400');
    sport.value = '1';
    change(sport);
    equal(readControlValue(selectElements('#activity_pace')[0]), '6:00');
    equal(readControlValue(selectElements('#activity_kcal')[0]), '600');
    equal(document.getElementById('activity_is_public').checked, true);
    equal(document.getElementById('activity_type').value, '11');
    activityForm.setOptions({isNew: false});
    document.getElementById('activity_type').value = '12';
    change(sport);
    equal(document.getElementById('activity_type').value, '12');
    sport.value = '2';
    change(sport);
    equal(document.getElementById('activity_type').value, '');
    activityForm.setOptions({isNew: true});
    sport.value = '1';
    change(sport);
    change(setControlValue(selectElements('#activity_pulseAvg'), '150')[0]);
    equal(readControlValue(selectElements('#activity_kcal')[0]), '600');
    activityForm.setOptions({heartRateEnergyModel: {offset: -500, slope: 9}});
    change(selectElements('#activity_pulseAvg')[0]);
    equal(readControlValue(selectElements('#activity_kcal')[0]), '850');
    change(setControlValue(selectElements('#activity_pulseAvg'), '50')[0]);
    equal(readControlValue(selectElements('#activity_kcal')[0]), '600');
    change(setControlValue(selectElements('#activity_pulseAvg'), '')[0]);
    equal(readControlValue(selectElements('#activity_kcal')[0]), '600');
    activityForm.setOptions({heartRateEnergyModel: null});
    change(changeElements(selectElements('#activity_is_race'), element => { element['checked'] = true; })[0]);
    equal(getComputedStyle(selectElements('.only-race')[0]).getPropertyValue('display'), 'block');
    change(changeElements(selectElements('#activity_is_race'), element => { element['checked'] = false; })[0]);
    equal(getComputedStyle(selectElements('.only-race')[0]).getPropertyValue('display'), 'none');
    const datedEquipment = document.createElement('div');
    datedEquipment.className = 'depends-on-date';
    datedEquipment.innerHTML = '<label><input type="checkbox" data-start="2025-02-14" checked>Equipment</label>';
    document.getElementById('fieldset-equipment').append(datedEquipment);
    const availableEquipment = datedEquipment.querySelector('input');
    change(setControlValue(selectElements('#activity_time_date'), '2025-02-13')[0]);
    equal(availableEquipment.disabled, true);
    equal(availableEquipment.checked, false);
    change(setControlValue(selectElements('#activity_time_date'), '2025-02-14')[0]);
    equal(availableEquipment.disabled, false);
    equal(availableEquipment.checked, false);
    datedEquipment.remove();
    change(setControlValue(selectElements('#activity_time_date'), '2025-02-13')[0]);
    equal(document.querySelectorAll('template.split-prototype').length, 1);
    document.querySelector('.add-split').click();
    const firstSplit = selectElements('.splits li:first-child');
    setControlValue(firstSplit.flatMap(element => selectElements('.split-distance input', element)), '2.50');
    setControlValue(firstSplit.flatMap(element => selectElements('.split-duration input', element)), '12:34');
    setControlValue(firstSplit.flatMap(element => selectElements('.split-intensity select', element)), 'R');
    document.querySelector('.add-split').click();
    const secondSplit = selectElements('.splits li:last-child');
    equal(selectElements('.splits li').length, 2);
    equal(firstSplit[0] === secondSplit[0], false);
    equal(readControlValue(firstSplit.flatMap(element => selectElements('.split-distance input', element))[0]), '2.50');
    equal(readControlValue(firstSplit.flatMap(element => selectElements('.split-duration input', element))[0]), '12:34');
    equal(readControlValue(firstSplit.flatMap(element => selectElements('.split-intensity select', element))[0]), 'R');
    equal(readControlValue(secondSplit.flatMap(element => selectElements('.split-distance input', element))[0]), '1.00');
    equal(readControlValue(secondSplit.flatMap(element => selectElements('.split-duration input', element))[0]), '6:00');
    equal(readControlValue(secondSplit.flatMap(element => selectElements('.split-intensity select', element))[0]), '');
    equal((secondSplit.flatMap(element => selectElements('.split-distance label', element))[0]?.getAttribute('for') ?? undefined), (secondSplit.flatMap(element => selectElements('.split-distance input', element))[0]?.getAttribute('id') ?? undefined));
    firstSplit.flatMap(element => selectElements('.split-copy', element))[0].click();
    const copiedSplit = [selectElements('.splits li').at(1)];
    equal(selectElements('.splits li').length, 3);
    equal(readControlValue(copiedSplit.flatMap(element => selectElements('.split-distance input', element))[0]), '2.50');
    equal(readControlValue(copiedSplit.flatMap(element => selectElements('.split-duration input', element))[0]), '12:34');
    equal(readControlValue(copiedSplit.flatMap(element => selectElements('.split-intensity select', element))[0]), 'R');
    const lapIds = [...document.querySelectorAll('.splits input, .splits select')].map(control => control.id);
    equal(new Set(lapIds).size, lapIds.length);
    for (const label of document.querySelectorAll('.splits label[for]')) {
        equal(label.closest('li').querySelector('.split-distance input').id, label.htmlFor);
    }
    setControlValue(copiedSplit.flatMap(element => selectElements('.split-distance input', element)), '2.46');
    document.querySelector('.round-splits').click();
    equal(readControlValue(copiedSplit.flatMap(element => selectElements('.split-distance input', element))[0]), '2.50');
    document.querySelector('.alternate-splits-active').click();
    equal(selectElements('.splits .split-intensity select').map((select, _) => select.value).join(','), ',R,');
    document.querySelector('.alternate-splits-rest').click();
    equal(selectElements('.splits .split-intensity select').map((select, _) => select.value).join(','), 'R,,R');
    document.querySelector('.rest-splits').click();
    equal(selectElements('.splits .split-intensity select').map((select, _) => select.value).join(','), 'R,R,R');
    document.querySelector('.active-splits').click();
    equal(selectElements('.splits .split-intensity select').map((select, _) => select.value).join(','), ',,');
    firstSplit.flatMap(element => selectElements('.split-remove', element))[0].click();
    copiedSplit.flatMap(element => selectElements('.split-remove', element))[0].click();
    equal(selectElements('.splits li').length, 1);
    equal(selectElements('.splits li:first-child')[0] === secondSplit[0], true);
    equal((secondSplit.flatMap(element => selectElements('.split-distance input', element))[0]?.getAttribute('name') ?? undefined), 'activity[splits][0][distance]');
    equal((secondSplit.flatMap(element => selectElements('.split-duration input', element))[0]?.getAttribute('name') ?? undefined), 'activity[splits][0][duration]');
    equal((secondSplit.flatMap(element => selectElements('.split-intensity select', element))[0]?.getAttribute('name') ?? undefined), 'activity[splits][0][intensity]');
    selectElements('.split-copy')[0].click();
    equal(selectElements('.splits li').length, 2);
    equal((selectElements('.splits li:last-child .split-distance input')[0]?.getAttribute('name') ?? undefined), 'activity[splits][1][distance]');
    document.querySelector('.sum-splits').click();
    equal(readControlValue(selectElements('#activity_distance')[0]), '2.00');
    equal(readControlValue(selectElements('#activity_s')[0]), '00:12:00');
    equal(readControlValue(selectElements('#activity_pace')[0]), '6:00');
    selectElements('.splits li:first-child .split-remove')[0].click();
    equal(selectElements('.splits li').length, 1);
    equal((selectElements('.splits li:first-child .split-distance input')[0]?.getAttribute('name') ?? undefined), 'activity[splits][0][distance]');
    equal(new FormData(document.getElementById('activity')).get('activity[splits][0][intensity]'), '');
    setControlValue(selectElements('#activity_s'), '1:02:59');
    const globalsBeforeWeather = Object.fromEntries(['elements', 'min', 'i', 'tt'].map(
        name => [name, Object.prototype.hasOwnProperty.call(window, name)]
    ));
    const weatherButton = document.querySelector('.weatherdata-button-load');
    weatherButton.replaceWith(weatherButton.cloneNode(true));
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(request, '_internal/service/weather?date=2025-2-13T10:31');
    for (const name of ['elements', 'min', 'i', 'tt']) {
        equal(Object.prototype.hasOwnProperty.call(window, name), globalsBeforeWeather[name]);
    }
    equal(selectElements('.weatherdata-diagnostics li').map(element => element.textContent).join(''), 'Dark Sky: keine Daten verfügbar');
    const noWeatherMessage = selectElements('.weatherdata-none-text p em')[0];
    const checkPlaceholder = () => {
        equal(selectElements('.weatherdata-none-text p em')[0] === noWeatherMessage, true);
        equal(noWeatherMessage.textContent, 'No weather data present');
    };
    checkPlaceholder();
    response = {empty: true, sources: [{source: 'openweathermap', reason: 'rate_limited'}]};
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(selectElements('.weatherdata-diagnostics li').length, 1);
    equal(selectElements('.weatherdata-diagnostics li').map(element => element.textContent).join(''), 'OpenWeatherMap: Abfragelimit überschritten');
    checkPlaceholder();

    for (const emptyResponse of [{empty: true}, {empty: true, sources: []}]) {
        response = {empty: true, sources: [{source: 'darksky', reason: 'no_data'}]};
        document.querySelector('.weatherdata-button-load').click();
        await flush();
        equal(selectElements('.weatherdata-diagnostics li').length, 1);
        response = emptyResponse;
        document.querySelector('.weatherdata-button-load').click();
        await flush();
        equal(selectElements('.weatherdata-diagnostics').length, 0);
        equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], false);
        checkPlaceholder();
    }

    response = {empty: true, sources: [{source: 'darksky', reason: 'no_data'}]};
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(selectElements('.weatherdata-diagnostics li').length, 1);
    networkFailure = true;
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(selectElements('.weatherdata-diagnostics').length, 0);
    equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], false);
    checkPlaceholder();
    networkFailure = false;

    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(selectElements('.weatherdata-diagnostics li').length, 1);
    document.querySelector('.weatherdata-button-remove').click();
    equal(selectElements('.weatherdata-diagnostics').length, 0);
    equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], false);
    checkPlaceholder();

    const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    equal(timezone, window.expectedTimezone);
    const checkMidpoint = async (date, time, duration, expected) => {
        setControlValue(selectElements('#activity_time_date'), date);
        setControlValue(selectElements('#activity_time_time'), time);
        setControlValue(selectElements('#activity_s'), duration);
        document.querySelector('.weatherdata-button-load').click();
        await flush();
        equal(request, '_internal/service/weather?date=' + expected);
    };
    for (const [duration, expected] of [
        ['120', '10:1'],
        ['3:54,2', '10:1'],
        ['3:54.2', '10:1'],
        ['1:02:59', '10:31'],
        ['1d 02:00:00', '23:0'],
        ['27:00:00', '23:30'],
        ['invalid', '10:0'],
        ['-120', '10:0'],
        ['1e20', '10:0'],
        ['', '10:0']
    ]) {
        await checkMidpoint('2025-02-13', '10:00', duration, '2025-2-13T' + expected);
    }
    await checkMidpoint('2025-02-13', '10:00:45', '30', '2025-2-13T10:1');
    await checkMidpoint('2025-02-13', '23:50', '30:00', '2025-2-14T0:5');
    await checkMidpoint('2025-02-13', '10:00', '2d 02:00:00', '2025-2-14T11:0');

    const transitions = {
        UTC: [
            ['2025-03-30', '01:45', '1:00:00', '2025-3-30T2:15'],
            ['2025-10-26', '01:45', '4:00:00', '2025-10-26T3:45']
        ],
        'Europe/Berlin': [
            ['2025-03-30', '01:45', '1:00:00', '2025-3-30T3:15'],
            ['2025-10-26', '01:45', '4:00:00', '2025-10-26T2:45']
        ],
        'America/New_York': [
            ['2025-03-09', '01:45', '1:00:00', '2025-3-9T3:15'],
            ['2025-11-02', '00:45', '4:00:00', '2025-11-2T1:45']
        ]
    };
    for (const scenario of transitions[timezone]) await checkMidpoint(...scenario);

    const formatDate = date => date.getFullYear() + '-' + (date.getMonth() + 1) +
        '-' + date.getDate() + 'T' + date.getHours() + ':' + date.getMinutes();
    setControlValue(selectElements('#activity_time_date'), 'invalid');
    setControlValue(selectElements('#activity_s'), '4:00:00');
    const before = formatDate(new Date());
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    const after = formatDate(new Date());
    equal([before, after].some(value => request === '_internal/service/weather?date=' + value), true);
    await checkMidpoint('2025-02-13', '10:00', '1:02:59', '2025-2-13T10:31');

    const markup = '<b data-weather-test>untrusted</b>';
    response = {empty: true, sources: [{source: markup, reason: markup}]};
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(selectElements('.weatherdata-diagnostics li').map(element => element.textContent).join(''), markup + ': ' + markup);
    equal(selectElements('.weatherdata-diagnostics strong').map(element => element.textContent).join(''), markup);
    equal(selectElements('[data-weather-test]').length, 0);

    response = {empty: false, weatherid: 1, temperature: 18, source: {id: 2, name: markup},
        location: {name: markup}};
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(selectElements('.weatherdata-source').map(element => element.textContent).join(''), 'Source of weather data: internal database (' + markup + ')');
    equal(selectElements('[data-weather-test]').length, 0);
    equal(readControlValue(selectElements('#activity_temperature')[0]), '18');
    equal(selectElements('.weatherdata-source')[0]?.['hidden'], false);
    equal(selectElements('.weatherdata-diagnostics').length, 0);
    checkPlaceholder();
    const temperatureField = document.getElementById('activity_temperature');
    temperatureField.dataset.isFahrenheit = '1';
    Object.assign(response, {weatherid: 2, temperature: 20, wind_speed: 4, wind_deg: 90, humidity: 58, pressure: 1014});
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(temperatureField.value, '68');
    equal(document.getElementById('activity_weatherid').value, '2');
    equal(document.getElementById('activity_wind_speed').value, '8');
    equal(document.getElementById('activity_wind_deg').value, '90');
    equal(document.getElementById('activity_humidity').value, '58');
    equal(document.getElementById('activity_pressure').value, '1014');
    temperatureField.dataset.isFahrenheit = '0';
    Object.assign(response, {weatherid: 1, temperature: 18});

    for (const [location, expected] of [
        [{lat: 52.26, lng: 10.52}, '52.26 °N, 10.52 °E'],
        [{lat: -33.87, lng: -70.67}, '33.87 °S, 70.67 °W'],
        [{lat: 0, lng: -78.45}, '0.00 °N, 78.45 °W'],
        [{lat: 51.48, lng: 0}, '51.48 °N, 0.00 °E'],
        [{name: 'Named location', lat: 52.26, lng: 10.52}, 'Named location'],
        [{lat: null, lng: 10.52}, ''],
        [{lat: 52.26, lng: null}, ''],
        [{lat: 52.26}, '']
    ]) {
        response.location = location;
        document.querySelector('.weatherdata-button-load').click();
        await flush();
        equal(selectElements('.weatherdata-source').map(element => element.textContent).join(''), 'Source of weather data: internal database' + (expected ? ' (' + expected + ')' : ''));
    }

    // The response provides only an ID to select the server-rendered credit.
    for (const [id, label, url] of [
        [1, '© OpenWeather (ODbL)', 'https://openweathermap.org/'],
        [2, 'internal database', null],
        [3, 'Powered by Dark Sky', null],
        [4, 'Meteostat (CC BY 4.0)', 'https://meteostat.net/'],
        [5, 'Open-Meteo (CC BY 4.0)', 'https://open-meteo.com/'],
        [255, '', null],
        [null, '', null],
        ['5"><img data-weather-test>', '', null]
    ]) {
        response.source = {id, name: markup};
        response.location = {};
        document.querySelector('.weatherdata-button-load').click();
        await flush();
        equal(selectElements('.weatherdata-source').map(element => element.textContent).join(''), label ? 'Source of weather data: ' + label : '');
        equal(selectElements('.weatherdata-source a').length, url ? 1 : 0);
        if (url) equal((selectElements('.weatherdata-source a')[0]?.getAttribute('href') ?? undefined), url);
        equal(selectElements('[data-weather-test]').length, 0);
    }

    activityForm.setOptions({loadWeather: true});
    response = {empty: true, sources: [{source: 'darksky', reason: 'no_data'}]};
    for (const fail of [false, true]) {
        networkFailure = fail;
        change(selectElements('#activity_time_date')[0]);
        await flush();
        equal(selectElements('.weatherdata-source')[0]?.['hidden'], false);
        equal(readControlValue(selectElements('#activity_temperature')[0]), '18');
        equal(selectElements('.weatherdata-loading-text')[0]?.['hidden'], true);
    }
    document.querySelector('.weatherdata-button-load').click();
    await flush();
    equal(selectElements('.weatherdata-source')[0]?.['hidden'], true);
    equal(selectElements('.weatherdata-button-edit')[0]?.['hidden'], false);
    equal(selectElements('.weatherdata-diagnostics').length, 0);
    checkPlaceholder();
    const checkDeferred = (resolve, reject) => ({
        async resolve(data) { resolve(jsonResponse(data)); await flush(); },
        async reject() { reject(new TypeError('Network failure')); await flush(); },
        async malformed() { resolve({...jsonResponse(null), json: async () => { throw new SyntaxError('Not JSON'); }}); await flush(); }
    });
    let routeNameRequest;
    window.fetch = (url, options) => new Promise((resolve, reject) => {
        equal(url, '/activity/1/route-name');
        equal(options.method, 'POST');
        checkHeaders(options);
        equal(options.body.get('_token'), 'route-token');
        equal(options.body.get('notes'), 'My note');
        routeNameRequest = checkDeferred(resolve, reject);
    });
    const checkRouteName = (name, notes, status) => {
        equal(readControlValue(selectElements('#activity_routename')[0]), name);
        equal(readControlValue(selectElements('#activity_notes')[0]), notes);
        equal(selectElements('.route-name-status').map(element => element.textContent).join(''), status);
        equal(selectElements('.route-name-load')[0]?.['disabled'], status === 'Searching');
        equal(selectElements('#activity_notes')[0]?.['readOnly'], status === 'Searching');
    };
    const routeButton = document.querySelector('.route-name-load');
    routeButton.replaceWith(routeButton.cloneNode(true));
    document.querySelector('.route-name-load').click();
    checkRouteName('Old name', 'My note', 'Searching');
    const startedRequest = routeNameRequest;
    document.querySelector('.route-name-load').click();
    equal(routeNameRequest, startedRequest);
    await routeNameRequest.reject();
    checkRouteName('Old name', 'My note', 'Failed');
    document.querySelector('.route-name-load').click();
    await routeNameRequest.malformed();
    checkRouteName('Old name', 'My note', 'Failed');
    document.querySelector('.route-name-load').click();
    await routeNameRequest.resolve({message: 'Not found'});
    checkRouteName('Old name', 'My note', 'Not found');
    document.querySelector('.route-name-load').click();
    await routeNameRequest.resolve({routeName: '<b>New</b> name', notes: 'My note and hut', message: 'Filled in'});
    checkRouteName('<b>New</b> name', 'My note and hut', 'Filled in');

    const pending = [];
    window.fetch = (url, options) => new Promise((resolve, reject) => {
        checkHeaders(options);
        equal(options.method ?? 'GET', 'GET');
        pending.push(checkDeferred(resolve, reject));
    });
    const loadWeather = () => {
        document.querySelector('.weatherdata-button-load').click();
        return pending.shift();
    };
    const weatherResponse = (temperature, id) => ({
        empty: false, weatherid: 1, temperature, source: {id, name: markup}
    });
    const checkWeather = (temperature, name) => {
        equal(readControlValue(selectElements('#activity_temperature')[0]), String(temperature));
        equal(selectElements('.weatherdata-source').map(element => element.textContent).join(''), 'Source of weather data: ' + name);
        equal(selectElements('.weatherdata-source')[0]?.['hidden'], false);
        equal(selectElements('.weatherdata-loading-text')[0]?.['hidden'], true);
        equal(selectElements('.weatherdata-diagnostics').length, 0);
    };

    let older = loadWeather();
    let newer = loadWeather();
    await newer.resolve(weatherResponse(21, 5));
    await older.resolve(weatherResponse(11, 4));
    checkWeather(21, 'Open-Meteo (CC BY 4.0)');

    older = loadWeather();
    newer = loadWeather();
    await older.reject();
    equal(selectElements('.weatherdata-loading-text')[0]?.['hidden'], false);
    equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], true);
    await newer.resolve(weatherResponse(22, 4));
    checkWeather(22, 'Meteostat (CC BY 4.0)');

    older = loadWeather();
    newer = loadWeather();
    await newer.resolve(weatherResponse(23, 5));
    await older.resolve({empty: true, sources: [{source: 'darksky', reason: 'no_data'}]});
    checkWeather(23, 'Open-Meteo (CC BY 4.0)');

    older = loadWeather();
    newer = loadWeather();
    await newer.resolve(weatherResponse(24, 4));
    await older.reject();
    checkWeather(24, 'Meteostat (CC BY 4.0)');

    older = loadWeather();
    newer = loadWeather();
    await newer.reject();
    await older.resolve(weatherResponse(10, 5));
    equal(selectElements('.weatherdata-source')[0]?.['hidden'], true);
    equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], false);
    equal(selectElements('.weatherdata-loading-text')[0]?.['hidden'], true);
    equal(readControlValue(selectElements('#activity_temperature')[0]), '24');

    const checkRemovedWeather = () => {
        equal(readControlValue(selectElements('#activity_temperature')[0]), '');
        equal(readControlValue(selectElements('#activity_weatherSource')[0]), '');
        equal(selectElements('.weatherdata-source').map(element => element.textContent).join(''), '');
        equal(selectElements('.weatherdata-source')[0]?.['hidden'], true);
        equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], false);
        equal(selectElements('.weatherdata-loading-text')[0]?.['hidden'], true);
        equal(selectElements('.weatherdata-diagnostics').length, 0);
        checkPlaceholder();
    };
    for (const complete of [
        entry => entry.resolve(weatherResponse(12, 4)),
        entry => entry.resolve({empty: true, sources: [{source: 'darksky', reason: 'no_data'}]}),
        entry => entry.reject()
    ]) {
        await loadWeather().resolve(weatherResponse(25, 5));
        const outstanding = loadWeather();
        document.querySelector('.weatherdata-button-remove').click();
        checkRemovedWeather();
        await complete(outstanding);
        checkRemovedWeather();
    }

    older = loadWeather();
    document.querySelector('.weatherdata-button-remove').click();
    newer = loadWeather();
    await older.resolve(weatherResponse(13, 4));
    equal(selectElements('.weatherdata-loading-text')[0]?.['hidden'], false);
    equal(readControlValue(selectElements('#activity_temperature')[0]), '');
    await newer.resolve(weatherResponse(26, 5));
    checkWeather(26, 'Open-Meteo (CC BY 4.0)');

    for (const complete of [
        entry => entry.resolve(weatherResponse(12, 4)),
        entry => entry.resolve({empty: true, sources: [{source: 'darksky', reason: 'no_data'}]}),
        entry => entry.reject()
    ]) {
        const outstanding = loadWeather();
        const replacementForm = activityFormTemplate.map(element => element.cloneNode(true));
        setControlValue(replacementForm.flatMap(element => selectElements('#activity_temperature', element)), '33');
        setControlValue(replacementForm.flatMap(element => selectElements('#activity_weatherSource', element)), '1');
        changeElements(selectElements('#activity'), element => element.replaceWith(...fixtureContent(replacementForm)));
        activityForm.init(replacementForm[0], {isNew: false, loadWeather: false});
        equal(pending.length, 0);
        checkWeather(33, '© OpenWeather (ODbL)');
        await complete(outstanding);
        checkWeather(33, '© OpenWeather (ODbL)');
        equal(readControlValue(selectElements('#activity_weatherSource')[0]), '1');
        equal(selectElements('.weatherdata-none-text')[0]?.['hidden'], true);
    }
    await loadWeather().resolve(weatherResponse(34, 5));
    checkWeather(34, 'Open-Meteo (CC BY 4.0)');
    for (const [id, label] of [[2, 'internal database'], [3, 'Powered by Dark Sky'],
        [4, 'Meteostat (CC BY 4.0)'], [5, 'Open-Meteo (CC BY 4.0)']]) {
        const replacementForm = activityFormTemplate.map(element => element.cloneNode(true));
        setControlValue(replacementForm.flatMap(element => selectElements('#activity_temperature', element)), '35');
        setControlValue(replacementForm.flatMap(element => selectElements('#activity_weatherSource', element)), String(id));
        changeElements(selectElements('#activity'), element => element.replaceWith(...fixtureContent(replacementForm)));
        activityForm.init(replacementForm[0], {isNew: false, loadWeather: false});
        checkWeather(35, label);
    }
    const currentForm = selectElements('#activity');
    activityForm.init(currentForm[0], {isNew: false, loadWeather: true});
    activityForm.init(currentForm[0], {isNew: false, loadWeather: true});
    equal(pending.length, 0);
    change(setControlValue(currentForm.flatMap(element => selectElements('#activity_time_date', element)), '2025-02-14')[0]);
    equal(pending.length, 1);
    await pending.shift().resolve(weatherResponse(36, 5));
    checkWeather(36, 'Open-Meteo (CC BY 4.0)');


    changeElements(selectElements('body'), element => element.append(...fixtureContent('<table id="multi-editor-navigation"><tbody>' +
        '<tr class="link highlight" data-activity="10"></tr>' +
        '<tr class="link edited" data-activity="20"></tr>' +
        '<tr class="link" data-activity="30"></tr></tbody></table>')));
    const navigation = selectElements('#multi-editor-navigation');
    const multiForm = activityFormTemplate.map(element => element.cloneNode(true));
    const continueLabel = 'Save & "continue"';
    setAttributes(multiForm, {
        'data-activity-form-is-new': 'false',
        'data-activity-form-calculate-calories': 'false',
        'data-activity-form-load-weather': 'false',
        'data-activity-form-multi-id': '20',
        'data-activity-form-continue-label': continueLabel
    });
    setControlValue(multiForm.flatMap(element => selectElements('#activity_kcal', element)), '123');
    changeElements(selectElements('#activity'), element => element.replaceWith(...fixtureContent(multiForm)));
    initialize();
    equal(navigation.flatMap(element => selectElements('tr[data-activity="10"]', element)).some(element => element.classList.contains('edited')), true);
    equal((navigation.flatMap(element => selectElements('tr.highlight', element))[0]?.getAttribute('data-activity') ?? undefined), '20');
    equal(navigation.flatMap(element => selectElements('tr.highlight', element)).some(element => element.classList.contains('edited')), false);
    equal(readControlValue(multiForm.flatMap(element => selectElements('#activity_next-multi-editor', element))[0]), '30');
    equal(readControlValue(multiForm.flatMap(element => selectElements('input[type=submit]', element))[0]), continueLabel);
    change(setControlValue(multiForm.flatMap(element => selectElements('#activity_s', element)), '1:00:00')[0]);
    equal(readControlValue(multiForm.flatMap(element => selectElements('#activity_kcal', element))[0]), '123');
    equal(pending.length, 0);

    const lastForm = setAttributes(activityFormTemplate.map(element => element.cloneNode(true)), {
        'data-activity-form-is-new': 'false',
        'data-activity-form-multi-id': '30',
        'data-activity-form-continue-label': continueLabel
    });
    changeElements(selectElements('#activity'), element => element.replaceWith(...fixtureContent(lastForm)));
    initialize();
    equal((navigation.flatMap(element => selectElements('tr.highlight', element))[0]?.getAttribute('data-activity') ?? undefined), '30');
    equal(readControlValue(lastForm.flatMap(element => selectElements('#activity_next-multi-editor', element))[0]), '');
    equal(readControlValue(lastForm.flatMap(element => selectElements('input[type=submit]', element))[0]), 'Save');

    const normalForm = activityFormTemplate.map(element => element.cloneNode(true));
    changeElements(selectElements('#activity'), element => element.replaceWith(...fixtureContent(normalForm)));
    initialize();
    equal((navigation.flatMap(element => selectElements('tr.highlight', element))[0]?.getAttribute('data-activity') ?? undefined), '30');
    equal(readControlValue(normalForm.flatMap(element => selectElements('input[type=submit]', element))[0]), 'Save');

    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
""")


def main():
    browser = sys.argv[1]
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    assert manifest["isProd"] is True
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        application_script((ROOT / "public" / path.lstrip("/")).as_uri())
        for path in scripts
    )
    module = (ROOT / "assets/modules/activity-form.mjs").as_uri()
    initializer = (ROOT / "assets/modules/activity-form-initializer.mjs").as_uri()
    for timezone in ("UTC", "Europe/Berlin", "America/New_York"):
        for mode in ("production", "module"):
            run(browser, tags, module, initializer, mode, timezone)
        run_deferred(browser, tags, timezone)
    print("Activity form production and source module factories and Vite lifecycle passed across three timezones.")


def run(browser, tags, module, initializer, mode, timezone):
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "activity.html"
        entries = json.loads((ROOT / "public/build/entrypoints.json").read_text())
        editor = next(path for path in entries["entryPoints"]["runtime-full"]["dynamic"]
                      if path.startswith("build/activity-form-"))
        if mode == "production":
            module = (ROOT / "public" / editor).as_uri()
        setup = (
            f'<script type="module">import {{ createActivityForm }} from "{module}";'
            f'import {{ initializeActivityForm }} from "{initializer}";'
            + "document.getElementById('activity').setAttribute('data-activity-form', 'true');"
            + f'{SCRIPT}</script>'
        )
        page.write_text(
            FIXTURE.replace(' data-activity-form="true"', '', 1)
            + f'<script>window.expectedTimezone = "{timezone}";</script>'
            + tags + setup,
            encoding="utf-8",
        )
        assert_browser(browser, directory, page, timezone, mode)


def run_deferred(browser, tags, timezone):
    fixture = FIXTURE.replace('<form id="activity"', '<div id="activity-fixture"><form id="activity"').replace(
        '</form>', '</form></div>'
    )
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "index.html"
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        (directory / "source").symlink_to(ROOT / "assets/modules", target_is_directory=True)
        entries = json.loads((ROOT / "public/build/entrypoints.json").read_text())
        tags = "".join(application_script(f'/{path.lstrip("/")}')
                       for path in entries["entryPoints"]["runtime-full"]["js"])
        page.write_text(
            fixture + tags
            + (r"""<script>""" + DOM_HELPERS + r"""
const originalForm = document.getElementById('activity').outerHTML;
document.addEventListener('DOMContentLoaded', async () => {
    try {
        if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
        const equal = (actual, expected) => {
            if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
        };
        equal(typeof window.__runalyzeQueueFlush, 'undefined');
        equal(typeof window.__runalyzeShimFlushed, 'undefined');
        equal(typeof fixtureApp.initializeActivityForm, 'undefined');
        // The unmarked form loads its enhancement without bootstrapping the page.
        equal(fixtureApp.isReady(), false);
        for (let attempt = 0; !document.querySelector('#activity[data-activity-form-ready]') && attempt < 100; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 25));
        }
        equal(typeof fixtureApp.ActivityForm, 'undefined');
        equal(readControlValue(selectElements('#activity_pace')[0]), '5:00');
        equal(readControlValue(selectElements('#activity_kcal')[0]), '500');

        const configRequests = [];
        const originalConfigFetch = window.fetch;
        equal(typeof fixtureApp.toggleFieldset, 'undefined');
        window.fetch = function(url, options) {
            if (url === '/settings/activity-form/field-visibility') {
                equal(options.method, 'POST');
                equal(options.credentials, 'same-origin');
                equal(new Headers(options.headers).get('X-Requested-With'), 'XMLHttpRequest');
                equal(options.body.get('_token'), 'fixture-csrf-token');
                equal(options.body.get('key'), 'WEATHER');
                configRequests.push(options.body.get('value'));
                return Promise.resolve(new Response(null, {status: 204}));
            }
            return originalConfigFetch.apply(this, arguments);
        };
        try {
            const weather = selectElements('#fieldset-weather');
            const equipment = selectElements('#fieldset-equipment');
            const weatherInitiallyCollapsed = weather.some(element => element.classList.contains('collapsed'));
            const weatherButton = weather.flatMap(element => selectElements('legend button', element))[0];
            equal(weatherButton.type, 'button');
            equal(weatherButton.getAttribute('aria-controls'), 'fieldset-weather');
            equal(weatherButton.getAttribute('aria-expanded'), String(!weatherInitiallyCollapsed));
            let submissions = 0;
            const onDisclosureSubmit = event => {
                event.preventDefault();
                submissions++;
            };
            document.getElementById('activity').addEventListener('submit', onDisclosureSubmit);
            equal(selectElements('#activity').some(element => element.getClientRects().length > 0), true);
            weatherButton.focus();
            equal(document.activeElement === weatherButton, true);
            weather.flatMap(element => selectElements('legend span', element))[0].click();
            equal(document.activeElement === weatherButton, true);
            equal(weatherButton.getAttribute('aria-expanded'), String(weatherInitiallyCollapsed));
            equal(weather.some(element => element.classList.contains('collapsed')), !weatherInitiallyCollapsed);
            equal(configRequests.join(','), String(weatherInitiallyCollapsed));

            fixtureApp.reinit();
            weatherButton.click();
            equal(document.activeElement === weatherButton, true);
            equal(weatherButton.getAttribute('aria-expanded'), String(!weatherInitiallyCollapsed));
            equal(weather.some(element => element.classList.contains('collapsed')), weatherInitiallyCollapsed);
            equal(configRequests.length, 2);
            equal(configRequests[1], String(!weatherInitiallyCollapsed));

            const form = selectElements('#activity')[0];
            const token = form.dataset.activityFormVisibilityToken;
            delete form.dataset.activityFormVisibilityToken;
            weatherButton.click();
            equal(weather.some(element => element.classList.contains('collapsed')), !weatherInitiallyCollapsed);
            equal(configRequests.length, 2);
            weatherButton.click();
            equal(weather.some(element => element.classList.contains('collapsed')), weatherInitiallyCollapsed);
            equal(configRequests.length, 2);
            form.dataset.activityFormVisibilityToken = token;

            const url = form.dataset.activityFormVisibilityUrl;
            delete form.dataset.activityFormVisibilityUrl;
            weatherButton.click();
            equal(weather.some(element => element.classList.contains('collapsed')), !weatherInitiallyCollapsed);
            equal(configRequests.length, 2);
            weatherButton.click();
            equal(weather.some(element => element.classList.contains('collapsed')), weatherInitiallyCollapsed);
            equal(configRequests.length, 2);
            form.dataset.activityFormVisibilityUrl = url;

            const equipmentInitiallyCollapsed = equipment.some(element => element.classList.contains('collapsed'));
            equipment.flatMap(element => selectElements('legend button', element))[0].click();
            equal((equipment.flatMap(element => selectElements('legend button', element))[0]?.getAttribute('aria-expanded') ?? undefined), String(equipmentInitiallyCollapsed));
            equal(equipment.some(element => element.classList.contains('collapsed')), !equipmentInitiallyCollapsed);
            equal(submissions, 0);
            document.getElementById('activity').removeEventListener('submit', onDisclosureSubmit);
            equal(configRequests.length, 2);

            changeElements(selectElements('body'), element => element.append(...fixtureContent('<fieldset id="unrelated-fieldset"><legend data-activity-fieldset-toggle="WEATHER">Unrelated</legend></fieldset>')));
            selectElements('#unrelated-fieldset legend')[0].click();
            equal(selectElements('#unrelated-fieldset').some(element => element.classList.contains('collapsed')), false);
            equal(configRequests.length, 2);
            changeElements(selectElements('#unrelated-fieldset'), element => element.remove());
        } finally {
            window.fetch = originalConfigFetch;
        }

        setControlValue(selectElements('#activity_kcal'), '123');
        document.querySelector('.add-split').click();
        fixtureApp.reinit();
        equal(readControlValue(selectElements('#activity_kcal')[0]), '123');
        equal(selectElements('.splits li').length, 1);
        document.querySelector('.add-split').click();
        equal(selectElements('.splits li').length, 2);

        changeElements(selectElements('body'), element => element.append(...fixtureContent('<table id="multi-editor-navigation"><tbody>' +
            '<tr class="link highlight" data-activity="10"></tr>' +
            '<tr class="link edited" data-activity="20"></tr>' +
            '<tr class="link" data-activity="30"></tr></tbody></table>')));
        const nextForm = setAttributes(parseMarkup(originalForm), {
            'data-activity-form-is-new': 'false',
            'data-activity-form-multi-id': '20',
            'data-activity-form-continue-label': 'Save & continue'
        });
        changeElements(nextForm.flatMap(element => selectElements('#activity_s', element)), element => element.setAttribute('value', '1:00:00'));
        let observedAfterRefresh = false;
        const refresh = fixtureApp.reinit;
        fixtureApp.reinit = () => {
            refresh();
            observedAfterRefresh = readControlValue(selectElements('#activity_pace')[0]) === '6:00';
        };

        const originalFixtureFetch = window.fetch;
        window.fetch = (url, options) => {
            equal(new URL(url).pathname, '/fixture');
            equal(options.method, 'GET');
            equal(options.headers.Accept, 'text/html, */*; q=0.01');
            return Promise.resolve({ok: true, status: 200, redirected: false, headers: new Headers(), text: async () => nextForm[0].outerHTML});
        };
        let observedBySuccess = false;
        try {
            const {createFragmentLoader} = await import('/source/fragment-loader.mjs');
            const loader = createFragmentLoader({browser: window, runalyze: fixtureApp});
            await loader.load([document.getElementById('activity-fixture')], 'fixture', null, {success: () => {
                equal(observedAfterRefresh, true);
                equal(readControlValue(selectElements('#activity_pace')[0]), '6:00');
                equal(readControlValue(selectElements('#activity_kcal')[0]), '600');
                equal((selectElements('#multi-editor-navigation tr.highlight')[0]?.getAttribute('data-activity') ?? undefined), '20');
                equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '30');
                equal(readControlValue(selectElements('#activity input[type=submit]')[0]), 'Save & continue');
                observedBySuccess = true;
            }});
        } finally {
            window.fetch = originalFixtureFetch;
        }
        fixtureApp.reinit = refresh;
        equal(observedBySuccess, true);

        changeElements(selectElements('#activity'), element => element.remove());
        fixtureApp.reinit();
        changeElements(selectElements('#activity-fixture'), element => element.append(...fixtureContent(originalForm)));
        fixtureApp.reinit();
        equal(typeof fixtureApp.ActivityForm, 'undefined');
        equal(readControlValue(selectElements('#activity_pace')[0]), '5:00');
        equal(readControlValue(selectElements('#activity_kcal')[0]), '500');
        const replacementEquipment = selectElements('#fieldset-equipment');
        const replacementInitiallyCollapsed = replacementEquipment.some(element => element.classList.contains('collapsed'));
        replacementEquipment.flatMap(element => selectElements('legend button', element))[0].click();
        equal(replacementEquipment.some(element => element.classList.contains('collapsed')), !replacementInitiallyCollapsed);
        equal((replacementEquipment.flatMap(element => selectElements('legend button', element))[0]?.getAttribute('aria-expanded') ?? undefined), String(replacementInitiallyCollapsed));

        changeElements(selectElements('#multi-editor-navigation, #activity-fixture'), element => element.remove());
        changeElements(selectElements('body'), element => element.append(...fixtureContent('<div id="container"></div>')));
        fixtureApp.init();
        const editor = placeElements(parseMarkup('<div id="multi-editor-form"></div>'), '#container', false);
        const mountNavigation = nav => {
            changeElements(selectElements('#multi-editor-navigation'), element => element.remove());
            changeElements(editor, element => element.replaceChildren());
            changeElements(selectElements('#container'), element => element.prepend(...fixtureContent(nav)));
        };
        const continueLabel = 'Save & "continue"';
        const makeNavigation = () => {
            const nav = document.createElement('div');
            nav.id = 'multi-editor-navigation';
            nav.hidden = true;
            nav.dataset.multiEditor = 'true';
            nav.dataset.multiEditorContinueLabel = continueLabel;
            nav.innerHTML = '<details open><summary><span class="multi-edit-position"></span></summary><ol></ol></details>';
            const list = nav.querySelector('ol');
            for (const id of [10, 20, 30]) {
                const row = document.createElement('li');
                row.classList.toggle('highlight', id === 10);
                row.dataset.activity = id;
                row.dataset.editUrl = '/activity/' + id + '/edit';
                row.innerHTML = '<button type="button" class="multi-edit-open">Open</button>'
                    + '<button type="button" class="multi-edit-remove-link">Remove</button>';
                list.append(row);
            }
            return [nav];
        };
        const requestedUrls = [];
        const originalFetch = window.fetch;
        const settleFragment = () => new Promise(resolve => setTimeout(resolve, 0));
        const responseFor = url => setAttributes(parseMarkup(originalForm), {
            'data-activity-form-is-new': 'false',
            'data-fixture-url': url
        })[0].outerHTML;
        window.fetch = function(url, options) {
            const path = new URL(url, document.baseURI).pathname;
            if (!path.startsWith('/activity/')) {
                return originalFetch.apply(this, arguments);
            }
            equal(options.method, 'GET');
            equal(options.headers.Accept, 'text/html, */*; q=0.01');
            requestedUrls.push(path);
            return Promise.resolve({ok: true, status: 200, redirected: false, headers: new Headers(), text: async () => responseFor(path)});
        };
        try {
            mountNavigation(makeNavigation());
            fixtureApp.reinit();
            await settleFragment();
            equal(requestedUrls.join(','), '/activity/10/edit');
            equal(selectElements('#container > #multi-editor-navigation').length, 1);
            equal(selectElements('#multi-editor-navigation')[0]?.['hidden'], false);
            equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '20');
            equal(readControlValue(selectElements('#activity input[type=submit]')[0]), continueLabel);
            equal(selectElements('#ajax-prev, #ajax-next').length, 0);

            fixtureApp.reinit();
            await settleFragment();
            equal(requestedUrls.length, 1);
            selectElements('#multi-editor-navigation li[data-activity="20"] .multi-edit-open')[0].click();
            await settleFragment();
            equal(requestedUrls.join(','), '/activity/10/edit,/activity/20/edit');
            equal(selectElements('#multi-editor-navigation li[data-activity="10"]').some(element => element.classList.contains('edited')), true);
            equal((selectElements('#multi-editor-navigation li.highlight')[0]?.getAttribute('data-activity') ?? undefined), '20');
            equal((selectElements('#multi-editor-navigation [aria-current]').map(element => element.closest('li')).filter(Boolean)[0]?.getAttribute('data-activity') ?? undefined), '20');
            equal(selectElements('.multi-edit-position').map(element => element.textContent).join(''), '2 / 3');
            equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '30');

            selectElements('#multi-editor-navigation li[data-activity="10"] .multi-edit-remove-link')[0].click();
            equal(requestedUrls.length, 2);
            equal(selectElements('#multi-editor-navigation li[data-activity="10"]').length, 0);
            selectElements('#multi-editor-navigation li[data-activity="30"] .multi-edit-open')[0].click();
            await settleFragment();
            equal(requestedUrls.join(','), '/activity/10/edit,/activity/20/edit,/activity/30/edit');
            equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '');
            equal(readControlValue(selectElements('#activity input[type=submit]')[0]), 'Save');
            equal(selectElements('#ajax-prev, #ajax-next').length, 0);

            changeElements(selectElements('#multi-editor-navigation'), element => element.remove());
            const emptyNavigation = makeNavigation();
            emptyNavigation[0].querySelector('ol').replaceChildren();
            mountNavigation(emptyNavigation);
            fixtureApp.reinit();
            await settleFragment();
            equal(requestedUrls.length, 3);
            equal(selectElements('#container > #multi-editor-navigation').length, 1);
            changeElements(selectElements('#multi-editor-navigation'), element => element.remove());
            mountNavigation(makeNavigation());
            fixtureApp.reinit();
            await settleFragment();
            equal(requestedUrls.length, 4);
            setControlValue(selectElements('#activity_kcal'), '123');
            selectElements('#multi-editor-navigation li[data-activity="20"] .multi-edit-remove-link')[0].click();
            equal(requestedUrls.length, 4);
            equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '30');
            equal(readControlValue(selectElements('#activity input[type=submit]')[0]), continueLabel);
            equal(readControlValue(selectElements('#activity_kcal')[0]), '123');

            selectElements('#multi-editor-navigation li[data-activity="30"] .multi-edit-remove-link')[0].click();
            equal(requestedUrls.length, 4);
            equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '');
            equal(readControlValue(selectElements('#activity input[type=submit]')[0]), 'Save');
            equal(readControlValue(selectElements('#activity_kcal')[0]), '123');

            changeElements(selectElements('#multi-editor-navigation'), element => element.remove());
            mountNavigation(makeNavigation());
            fixtureApp.reinit();
            await settleFragment();
            equal(requestedUrls.length, 5);
            setControlValue(selectElements('#activity_kcal'), '456');
            selectElements('#multi-editor-navigation li[data-activity="10"] .multi-edit-remove-link')[0].click();
            equal(requestedUrls.length, 5);
            equal(selectElements('#multi-editor-navigation li.highlight').length, 0);
            equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '');
            equal(readControlValue(selectElements('#activity input[type=submit]')[0]), 'Save');
            equal(readControlValue(selectElements('#activity_kcal')[0]), '456');

            const pending = [];
            window.fetch = function(url, options) {
                const path = new URL(url, document.baseURI).pathname;
                if (!path.startsWith('/activity/')) {
                    return originalFetch.apply(this, arguments);
                }
                return new Promise(resolve => pending.push({
                    url: path,
                    query: new URL(url, document.baseURI).search,
                    async resolve() {
                        resolve({ok: true, status: 200, redirected: false, headers: new Headers(), text: async () => responseFor(path) + '<script>window.executedActivityResponses.push(' +
                            JSON.stringify(path) + ');<'+ '/script>'});
                        await settleFragment();
                    },
                    async reject() {
                        resolve(new Response(null, {status: 500, statusText: 'Fixture failure'}));
                        await settleFragment();
                    }
                }));
            };
            window.executedActivityResponses = [];
            changeElements(selectElements('#multi-editor-navigation'), element => element.remove());
            mountNavigation(makeNavigation());
            fixtureApp.reinit();
            selectElements('#multi-editor-navigation li[data-activity="20"] .multi-edit-open')[0].click();
            equal(pending.length, 2);
            const first = pending.shift();
            const second = pending.shift();
            equal(first.url, '/activity/10/edit');
            equal(second.url, '/activity/20/edit');
            await second.resolve();
            const currentForm = selectElements('#activity')[0];
            equal((selectElements('#activity')[0]?.getAttribute('data-fixture-url') ?? undefined), second.url);
            equal((selectElements('#multi-editor-navigation li.highlight')[0]?.getAttribute('data-activity') ?? undefined), '20');
            equal(readControlValue(selectElements('#activity_next-multi-editor')[0]), '30');
            await first.resolve();
            equal(selectElements('#activity')[0] === currentForm, true);
            equal(window.executedActivityResponses.length, 0);
            equal(editor.flatMap(element => selectElements('script', element)).length, 0);
            equal((selectElements('#multi-editor-navigation li.highlight')[0]?.getAttribute('data-activity') ?? undefined), '20');

            selectElements('#multi-editor-navigation li[data-activity="10"] .multi-edit-open')[0].click();
            selectElements('#multi-editor-navigation li[data-activity="30"] .multi-edit-open')[0].click();
            await pending.shift().reject();
            equal(selectElements('#activity')[0] === currentForm, true);
            equal(editor.some(element => element.classList.contains('loading')), true);
            await pending.shift().resolve();
            equal((selectElements('#activity')[0]?.getAttribute('data-fixture-url') ?? undefined), '/activity/30/edit');
            equal(editor.flatMap(element => selectElements('script', element)).length, 0);
            equal(window.executedActivityResponses.length, 0);
            equal(editor.some(element => element.classList.contains('loading')), false);

            selectElements('#multi-editor-navigation li[data-activity="10"] .multi-edit-open')[0].click();
            selectElements('#multi-editor-navigation li[data-activity="20"] .multi-edit-open')[0].click();
            const staleSuccess = pending.shift();
            await pending.shift().reject();
            equal(editor.flatMap(element => selectElements('.d-alert-error', element)).map(element => element.textContent).join('').includes('Fixture failure'), true);
            await staleSuccess.resolve();
            equal(editor.flatMap(element => selectElements('.d-alert-error', element)).map(element => element.textContent).join('').includes('Fixture failure'), true);

            selectElements('#multi-editor-navigation li[data-activity="30"] .multi-edit-open')[0].click();
            const closingRequest = pending.shift();
            changeElements(editor, element => element.remove());
            changeElements(selectElements('#multi-editor-navigation'), element => element.remove());
            await closingRequest.resolve();
            equal(window.executedActivityResponses.length, 0);
            equal(editor.flatMap(element => selectElements('.d-alert-error', element)).map(element => element.textContent).join('').includes('Fixture failure'), true);
            const pageNavigation = changeElements(makeNavigation(), element => element.setAttribute('id', 'multi-editor-navigation'));
            const pageForm = parseMarkup('<div id="multi-editor-form"></div>');
            changeElements(selectElements('#container'), element => element.append(...fixtureContent(pageNavigation, pageForm)));
            try {
                fixtureApp.reinit();
                equal(pageNavigation[0]?.['hidden'], false);
                equal(pending.length, 1);
                const initial = pending.shift();
                pageNavigation.flatMap(element => selectElements('[data-activity="20"] .multi-edit-open', element))[0].click();
                const selected = pending.shift();
                equal(selected.url, '/activity/20/edit');
                equal(selected.query, '?multi=1');
                await selected.resolve();
                await initial.resolve();
                equal((pageForm.flatMap(element => selectElements('#activity', element))[0]?.getAttribute('data-fixture-url') ?? undefined), selected.url);
                equal((pageNavigation.flatMap(element => selectElements('.highlight', element))[0]?.getAttribute('data-activity') ?? undefined), '20');
                equal(readControlValue(pageForm.flatMap(element => selectElements('#activity_next-multi-editor', element))[0]), '30');
                pageNavigation.flatMap(element => selectElements('[data-activity="30"] .multi-edit-remove-link', element))[0].click();
                equal(pending.length, 0);
                equal(readControlValue(pageForm.flatMap(element => selectElements('#activity_next-multi-editor', element))[0]), '');
                equal(pageNavigation.flatMap(element => selectElements('.multi-edit-position', element)).map(element => element.textContent).join(''), '2 / 2');

                changeElements(pageForm, element => element.append(...fixtureContent('<div id="gps-results"><template data-runalyze-command="refresh-activity" data-runalyze-edit-url="/activity/20/edit"></template></div>')));
                fixtureApp.reinit();
                equal(pending.length, 1);
                equal(pending[0].url, '/activity/20/edit');
                equal(pending[0].query, '?multi=1');
                await pending.shift().resolve();
                equal((pageForm.flatMap(element => selectElements('#activity', element))[0]?.getAttribute('data-fixture-url') ?? undefined), '/activity/20/edit');
                equal(pageForm.flatMap(element => selectElements('template[data-runalyze-command]', element)).length, 0);
                equal(pageForm.some(element => element.classList.contains('loading')), false);
                pageNavigation.flatMap(element => selectElements('[data-activity="10"] .multi-edit-open', element))[0].click();
                equal(pending.length, 1);
                changeElements(pageForm, element => element.append(...fixtureContent('<div id="gps-results"><template data-runalyze-command="refresh-activity" data-runalyze-edit-url="/activity/20/edit"></template></div>')));
                fixtureApp.reinit();
                equal(pending.length, 1);
                await pending.shift().resolve();
                equal((pageForm.flatMap(element => selectElements('#activity', element))[0]?.getAttribute('data-fixture-url') ?? undefined), '/activity/10/edit');
            } finally {
                changeElements(pageNavigation, element => element.remove());
                changeElements(pageForm, element => element.remove());
            }
        } finally {
            window.fetch = originalFetch;
        }

        const { createConfig } = await import('/source/config-preferences.mjs');
        let shared = false;
        const config = createConfig({ document, isSharedView: () => shared });
        const mapLayerRequests = [];
        const originalPreferencesFetch = window.fetch;
        window.fetch = (url, options) => {
            equal(options.method, 'POST');
            equal(options.credentials, 'same-origin');
            equal(new Headers(options.headers).get('X-Requested-With'), 'XMLHttpRequest');
            mapLayerRequests.push({url, type: options.method, data: Object.fromEntries(options.body)});
            return Promise.resolve(new Response(null, {status: 204}));
        };
        try {
            config.setLeafletLayer('OpenStreetMap (de)');
            equal(mapLayerRequests.length, 0);

            changeElements(selectElements('head'), element => element.append(...fixtureContent('<meta name="runalyze-map-layer-url" content="/subdir/settings/activity-view/map-layer">')));
            config.setLeafletLayer('OpenStreetMap (de)');
            equal(mapLayerRequests.length, 0);

            changeElements(selectElements('head'), element => element.append(...fixtureContent('<meta name="runalyze-map-layer-token" content="fixture-map-token">')));
            config.setLeafletLayer('OpenStreetMap (de)');
            equal(mapLayerRequests.length, 1);
            equal(mapLayerRequests[0].url, '/subdir/settings/activity-view/map-layer');
            equal(mapLayerRequests[0].type, 'POST');
            equal(mapLayerRequests[0].data.value, 'OpenStreetMap (de)');
            equal(mapLayerRequests[0].data._token, 'fixture-map-token');

            const generalFieldset = placeElements(parseMarkup('<fieldset id="general-fieldset"><legend data-runalyze-fieldset-toggle="SPORT"><button type="button" aria-expanded="true" aria-controls="general-fieldset">General</button></legend></fieldset>'), 'body', false);
            const generalLegend = generalFieldset.flatMap(element => selectElements('legend', element))[0];
            const generalButton = generalLegend.querySelector('button');
            generalLegend.dataset.runalyzeFieldsetToggle = 'SPORT';
            generalButton.click();
            equal(generalFieldset.some(element => element.classList.contains('collapsed')), true);
            equal(generalButton.getAttribute('aria-expanded'), 'false');
            equal(mapLayerRequests.length, 1);

            changeElements(selectElements('head'), element => element.append(...fixtureContent('<meta name="runalyze-field-visibility-url" content="/subdir/settings/activity-form/field-visibility">')));
            changeElements(selectElements('head'), element => element.append(...fixtureContent('<meta name="runalyze-field-visibility-token" content="fixture-field-token">')));
            generalLegend.dataset.runalyzeFieldsetToggle = 'SPORT';
            generalButton.click();
            equal(generalFieldset.some(element => element.classList.contains('collapsed')), false);
            equal(generalButton.getAttribute('aria-expanded'), 'true');
            equal(mapLayerRequests.length, 2);
            equal(mapLayerRequests[1].url, '/subdir/settings/activity-form/field-visibility');
            equal(mapLayerRequests[1].type, 'POST');
            equal(mapLayerRequests[1].data.key, 'SPORT');
            equal(mapLayerRequests[1].data.value, 'true');
            equal(mapLayerRequests[1].data._token, 'fixture-field-token');

            generalLegend.dataset.runalyzeFieldsetToggle = '';
            generalButton.click();
            equal(generalFieldset.some(element => element.classList.contains('collapsed')), true);
            equal(generalButton.getAttribute('aria-expanded'), 'false');
            equal(mapLayerRequests.length, 2);
            equal(typeof fixtureApp.Config, 'undefined');
            shared = true;
            config.setLeafletLayer('MapboxOutdoor');
            config.setActivityFormLegend('SPORT', false);
            equal(mapLayerRequests.length, 2);
            changeElements(generalFieldset, element => element.remove());
        } finally {
            window.fetch = originalPreferencesFetch;
        }
        document.getElementById('result').textContent = 'passed';
    } catch (error) {
        document.getElementById('result').textContent = error.stack || String(error);
    }
});
</script>"""),
            encoding="utf-8",
        )
        run_dom_result_fixture(browser, directory, timezone + " Vite lifecycle", env={**os.environ, "TZ": timezone})


def assert_browser(browser, directory, page, timezone, mode):
    completed = subprocess.run(
        [browser, "--headless", "--disable-gpu", "--no-sandbox",
         "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
         "--dump-dom", page.as_uri()],
        capture_output=True, text=True, timeout=60, check=True,
        env={**os.environ, "TZ": timezone},
    )
    if '<pre id="result">passed</pre>' not in completed.stdout:
        raise AssertionError(timezone + " " + mode + "\n" + completed.stdout + "\n" + completed.stderr)


if __name__ == "__main__":
    main()
