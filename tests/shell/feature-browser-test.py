"""Exercise feature controls and Vite load lifecycle in Chromium."""
import json
import sys
import tempfile
from pathlib import Path
from email import policy
from email.parser import BytesParser

from stylesheet_browser_fixture import application_script, run_browser_fixture, run_dom_result_fixture

from native_dom_fixture import DOM_HELPERS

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

CHECKS = (DOM_HELPERS + r"""
(async () => {
const fixtureFetch = window.fetch;
try {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    let reloads = 0;
    let allow = false;
    window.confirm = () => allow;
    fixtureApp.reloadContent = () => { reloads++; };
    fixtureApp.init();
    for (let attempt = 0; !document.getElementById('tags').tomselect && attempt < 100; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    changeElements(placeElements(parseMarkup('<div id="multi-editor-form"></div>'), '#container', false), element => { element.innerHTML = '<form id="activity" data-activity-form action="/save"><input name="name" value="run"><input type="submit"></form>'; });
    const initialize = () => fixtureApp.reinit();
    initialize();
    initialize();
    const visible = selector => selectElements(selector).some(element => element.getClientRects().length > 0);
    initialize();
    equal(typeof fixtureApp.Feature, 'undefined');
    const iconMarkup = '<label for="sport-icon">Icon</label>' +
        '<select id="sport-icon" name="sport[img]" data-runalyze-sport-icon required>' +
        '<option value="icons8-Running" selected>icons8-Running</option>' +
        '<option value="icons8-Swimming">icons8-Swimming</option>' +
        '<option value="icons8-Yoga" disabled>icons8-Yoga</option></select>';
    const iconForm = changeElements(placeElements(parseMarkup('<form id="sport-icons">'), '#container', false), element => { element.innerHTML = iconMarkup; })[0];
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

    const fieldsetFixture = placeElements(parseMarkup('<form id="general-fieldsets">' + '<fieldset id="general-a"><legend data-runalyze-fieldset-toggle="SPORT"><button type="button" aria-expanded="true"><span>Sport</span></button></legend><div>Fields</div></fieldset>' +
        '<fieldset id="general-b" class="collapsed"><legend data-runalyze-fieldset-toggle="" data-runalyze-fieldset-exclusive><button type="button" aria-expanded="false">Other</button></legend></fieldset>' +
        '<div id="general-unrelated">Unrelated</div></form>'), '#container');
    const originalFieldsetFetch = window.fetch;
    const fieldsetMeta = placeElements(parseMarkup('<meta name="runalyze-field-visibility-url" content="/preferences"><meta name="runalyze-field-visibility-token" content="token">'), 'head', false);
    const fieldsetPreferences = [];
    let fieldsetSubmissions = 0;
    changeElements(fieldsetFixture, element => element.addEventListener('submit', event => { event.preventDefault(); fieldsetSubmissions++; }));
    window.fetch = async (url, {body}) => {
        fieldsetPreferences.push([url, body.get('key'), body.get('value'), body.get('_token')]);
        return new Response(null, {status: 204});
    };
    try {
        const assertExpanded = (id, expanded) => {
            equal(selectElements(id).some(element => element.classList.contains('collapsed')), !expanded);
            equal((selectElements(id + ' button')[0]?.getAttribute('aria-expanded') ?? undefined), String(expanded));
        };
        initialize();
        initialize();
        selectElements('#general-a button span')[0].click();
        assertExpanded('#general-a', false);
        equal(JSON.stringify(fieldsetPreferences), '[["/preferences","SPORT","false","token"]]');
        selectElements('#general-a button')[0].click();
        assertExpanded('#general-a', true);
        selectElements('#general-b button')[0].click();
        assertExpanded('#general-a', false);
        assertExpanded('#general-b', true);
        selectElements('#general-b button')[0].click();
        assertExpanded('#general-b', true);
        equal(selectElements('#general-unrelated').some(element => element.classList.contains('collapsed')), false);
        equal(fieldsetPreferences.length, 2);
        equal(fieldsetSubmissions, 0);
        changeElements(fieldsetFixture, element => { element.innerHTML = '<fieldset id="general-replaced"><legend data-runalyze-fieldset-toggle=""><button type="button" aria-expanded="true">Replacement</button></legend></fieldset>'; });
        selectElements('#general-replaced button')[0].click();
        assertExpanded('#general-replaced', false);
        equal(fieldsetPreferences.length, 2);
    } finally {
        window.fetch = originalFieldsetFetch;
        changeElements(fieldsetMeta, element => element.remove());
        changeElements(fieldsetFixture, element => element.remove());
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
    selectElements('#import-duplicate input')[0].click();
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
    changeElements(selectElements('#multi-import-fixture table[data-runalyze-multi-import]'), element => element.replaceWith(...fixtureContent('<table data-runalyze-multi-import><tbody><tr id="import-replacement"><td><input type="checkbox" checked></td><td>New</td></tr></tbody></table>')));
    initialize();
    equal(selected('#import-replacement'), true);

    equal(visible('#privacy-details'), false);
    click('#privacy-active');
    equal(visible('#privacy-details'), true);

    const rowOrder = () => selectElements('#row-order li').map(element => element.id).join(',');
    const rowPosition = id => readControlValue(selectElements(id).flatMap(element => selectElements('[data-runalyze-row-position]', element))[0]);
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
    equal(readControlValue(selectElements('#other-order input')[0]), '1');

    for (const prefix of ['anova', 'trend_analysis']) {
        changeElements(selectElements('#analysis-controls'), element => { element.innerHTML = '<input id="' + prefix + '_dateFrom"><input id="' + prefix + '_dateTo">' +
            '<select id="' + prefix + '_range" data-runalyze-range-from="#' + prefix + '_dateFrom" data-runalyze-range-to="#' + prefix + '_dateTo"><option value="2026-01-01/2026-12-31">Year</option></select>' +
            '<select multiple data-runalyze-multi-select id="' + prefix + '_sport" data-runalyze-type-target="#' + prefix + '_type"><option data-id="10" value="a" selected>Run</option><option data-id="20" value="b">Bike</option></select>' +
            '<select multiple data-runalyze-multi-select id="' + prefix + '_type"><option data-sportid="10" value="r" selected>Race</option><option data-sportid="20" value="b" selected>Tour</option></select>' +
            '<button type="button" data-runalyze-select-all="' + prefix + '_type">All</button>'; });
        initialize();
        const sport = selectElements('#' + prefix + '_sport');
        const type = selectElements('#' + prefix + '_type');
        equal(type.flatMap(element => selectElements('[value=b]', element))[0]?.['disabled'], true);
        equal(readControlValue(type[0]).join(','), 'r');
        setControlValue(sport, ['b']);
        change('#' + prefix + '_sport');
        equal(type.flatMap(element => selectElements('[value=r]', element))[0]?.['disabled'], true);
        equal(type.flatMap(element => selectElements('[value=b]', element))[0]?.['disabled'], false);
        equal(type[0].tomselect.options.r.disabled, true);
        equal(type[0].tomselect.options.b.disabled, false);
        equal(type[0].tomselect.items.length, 0);
        click('#analysis-controls [data-runalyze-select-all]');
        equal(readControlValue(type[0]).join(','), 'b');
        equal(type.map(element => element.nextElementSibling).filter(element => element?.matches('.ts-wrapper')).flatMap(element => selectElements('.item', element)).length, 1);
        change('#' + prefix + '_range');
        equal(readControlValue(selectElements('#' + prefix + '_dateFrom')[0]), '2026-01-01');
        equal(readControlValue(selectElements('#' + prefix + '_dateTo')[0]), '2026-12-31');
    }

    equal(typeof fixtureApp.Feature, 'undefined');

    click('#toggle-active-splits');
    equal(visible('#rest-lap'), false);
    equal(visible('#active-lap'), true);
    initialize();
    click('#toggle-active-splits');
    equal(visible('#rest-lap'), true);
    changeElements(selectElements('#toggle-active-splits'), element => element.replaceWith(...fixtureContent('<input id="toggle-active-splits" type="checkbox" checked data-runalyze-visibility-target="#rounds-info-window tr.unimportant">')));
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
        equal(document.getElementById(target).classList.contains('loading'), true);
        await request.complete(html);
        equal(document.getElementById(target).classList.contains('loading'), false);
    };
    captureNative();
    const ajaxLink = document.getElementById('ajax-link');
    const modifiedClick = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true });
    ajaxLink.dispatchEvent(modifiedClick);
    equal(modifiedClick.defaultPrevented, false);
    equal(nativeRequests.length, 0);
    ajaxLink.click();
    equal(nativeRequests.length, 0);
    allow = true;
    const replacementLink = ajaxLink.cloneNode(true);
    ajaxLink.replaceWith(replacementLink);
    replacementLink.click();
    equal(nativeRequests.length, 1);
    await assertNative('statistics-inner', '/statistics', 'GET', '<p>Native navigation</p>');
    equal(selectElements('#statistics-inner').map(element => element.textContent).join(''), 'Native navigation');
    click('#noop');
    equal(nativeRequests.length, 1);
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
    equal(readControlValue(selectElements('#tags')[0]).join(','), '1,2');
    equal(document.querySelector('#tags option[value="3"]').selected, false);
    equal(nativeChanges, 1);
    click('[data-runalyze-select-none="tags"]');
    equal(readControlValue(selectElements('#tags')[0]).length, 0);
    equal(nativeChanges, 2);

    changeElements(selectElements('#activity'), element => element.replaceWith(...fixtureContent('<form id="activity" data-activity-form action="/save" data-confirm="Save?"><input name="name" value="run"><input name="name" value="again"><input name="ignored" disabled value="no"><input name="check" type="checkbox" checked value="yes"><input name="check" type="checkbox" value="no"><textarea name="notes">one\ntwo</textarea><input type="file" name="file"><input name="actual-button" type="submit" value="Save"></form>')));
    const submit = selector => {
        const event = new SubmitEvent('submit', { bubbles: true, cancelable: true });
        document.querySelector(selector).dispatchEvent(event);
        return event.defaultPrevented;
    };
    captureNative();
    const beforeForm = nativeRequests.length;
    allow = false;
    equal(submit('#activity'), true);
    equal(nativeRequests.length, beforeForm);
    allow = true;
    equal(submit('#activity'), true);
    equal(nativeRequests.length, beforeForm + 1);
    equal(JSON.stringify([...nativeRequests.at(-1).options.body]), JSON.stringify([['name', 'run'], ['name', 'again'], ['check', 'yes'], ['notes', 'one\r\ntwo'], ['submit', 'submit']]));
    await assertNative('multi-editor-form', '/save', 'POST');
    equal(reloads, 0);
    const confirmationForm = placeElements(parseMarkup('<form data-confirm="Delete?" id="native-confirm"><button>Delete</button></form>'), '#container', false);
    allow = false;
    equal(submit('#native-confirm'), true);
    allow = true;
    equal(submit('#native-confirm'), false);
    changeElements(confirmationForm, element => element.remove());

    placeElements(parseMarkup('<button type="button" id="post-button" data-runalyze-post-url="/post?strategy=none" data-target="multi-editor-form" data-csrf-token="secret">Post</button>'), '#container', false);
    selectElements('#post-button')[0].click();
    equal(nativeRequests.length, beforeForm + 2);
    equal(nativeRequests.at(-1).options.body.get('_token'), 'secret');
    await assertNative('multi-editor-form', '/post?strategy=none', 'POST');
    changeElements(selectElements('#post-button'), element => element.removeAttribute('data-csrf-token'));
    click('#post-button');
    equal(nativeRequests.length, beforeForm + 2);
    changeElements(selectElements('#post-button'), element => element.remove());

    const beforeNavigation = nativeRequests.length;
    allow = false;
    click('#calendar-navigation');
    equal(nativeRequests.length, beforeNavigation);
    allow = true;
    initialize();
    initialize();
    click('#calendar-navigation');
    await assertNative('data-browser-inner', '/fixture/calendar', 'GET', '<p>Calendar</p>');
    equal(selectElements('#data-browser-inner').map(element => element.textContent).join(''), 'Calendar');
    click('#public-navigation');
    await assertNative('publicList', '/fixture/public', 'GET', '<p>Public list</p>');
    equal(selectElements('#publicList').map(element => element.textContent).join(''), 'Public list');
    click('#noop');
    equal(nativeRequests.length, beforeNavigation + 2);
    equal(reloads, 0);
    changeElements(selectElements('#multi-editor-form'), element => element.remove());
    const actionMeta = placeElements(parseMarkup('<meta name="runalyze-activity-privacy-url" content="/activity/0/privacy">' +
        '<meta name="runalyze-activity-privacy-token" content="privacy-token">' +
        '<meta name="runalyze-activity-delete-url" content="/activity/0/delete">' +
        '<meta name="runalyze-activity-delete-token" content="delete-token">'), 'head', false);
    const actions = [];
    window.fetch = async (url, options) => {
        actions.push([url, options.method, options.body.get('_token')]);
        return new Response(null, {status: 204});
    };
    const nativeSearch = placeElements(parseMarkup('<div><form id="search" action="/search"><input type="submit"></form><div id="searchResult"><table><tbody><tr><td><div class="submenu"><span id="native-privacy-action" class="link" data-action="privacy" data-activityid="42">Privacy</span><span id="native-delete-action" class="link" data-action="delete" data-activityid="42" data-confirm="Delete?">Delete</span></div></td></tr></tbody></table></div></div>'), 'body', false);
    let nativeSearchRefreshes = 0;
    nativeSearch.flatMap(element => selectElements('form', element))[0].addEventListener('submit', event => {
        event.preventDefault();
        nativeSearchRefreshes++;
    });
    initialize();
    initialize();
    document.getElementById('native-privacy-action').click();
    await new Promise(resolve => setTimeout(resolve, 0));
    equal(JSON.stringify(actions), '[["/activity/42/privacy","POST","privacy-token"]]');
    equal(nativeSearchRefreshes, 1);
    document.getElementById('native-delete-action').click();
    await new Promise(resolve => setTimeout(resolve, 0));
    equal(actions.length, 2);
    equal(JSON.stringify(actions[1]), '["/activity/42/delete","POST","delete-token"]');
    changeElements(actionMeta, element => element.remove());
    equal(nativeSearchRefreshes, 2);
    changeElements(nativeSearch, element => element.remove());

    const ordinaryTool = placeElements(parseMarkup('<form id="tool" action="/tool"><input type="submit"></form>'), '#container', false);
    equal(submit('#tool'), false);
    changeElements(ordinaryTool, element => element.remove());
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
    const errors = () => selectElements('#upload-container .d-alert-error').map(error => error.textContent);
    const loading = () => selectElements('#upload-container').some(element => element.classList.contains('loading'));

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
    const uploadPage = placeElements(parseMarkup('<main id="main" data-runalyze-dashboard-url="/dashboard"></main>'), '#container', false);
    changeElements(uploadPage, element => { element.innerHTML = uploadMarkup; });
    initialize();
    initialize();
    fixtureApp.reinit();
    const beforeUpload = navigations.length;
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
    equal(navigations.length, beforeUpload + 1);
    equal(navigations.at(-1), '/fixture/import?files=' + encodeURIComponent('first_-_file.fit;second & file.gpx'));
    equal(loading(), false);

    changeElements(uploadPage, element => { element.innerHTML = uploadMarkup; });
    initialize();
    const beforeRetry = navigations.length;
    input = await chooseFiles('<img src=x>.txt');
    equal(uploads.length, 0);
    equal(errors()[0].startsWith('<img src=x>.txt: '), true);
    equal(selectElements('#upload-container .d-alert-error img').length, 0);
    equal(input.disabled, false);
    equal(loading(), false);
    await chooseFiles('failed.fit', 'ok.fit');
    await respond(200, {error: '<b>Rejected</b>'}, {success: true});
    equal(errors().slice(1).join('|'), 'failed.fit: <b>Rejected</b>|Upload failed');
    equal(selectElements('#upload-container .d-alert-error b').length, 0);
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

    changeElements(uploadPage, element => { element.innerHTML = uploadMarkup; });
    initialize();
    await chooseFiles('stale.fit');
    changeElements(uploadPage, element => { element.innerHTML = uploadMarkup; });
    await respond(200, {success: true});
    equal(navigations.length, beforeRetry + 1);
    equal(errors().length, 0);

    initialize();
    await chooseFiles('closed.fit');
    changeElements(uploadPage, element => element.replaceChildren());
    await respond(200, {success: true});
    equal(navigations.length, beforeRetry + 1);
    changeElements(uploadPage, element => element.remove());

    const backupMarkup = '<div id="upload-container" data-runalyze-backup-upload data-upload-endpoint="/fixture/backup/upload" data-csrf-token="backup-token" data-import-url="/fixture/backup/import" data-upload-error="Unbekannter Fehler."><label id="file-upload">Backup<input type="file" data-extensions=".gz"></label></div>';
    const backupPage = changeElements(placeElements(parseMarkup('<div data-runalyze-tool-page></div>'), '#container', false), element => { element.innerHTML = backupMarkup; });
    const beforeBackup = navigations.length;
    initialize();
    initialize();
    fixtureApp.reinit();
    input = await chooseFiles('<b>bad</b>.txt');
    equal(uploads.length, 0);
    equal(errors().length, 1);
    equal(errors()[0].startsWith('<b>bad</b>.txt: '), true);
    equal(selectElements('#upload-container .d-alert-error b').length, 0);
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
    equal(selectElements('#upload-container .d-alert-error b').length, 0);
    equal(loading(), false);
    equal(input.disabled, false);
    await chooseFiles('backup.json.gz');
    await respond(200, {});
    equal(errors().join(), 'backup.json.gz: Unbekannter Fehler.');
    equal(navigations.length, beforeBackup);

    await chooseFiles('old.json.gz');
    changeElements(backupPage, element => { element.innerHTML = backupMarkup; });
    initialize();
    await respond(200, {success: true});
    equal(navigations.length, beforeBackup);
    equal(errors().length, 0);
    await chooseFiles('closed.json.gz');
    changeElements(backupPage, element => element.replaceChildren());
    await respond(200, {success: true});
    equal(navigations.length, beforeBackup);
    changeElements(backupPage, element => { element.innerHTML = backupMarkup; });
    initialize();
    const beforeSuccess = navigations.length;
    input = await chooseFiles('backup.json.gz');
    await respond(200, {success: true});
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
""")


