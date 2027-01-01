"""Exercise the Feature compatibility API and Vite load lifecycle in Chromium."""
import json
import sys
import tempfile
from pathlib import Path
from email import policy
from email.parser import BytesParser

from stylesheet_browser_fixture import run_browser_fixture, run_dom_result_fixture

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<div id="container">
    <div id="statistics-inner"></div>
    <div id="data-browser-inner">
    </div>
    <a id="ajax-link" class="ajax" href="/statistics" target="statistics-inner" data-size="big" data-confirm="Continue?">Load</a>
    <a id="noop" class="ajax" href="#" target="statistics-inner">No request</a>
    <a id="calendar-navigation" class="ajax" href="/fixture/calendar" data-target="data-browser-inner" data-confirm="Continue?">Calendar</a>
    <a id="public-navigation" class="ajax" href="/fixture/public" data-target="publicList">Public calendar</a>
    <div id="publicList"></div>
    <section data-runalyze-section-tabs>
        <nav><a data-runalyze-section-tab="feature-tabs" href="#first-tab" aria-current="true">First</a>
        <a data-runalyze-section-tab="feature-tabs" href="#second-tab">Second</a>
        <a data-runalyze-section-tab="feature-tabs" href="#feature-tabs">All</a></nav>
        <div id="feature-tabs" data-runalyze-section-tab-container><div id="first-tab" data-runalyze-section-tab-panel>First content</div>
        <div id="second-tab" data-runalyze-section-tab-panel hidden>Second content</div><div id="non-tab">Map</div></div>
    </section>
    <input id="toggle-active-splits" type="checkbox" checked
        data-runalyze-visibility-target="#rounds-info-window tr.unimportant">
    <table id="rounds-info-window"><tbody><tr id="active-lap"><td>Active</td></tr>
        <tr id="rest-lap" class="unimportant"><td>Rest</td></tr></tbody></table>
    <input id="privacy-active" type="checkbox" data-runalyze-visibility-target="#privacy-details">
    <div id="privacy-details">Details</div>
    <ol id="row-order">
        <li id="row-a"><input data-runalyze-row-position value="1"><button data-runalyze-row-move="up">Up</button><button data-runalyze-row-move="down">Down</button></li>
        <li id="row-b"><input data-runalyze-row-position value="2"><button data-runalyze-row-move="up">Up</button><button data-runalyze-row-move="down">Down</button></li>
    </ol>
    <table id="other-order"><tbody><tr><td><input data-runalyze-row-position value="1"></td></tr></tbody></table>
    <div id="analysis-controls"></div>
    <div id="multi-import-fixture">
        <table data-runalyze-multi-import><tbody>
            <tr id="import-new"><td><input type="checkbox" name="activity[]" value="1" checked></td><td>New <button type="button" id="import-interactive">Details</button><table><tbody><tr><td id="import-nested">Nested</td></tr></tbody></table></td></tr>
            <tr id="import-duplicate" class="possible-duplicate"><td><input type="checkbox" name="activity[]" value="2"></td><td>Duplicate</td></tr>
            <tr id="import-disabled"><td><input type="checkbox" disabled></td><td>Disabled</td></tr>
        </tbody></table>
        <table><tbody><tr id="import-unrelated"><td><input type="checkbox"></td><td>Unrelated</td></tr></tbody></table>
    </div>
    <select id="tags" data-runalyze-multi-select multiple><option value="1">One</option><option value="2">Two</option><optgroup label="Disabled" disabled><option value="3">Three</option></optgroup></select>
    <button data-runalyze-select-all="tags">All</button>
    <button data-runalyze-select-none="tags">None</button>
