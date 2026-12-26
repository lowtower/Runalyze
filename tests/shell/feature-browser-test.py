"""Exercise the Feature compatibility API and Vite load lifecycle in Chromium."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path
from email import policy
from email.parser import BytesParser

from stylesheet_browser_fixture import run_browser_fixture

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<div id="container">
    <div id="headline"><span id="menu-link" data-runalyze-toggle-target="#headline"
        data-runalyze-toggle-class="menu-expanded">Menu</span></div>
    <a class="toggle" rel="toggle-target" href="#">Toggle</a><div id="toggle-target">Content</div>
    <div id="toolbar"><div><span class="toolbar-opener">Toolbar</span></div></div>
    <div id="statistics-inner"></div>
    <div id="data-browser-inner">
        <span id="calendar-link">Calendar</span>
        <div id="data-browser-calendar" style="display:none">
            <div id="widget-calendar"></div>
            <input id="calendar-start" type="hidden">
            <input id="calendar-end" type="hidden">
            <input id="calendar-locale" type="hidden">
            <span id="calendar-submit">Show selection</span>
        </div>
    </div>
    <a id="ajax-link" class="ajax" href="/statistics" target="statistics-inner" data-size="big" data-confirm="Continue?">Load</a>
    <a id="noop" class="ajax" href="#" target="statistics-inner" data-runalyze-restart-pace>No request</a>
    <a id="calendar-navigation" class="ajax" href="/fixture/calendar" target="data-browser-inner" data-confirm="Continue?" data-runalyze-restart-pace>Calendar</a>
    <a id="public-navigation" class="ajax" href="/fixture/public" target="publicList">Public calendar</a>
    <div id="publicList"></div>
    <ul><li><a class="change" target="feature-tabs" href="#first-tab">First</a></li>
    <li><a class="change" target="feature-tabs" href="#second-tab">Second</a></li></ul>
    <div id="feature-tabs"><div id="first-tab" class="change">First content</div>
    <div id="second-tab" class="change" style="display:none">Second content</div></div>
    <input id="toggle-active-splits" type="checkbox" checked
        data-runalyze-visibility-target="#rounds-info-window tr.unimportant">
    <table id="rounds-info-window"><tbody><tr id="active-lap"><td>Active</td></tr>
        <tr id="rest-lap" class="unimportant"><td>Rest</td></tr></tbody></table>
    <input id="privacy-active" type="checkbox" data-runalyze-visibility-target="#privacy-link" data-runalyze-disabled-target="#privacy-details">
    <div id="privacy-link">Public link</div><div id="privacy-details">Details</div>
    <table id="row-order"><tbody>
        <tr id="row-a"><td><input data-runalyze-row-position value="1"><span data-runalyze-row-move="up">Up</span><span data-runalyze-row-move="down">Down</span></td></tr>
        <tr id="row-b"><td><input data-runalyze-row-position value="2"><span data-runalyze-row-move="up">Up</span><span data-runalyze-row-move="down">Down</span></td></tr>
    </tbody></table>
    <table id="other-order"><tbody><tr><td><input data-runalyze-row-position value="1"></td></tr></tbody></table>
    <div id="analysis-controls"></div>
    <div id="multi-import-fixture">
        <table data-runalyze-multi-import><tbody>
            <tr id="import-new"><td><input type="checkbox" name="activity[]" value="1"></td><td>New</td></tr>
            <tr id="import-duplicate" class="possible-duplicate"><td><input type="checkbox" name="activity[]" value="2"></td><td>Duplicate</td></tr>
            <tr id="import-disabled"><td><input type="checkbox" disabled></td><td>Disabled</td></tr>
        </tbody></table>
        <table><tbody><tr id="import-unrelated"><td><input type="checkbox"></td><td>Unrelated</td></tr></tbody></table>
    </div>
    <select id="tags" class="chosen-select" multiple><option value="1">One</option><option value="2">Two</option></select>
    <button class="chosen-select-all" data-target="tags">All</button>
    <button class="chosen-select-none" data-target="tags">None</button>
    <input id="date-input" class="pick-a-date" value="05.12.2026">
    <div id="progress"><div class="inset"></div><div class="fill"></div><div class="fill fix"></div></div>
</div>
<pre id="result">pending</pre>
"""