WIDGET_CHECKS = (DOM_HELPERS + r"""
(async () => {
try {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const select = document.getElementById('tags');
    fixtureApp.reinit();
    for (let attempt = 0; !select.tomselect && attempt < 100; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    const instance = select.tomselect;
    equal(Boolean(instance), true);
    fixtureApp.reinit();
    equal(select.tomselect, instance);
    equal(selectElements('.ts-wrapper').length, 1);
    instance.addItem('1');
    equal(readControlValue(select).join(','), '1');
    changeElements(selectElements('.ts-wrapper .remove'), element => element.click());
    select.remove();
    fixtureApp.reinit();
    equal(select.tomselect, undefined);
    equal(typeof window.L, 'undefined');
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
})();
""")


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

TOOLTIP_CHECKS = r"""
(async () => {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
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

    fixtureApp.init();
    await document.fonts.ready;
    fixtureApp.reinit();
    fixtureApp.reinit();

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
    fixtureApp.reinit();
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
    fixtureApp.reinit();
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
        tags = "".join(application_script(f'/{path.lstrip("/")}') for path in scripts)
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
document.addEventListener('DOMContentLoaded', async () => {
        await new Promise(resolve => setTimeout(resolve, 0));
        try {
            if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
            assert(fixtureApp.isReady(), 'Bootstrap not ready');
            assert(typeof window.Pace === 'undefined', 'Retired Pace library still loaded');
            await waitFor(() => document.querySelector('#file-upload input[type=file]'),
                'Real upload input missing');
            fixtureApp.reinit();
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
"""


def run_http_upload(browser, prefix, backup=False):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        application_script(f'{prefix}/{path.lstrip("/")}')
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
            + '<div id="container"><main id="main" data-runalyze-dashboard-url="/dashboard" data-runalyze-tool-page>'
            + (fixture / "upload-form").read_text()
            + '</main></div>'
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