</div>
<pre id="result">pending</pre>
"""

CHECKS = """
(async () => {
const fixtureFetch = window.fetch;
try {
    const $ = window.jQuery;
    $.fx.off = true;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    equal(typeof $.trim, 'undefined');
    equal(typeof $.isArray, 'undefined');
    equal(typeof $.isFunction, 'undefined');
    const requests = [];
    let reloads = 0;
    let allow = false;
    window.confirm = () => allow;
    $.fn.loadDiv = function (url, data, settings) {
        requests.push({target: this.attr('id'), url, data});
        settings?.success?.();
        return this;
    };
    Runalyze.reloadContent = () => { reloads++; };
    Runalyze.init();
    for (let attempt = 0; !document.getElementById('tags').tomselect && attempt < 100; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 25));
    }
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
    equal(select.hidden, true);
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

    const click = selector => document.querySelector(selector).click();
    const change = selector => document.querySelector(selector).dispatchEvent(new Event('change', { bubbles: true }));
    const selected = id => document.querySelector(id + ' input').checked;
    let importChanges = 0;
    document.querySelector('#import-new input').addEventListener('change', () => importChanges++);
    equal(selected('#import-new'), true);
    equal(selected('#import-duplicate'), false);
    equal(selected('#import-disabled'), false);
    equal(selected('#import-unrelated'), false);
    click('#import-new > td:nth-child(2)');
    equal(selected('#import-new'), false);
    equal(importChanges, 1);
    click('#import-interactive');
    click('#import-nested');
    equal(importChanges, 1);
    equal(selected('#import-new'), false);
    $('#import-duplicate input')[0].click();
    equal(selected('#import-duplicate'), true);
    click('#import-disabled > td:nth-child(2)');
    equal(selected('#import-disabled'), false);
    click('#import-unrelated > td:nth-child(2)');
    equal(selected('#import-unrelated'), false);
    initialize();
    initialize();
    equal(selected('#import-new'), false);
    equal(selected('#import-duplicate'), true);
    click('#import-new > td:nth-child(2)');
    equal(selected('#import-new'), true);
    equal(importChanges, 2);
    $('#multi-import-fixture table[data-runalyze-multi-import]').replaceWith(
        '<table data-runalyze-multi-import><tbody><tr id="import-replacement"><td><input type="checkbox" checked></td><td>New</td></tr></tbody></table>'
    );
    initialize();
    equal(selected('#import-replacement'), true);

    equal(visible('#privacy-details'), false);
    click('#privacy-active');
    equal(visible('#privacy-details'), true);

    const rowOrder = () => $('#row-order li').map(function () { return this.id; }).get().join(',');
    const rowPosition = id => $(id).find('[data-runalyze-row-position]').val();
    click('#row-a [data-runalyze-row-move=up]');
    equal(rowOrder(), 'row-a,row-b');
    click('#row-a [data-runalyze-row-move=down]');
    equal(rowOrder(), 'row-b,row-a');
    equal(rowPosition('#row-a'), '2');
    equal(rowPosition('#row-b'), '1');
    initialize();
    click('#row-a [data-runalyze-row-move=up]');
    equal(rowOrder(), 'row-a,row-b');
    equal(rowPosition('#row-a'), '1');
    equal(rowPosition('#row-b'), '2');
    equal($('#other-order input').val(), '1');

    for (const prefix of ['anova', 'trend_analysis']) {
        $('#analysis-controls').html(
            '<input id="' + prefix + '_dateFrom"><input id="' + prefix + '_dateTo">' +
            '<select id="' + prefix + '_range" data-runalyze-range-from="#' + prefix + '_dateFrom" data-runalyze-range-to="#' + prefix + '_dateTo"><option value="2026-01-01/2026-12-31">Year</option></select>' +
            '<select multiple data-runalyze-multi-select id="' + prefix + '_sport" data-runalyze-type-target="#' + prefix + '_type"><option data-id="10" value="a" selected>Run</option><option data-id="20" value="b">Bike</option></select>' +
            '<select multiple data-runalyze-multi-select id="' + prefix + '_type"><option data-sportid="10" value="r" selected>Race</option><option data-sportid="20" value="b" selected>Tour</option></select>' +
            '<button type="button" data-runalyze-select-all="' + prefix + '_type">All</button>'
        );
        initialize();
        const sport = $('#' + prefix + '_sport');
        const type = $('#' + prefix + '_type');
        equal(type.find('[value=b]').prop('disabled'), true);
        equal(type.val().join(','), 'r');
        sport.val(['b']);
        change('#' + prefix + '_sport');
        equal(type.find('[value=r]').prop('disabled'), true);
        equal(type.find('[value=b]').prop('disabled'), false);
        equal(type[0].tomselect.options.r.disabled, true);
        equal(type[0].tomselect.options.b.disabled, false);
        equal(type[0].tomselect.items.length, 0);
        click('#analysis-controls [data-runalyze-select-all]');
        equal(type.val().join(','), 'b');
        equal(type.next('.ts-wrapper').find('.item').length, 1);
        change('#' + prefix + '_range');
        equal($('#' + prefix + '_dateFrom').val(), '2026-01-01');
        equal($('#' + prefix + '_dateTo').val(), '2026-12-31');
    }

    equal(typeof Runalyze.Feature.initToggle, 'undefined');

    click('#toggle-active-splits');
    equal(visible('#rest-lap'), false);
    equal(visible('#active-lap'), true);
    initialize();
    click('#toggle-active-splits');
    equal(visible('#rest-lap'), true);
    $('#toggle-active-splits').replaceWith('<input id="toggle-active-splits" type="checkbox" checked data-runalyze-visibility-target="#rounds-info-window tr.unimportant">');
    initialize();
    click('#toggle-active-splits');
    equal(visible('#rest-lap'), false);

    const originalFetch = window.fetch;
    const nativeRequests = [];
    const captureNative = () => {
        window.fetch = (url, options) => {
            equal(options.mode, 'same-origin');
            equal(options.credentials, 'same-origin');
            equal(options.headers['X-Requested-With'], 'XMLHttpRequest');
            equal(options.headers.Accept.includes('text/html'), true);
            return new Promise(resolve => {
                nativeRequests.push({
                    url: new URL(url).pathname + new URL(url).search,
                    options,
                    async complete(html = null) {
                        resolve({ok: true, status: html === null ? 204 : 200, redirected: false, headers: new Headers(), text: async () => html});
                        await new Promise(done => setTimeout(done, 0));
                    }
                });
            });
        };
    };
    const assertNative = async (target, url, method = 'GET', html = null) => {
        const request = nativeRequests.at(-1);
        equal(request.url, url);
        equal(request.options.method, method);
        equal(document.getElementById(target).classList.contains(Runalyze.Options.loadingClass()), true);
        await request.complete(html);
        equal(document.getElementById(target).classList.contains(Runalyze.Options.loadingClass()), false);
    };
    captureNative();
    const ajaxLink = document.getElementById('ajax-link');
    const modifiedClick = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true });
    ajaxLink.dispatchEvent(modifiedClick);
    equal(modifiedClick.defaultPrevented, false);
    equal(nativeRequests.length, 0);
    equal(requests.length, 0);
    ajaxLink.click();
    equal(nativeRequests.length, 0);
    equal(requests.length, 0);
    allow = true;
    const replacementLink = ajaxLink.cloneNode(true);
    ajaxLink.replaceWith(replacementLink);
    replacementLink.click();
    equal(requests.length, 0);
    equal(nativeRequests.length, 1);
    await assertNative('statistics-inner', '/statistics?big', 'GET', '<p>Native navigation</p>');
    equal($('#statistics-inner').text(), 'Native navigation');
    click('#noop');
    equal(nativeRequests.length, 1);
    equal(requests.length, 0);
    window.fetch = originalFetch;

    const tabs = () => document.querySelectorAll('a[data-runalyze-section-tab]');
    equal(tabs()[0].getAttribute('aria-current'), 'true');
    const replacementTab = tabs()[1].cloneNode(true);
    tabs()[1].replaceWith(replacementTab);
    replacementTab.click();
    equal(tabs()[1].getAttribute('aria-current'), 'true');
    equal(tabs()[0].hasAttribute('aria-current'), false);
    equal(visible('#first-tab'), false);
    equal(visible('#second-tab'), true);
    equal(visible('#non-tab'), true);
    tabs()[2].click();
    equal(tabs()[2].getAttribute('aria-current'), 'true');
    equal(visible('#first-tab'), true);
    equal(visible('#second-tab'), true);
    initialize();
    tabs()[0].click();
    equal(visible('#first-tab'), true);
    equal(visible('#second-tab'), false);
    equal(visible('#non-tab'), true);

    let nativeChanges = 0;
    document.querySelector('#tags').addEventListener('change', () => nativeChanges++);
    click('[data-runalyze-select-all="tags"]');
    equal($('#tags').val().join(','), '1,2');
    equal(document.querySelector('#tags option[value="3"]').selected, false);
    equal(nativeChanges, 1);
    click('[data-runalyze-select-none="tags"]');
    equal($('#tags').val().length, 0);
    equal(nativeChanges, 2);

    $('#feature-form').replaceWith('<form class="ajax" id="feature-form" action="/save" data-confirm="Save?"><input name="name" value="run"><input name="name" value="again"><input name="ignored" disabled value="no"><input name="check" type="checkbox" checked value="yes"><input name="check" type="checkbox" value="no"><textarea name="notes">one\\ntwo</textarea><input type="file" name="file"><input name="actual-button" type="submit" value="Save"></form>');
    const submit = selector => {
        const event = new SubmitEvent('submit', { bubbles: true, cancelable: true });
        document.querySelector(selector).dispatchEvent(event);
        return event.defaultPrevented;
    };
    captureNative();
    const beforeForm = nativeRequests.length;
    allow = false;
    equal(submit('#feature-form'), true);
    equal(nativeRequests.length, beforeForm);
    equal(requests.length, 0);
    allow = true;
    equal(submit('#feature-form'), true);
    equal(requests.length, 0);
    equal(nativeRequests.length, beforeForm + 1);
    equal(JSON.stringify([...nativeRequests.at(-1).options.body]), JSON.stringify([['name', 'run'], ['name', 'again'], ['check', 'yes'], ['notes', 'one\\r\\ntwo'], ['submit', 'submit']]));
    await assertNative('ajax', '/save', 'POST');
    equal(reloads, 1);
    const confirmationForm = $('<form data-confirm="Delete?" id="native-confirm"><button>Delete</button></form>').appendTo('#container');
    allow = false;
    equal(submit('#native-confirm'), true);
    allow = true;
    equal(submit('#native-confirm'), false);
    confirmationForm.remove();

    $('<button type="button" id="post-button" data-runalyze-post-url="/post?strategy=none" data-target="ajax" data-csrf-token="secret">Post</button>').appendTo('#container');
    $('#post-button')[0].click();
    equal(requests.length, 0);
    equal(nativeRequests.length, beforeForm + 2);
    equal(nativeRequests.at(-1).options.body.get('_token'), 'secret');
    await assertNative('ajax', '/post?strategy=none', 'POST');
    $('#post-button').removeAttr('data-csrf-token');
    click('#post-button');
    equal(requests.length, 0);
    equal(nativeRequests.length, beforeForm + 2);
    $('#post-button').remove();

    const beforeNavigation = nativeRequests.length;
    allow = false;
    click('#calendar-navigation');
    equal(nativeRequests.length, beforeNavigation);
    allow = true;
    initialize();
    initialize();
    click('#calendar-navigation');
    await assertNative('data-browser-inner', '/fixture/calendar', 'GET', '<p>Calendar</p>');
    equal($('#data-browser-inner').text(), 'Calendar');
    click('#public-navigation');
    await assertNative('publicList', '/fixture/public', 'GET', '<p>Public list</p>');
    equal($('#publicList').text(), 'Public list');
    click('#noop');
    equal(nativeRequests.length, beforeNavigation + 2);
    equal(requests.length, 0);
    equal(reloads, 1);
    $('#feature-form').addClass('no-automatic-reload');
    equal(submit('#feature-form'), true);
    await assertNative('ajax', '/save', 'POST');
    equal(reloads, 1);
    $('#ajax').html('<form class="ajax" id="search" action="/search"><input type="hidden" name="id" value="42"><input type="hidden" name="page" value="1"><input name="distance" value="5"><input type="checkbox" name="send-to-multi-editor" value="1"><input type="submit"></form><div id="searchResult"><table><tbody><tr id="search-row" data-activity-result><td><div class="submenu"><span id="privacy-action" class="link" data-action="privacy" data-activityid="42">Privacy</span><span id="delete-action" class="link" data-action="delete" data-activityid="42" data-confirm="Delete?">Delete</span></div></td></tr></tbody></table></div>');
    let privacyChanges = 0;
    let deletions = 0;
    Runalyze.Training.changePrivacyOfActivity = (id, settings) => {
        equal(String(id), '42');
        privacyChanges++;
        settings.success();
    };
    Runalyze.Training.deleteActivity = (id, confirmation, settings) => {
        equal(String(id), '42');
        equal(confirmation, 'Delete?');
        deletions++;
        settings.success();
    };
    // The form and result were inserted without another lifecycle hook.
    equal(submit('#search'), true);
    await assertNative('searchResult', '/search?pager=true', 'POST');
    const beforePrivacy = nativeRequests.length;
    document.getElementById('privacy-action').click();
    equal(privacyChanges, 1);
    equal(nativeRequests.length, beforePrivacy + 1);
    await assertNative('searchResult', '/search?pager=true', 'POST');
    document.getElementById('delete-action').click();
    equal(deletions, 1);
    equal($('#search-row').length, 0);
    const renderSearchPage = (back, next) => {
        $('#searchResult').html('<div id="searchResult">' +
            (back === null ? '' : '<span id="search-back" data-runalyze-search-page="' + back + '"><i>Back</i></span>') +
            (next === null ? '' : '<span id="search-next" data-runalyze-search-page="' + next + '"><i>Next</i></span>') +
            '</div>');
        initialize();
    };
    const assertSearchPage = async (selector, page) => {
        const before = nativeRequests.length;
        click(selector);
        equal(nativeRequests.length, before + 1);
        equal(nativeRequests.at(-1).options.body.get('page'), String(page));
        equal(nativeRequests.at(-1).options.body.get('distance'), '5');
        await assertNative('searchResult', '/search?pager=true', 'POST');
    };
    renderSearchPage(null, 2);
    initialize();
    initialize();
    await assertSearchPage('#search-next i', 2);
    await assertSearchPage('#search-next i', 2);
    renderSearchPage(1, 3);
    $('#search input[name="page"]').val('1');
    await assertSearchPage('#search-next', 3);
    renderSearchPage(2, null);
    await assertSearchPage('#search-back', 2);
    renderSearchPage(0, 'invalid');
    const beforeInvalidPage = nativeRequests.length;
    click('#search-back');
    click('#search-next');
    equal(nativeRequests.length, beforeInvalidPage);
    equal($('#search input[name="page"]').val(), '2');

    $('#search input[type=checkbox]').prop('checked', true);
    equal(submit('#search'), true);
    await assertNative('ajax', '/search', 'POST');
    equal(reloads, 1);

    $('#ajax').empty();
    const nativeSearch = $('<div><form id="search" action="/search"><input type="submit"></form><div id="searchResult"><table><tbody><tr><td><div class="submenu"><span id="native-privacy-action" class="link" data-action="privacy" data-activityid="42">Privacy</span><span id="native-delete-action" class="link" data-action="delete" data-activityid="42" data-confirm="Delete?">Delete</span></div></td></tr></tbody></table></div></div>').appendTo('body');
    let nativeSearchRefreshes = 0;
    nativeSearch.find('form')[0].addEventListener('submit', event => {
        event.preventDefault();
        nativeSearchRefreshes++;
    });
    initialize();
    initialize();
    document.getElementById('native-privacy-action').click();
    equal(privacyChanges, 2);
    equal(nativeSearchRefreshes, 1);
    document.getElementById('native-delete-action').click();
    equal(deletions, 2);
    equal(nativeSearchRefreshes, 2);
    nativeSearch.remove();

    $('#ajax').html('<form class="ajax" id="tool" action="/tool"><input type="submit"></form><div id="pluginTool"></div>');
    equal(submit('#tool'), true);
    await assertNative('pluginTool', '/tool', 'POST', '<p>Tool result</p>');
    equal($('#pluginTool').text(), 'Tool result');
    equal(reloads, 2);
    equal(requests.length, 0);
    window.fetch = originalFetch;

    const uploadMarkup = '<div id="upload-container" data-runalyze-activity-upload data-upload-endpoint="/fixture/upload" data-csrf-token="activity-token" data-import-url="/fixture/import" data-upload-error="Upload failed"><label id="file-upload">Upload<input type="file" data-extensions=".fit,.gpx" multiple></label></div>';
    const NativeXhr = window.XMLHttpRequest;
    const uploads = [];
    window.XMLHttpRequest = class {
        static DONE = 4;
        upload = {};
        readyState = 0;
        status = 0;
        open(method, url) { this.method = method; this.url = url; }
        setRequestHeader() {}
        send(body) { this.body = body; uploads.push(this); }
        abort() {}
        respond(status, body) {
            this.readyState = 4;
            this.status = status;
            this.statusText = '';
            this.responseText = JSON.stringify(body);
            this.onload();
        }
    };
    const pause = async () => {
        for (let turn = 0; turn < 20; turn++) {
            await new Promise(resolve => {
                const channel = new MessageChannel();
                channel.port1.onmessage = resolve;
                channel.port2.postMessage(null);
            });
        }
    };
    const fileInput = () => document.querySelector('#file-upload input[type=file]');
    const chooseFiles = async (...names) => {
        const transfer = new DataTransfer();
        names.forEach(name => transfer.items.add(new File(['fixture'], name)));
        const input = fileInput();
        input.files = transfer.files;
        input.dispatchEvent(new Event('change'));
        if (names.some(name => /[.](fit|gpx|gz)$/.test(name))) {
            for (let attempt = 0; uploads.length === 0 && attempt < 100; attempt++) {
                await new Promise(resolve => setTimeout(resolve, 25));
            }
        }
        await pause();
        return input;
    };
    const respond = async (status, ...bodies) => {
        uploads.splice(0).forEach((upload, index) => upload.respond(status, bodies[index]));
        await pause();
    };
    const errors = () => $('#upload-container .error').toArray().map(error => error.textContent);
    const loading = () => $('#upload-container').hasClass('loading');

    const navigations = [];
    const captureNavigation = event => {
        const url = new URL(event.destination.url);
        if (!url.pathname.startsWith('/fixture/')) {
            return;
        }
        equal(event.cancelable, true);
        event.preventDefault();
        navigations.push(url.pathname + url.search);
    };
    window.navigation.addEventListener('navigate', captureNavigation);
    Runalyze.Overlay.init();
    $('#ajax').show().html(uploadMarkup);
    initialize();
    initialize();
    Runalyze.Feature.init();
    const beforeUpload = navigations.length;
    const legacyUploadCalls = requests.length;
    let input = await chooseFiles('first;file.fit', 'second & file.gpx');
    equal(uploads.length, 2);
    equal(uploads[0].method.toUpperCase(), 'POST');
    equal(uploads[0].url, '/fixture/upload');
    equal(uploads[0].body.get('_token'), 'activity-token');
    equal([...uploads[0].body.keys()].join(), '_token,file');
    equal(uploads[0].body.get('file').name, 'first;file.fit');
    equal(loading(), true);
    equal(input.disabled, true);
    equal(navigations.length, beforeUpload);
    await respond(200, {success: true}, {success: true});
    equal(requests.length, legacyUploadCalls);
    equal(navigations.length, beforeUpload + 1);
    equal(navigations.at(-1), '/fixture/import?files=' + encodeURIComponent('first_-_file.fit;second & file.gpx'));
    equal(loading(), false);

    $('#ajax').html(uploadMarkup);
    initialize();
    const beforeRetry = navigations.length;
    input = await chooseFiles('<img src=x>.txt');
    equal(uploads.length, 0);
    equal(errors()[0].startsWith('<img src=x>.txt: '), true);
    equal($('#upload-container .error img').length, 0);
    equal(input.disabled, false);
    equal(loading(), false);
    await chooseFiles('failed.fit', 'ok.fit');
    await respond(200, {error: '<b>Rejected</b>'}, {success: true});
    equal(errors().slice(1).join('|'), 'failed.fit: <b>Rejected</b>|Upload failed');
    equal($('#upload-container .error b').length, 0);
    equal(navigations.length, beforeRetry);
    equal(input.disabled, false);
    await chooseFiles('broken.fit');
    await respond(500, {});
    await new Promise(resolve => setTimeout(resolve, 200));
    equal(uploads.length, 0);
    equal(errors().at(-2).startsWith('broken.fit: '), true);
    equal(navigations.length, beforeRetry);
    await chooseFiles('failed.fit');
    await respond(200, {success: true});
    equal(navigations.length, beforeRetry + 1);
    equal(navigations.at(-1), '/fixture/import?file=failed.fit');
    equal(errors().length, 0);

    $('#ajax').html(uploadMarkup);
    initialize();
    await chooseFiles('stale.fit');
    $('#ajax').html(uploadMarkup);
    await respond(200, {success: true});
    equal(navigations.length, beforeRetry + 1);
    equal(errors().length, 0);

    initialize();
    await chooseFiles('closed.fit');
    Runalyze.Overlay.close();
    await respond(200, {success: true});
    equal(navigations.length, beforeRetry + 1);
    Runalyze.Overlay.load('/fixture/upload-form');

    const backupMarkup = '<div id="upload-container" data-runalyze-backup-upload data-upload-endpoint="/fixture/backup/upload" data-csrf-token="backup-token" data-import-url="/fixture/backup/import" data-upload-error="Unbekannter Fehler."><label id="file-upload">Backup<input type="file" data-extensions=".gz"></label></div>';
    if (!$('#ajax-outer').length) {
        $('#ajax').wrap('<div id="ajax-outer"></div>');
        $('<div id="overlay"></div>').prependTo('body');
    }
    Runalyze.Overlay.init();
    $('#ajax').show().removeClass(Runalyze.Options.loadingClass()).html(backupMarkup);
    const beforeBackup = navigations.length;
    initialize();
    initialize();
    Runalyze.Feature.init();
    input = await chooseFiles('<b>bad</b>.txt');
    equal(uploads.length, 0);
    equal(errors().length, 1);
    equal(errors()[0].startsWith('<b>bad</b>.txt: '), true);
    equal($('#upload-container .error b').length, 0);
    await chooseFiles('backup.json.gz');
    equal(errors().length, 0);
    equal(uploads.length, 1);
    equal(uploads[0].url, '/fixture/backup/upload');
    equal(uploads[0].body.get('_token'), 'backup-token');
    equal(uploads[0].body.get('file').name, 'backup.json.gz');
    equal(loading(), true);
    equal(input.disabled, true);
    await respond(200, {success: false, error: '<b>Rejected</b>'});
    equal(errors().join(), 'backup.json.gz: <b>Rejected</b>');
    equal($('#upload-container .error b').length, 0);
    equal(loading(), false);
    equal(input.disabled, false);
    await chooseFiles('backup.json.gz');
    await respond(200, {});
    equal(errors().join(), 'backup.json.gz: Unbekannter Fehler.');
    equal(navigations.length, beforeBackup);

    await chooseFiles('old.json.gz');
    $('#ajax').html(backupMarkup);
    initialize();
    await respond(200, {success: true});
    equal(navigations.length, beforeBackup);
    equal(errors().length, 0);
    await chooseFiles('closed.json.gz');
    Runalyze.Overlay.close();
    await respond(200, {success: true});
    equal(navigations.length, beforeBackup);
    Runalyze.Overlay.load('/fixture/backup');
    $('#ajax').removeClass(Runalyze.Options.loadingClass()).html(backupMarkup);
    initialize();
    const beforeSuccess = navigations.length;
    const beforeLegacyBackup = requests.length;
    input = await chooseFiles('backup.json.gz');
    await respond(200, {success: true});
    equal(requests.length, beforeLegacyBackup);
    equal(navigations.length, beforeSuccess + 1);
    equal(navigations.at(-1), '/fixture/backup/import');
    equal(input.disabled, true);
    window.navigation.removeEventListener('navigate', captureNavigation);
    window.XMLHttpRequest = NativeXhr;
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    window.fetch = fixtureFetch;
    document.getElementById('result').textContent = error.stack || String(error);
}
})();
"""


WIDGET_CHECKS = """
(async () => {
try {
    const $ = window.jQuery;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    equal(window.$, $);
    equal($.fn.jquery, '4.1.0');
    const select = document.getElementById('tags');
    Runalyze.Feature.init();
    for (let attempt = 0; !select.tomselect && attempt < 100; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    const instance = select.tomselect;
    equal(Boolean(instance), true);
    Runalyze.Feature.init();
    equal(select.tomselect, instance);
    equal($('.ts-wrapper').length, 1);
    instance.addItem('1');
    equal($(select).val().join(','), '1');
    $('.ts-wrapper .remove').trigger('click');
    select.remove();
    Runalyze.Feature.init();
    equal(select.tomselect, undefined);

    equal(window.jQuery, $);
    equal(typeof window.L, 'undefined');
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
})();
"""


TOOLTIP_FIXTURE = """
<!doctype html><meta charset="utf-8">
<div id="container" style="padding: 100px 300px">
    <p id="plain">Plain text</p>
    <span id="existing-description">Existing description</span>
    <span id="formatted" aria-describedby="existing-description" data-runalyze-tooltip title="First&lt;br /&gt;&lt;strong&gt;second&lt;/strong&gt;&lt;img src=x&gt;">Formatted</span>
    <span id="left" class="atLeft" data-runalyze-tooltip title="Left">Left</span>
    <span id="right" class="atRight" data-runalyze-tooltip title="Right">Right</span>
    <span id="empty" data-runalyze-tooltip title="">Empty</span>
    <span id="corner" data-runalyze-tooltip title="A tooltip at the corner" style="position: fixed; top: 0; left: 0">C</span>
    <a id="link" href="#" data-runalyze-tooltip title="Edit activity"><i class="fa fa-edit"></i></a>
    <button id="help" type="button" aria-label="Help" data-runalyze-tooltip title="More help">?</button>
    <div id="scroll" style="width: 80px; height: 24px; overflow: auto"><span id="scroll-tip" data-runalyze-tooltip title="Visible outside the scrolling cell">Content</span></div>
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
    const tips = () => document.querySelectorAll('body > [role=tooltip]');
    const tip = () => tips()[0];
    const texts = () => [...tips()].map(item => item.textContent).join();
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
    equal(getComputedStyle(tip()).opacity, '1');
    equal(box(tip()).bottom <= box(element('formatted')).top, true);
    equal(element('formatted').hasAttribute('title'), false);
    equal(element('formatted').getAttribute('aria-describedby'), 'existing-description ' + tip().id);
    const formattedTip = tip();
    element('formatted').dispatchEvent(new MouseEvent('mouseout', {bubbles: true, relatedTarget: formattedTip}));
    formattedTip.dispatchEvent(new MouseEvent('mouseover', {bubbles: true, relatedTarget: element('formatted')}));
    equal(texts(), 'Firstsecond<img src=x>');
    formattedTip.dispatchEvent(new MouseEvent('mouseout', {bubbles: true, relatedTarget: element('plain')}));
    hovered = element('plain');
    equal(texts(), '');
    equal(element('formatted').getAttribute('aria-describedby'), 'existing-description');
    equal(element('formatted').getAttribute('title'), 'First<br /><strong>second</strong><img src=x>');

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
    element('plain').insertAdjacentHTML('afterend', '<span id="dynamic" data-runalyze-tooltip title="Dynamic">Dynamic</span>');
    await hover('dynamic');
    equal(texts(), 'Dynamic');
    element('dynamic').remove();
    hovered = document.body;
    await settle();
    equal(texts(), '');
    Runalyze.reinit();
    equal(texts(), '');

    await hover('scroll-tip');
    equal(texts(), 'Visible outside the scrolling cell');
    const scroll = box(element('scroll'));
    const tooltip = box(tip());
    equal(tooltip.width > scroll.width, true);
    equal(document.elementFromPoint(tooltip.left + tooltip.width / 2, tooltip.top + tooltip.height / 2), tip());
    await hover('plain');
    element('help').click();
    equal(texts(), 'More help');
    equal(element('help').getAttribute('aria-label'), 'Help');
    element('plain').click();
    equal(texts(), '');
    equal(element('help').getAttribute('title'), 'More help');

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
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    stylesheet = manifest["entryPoints"]["ui"]["css"][0]
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "index.html"
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        tags = "".join(f'<script type="module" src="/{path.lstrip("/")}"></script>' for path in scripts)
        if styled:
            tags += f'<link rel="stylesheet" href="/{stylesheet.lstrip("/")}">'
        page.write_text(
            fixture + tags
            + "<script>document.addEventListener('DOMContentLoaded', () => {"
            + checks + "});</script>",
            encoding="utf-8",
        )
        run_dom_result_fixture(browser, directory, f"Vite {label}")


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
            assert(typeof window.Pace === 'undefined', 'Retired Pace library still loaded');
            Runalyze.Overlay.load('fixture/upload-form', {size: 'small'});
            await waitFor(() => document.querySelector('#file-upload input[type=file]'),
                'Real upload input missing after AJAX');
            Runalyze.reinit();
            assert(document.querySelectorAll('#file-upload input[type=file]').length === 1,
                'Duplicate upload input');
            const input = document.querySelector('#file-upload input[type=file]');
            const root = input.closest('[data-runalyze-activity-upload], [data-runalyze-backup-upload]');
            const backup = root.hasAttribute('data-runalyze-backup-upload');
            const filename = backup ? 'backup.json.gz' : 'activity.fit';
            assert(input.multiple === !backup && !input.disabled, 'File input not enabled for upload');
            const uploadChunks = () => performance.getEntriesByType('resource').filter(entry => /\/build\/upload-[^/]+\.js$/.test(entry.name));
            assert(uploadChunks().length === 0, 'Upload code requested before file selection');
            const importUrl = new URL(root.dataset.importUrl, document.baseURI);
            if (!backup) importUrl.searchParams.set('file', filename);
            window.navigation.addEventListener('navigate', event => {
                if (event.destination.url === importUrl.href) {
                    sessionStorage.setItem('uploadFixture', JSON.stringify({
                        url: importUrl.href,
                        chunks: uploadChunks().length
                    }));
                }
            });
            $.fn.loadDiv = () => {
                report({error: 'Import must navigate instead of using the compatibility adapter'});
                throw new Error('Legacy upload fragment');
            };
            const transfer = new DataTransfer();
            transfer.items.add(new File(['runalyze upload fixture'], filename,
                {type: 'application/octet-stream'}));
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', {bubbles: true}));
            // The import document reports success once the full navigation completes.
            await waitFor(() => false, 'Upload did not navigate to the import page');
        } catch (error) {
            await report({error: error.stack || String(error)});
        }
    });
});
"""


def run_http_upload(browser, prefix, backup=False):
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
            if part.get_param("name", header="content-disposition") == "file":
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
        kind = "backup" if backup else "activity"
        extension = ".gz" if backup else ".fit"
        multiple = "" if backup else " multiple"
        (fixture / "upload-form").write_text(
            f'<div id="upload-container" data-runalyze-{kind}-upload '
            f'data-upload-endpoint="fixture/upload" data-csrf-token="{kind}-token" data-import-url="fixture/import.html" '
            'data-upload-error="Upload failed">'
            '<label id="file-upload" class="c button upload-button">Upload'
            f'<input type="file" data-extensions="{extension}"{multiple}></label></div>',
            encoding="utf-8",
        )
        (fixture / "import.html").write_text(
            '<!doctype html><meta charset="utf-8"><main id="fixture-imported">Imported</main>'
            + """<script>(async () => {
                const report = result => fetch('/result', {method: 'POST', body: JSON.stringify(result)});
                try {
                    const state = JSON.parse(sessionStorage.getItem('uploadFixture'));
                    if (state?.url !== location.href || state.chunks !== 1 ||
                        performance.getEntriesByType('navigation')[0]?.name !== location.href) {
                        throw new Error('Expected one deferred upload chunk and full import page navigation');
                    }
                    sessionStorage.removeItem('uploadFixture');
                    await report({passed: true});
                } catch (error) {
                    await report({error: error.stack || String(error)});
                }
            })();</script>""",
            encoding="utf-8",
        )
        stylesheet = manifest["entryPoints"]["ui"]["css"][0].lstrip("/")
        (mount / "upload.html").write_text(
            '<!doctype html><meta charset="utf-8">'
            + f'<base href="{prefix}/">'
            + f'<link rel="stylesheet" href="{prefix}/{stylesheet}">'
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
            browser, directory, f"Real {kind} upload (Vite, {prefix or '/'})",
            post_handlers={prefix + "/fixture/upload": upload},
        )
        assert uploaded == [("backup.json.gz" if backup else "activity.fit", b"runalyze upload fixture")], uploaded
        assert tokens == [f"{kind}-token".encode()], tokens
        assert (prefix + "/fixture/upload-form", 200) in responses, responses
        assert responses.count((prefix + "/fixture/import.html", 200)) == 1, responses
        assert not any("scripts.min.js" in path for path, _ in responses), responses
    print(f"Real multipart {kind} upload and page navigation passed (Vite, {prefix or '/'}).")


if __name__ == "__main__":
    run_page(sys.argv[1], "widgets", FIXTURE, WIDGET_CHECKS)
    run_page(sys.argv[1], "tooltips", TOOLTIP_FIXTURE, TOOLTIP_CHECKS, styled=True)
    run_page(sys.argv[1], "feature", FIXTURE, CHECKS)
    print("Feature, tooltips and vendor widgets passed with Vite.")
    for prefix in ("", "/runalyze"):
        run_http_upload(sys.argv[1], prefix)
        run_http_upload(sys.argv[1], prefix, backup=True)