CHECKS = """
try {
    const $ = window.jQuery;
    $.fx.off = true;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    equal($.trim(null), '');
    equal($.trim(undefined), '');
    equal($.trim('  text  '), 'text');
    equal($.trim(0), '0');
    equal($.isArray([]), true);
    equal($.isArray({}), false);
    equal($.isFunction(() => {}), true);
    equal($.isFunction({}), false);
    const requests = [];
    let reloads = 0;
    let allow = false;
    window.confirm = () => allow;
    $.fn.loadDiv = function (url, data, settings) {
        requests.push({target: this.attr('id'), url, data});
        settings?.success?.();
        return this;
    };
    const calendarStart = Date.UTC(2026, 11, 1);
    const calendarEnd = Date.UTC(2026, 11, 3, 23, 59, 59);
    $('#calendar-start').val(calendarStart);
    $('#calendar-end').val(calendarEnd);
    $('#calendar-locale').val(JSON.stringify({
        days: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
        daysShort: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        daysMin: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'],
        months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        monthsShort: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        weekMin: 'wk'
    }));
    Runalyze.reloadContent = () => { reloads++; };
    Runalyze.init();
    $('#ajax').html('<form class="ajax" id="feature-form" action="/save"><input name="name" value="run"><input type="submit"></form>');
    const initialize = () => Runalyze.reinit();
    initialize();
    initialize();
    const visible = selector => $(selector).is(':visible');
    const feature = Runalyze.Feature;
    initialize();
    equal(Runalyze.Feature, feature);

    equal(typeof $.fn.fontIconPicker, 'undefined');
    const iconMarkup = '<label for="sport-icon">Icon</label>' +
        '<select id="sport-icon" name="sport[img]" data-runalyze-sport-icon required>' +
        '<option value="icons8-Running" selected>icons8-Running</option>' +
        '<option value="icons8-Swimming">icons8-Swimming</option>' +
        '<option value="icons8-Yoga" disabled>icons8-Yoga</option></select>';
    const iconForm = $('<form id="sport-icons">').appendTo('#container').html(iconMarkup)[0];
    const select = iconForm.querySelector('select');
    let inputs = 0;
    let changes = 0;
    select.addEventListener('input', () => inputs++);
    select.addEventListener('change', () => changes++);
    initialize();
    initialize();
    const picker = select.nextElementSibling;
    equal(picker.matches('details[data-runalyze-sport-icon-picker]'), true);
    equal(iconForm.querySelectorAll('[data-runalyze-sport-icon-picker]').length, 1);
    equal(select.labels[0].textContent, 'Icon');
    equal(select.required, true);
    equal(visible('#sport-icon'), true);
    equal(new FormData(iconForm).get('sport[img]'), 'icons8-Running');
    const summary = picker.querySelector('summary');
    const buttons = picker.querySelectorAll('button');
    equal(summary.getAttribute('aria-label'), 'Icon: Running');
    equal(buttons.length, 3);
    equal(buttons[0].getAttribute('aria-pressed'), 'true');
    equal(buttons[1].getAttribute('aria-label'), 'Swimming');
    equal(buttons[2].disabled, true);
    picker.open = true;
    buttons[1].focus();
    buttons[1].click();
    equal(select.value, 'icons8-Swimming');
    equal(new FormData(iconForm).get('sport[img]'), 'icons8-Swimming');
    equal(inputs, 1);
    equal(changes, 1);
    equal(buttons[0].getAttribute('aria-pressed'), 'false');
    equal(buttons[1].getAttribute('aria-pressed'), 'true');
    equal(summary.querySelector('i').className, 'icons8-Swimming');
    equal(summary.getAttribute('aria-label'), 'Icon: Swimming');
    equal(picker.open, false);
    equal(document.activeElement, summary);
    picker.open = true;
    buttons[0].focus();
    buttons[0].dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true}));
    equal(picker.open, false);
    equal(document.activeElement, summary);
    equal(select.value, 'icons8-Swimming');
    select.value = 'icons8-Running';
    select.dispatchEvent(new Event('change', {bubbles: true}));
    equal(summary.querySelector('i').className, 'icons8-Running');
    equal(buttons[0].getAttribute('aria-pressed'), 'true');
    initialize();
    equal(iconForm.querySelectorAll('[data-runalyze-sport-icon-picker]').length, 1);
    iconForm.innerHTML = iconMarkup;
    initialize();
    initialize();
    equal(iconForm.querySelectorAll('[data-runalyze-sport-icon-picker]').length, 1);
    const replacement = iconForm.querySelector('select');
    const replacementPicker = replacement.nextElementSibling;
    replacementPicker.open = true;
    replacementPicker.querySelectorAll('button')[1].click();
    equal(replacement.value, 'icons8-Swimming');
    equal(new FormData(iconForm).get('sport[img]'), 'icons8-Swimming');
    iconForm.remove();

    const fieldsetFixture = $('<form id="general-fieldsets">').appendTo('#container').html(
        '<fieldset id="general-a"><legend data-runalyze-fieldset-toggle="SPORT"><button type="button" aria-expanded="true"><span>Sport</span></button></legend><div>Fields</div></fieldset>' +
        '<fieldset id="general-b" class="collapsed"><legend data-runalyze-fieldset-toggle="" data-runalyze-fieldset-exclusive><button type="button" aria-expanded="false">Other</button></legend></fieldset>' +
        '<div id="general-unrelated">Unrelated</div>'
    );
    const originalFieldsetPreference = Runalyze.Config.setActivityFormLegend;
    const fieldsetPreferences = [];
    let fieldsetSubmissions = 0;
    fieldsetFixture.on('submit', event => { event.preventDefault(); fieldsetSubmissions++; });
    Runalyze.Config.setActivityFormLegend = (key, value) => fieldsetPreferences.push([key, value]);
    try {
        const assertExpanded = (id, expanded) => {
            equal($(id).hasClass('collapsed'), !expanded);
            equal($(id + ' button').attr('aria-expanded'), String(expanded));
        };
        initialize();
        initialize();
        $('#general-a button span')[0].click();
        assertExpanded('#general-a', false);
        equal(JSON.stringify(fieldsetPreferences), '[["SPORT",false]]');
        $('#general-a button')[0].click();
        assertExpanded('#general-a', true);
        $('#general-b button')[0].click();
        assertExpanded('#general-a', false);
        assertExpanded('#general-b', true);
        $('#general-b button')[0].click();
        assertExpanded('#general-b', true);
        equal($('#general-unrelated').hasClass('collapsed'), false);
        equal(fieldsetPreferences.length, 2);
        equal(fieldsetSubmissions, 0);
        fieldsetFixture.html('<fieldset id="general-replaced"><legend data-runalyze-fieldset-toggle=""><button type="button" aria-expanded="true">Replacement</button></legend></fieldset>');
        $('#general-replaced button')[0].click();
        assertExpanded('#general-replaced', false);
        equal(fieldsetPreferences.length, 2);
    } finally {
        Runalyze.Config.setActivityFormLegend = originalFieldsetPreference;
        fieldsetFixture.remove();
    }

    const selected = id => $(id + ' input').prop('checked');
    equal(selected('#import-new'), true);
    equal(selected('#import-duplicate'), false);
    equal(selected('#import-disabled'), false);
    equal(selected('#import-unrelated'), false);
    $('#import-new td').last().trigger('click');
    equal(selected('#import-new'), false);
    $('#import-duplicate input')[0].click();
    equal(selected('#import-duplicate'), true);
    $('#import-disabled td').last().trigger('click');
    equal(selected('#import-disabled'), false);
    $('#import-unrelated td').last().trigger('click');
    equal(selected('#import-unrelated'), false);
    initialize();
    initialize();
    equal(selected('#import-new'), false);
    equal(selected('#import-duplicate'), true);
    $('#import-new td').last().trigger('click');
    equal(selected('#import-new'), true);
    $('#multi-import-fixture table[data-runalyze-multi-import]').replaceWith(
        '<table data-runalyze-multi-import><tbody><tr id="import-replacement"><td><input type="checkbox"></td><td>New</td></tr></tbody></table>'
    );
    initialize();
    equal(selected('#import-replacement'), true);

    const lapsMarkup = distance => '<form id="rounds-configurator" data-runalyze-laps-form>' +
        '<input type="text" name="distance" value="' + distance + '"><input type="text" name="demanded-pace">' +
        '<input type="checkbox" name="calculate-for-splits" checked><input type="hidden" name="id" value="42">' +
        '<input type="submit" name="submit-calculated-laps"><input type="submit" name="submit-manual-laps"></form>';
    const lapsFixture = $('<div id="laps-fixture">').appendTo('#container').html(lapsMarkup(''));
    const unrelatedLaps = $('<form><input type="text" value="2"><input type="submit" name="submit-calculated-laps"><input type="submit" name="submit-manual-laps"></form>').appendTo('#container');
    const assertLaps = calculated => {
        equal(lapsFixture.find('[name="submit-calculated-laps"]').hasClass('hide'), !calculated);
        equal(lapsFixture.find('[name="submit-manual-laps"]').hasClass('hide'), calculated);
        equal(unrelatedLaps.find(':submit.hide').length, 0);
    };
    initialize();
    assertLaps(false);
    lapsFixture.find('[name="distance"]').val('1').trigger('change');
    assertLaps(true);
    lapsFixture.find('[name="demanded-pace"]').val('5:00').trigger('change');
    lapsFixture.find('[name="distance"]').val('').trigger('change');
    assertLaps(true);
    initialize();
    initialize();
    assertLaps(true);
    lapsFixture.find('[name="demanded-pace"]').val('').trigger('change');
    assertLaps(false);
    lapsFixture.find('[name="distance"]').val('0').trigger('change');
    assertLaps(true);
    lapsFixture.html(lapsMarkup('1'));
    initialize();
    assertLaps(true);
    lapsFixture.find('[name="distance"]').val('').trigger('change');
    assertLaps(false);
    lapsFixture.remove();
    unrelatedLaps.remove();

    const prognosisMarkup = model => '<form data-runalyze-prognosis-form>' +
        '<select name="model">' + ['vo2max', 'robert-bock', 'herbert-steffny', 'david-cameron'].map(option =>
            '<option value="' + option + '"' + (option === model ? ' selected' : '') + '>' + option + '</option>'
        ).join('') + '</select>' +
        '<div class="hide-on-model-change only-vo2max"><input name="vo2max" value="50"></div>' +
        '<div class="hide-on-model-change only-robert-bock only-herbert-steffny only-david-cameron"><input name="best-result-km" value="5"></div>' +
        '<div class="hide-on-model-change only-robert-bock"><input name="second-best-result-km" value="10"></div>' +
        '<div><input name="distances" value="5, 10"></div></form>';
    const prognosisFixture = $('<div>').appendTo('#container').html(prognosisMarkup('vo2max'));
    const otherPrognosis = $('<div>').appendTo('#container').html(prognosisMarkup('robert-bock'));
    const unrelatedModel = $('<div class="hide-on-model-change only-vo2max">Unrelated</div>').appendTo('#container');
    const assertPrognosis = (fixture, expected) => {
        const fields = ['vo2max', 'best-result-km', 'second-best-result-km', 'distances'];
        equal(fields.map(name => fixture.find('[name="' + name + '"]').is(':visible')).join(','), expected.join(','));
    };
    initialize();
    assertPrognosis(prognosisFixture, [true, false, false, true]);
    assertPrognosis(otherPrognosis, [false, true, true, true]);
    const originalValues = JSON.stringify(prognosisFixture.find('input').serializeArray());
    for (const [model, expected] of [
        ['robert-bock', [false, true, true, true]],
        ['herbert-steffny', [false, true, false, true]],
        ['david-cameron', [false, true, false, true]],
        ['vo2max', [true, false, false, true]]
    ]) {
        prognosisFixture.find('select').val(model).trigger('change');
        assertPrognosis(prognosisFixture, expected);
        equal(JSON.stringify(prognosisFixture.find('input').serializeArray()), originalValues);
        assertPrognosis(otherPrognosis, [false, true, true, true]);
    }
    initialize();
    initialize();
    prognosisFixture.find('select').val('robert-bock').trigger('change');
    assertPrognosis(prognosisFixture, [false, true, true, true]);
    prognosisFixture.html(prognosisMarkup('david-cameron'));
    initialize();
    assertPrognosis(prognosisFixture, [false, true, false, true]);
    prognosisFixture.find('select').val('vo2max').trigger('change');
    assertPrognosis(prognosisFixture, [true, false, false, true]);
    equal(unrelatedModel.is(':visible'), true);
    prognosisFixture.remove();

    const cleanupMarkup = (mode = 'general', selected = false) => '<form data-runalyze-database-cleanup>' +
        '<input type="radio" name="database_cleanup[mode]" value="general"' + (mode === 'general' ? ' checked' : '') + '>' +
        '<div class="radio-content" data-radio="general"><input type="checkbox" name="database_cleanup[cacheclean]" value="1"' + (selected ? ' checked' : '') + '></div>' +
        '<input type="radio" name="database_cleanup[mode]" value="loop"' + (mode === 'loop' ? ' checked' : '') + '>' +
        '<div class="radio-content transparent-70" data-radio="loop"><input type="checkbox" name="database_cleanup[activityTrimp]" value="1"></div>' +
        '<input type="hidden" name="database_cleanup[_token]" value="token"><input type="submit"></form>';
    const cleanup = $('<div>').appendTo('#container').html(cleanupMarkup());
    const otherCleanup = $('<div>').appendTo('#container').html(cleanupMarkup('general', true));
    const assertCleanup = (fixture, mode, canSubmit) => {
        for (const name of ['general', 'loop']) {
            const group = fixture.find('[data-radio="' + name + '"]');
            equal(group.hasClass('transparent-70'), name !== mode);
            equal(group.find('input').prop('disabled'), name !== mode);
        }
        equal(fixture.find(':submit').prop('disabled'), !canSubmit);
        equal(fixture.find(':submit').hasClass('transparent-70'), !canSubmit);
    };
    initialize();
    assertCleanup(cleanup, 'general', false);
    assertCleanup(otherCleanup, 'general', true);
    cleanup.find('[data-radio="general"] input')[0].click();
    assertCleanup(cleanup, 'general', true);
    cleanup.find('input[value="loop"]')[0].click();
    assertCleanup(cleanup, 'loop', false);
    equal(cleanup.find('[data-radio="general"] input').prop('checked'), true);
    cleanup.find('[data-radio="loop"] input')[0].click();
    assertCleanup(cleanup, 'loop', true);
    equal(cleanup.find('form').serialize(), 'database_cleanup%5Bmode%5D=loop&database_cleanup%5BactivityTrimp%5D=1&database_cleanup%5B_token%5D=token');
    initialize();
    initialize();
    assertCleanup(cleanup, 'loop', true);
    cleanup.find('input[value="general"]')[0].click();
    assertCleanup(cleanup, 'general', true);
    cleanup.find('[data-radio="general"] input')[0].click();
    assertCleanup(cleanup, 'general', false);
    assertCleanup(otherCleanup, 'general', true);
    cleanup.html(cleanupMarkup('loop'));
    initialize();
    assertCleanup(cleanup, 'loop', false);
    cleanup.find('[data-radio="loop"] input')[0].click();
    assertCleanup(cleanup, 'loop', true);
    cleanup.remove();
    otherCleanup.remove();
    otherPrognosis.remove();
    unrelatedModel.remove();

    equal(visible('#privacy-link'), false);
    equal($('#privacy-details').hasClass('disabled'), true);
    $('#privacy-active').prop('checked', true).trigger('change');
    equal(visible('#privacy-link'), true);
    equal($('#privacy-details').hasClass('disabled'), false);

    const rowOrder = () => $('#row-order tr').map(function () { return this.id; }).get().join(',');
    const rowPosition = id => $(id).find('[data-runalyze-row-position]').val();
    $('#row-a [data-runalyze-row-move=up]').trigger('click');
    equal(rowOrder(), 'row-a,row-b');
    $('#row-a [data-runalyze-row-move=down]').trigger('click');
    equal(rowOrder(), 'row-b,row-a');
    equal(rowPosition('#row-a'), '2');
    equal(rowPosition('#row-b'), '1');
    initialize();
    $('#row-a [data-runalyze-row-move=up]').trigger('click');
    equal(rowOrder(), 'row-a,row-b');
    equal(rowPosition('#row-a'), '1');
    equal(rowPosition('#row-b'), '2');
    equal($('#other-order input').val(), '1');

    for (const prefix of ['anova', 'trend_analysis']) {
        $('#analysis-controls').html(
            '<input id="' + prefix + '_dateFrom"><input id="' + prefix + '_dateTo">' +
            '<select id="' + prefix + '_range" data-runalyze-range-from="#' + prefix + '_dateFrom" data-runalyze-range-to="#' + prefix + '_dateTo"><option value="01.01.2026-31.12.2026">Year</option></select>' +
            '<select multiple class="chosen-select" id="' + prefix + '_sport" data-runalyze-type-target="#' + prefix + '_type"><option data-id="10" value="a" selected>Run</option><option data-id="20" value="b">Bike</option></select>' +
            '<select multiple class="chosen-select" id="' + prefix + '_type"><option data-sportid="10" value="r" selected>Race</option><option data-sportid="20" value="b" selected>Tour</option></select>' +
            '<span class="chosen-select-all" data-target="' + prefix + '_type">All</span>'
        );
        initialize();
        const sport = $('#' + prefix + '_sport');
        const type = $('#' + prefix + '_type');
        equal(type.find('[value=b]').prop('disabled'), true);
        equal(type.val().join(','), 'r');
        sport.val(['b']).trigger('change');
        equal(type.find('[value=r]').prop('disabled'), true);
        equal(type.find('[value=b]').prop('disabled'), false);
        $('#analysis-controls .chosen-select-all').trigger('click');
        equal(type.val().join(','), 'b');
        $('#' + prefix + '_range').trigger('change');
        equal($('#' + prefix + '_dateFrom').val(), '01.01.2026');
        equal($('#' + prefix + '_dateTo').val(), '31.12.2026');
    }

    $('#menu-link').trigger('click');
    equal($('#headline').hasClass('menu-expanded'), true);
    $('#menu-link').trigger('click');
    equal($('#headline').hasClass('menu-expanded'), false);
    $('.toggle').trigger('click');
    equal(visible('#toggle-target'), false);
    Runalyze.Feature.initToggle();
    $('.toggle').trigger('click');
    equal(visible('#toggle-target'), true);
    $('.toolbar-opener').trigger('click');
    equal($('#toolbar').hasClass('open'), true);

    $('#toggle-active-splits').prop('checked', false).trigger('change');
    equal(visible('#rest-lap'), false);
    equal(visible('#active-lap'), true);
    initialize();
    $('#toggle-active-splits').prop('checked', true).trigger('change');
    equal(visible('#rest-lap'), true);
    $('#toggle-active-splits').replaceWith('<input id="toggle-active-splits" type="checkbox" checked data-runalyze-visibility-target="#rounds-info-window tr.unimportant">');
    initialize();
    $('#toggle-active-splits').prop('checked', false).trigger('change');
    equal(visible('#rest-lap'), false);

    $('#ajax-link').trigger('click');
    equal(requests.length, 0);
    allow = true;
    $('#ajax-link').trigger('click');
    equal(requests.length, 1);
    equal(requests[0].target, 'statistics-inner');
    equal(requests[0].url, '/statistics');
    equal(requests[0].data, 'big');
    equal(Runalyze.Statistics.currentUrl(), '/statistics');
    $('#noop').trigger('click');
    equal(requests.length, 1);

    equal($('a.change').first().hasClass('triggered'), true);
    $('a.change').last().trigger('click');
    equal($('a.change').last().hasClass('triggered'), true);
    equal(visible('#first-tab'), false);
    equal(visible('#second-tab'), true);

    $('.chosen-select-all').trigger('click');
    equal($('#tags').val().join(','), '1,2');
    $('.chosen-select-none').trigger('click');
    equal($('#tags').val().length, 0);
    equal($('#date-input').hasClass('has-a-datepicker'), true);
    Runalyze.Feature.radialProgress($('#progress'), 0.25, 12.34);
    equal($('#progress .inset').text(), '12.3');

    $('#feature-form').trigger('submit');
    equal(requests.length, 2);
    equal(requests[1].target, 'ajax');
    equal(requests[1].url, '/save');
    equal(JSON.stringify(requests[1].data), JSON.stringify([{name: 'name', value: 'run'}, {name: 'submit', value: 'submit'}]));

    $('<button type="button" id="post-button" data-runalyze-post-url="/post?strategy=none" data-target="ajax" data-csrf-token="secret">Post</button>').appendTo('#container');
    initialize();
    initialize();
    $('#post-button')[0].click();
    equal(requests.length, 3);
    equal(requests[2].target, 'ajax');
    equal(requests[2].url, '/post?strategy=none');
    equal(JSON.stringify(requests[2].data), JSON.stringify({_token: 'secret'}));
    $('#post-button').remove();

    let paceRestarts = 0;
    window.Pace = {restart: () => { paceRestarts++; }};
    const beforeNavigation = requests.length;
    allow = false;
    $('#calendar-navigation').trigger('click');
    equal(paceRestarts, 0);
    equal(requests.length, beforeNavigation);
    allow = true;
    initialize();
    initialize();
    $('#calendar-navigation').trigger('click');
    equal(paceRestarts, 1);
    equal(requests.at(-1).target, 'data-browser-inner');
    equal(requests.at(-1).url, '/fixture/calendar');
    $('#public-navigation').trigger('click');
    equal(paceRestarts, 1);
    equal(requests.at(-1).target, 'publicList');
    $('#noop').trigger('click');
    equal(paceRestarts, 1);
    equal(requests.length, beforeNavigation + 2);
    equal(reloads, 1);
    $('#feature-form').addClass('no-automatic-reload').trigger('submit');
    equal(reloads, 1);
    $('#ajax').html('<form class="ajax" id="search" action="/search"><input type="hidden" name="page" value="1"><input name="distance" value="5"><input type="checkbox" name="send-to-multi-editor" value="1"><input type="submit"></form><div id="searchResult"><table><tbody><tr id="search-row"><td><div class="submenu"><span id="privacy-action" class="link" data-action="privacy" data-activityid="42">Privacy</span><span id="delete-action" class="link" data-action="delete" data-activityid="42" data-confirm="Delete?">Delete</span></div></td></tr></tbody></table></div>');
    let privacyChanges = 0;
    let deletions = 0;
    Runalyze.Training.changePrivacyOfActivity = (id, settings) => {
        equal(id, 42);
        privacyChanges++;
        settings.success();
    };
    Runalyze.Training.deleteActivity = (id, confirmation, settings) => {
        equal(id, 42);
        equal(confirmation, 'Delete?');
        deletions++;
        settings.success();
    };
    initialize();
    $('#search').trigger('submit');
    equal(requests.at(-1).target, 'searchResult');
    equal(requests.at(-1).url, '/search?pager=true');
    const beforePrivacy = requests.length;
    $('#privacy-action').trigger('click');
    equal(privacyChanges, 1);
    equal(requests.length, beforePrivacy + 1);
    $('#delete-action').trigger('click');
    equal(deletions, 1);
    equal($('#search-row').length, 0);
    const renderSearchPage = (back, next) => {
        $('#searchResult').html('<div id="searchResult">' +
            (back === null ? '' : '<span id="search-back" data-runalyze-search-page="' + back + '"><i>Back</i></span>') +
            (next === null ? '' : '<span id="search-next" data-runalyze-search-page="' + next + '"><i>Next</i></span>') +
            '</div>');
        initialize();
    };
    const assertSearchPage = (selector, page) => {
        const before = requests.length;
        $(selector).trigger('click');
        equal(requests.length, before + 1);
        equal(requests.at(-1).target, 'searchResult');
        equal(requests.at(-1).url, '/search?pager=true');
        equal(requests.at(-1).data.find(field => field.name === 'page').value, String(page));
        equal(requests.at(-1).data.find(field => field.name === 'distance').value, '5');
    };
    renderSearchPage(null, 2);
    initialize();
    initialize();
    assertSearchPage('#search-next i', 2);
    assertSearchPage('#search-next i', 2);
    renderSearchPage(1, 3);
    $('#search input[name="page"]').val('1');
    assertSearchPage('#search-next', 3);
    renderSearchPage(2, null);
    assertSearchPage('#search-back', 2);
    renderSearchPage(0, 'invalid');
    const beforeInvalidPage = requests.length;
    $('#search-back, #search-next').trigger('click');
    equal(requests.length, beforeInvalidPage);
    equal($('#search input[name="page"]').val(), '2');

    $('#search input[type=checkbox]').prop('checked', true);
    $('#search').trigger('submit');
    equal(requests.at(-1).target, 'ajax');
    equal(requests.at(-1).url, '/search');
    equal(reloads, 1);

    $('#ajax').html('<form class="ajax" id="tool" action="/tool"><input type="submit"></form><div id="pluginTool"></div>');
    initialize();
    $('#tool').trigger('submit');
    equal(requests.at(-1).target, 'pluginTool');
    equal(requests.at(-1).url, '/tool');
    equal(reloads, 2);

    $('#calendar-link').trigger('click');
    equal(visible('#data-browser-calendar'), true);
    const pickerId = $('#widget-calendar').data('datepickerId');
    equal(typeof pickerId, 'string');
    $('#calendar-link').trigger('click');
    equal(visible('#data-browser-calendar'), false);
    initialize();
    $('#calendar-link').trigger('click');
    equal($('#widget-calendar').data('datepickerId'), pickerId);
    const beforeCalendar = requests.length;
    $('#calendar-submit').trigger('click');
    equal(requests.length, beforeCalendar + 1);
    equal(requests.at(-1).target, 'data-browser-inner');
    equal(requests.at(-1).url, 'call/call.DataBrowser.display.php?start=' + calendarStart / 1000 + '&end=' + calendarEnd / 1000);
    const uploadMarkup = '<div id="upload-container" data-runalyze-activity-upload data-upload-endpoint="/fixture/upload" data-csrf-token="activity-token" data-import-url="/fixture/import" data-upload-error="Upload failed"><div id="file-upload">Upload</div><p data-upload-unsupported hidden>Unsupported</p></div>';
    const originalUploader = window.qq.FineUploaderBasic;
    const originalSupport = window.qq.supportedFeatures.ajaxUploading;
    equal(originalSupport, true);
    const uploaders = [];
    window.qq.FineUploaderBasic = function (options) { uploaders.push(options); };
    window.qq.supportedFeatures.ajaxUploading = true;
    $('#ajax').html(uploadMarkup);
    initialize();
    initialize();
    Runalyze.Feature.init();
    equal(uploaders.length, 1);
    equal(uploaders[0].request.endpoint, '/fixture/upload');
    equal(uploaders[0].request.params._token, 'activity-token');
    equal(uploaders[0].validation.allowedExtensions.includes('fit'), true);
    equal($('#upload-container [data-upload-unsupported]').prop('hidden'), true);

    const upload = uploaders[0].callbacks;
    const beforeUpload = requests.length;
    upload.onSubmit(0, 'first;file.fit');
    upload.onSubmit(1, 'second & file.gpx');
    equal($('#upload-container').hasClass('loading'), true);
    upload.onComplete(1, 'second & file.gpx', {success: true});
    equal(requests.length, beforeUpload);
    upload.onComplete(1, 'second & file.gpx', {success: true});
    equal(requests.length, beforeUpload);
    upload.onComplete(0, 'first;file.fit', {success: true});
    equal(requests.length, beforeUpload + 1);
    equal(requests.at(-1).target, 'ajax');
    equal(requests.at(-1).url, '/fixture/import?files=' + encodeURIComponent('first_-_file.fit;second & file.gpx'));
    equal($('#upload-container').hasClass('loading'), false);
    equal(upload.onSubmit(2, 'late.fit'), false);

    $('#ajax').html(uploadMarkup);
    initialize();
    equal(uploaders.length, 2);
    const retry = uploaders[1].callbacks;
    const beforeRetry = requests.length;
    retry.onError(null, '<img src=x>', '<b>Invalid</b>');
    equal($('#upload-container .error').text(), '<img src=x>: <b>Invalid</b>');
    equal($('#upload-container .error img, #upload-container .error b').length, 0);
    retry.onSubmit(0, 'failed.fit');
    retry.onSubmit(1, 'ok.fit');
    retry.onComplete(0, 'failed.fit', {success: false});
    equal($('#upload-container').hasClass('loading'), true);
    retry.onComplete(1, 'ok.fit', {success: true});
    equal(requests.length, beforeRetry);
    equal($('#upload-container').hasClass('loading'), false);
    retry.onSubmit(2, 'cancelled.fit');
    retry.onCancel(2);
    equal($('#upload-container').hasClass('loading'), false);
    equal(requests.length, beforeRetry);
    retry.onSubmit(3, 'new.fit');
    $('#ajax').html(uploadMarkup);
    initialize();
    retry.onError(3, 'new.fit', 'Stale error');
    retry.onComplete(3, 'new.fit', {success: true});
    equal(requests.length, beforeRetry);
    equal($('#upload-container .error').length, 0);
    const single = uploaders[2].callbacks;
    single.onSubmit(0, 'single.fit');
    single.onComplete(0, 'single.fit', {success: true});
    equal(requests.at(-1).url, '/fixture/import?file=single.fit');
    equal(requests.length, beforeRetry + 1);

    const backupMarkup = '<div id="upload-container" data-runalyze-backup-upload data-upload-endpoint="/fixture/backup/upload" data-csrf-token="backup-token" data-import-url="/fixture/backup/import"><div id="file-upload">Backup</div></div>';
    if (!$('#ajax-outer').length) {
        $('#ajax').wrap('<div id="ajax-outer"></div>');
        $('<div id="overlay"></div>').prependTo('body');
    }
    Runalyze.Overlay.init();
    $('#ajax').show().html(backupMarkup);
    const beforeBackup = requests.length;
    const backupIndex = uploaders.length;
    initialize();
    initialize();
    Runalyze.Feature.init();
    equal(uploaders.length, backupIndex + 1);
    equal(uploaders[backupIndex].multiple, false);
    equal(uploaders[backupIndex].request.endpoint, '/fixture/backup/upload');
    equal(uploaders[backupIndex].request.params._token, 'backup-token');
    equal(JSON.stringify(uploaders[backupIndex].validation.allowedExtensions), '["json.gz"]');
    const backup = uploaders[backupIndex].callbacks;
    backup.onError(null, 'bad', '<b>Invalid</b>');
    equal($('#upload-container .error').text(), '<b>Invalid</b>');
    equal($('#upload-container .error b').length, 0);
    backup.onSubmit(0);
    equal($('#upload-container .error').length, 0);
    equal($('#upload-container').hasClass('loading'), true);
    equal(backup.onSubmit(1), false);
    backup.onError(0, '<img src=x>', 'Transport error');
    backup.onComplete(0, '<img src=x>', {success: false, error: '<b>Rejected</b>'});
    equal($('#upload-container .error').text(), '<img src=x>: <b>Rejected</b>');
    equal($('#upload-container .error img, #upload-container .error b').length, 0);
    equal($('#upload-container').hasClass('loading'), false);
    backup.onSubmit(2);
    backup.onError(2, 'backup.json.gz', 'Transport error');
    backup.onComplete(2, 'backup.json.gz', {});
    equal($('#upload-container .error').text(), 'backup.json.gz: Transport error');
    backup.onSubmit(3);
    backup.onComplete(3, 'backup.json.gz', null);
    equal($('#upload-container .error').text(), 'backup.json.gz: An unknown error occurred.');
    backup.onSubmit(4);
    backup.onCancel(4);
    equal($('#upload-container').hasClass('loading'), false);
    backup.onComplete(4, 'cancelled.json.gz', {success: true});
    equal(requests.length, beforeBackup);
    backup.onSubmit(5);
    $('#ajax').html(backupMarkup);
    initialize();
    backup.onError(5, 'old.json.gz', 'Stale');
    backup.onComplete(5, 'old.json.gz', {success: true});
    equal(requests.length, beforeBackup);
    equal($('#upload-container .error').length, 0);
    const closedBackup = uploaders.at(-1).callbacks;
    closedBackup.onSubmit(0);
    Runalyze.Overlay.close();
    closedBackup.onComplete(0, 'closed.json.gz', {success: true});
    equal(requests.length, beforeBackup);
    equal(closedBackup.onSubmit(1), false);
    Runalyze.Overlay.load('/fixture/backup');
    $('#ajax').removeClass(Runalyze.Options.loadingClass()).html(backupMarkup);
    initialize();
    const currentBackup = uploaders.at(-1).callbacks;
    const beforeSuccess = requests.length;
    currentBackup.onSubmit(0);
    currentBackup.onComplete(0, 'backup.json.gz', {success: true});
    currentBackup.onComplete(0, 'backup.json.gz', {success: true});
    equal(requests.length, beforeSuccess + 1);
    equal(requests.at(-1).target, 'ajax');
    equal(requests.at(-1).url, '/fixture/backup/import');
    equal(currentBackup.onSubmit(1), false);

    window.qq.FineUploaderBasic = originalUploader;
    window.qq.supportedFeatures.ajaxUploading = originalSupport;
    $('#ajax').html(uploadMarkup);
    initialize();
    equal($('#upload-container [data-upload-unsupported]').prop('hidden'), true);
    equal($('#file-upload input[type=file]').length, 1);
    initialize();
    equal($('#file-upload input[type=file]').length, 1);
    $('#ajax').html(backupMarkup);
    initialize();
    initialize();
    equal($('#file-upload input[type=file]').length, 1);
    equal($('#file-upload input[type=file]').prop('multiple'), false);
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


WIDGET_CHECKS = """
try {
    const $ = window.jQuery;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    equal(window.$, $);
    equal($.fn.jquery, '4.1.0');
    const chosen = $.fn.chosen;
    const datePicker = $.fn.DatePicker;
    for (const plugin of [chosen, datePicker, window.tmpl]) {
        equal(typeof plugin, 'function');
    }

    const select = $('#tags');
    select.chosen({width: '200px'});
    const instance = select.data('chosen');
    equal(Boolean(instance), true);
    equal($('#tags_chosen').length, 1);
    select.chosen({width: '200px'});
    equal(select.data('chosen'), instance);
    equal($('#tags_chosen').length, 1);
    select.val(['1', '2']).trigger('chosen:updated');
    equal($('#tags_chosen .search-choice').length, 2);
    select.val(['2']).trigger('chosen:updated');
    equal($('#tags_chosen .search-choice').length, 1);
    equal(select.val().join(','), '2');
    select.chosen('destroy');
    equal($('#tags_chosen').length, 0);
    equal(select.is(':visible'), true);

    const input = $('#date-input');
    let selected;
    input.DatePicker({
        format: 'd.m.Y',
        date: '05.12.2026',
        current: '05.12.2026',
        onChange: formatted => { selected = formatted; }
    });
    const calendar = $('#' + input.data('datepickerId'));
    equal(calendar.length, 1);
    equal(input.DatePickerGetDate(true), '05.12.2026');
    input.DatePickerSetDate('13.12.2026', true);
    equal(input.DatePickerGetDate(true), '13.12.2026');
    equal(calendar.find('.datepickerDays td.datepickerSelected').text(), '13');
    input.DatePickerShow();
    const day = calendar.find('.datepickerDays td:not(.datepickerNotInMonth) a').filter(function () {
        return $(this).text() === '20';
    });
    equal(day.length, 1);
    day.trigger('click');
    equal(selected, '20.12.2026');
    equal(input.DatePickerGetDate(true), '20.12.2026');
    input.DatePickerHide();
    equal(calendar.is(':visible'), false);

    equal($.fn.chosen, chosen);
    equal($.fn.DatePicker, datePicker);
    equal(window.jQuery, $);
    equal(typeof window.qq.FineUploaderBasic, 'function');
    equal(window.L.version, '1.9.4');
    equal(typeof window.RunalyzeLeaflet.Routes.addRoute, 'function');
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


TOOLTIP_FIXTURE = """
<!doctype html><meta charset="utf-8">
<div id="container" style="padding: 100px 300px">
    <p id="plain">Plain text</p>
    <span id="formatted" rel="tooltip" title="First&lt;br /&gt;&lt;strong&gt;second&lt;/strong&gt;&lt;img src=x&gt;">Formatted</span>
    <span id="left" class="atLeft" rel="tooltip" title="Left">Left</span>
    <span id="right" class="atRight" rel="tooltip" title="Right">Right</span>
    <span id="empty" rel="tooltip" title="">Empty</span>
    <span id="corner" rel="tooltip" title="A tooltip at the corner" style="position: fixed; top: 0; left: 0">C</span>
    <a id="link" href="#" rel="tooltip" title="Edit activity"><i class="fa fa-edit"></i></a>
    <form><label id="clipped" style="display: block; width: 40px; overflow: hidden; white-space: nowrap">A very long form label</label></form>
</div>
<pre id="result">pending</pre>
"""

TOOLTIP_CHECKS = """
(async () => {
    const $ = window.jQuery;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const element = id => document.getElementById(id);
    const settle = () => new Promise(resolve => setTimeout(resolve, 20));
    const tips = () => document.querySelectorAll('body > .tooltip.show');
    const tip = () => tips()[0];
    const texts = () => [...tips()].map(item => item.querySelector('.tooltip-inner').textContent).join();
    let hovered = document.body;
    const hover = async id => {
        const next = element(id);
        hovered.dispatchEvent(new MouseEvent('mouseout', {bubbles: true, relatedTarget: next}));
        next.dispatchEvent(new MouseEvent('mouseover', {bubbles: true, relatedTarget: hovered}));
        hovered = next;
        await settle();
    };
    const press = async key => {
        for (const type of ['keydown', 'keyup']) {
            document.activeElement.dispatchEvent(new KeyboardEvent(type, {key, bubbles: true}));
        }
        await settle();
    };
    const box = item => item.getBoundingClientRect();

    Runalyze.init();
    Runalyze.reinit();
    Runalyze.reinit();

    await hover('formatted');
    equal(texts(), 'Firstsecond<img src=x>');
    equal(tip().querySelectorAll('br, strong').length, 2);
    equal(tip().querySelectorAll('img').length, 0);
    equal(tip().getAttribute('role'), 'tooltip');
    equal(tip().getAttribute('data-popper-placement'), 'top');
    equal(getComputedStyle(tip()).opacity, '0.9');
    equal(box(tip()).bottom <= box(element('formatted')).top, true);
    equal(element('formatted').hasAttribute('title'), false);
    equal(element('formatted').getAttribute('aria-describedby'), tip().id);
    await hover('plain');
    equal(texts(), '');
    equal(element('formatted').hasAttribute('aria-describedby'), false);

    await hover('left');
    equal(box(tip()).right <= box(element('left')).left, true);
    await hover('right');
    equal(texts(), 'Right');
    equal(box(tip()).left >= box(element('right')).right, true);
    await hover('corner');
    equal(texts(), 'A tooltip at the corner');
    equal(box(tip()).left >= 0 && box(tip()).top >= 0, true);
    await hover('empty');
    equal(texts(), '');
    await hover('clipped');
    equal(texts(), 'A very long form label');

    await hover('left');
    Runalyze.reinit();
    equal(texts(), '');
    equal(element('left').getAttribute('title'), 'Left');
    await hover('plain');
    element('plain').insertAdjacentHTML('afterend', '<span id="dynamic" rel="tooltip" title="Dynamic">Dynamic</span>');
    await hover('dynamic');
    equal(texts(), 'Dynamic');
    element('dynamic').remove();
    hovered = document.body;
    Runalyze.reinit();
    equal(texts(), '');

    let escapes = 0;
    document.addEventListener('keyup', () => escapes++);
    element('link').focus();
    await settle();
    equal(texts(), 'Edit activity');
    equal(element('link').getAttribute('aria-label'), 'Edit activity');
    await press('Escape');
    equal(texts(), '');
    equal(document.activeElement, element('link'));
    equal(escapes, 0);
    await press('Escape');
    equal(escapes, 1);
})().then(() => 'passed', error => error.stack || String(error)).then(result => {
    document.getElementById('result').textContent = result;
});
"""


def run_page(browser, label, fixture, checks, *, styled=False):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    asset_uri = lambda path: (ROOT / "public" / path.lstrip("/")).as_uri()
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(f'<script type="module" src="{asset_uri(path)}"></script>' for path in scripts)
    if styled:
        stylesheet = manifest["entryPoints"]["application"]["css"][0]
        tags += f'<link rel="stylesheet" href="{asset_uri(stylesheet)}">'
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "page.html"
        page.write_text(
            fixture + tags
            + "<script>document.addEventListener('DOMContentLoaded', () => {"
            + checks + "});</script>",
            encoding="utf-8",
        )
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--virtual-time-budget=5000",
             "--user-data-dir=" + str(directory / "profile"), "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True,
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            raise AssertionError(f"Vite {label}\n" + completed.stdout + "\n" + completed.stderr)


UPLOAD_HTTP_CHECKS = r"""
const report = result => fetch('/result', {method: 'POST', body: JSON.stringify(result)});
const assert = (condition, message) => {
    if (!condition) throw new Error(message);
};
const waitFor = async (condition, message) => {
    const deadline = performance.now() + 10000;
    while (performance.now() < deadline) {
        if (condition()) return;
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    throw new Error(message);
};
document.addEventListener('DOMContentLoaded', () => {
    jQuery(async () => {
        try {
            const $ = window.jQuery;
            $.fx.off = true;
            assert(Runalyze.isReady(), 'Bootstrap not ready');
            assert(typeof window.Pace?.start === 'function', 'Pace not loaded');
            assert(window.qq.isXhrUploadSupported(), 'Live XHR upload detection failed');
            assert(window.qq.supportedFeatures.ajaxUploading === true,
                'Cached FineUploader support: ' + JSON.stringify(window.qq.supportedFeatures));
            Runalyze.Overlay.load('fixture/upload-form', {size: 'small'});
            await waitFor(() => document.querySelector('#file-upload input[type=file]'),
                'Real upload input missing after AJAX');
            const warning = document.querySelector('[data-upload-unsupported]');
            assert(warning.hidden && getComputedStyle(warning).display === 'none',
                'Unsupported browser warning visible');
            warning.hidden = false;
            assert(getComputedStyle(warning).display !== 'none',
                'Unsupported browser warning cannot be displayed');
            warning.hidden = true;
            Runalyze.reinit();
            assert(document.querySelectorAll('#file-upload input[type=file]').length === 1,
                'Duplicate upload input');
            const input = document.querySelector('#file-upload input[type=file]');
            assert(input.multiple && !input.disabled, 'File input not enabled for activity upload');
            const transfer = new DataTransfer();
            transfer.items.add(new File(['runalyze upload fixture'], 'activity.fit',
                {type: 'application/octet-stream'}));
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', {bubbles: true}));
            await waitFor(() => document.querySelector('#fixture-imported'),
                'Upload did not complete and navigate to import');
            const importUrl = new URL('fixture/import?file=activity.fit', document.baseURI).href;
            assert(performance.getEntriesByType('resource').filter(entry => entry.name === importUrl).length === 1,
                'Expected one import request with the uploaded filename');
            await report({passed: true});
        } catch (error) {
            await report({error: error.stack || String(error)});
        }
    });
});
"""


def run_http_upload(browser, prefix):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        f'<script type="module" src="{prefix}/{path.lstrip("/")}"></script>'
        for path in scripts
    )
    uploaded = []
    tokens = []

    def upload(headers, body):
        message = BytesParser(policy=policy.default).parsebytes(
            b"Content-Type: " + headers["Content-Type"].encode("ascii") + b"\r\nMIME-Version: 1.0\r\n\r\n" + body
        )
        for part in message.iter_parts():
            if part.get_param("name", header="content-disposition") == "qqfile":
                uploaded.append((part.get_filename(), part.get_payload(decode=True)))
            if part.get_param("name", header="content-disposition") == "_token":
                tokens.append(part.get_payload(decode=True))
        return 200, "application/json", b'{"success":true}'

    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        mount = directory / prefix.lstrip("/")
        mount.mkdir(exist_ok=True)
        for name in ("build", "assets", "vendor"):
            (mount / name).symlink_to(ROOT / "public" / name, target_is_directory=True)
        fixture = mount / "fixture"
        fixture.mkdir()
        (fixture / "upload-form").write_text(
            '<div id="upload-container" data-runalyze-activity-upload '
            'data-upload-endpoint="fixture/upload" data-csrf-token="activity-token" data-import-url="fixture/import" '
            'data-upload-error="Upload failed">'
            '<div id="file-upload" class="c button">Upload</div>'
            '<p class="error" data-upload-unsupported hidden>Unsupported</p></div>',
            encoding="utf-8",
        )
        (fixture / "import").write_text('<p id="fixture-imported">Imported</p>', encoding="utf-8")
        stylesheet = manifest["entryPoints"]["application"]["css"][0].lstrip("/")
        (mount / "upload.html").write_text(
            '<!doctype html><meta charset="utf-8">'
            + f'<base href="{prefix}/">'
            + f'<link rel="stylesheet" href="{prefix}/{stylesheet}">'
            + '<script data-pace-options=\'{"ajax":{"ignoreURLs":["_internal/notifications","_wdt/"]},"document":true}\' '
            + f'src="{prefix}/vendor/pace/pace.min.js"></script>'
            + tags
            + '<div hidden data-runalyze-bootstrap data-runalyze-options data-shared-view="false"></div>'
            + '<div id="container"></div>'
            + '<script>' + UPLOAD_HTTP_CHECKS + '</script>',
            encoding="utf-8",
        )
        (directory / "index.html").write_text(
            f'<!doctype html><meta http-equiv="refresh" content="0;url={prefix}/upload.html">',
            encoding="utf-8",
        )
        _, responses = run_browser_fixture(
            browser, directory, f"Real activity upload (Vite, {prefix or '/'})",
            post_handlers={prefix + "/fixture/upload": upload},
        )
        assert uploaded == [("activity.fit", b"runalyze upload fixture")], uploaded
        assert tokens == [b"activity-token"], tokens
        assert (prefix + "/fixture/upload-form", 200) in responses, responses
        assert (prefix + "/fixture/import", 200) in responses, responses
        assert (prefix + "/vendor/pace/pace.min.js", 200) in responses, responses
        assert not any("scripts.min.js" in path for path, _ in responses), responses
    print(f"Real multipart activity upload passed (Vite, {prefix or '/'}).")


if __name__ == "__main__":
    run_page(sys.argv[1], "widgets", FIXTURE, WIDGET_CHECKS)
    run_page(sys.argv[1], "tooltips", TOOLTIP_FIXTURE, TOOLTIP_CHECKS, styled=True)
    run_page(sys.argv[1], "feature", FIXTURE, CHECKS)
    print("Feature, tooltips and vendor widgets passed with Vite.")
    for prefix in ("", "/runalyze"):
        run_http_upload(sys.argv[1], prefix)
