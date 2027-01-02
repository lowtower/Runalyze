import assert from 'node:assert/strict';
import { test } from 'node:test';
import * as common from '../../assets/modules/common.mjs';
import { createOptions, initializeOptions } from '../../assets/modules/options.mjs';
import { createRequestProgress, registerRequestProgress, tracksRequest } from '../../assets/modules/request-progress.mjs';
import { requestJson, requestNoContent } from '../../assets/modules/request-json.mjs';
import { requestText } from '../../assets/modules/request.mjs';
import { postConfigurationPreference } from '../../assets/modules/config-preferences.mjs';
import { pollWhileVisible } from '../../assets/modules/visible-polling.mjs';
import { createFormatter } from '../../assets/modules/formatter.mjs';
import { createLayers } from '../../assets/modules/leaflet-layers.mjs';
import { createMapLifecycle, prepareRoute } from '../../assets/modules/map-lifecycle.mjs';
import { createPanels } from '../../assets/modules/panels.mjs';
import { createStatistics } from '../../assets/modules/statistics.mjs';
import { createDataBrowser } from '../../assets/modules/databrowser.mjs';
import { createHookRegistry } from '../../assets/modules/hook-registry.mjs';
import { registerPageBootstrap } from '../../assets/modules/page-bootstrap.mjs';
import { createReloadOrchestrator, redirectToLogin, registerLoginRedirect } from '../../assets/modules/reload-orchestrator.mjs';

function checkDates(api) {
    assert.equal(api.parseDate('2025-02-13').getFullYear(), 2025);
    assert.equal(api.parseDate('13.02.2025', 'dd.mm.yyyy').getMonth(), 1);
    assert.equal(api.parseDate('02/13/2025', 'mm/dd/yyyy').getDate(), 13);
    const before = Date.now();
    const fallback = api.parseDate('invalid').getTime();
    assert.ok(fallback >= before && fallback <= Date.now());
}

function checkDurations(api) {
    const parsed = [
        ['', 0],
        ['42', 42],
        ['12:34', 754],
        ['1:02:03', 3723],
        ['2d 01:02:03', 176523],
        ['12,3', 12.3],
        ['12,34', 12.34],
        ['12,034', 12.034],
        ['12.34', 12.34],
        ['3:54,2', 234.2],
        ['0:10.05', 10.05],
        ['1:02:03,456', 3723.456],
        ['1d 00:00:12,5', 86412.5],
        ['27:13:08', 97988]
    ];

    for (const [input, expected] of parsed) {
        assert.ok(Math.abs(api.stringToSeconds(input) - expected) < 1e-9, input);
    }
    assert.ok(Number.isNaN(api.stringToSeconds('invalid')));

    const formatted = [
        [0, false, '00:00:00'],
        [0, true, '0:00'],
        [300, true, '5:00'],
        [599, true, '9:59'],
        [599.5, true, '10:00'],
        [3599.5, true, '1:00:00'],
        [3600, true, '1:00:00'],
        [3661.4, false, '01:01:01'],
        [35999.5, true, '10:00:00'],
        [86399.5, false, '24:00:00'],
        [86400, false, '24:00:00'],
        [86412, true, '24:00:12'],
        [97988, false, '27:13:08'],
        [360000, true, '100:00:00'],
        [31536001, false, '8760:00:01'],
        [-61, true, '-1:01'],
        [-3661, false, '-01:01:01'],
        [NaN, false, 'Invalid '],
        [Infinity, true, 'Invalid ']
    ];

    for (const [seconds, short, expected] of formatted) {
        assert.equal(api.secondsToString(seconds, short), expected, String(seconds));
        if (Number.isFinite(seconds) && seconds >= 0) {
            assert.equal(api.stringToSeconds(expected), Math.round(seconds), expected);
        }
    }

    const splitTotal = ['12,34', '15,16', '1d 00:00:00'].reduce(
        (sum, duration) => sum + api.stringToSeconds(duration), 0
    );
    assert.equal(splitTotal, 86427.5);
    assert.equal(api.secondsToString(splitTotal), '24:00:28');
}

test('standalone module parses and formats durations independently of timezone', () => {
    checkDates(common);
    checkDurations(common);
});

test('page options decode shared visibility, provider keys and translated text', () => {
    const options = initializeOptions(createOptions(), {querySelector: () => ({dataset: {
        sharedView: 'true', cartoApiKey: 'a&b', thunderforestApiKey: 'forest', mapboxApiKey: 'map',
        texts: JSON.stringify({loadError: 'Fehler <1>'})
    }})});
    assert.equal(options.isSharedView(), true);
    assert.equal(options.cartoAuth(), 'a&b');
    assert.equal(options.thunderforestAuth(), 'forest');
    assert.equal(options.MapboxAuth(), 'map');
    assert.equal(options.text('loadError'), 'Fehler <1>');
    assert.equal(options.text('fullscreen'), 'Fullscreen');
    assert.equal(createOptions().isSharedView(), false);
});

function checkFormatter(formatter) {
    assert.equal(formatter.formatValue(1.234, 2, ' km'), '1.23 km');
    assert.equal(formatter.formatValue(1.234, false, false), '1.234');
    assert.equal(formatter.formatDate(null), '-');
    assert.equal(formatter.formatDate(new Date(2025, 1, 13)), '13.02.2025');
    assert.equal(formatter.formatKilometer(1.234), '1.23 km');
    assert.equal(formatter.formatRaceDistance(0.4, true), '400m');
    assert.equal(formatter.formatRaceDistance(21.1, false), '21.1 km');

    for (const [seconds, expected] of [
        [0, '0.00s'], [0.5, '0.50s'], [9.876, '9.87s'], [59.999, '59.99s'],
        [59.9994, '59.99s'], [59.9995, '60.00s'], [60, '1:00.00'], [65.005, '1:05.00'], [599.99, '9:59.99'],
        [599.9995, '10:00.00'], [600, '10:00'], [754.4, '12:34'], [3599.6, '60:00'],
        [3600, '1:00:00'], [90061, '25:01:01'], [360000, '100:00:00']
    ]) {
        assert.equal(formatter.formatRaceDuration(seconds), expected, String(seconds));
    }

    assert.equal(formatter.formatPace(300, 0, true), '5:00 min/km');
    assert.equal(formatter.formatPace(300, 0, false), '5:00');
    assert.equal(formatter.formatPace(300, 99, false), '5:00');
    assert.equal(formatter.formatPace(0, 0, false), '-:--');
    assert.equal(formatter.formatPace(0, 6, false), '-');
    assert.equal(formatter.formatPace(300, 6, true), '12.0 km/h');
    assert.equal(formatter.getPaceObject(300, 6).isDecimal, true);
}

test('standalone Formatter imports Common', () => {
    const formatter = createFormatter();
    assert.equal(formatter.formatPace(300, 0, false), '5:00');
    checkFormatter(formatter);
    const independent = createFormatter();
    formatter.formatValue = () => 'custom';
    assert.equal(formatter.formatKilometer(2), 'custom');
    assert.equal(independent.formatKilometer(2), '2.00 km');
});

test('hook registry preserves keyed ordering, replacement and independent instances', () => {
    const registry = createHookRegistry();
    const other = createHookRegistry();
    const calls = [];
    registry.add('first', () => calls.push('obsolete'));
    registry.add('second', () => calls.push('second'));
    registry.add('first', () => calls.push('first'));
    registry.add('10', () => calls.push('10'));
    registry.add('2', () => calls.push('2'));
    other.add('first', () => calls.push('other'));
    registry.run();
    other.run();
    assert.deepEqual(calls, ['2', '10', 'first', 'second', 'other']);
});

test('hook registry defers new keys but runs replacements in the current pass', () => {
    const registry = createHookRegistry();
    const calls = [];
    registry.add('first', () => {
        calls.push('first');
        registry.add('second', () => calls.push('replacement'));
        registry.add('third', () => calls.push('third'));
    });
    registry.add('second', () => calls.push('obsolete'));
    registry.run();
    assert.deepEqual(calls, ['first', 'replacement']);
    registry.run();
    assert.deepEqual(calls, ['first', 'replacement', 'first', 'replacement', 'third']);
});

test('hook registry treats reserved property names as ordinary keys', () => {
    const registry = createHookRegistry();
    const calls = [];
    for (const key of ['__proto__', 'constructor', 'length']) {
        registry.add(key, () => calls.push(key));
    }
    registry.run();
    assert.deepEqual(calls, ['__proto__', 'constructor', 'length']);
});

test('hook failures propagate and stop the current pass', () => {
    const registry = createHookRegistry();
    const failure = new Error('hook failure');
    registry.add('first', () => { throw failure; });
    registry.add('second', () => assert.fail('Subsequent hook must not execute'));
    assert.throws(() => registry.run(), error => error === failure);
});

test('reload orchestration delegates to the selected plugin or all plugins in order', () => {
    const calls = [];
    const runalyze = {};
    const dashboard = {
        statistics: { reload: () => calls.push('statistics') },
        panels: {
            reloadAll: () => calls.push('panels'),
            load: id => calls.push(['panel', id])
        }
    };
    Object.assign(runalyze, createReloadOrchestrator({ runalyze, dashboard }));
    runalyze.reloadAllPlugins();
    runalyze.reloadAllPlugins('');
    runalyze.reloadAllPlugins(2);
    runalyze.reloadPlugin(3);
    assert.deepEqual(calls, ['statistics', 'panels', 'statistics', 'panels', ['panel', 2], ['panel', 3]]);
});

test('reload orchestration resolves the current runtime dependencies and public overrides', () => {
    const calls = [];
    const runalyze = {};
    const browser = { location: { reload: () => calls.push('page') } };
    const dashboard = {
        dataBrowser: { reload: () => calls.push('data-browser') },
        training: { reload: () => calls.push('training') }
    };
    Object.assign(runalyze, createReloadOrchestrator({ runalyze, browser, dashboard }));
    runalyze.reloadPlugin = id => calls.push(['override', id]);
    runalyze.reloadDataBrowserAndTraining();
    runalyze.reloadPage();
    runalyze.reloadAllPlugins(4);
    assert.deepEqual(calls, ['data-browser', 'training', 'page', ['override', 4]]);
});

test('dashboard reload does not send requests without a dashboard container', async () => {
    const browser = {
        document: { getElementById(id) { assert.equal(id, 'container'); return null; } },
        fetch: () => assert.fail('Unexpected dashboard request')
    };
    const orchestrator = createReloadOrchestrator({ browser, runalyze: {} });
    await orchestrator.reloadContent();
});

test('panel refresh can exclude a class without reloading the whole sidebar', () => {
    const calls = [];
    const panel = {id: 'panel-1', classList: {contains: () => false}};
    const skipped = {id: 'panel-2', classList: {contains: name => name === 'skip'}};
    const sidebar = {querySelectorAll: () => [panel, skipped]};
    const document = {getElementById: id => id === 'panels' ? sidebar : panel};
    const panels = createPanels({document, fragmentLoader: {load: (targets, url) => calls.push(url)}});
    panels.reloadAll('skip');
    assert.deepEqual(calls, ['plugin/1']);
});

test('dashboard selection survives detail URLs and missing targets do not trigger requests', () => {
    let target = {};
    const document = {
        getElementById: id => id === 'statistics-inner' ? target : null,
        querySelectorAll: () => []
    };
    const calls = [];
    const statistics = createStatistics({document, fragmentLoader: {load: (targets, url) => calls.push(url)}});
    assert.equal(statistics.currentId(), '');
    statistics.load('activity/42?tab=details');
    assert.equal(statistics.currentId(), '42');
    target = null;
    statistics.reload();
    statistics.clearSelection();
    statistics.load(undefined);
    assert.deepEqual(calls, ['activity/42?tab=details']);
    assert.equal(statistics.currentId(), '');
    assert.deepEqual(createDataBrowser({document}).currentTimes(), {start: undefined, end: undefined, page: undefined});
});

test('declarative routes resolve only known marker and formatter descriptors', () => {
    const routes = {
        distIcon: distance => ['distance', distance],
        startIcon: () => 'start',
        endIcon: () => 'end',
        pauseIcon: () => 'pause'
    };
    const leaflet = { marker: (position, options) => ({ position, options }) };
    const route = prepareRoute({
        id: 0,
        segments: [[[50, 8], [51, 9]]],
        segmentsInfoLabels: ['Distance', false],
        segmentsInfoFormatters: [{ kind: 'distance', multiplier: 0.5, unit: 'mi' }, { kind: 'elapsed-time' }],
        markers: [
            { position: [50, 8], icon: { type: 'distance', distance: 1 }, tooltip: '<strong>1</strong>' },
            { position: [51, 9], icon: { type: 'end' }, tooltip: '' }
        ],
        routeOptions: { autofit: false, options: { color: '#FF5500' }, segments: [] }
    }, leaflet, routes);
    assert.deepEqual(route.segments, [[[50, 8], [51, 9]]]);
    assert.deepEqual(route.segmentsInfoLabels, ['Distance', false]);
    assert.equal(route.segmentsInfoFunctions[0](4), '2.00&nbsp;mi');
    assert.equal(route.segmentsInfoFunctions[1](90061), '01:01:01');
    assert.deepEqual(route.markertopush[0].options, { icon: ['distance', 1], keyboard: false, tooltip: '<strong>1</strong>' });
    assert.equal(route.markertopush[1].options.icon, 'end');
    assert.equal(route.autofit, false);
    assert.deepEqual(route.options, { color: '#FF5500' });
    assert.throws(() => prepareRoute({ id: 0, segments: [], markers: [{ icon: { type: 'unknown' } }] }, leaflet, routes), /Unknown route marker/);
    assert.throws(() => prepareRoute({ id: 0, segments: [], segmentsInfoFormatters: [{ kind: 'unknown' }] }, leaflet, routes), /Unknown route formatter/);
});

function resizeObserverFixture() {
    const observed = new Set();
    let callback;
    return {
        observed,
        notify(target) {
            assert.ok(observed.has(target));
            callback([{target}]);
        },
        ResizeObserver: class {
            constructor(handler) {
                callback = handler;
            }
            observe(target) {
                observed.add(target);
            }
            unobserve(target) {
                observed.delete(target);
            }
        }
    };
}

test('map lifecycle preserves bounds ordering and initializes each replacement once', () => {
    const calls = [];
    let nodes = [];
    const bounds = [[50, 8], [51, 9]];
    let activeContainer;
    const observer = resizeObserverFixture();
    const map = {
        fitBounds: value => calls.push(['bounds', value]),
        getContainer: () => activeContainer,
        invalidateSize: () => calls.push('invalidate')
    };
    const routes = { addRoute: id => calls.push(['route', id]) };
    const runtime = {
        Routes: routes,
        setDefaultLayer: layer => calls.push(['layer', layer]),
        init: (id, options) => {
            activeContainer = nodes[0];
            calls.push(['init', id, options.scrollWheelZoom]);
        },
        map: () => map,
        destroy: () => { activeContainer = null; calls.push('destroy'); }
    };
    const browser = { document: { querySelectorAll: () => nodes }, ResizeObserver: observer.ResizeObserver };
    const initialize = createMapLifecycle({ browser, runtime, leaflet: {} });
    const makeContainer = (boundsBeforeRoutes, scroll) => ({
        id: 'map',
        clientWidth: 0,
        clientHeight: 200,
        isConnected: true,
        getAttribute: () => JSON.stringify({
            layer: 'OpenStreetMap', scroll, bounds, boundsBeforeRoutes,
            routes: [{ id: 0, segments: [] }, { id: 2, segments: [] }], activeRoute: 0
        })
    });
    const first = makeContainer(false, true);
    nodes = [first];
    initialize();
    assert.deepEqual(calls, []);
    assert.ok(observer.observed.has(first));
    first.clientWidth = 300;
    observer.notify(first);
    initialize();
    assert.deepEqual(calls, [
        ['layer', 'OpenStreetMap'], ['init', 'map', true],
        ['route', 0], ['route', 2], 'invalidate', ['bounds', bounds]
    ]);
    assert.equal(routes.routeid, 0);
    calls.length = 0;
    observer.notify(first);
    assert.deepEqual(calls, ['invalidate']);
    calls.length = 0;
    first.isConnected = false;
    const second = makeContainer(true, false);
    second.clientWidth = 300;
    nodes = [second];
    initialize();
    assert.deepEqual(calls, [
        'destroy', ['layer', 'OpenStreetMap'], ['init', 'map', false],
        ['bounds', bounds], ['route', 0], ['route', 2]
    ]);
    assert.deepEqual([...observer.observed], [second]);
});

test('AJAX login redirect accepts a localized same-origin path exactly once', () => {
    const calls = [];
    let complete;
    const browser = {
        document: {},
        location: {
            href: 'https://example.test/runalyze/dashboard',
            origin: 'https://example.test',
            assign: url => calls.push(url)
        }
    };
    const $ = target => {
        assert.equal(target, browser.document);
        return {
            on: (event, handler) => {
                assert.equal(event, 'ajaxComplete.runalyzeLoginRedirect');
                complete = handler;
            }
        };
    };
    registerLoginRedirect({ $, browser });
    const finish = path => complete({}, {
        getResponseHeader: name => {
            assert.equal(name, 'X-Runalyze-Login-Url');
            return path;
        }
    });
    for (const path of [null, '', 'javascript:alert(1)', '//evil.test/en/login',
        '/\\evil.test/en/login', '/\tevil.test/en/login', 'https://evil.test/en/login',
        'https://example.test/en/login', '/dashboard', '/en/login?next=evil', '/en/login#hash']) {
        finish(path);
        assert.deepEqual(calls, [], String(path));
    }
    assert.equal(redirectToLogin(browser, '//evil.test/en/login'), false);
    assert.equal(redirectToLogin(browser, '/runalyze/de/login'), true);
    finish('/runalyze/en/login');
    assert.deepEqual(calls, ['https://example.test/runalyze/de/login']);
});


test('map layers only use supported HTTPS endpoints and require provider keys', () => {
    const options = createOptions();
    const leaflet = { Browser: {retina: false}, tileLayer: (url, settings) => ({url, settings}) };
    const defaults = createLayers(leaflet, options);
    assert.deepEqual(Object.keys(defaults), ['OpenStreetMap', 'OpenStreetMap (de)']);
    assert.equal(defaults.OpenStreetMap.url, 'https://tile.openstreetmap.org/{z}/{x}/{y}.png');
    assert.equal(defaults['OpenStreetMap (de)'].url, 'https://tile.openstreetmap.de/{z}/{x}/{y}.png');
    assert.match(defaults['OpenStreetMap (de)'].settings.attribution, /CC BY-SA 2.0/);

    initializeOptions(options, {querySelector: () => ({dataset: {
        cartoApiKey: 'carto&key', thunderforestApiKey: 'forest&key', mapboxApiKey: 'map&key',
        nokiaAppId: 'old-id', nokiaToken: 'old-token'
    }})});
    const layers = createLayers(leaflet, options);
    assert.deepEqual(Object.keys(layers), ['OpenStreetMap', 'OpenStreetMap (de)', 'Carto', 'MapboxOutdoor',
        'OpenCycleMap', 'Thunderforest']);
    assert.equal(layers.Carto.url, 'https://basemaps.cartocdn.com/rastertiles/light_all/{z}/{x}/{y}.png?key={apikey}');
    assert.equal(layers.Carto.settings.apikey, 'carto%26key');
    assert.match(layers.Carto.settings.attribution, /CARTO/);
    assert.match(layers.MapboxOutdoor.url, /outdoors-v12/);
    assert.equal(layers.MapboxOutdoor.settings.accesstoken, 'map%26key');
    assert.match(layers.MapboxOutdoor.settings.attribution, /mapbox-attribution-logo/);
    for (const layer of Object.values(layers)) {
        assert.match(layer.url, /^https:\/\//);
        assert.match(layer.settings.attribution, /OpenStreetMap/);
    }
    for (const name of ['OpenCycleMap', 'Thunderforest']) {
        assert.equal(layers[name].settings.apikey, 'forest%26key');
        assert.match(layers[name].settings.attribution, /Thunderforest/);
    }
    leaflet.Browser.retina = true;
    const retina = createLayers(leaflet, options);
    assert.match(retina.Carto.url, /@2x\.png/);
    assert.match(retina.MapboxOutdoor.url, /@2x\?access_token=/);
});

test('visible polling pauses while hidden and resumes without accumulating timers', () => {
    const document = new EventTarget();
    document.hidden = true;
    const timers = new Map();
    let next = 0;
    let polls = 0;
    const changeVisibility = hidden => {
        document.hidden = hidden;
        document.dispatchEvent(new Event('visibilitychange'));
    };
    const stop = pollWhileVisible({
        document,
        setInterval: (callback, interval) => {
            assert.equal(interval, 60000);
            timers.set(++next, callback);
            return next;
        },
        clearInterval: id => timers.delete(id)
    }, 60, () => polls++);
    assert.equal(timers.size, 0);
    changeVisibility(false);
    assert.equal(timers.size, 1);
    assert.equal(polls, 1);
    changeVisibility(false);
    assert.equal(timers.size, 1);
    assert.equal(polls, 1);
    const tick = [...timers.values()][0];
    tick();
    assert.equal(polls, 2);
    changeVisibility(true);
    assert.equal(timers.size, 0);
    tick();
    assert.equal(polls, 2);
    changeVisibility(false);
    assert.equal(timers.size, 1);
    assert.equal(polls, 3);
    stop();
    changeVisibility(true);
    changeVisibility(false);
    assert.equal(timers.size, 0);
    assert.equal(polls, 3);
});

test('request progress waits for slow requests and hides after the last completion', () => {
    const indicator = { hidden: true };
    const timers = new Map();
    let next = 0;
    const begin = createRequestProgress({
        indicator,
        schedule: (callback, delay) => {
            assert.equal(delay, 150);
            timers.set(++next, callback);
            return next;
        },
        cancel: id => timers.delete(id)
    });

    const finishFast = begin();
    finishFast();
    assert.equal(timers.size, 0);
    assert.equal(indicator.hidden, true);

    const finishFirst = begin();
    const finishSecond = begin();
    assert.equal(timers.size, 1);
    finishFirst();
    assert.equal(indicator.hidden, true);
    const [id, show] = [...timers.entries()][0];
    timers.delete(id);
    show();
    assert.equal(indicator.hidden, false);
    const finishThird = begin();
    assert.equal(timers.size, 0);
    finishSecond();
    finishSecond();
    assert.equal(indicator.hidden, false);
    finishThird();
    assert.equal(indicator.hidden, true);
});

test('progress tracks same-origin requests but not notification polling or the profiler', () => {
    const base = 'https://example.test/runalyze/';
    for (const url of ['databrowser?start=1', '/runalyze/activity/42', 'https://example.test/runalyze/plugin/1', '_internal/notifications-settings']) {
        assert.equal(tracksRequest(url, base), true, url);
    }
    for (const url of ['_internal/notifications?last_request=1', '/runalyze/_internal/notifications/read/1',
        '/runalyze/_wdt/123', 'https://other.example.test/fragment', 'http://example.test/fragment', 'http://[']) {
        assert.equal(tracksRequest(url, base), false, url);
    }
});

function requestFixture() {
    const indicator = { hidden: true };
    const timers = new Map();
    const handlers = new Map();
    const requests = [];
    const redirects = [];
    let next = 0;
    const document = { baseURI: 'https://example.test/runalyze/', querySelector: () => indicator };
    const browser = {
        document,
        location: { href: document.baseURI, origin: 'https://example.test', protocol: 'https:', assign: url => redirects.push(url) },
        setTimeout(callback, delay) {
            assert.equal(delay, 150);
            timers.set(++next, callback);
            return next;
        },
        clearTimeout: id => timers.delete(id),
        fetch(url, options) {
            return new Promise((resolve, reject) => {
                requests.push({url, options, resolve, reject});
                options.signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')), {once: true});
            });
        }
    };
    document.defaultView = browser;
    const jqueryDocument = {
        on(name, callback) {
            handlers.set(name, callback);
            return this;
        }
    };
    registerRequestProgress({$: () => jqueryDocument, document});
    return {
        browser, requests, timers, indicator, redirects,
        show() {
            const [id, callback] = [...timers.entries()][0];
            timers.delete(id);
            callback();
        },
        legacyBegin(xhr, url) {
            handlers.get('ajaxSend.requestProgress')(null, xhr, {url});
        },
        legacyEnd(xhr) {
            handlers.get('ajaxComplete.requestProgress')(null, xhr);
        }
    };
}

test('native JSON requests share progress with legacy requests until the body is read', async () => {
    const f = requestFixture();
    const xhr = {};
    const native = requestJson(f.browser, '_internal/service/weather?date=2025-2-13T10:0');
    f.legacyBegin(xhr, 'plugin/1');
    assert.equal(f.timers.size, 1);
    f.show();
    assert.equal(f.indicator.hidden, false);
    assert.equal(f.requests[0].options.method, 'GET');
    assert.equal(f.requests[0].options.credentials, 'same-origin');
    assert.equal(f.requests[0].options.headers['X-Requested-With'], 'XMLHttpRequest');

    let resolveBody;
    f.requests[0].resolve({
        ok: true, redirected: false, headers: new Headers(),
        json: () => new Promise(resolve => { resolveBody = resolve; })
    });
    await Promise.resolve();
    f.legacyEnd(xhr);
    assert.equal(f.indicator.hidden, false);
    resolveBody({temperature: 19});
    assert.deepEqual(await native, {temperature: 19});
    assert.equal(f.indicator.hidden, true);
});

test('native JSON request progress releases on cancellation, HTTP errors and malformed bodies', async () => {
    const f = requestFixture();
    const controller = new AbortController();
    const aborted = requestJson(f.browser, '_internal/service/weather', {signal: controller.signal});
    f.show();
    controller.abort();
    await assert.rejects(aborted, {name: 'AbortError'});
    assert.equal(f.indicator.hidden, true);

    const legacy = {};
    f.legacyBegin(legacy, 'plugin/1');
    const failing = requestJson(f.browser, 'activity/1/route-name', {
        method: 'POST', body: new URLSearchParams({_token: 'token', notes: 'A & B'})
    });
    f.show();
    assert.equal(f.requests[1].options.body.get('_token'), 'token');
    assert.equal(f.requests[1].options.body.get('notes'), 'A & B');
    f.requests[1].resolve(new Response('Denied', {status: 403}));
    await assert.rejects(failing, /403/);
    assert.equal(f.indicator.hidden, false);
    f.legacyEnd(legacy);
    assert.equal(f.indicator.hidden, true);

    const malformed = requestJson(f.browser, 'activity/1/route-name');
    f.show();
    f.requests[2].resolve(new Response('Not JSON'));
    await assert.rejects(malformed, SyntaxError);
    assert.equal(f.indicator.hidden, true);
});

test('native polling is excluded and login redirects and same-origin requests are validated', async () => {
    const f = requestFixture();
    const poll = requestJson(f.browser, '_internal/notifications?last_request=1');
    assert.equal(f.timers.size, 0);
    assert.equal(f.indicator.hidden, true);
    f.requests[0].resolve(new Response('{}'));
    await poll;
    await assert.rejects(requestJson(f.browser, 'https://other.example.test/route-name'), /same-origin/);
    assert.equal(f.requests.length, 1);

    const invalid = requestJson(f.browser, '_internal/service/weather');
    f.show();
    f.requests[1].resolve(new Response('Login', {status: 401, headers: {'X-Runalyze-Login-Url': '//other.example.test/login'}}));
    await assert.rejects(invalid, /401/);
    assert.deepEqual(f.redirects, []);
    assert.equal(f.indicator.hidden, true);

    const expired = requestJson(f.browser, '_internal/service/weather');
    f.show();
    f.requests[2].resolve(new Response('Login', {headers: {'X-Runalyze-Login-Url': '/runalyze/en/login'}}));
    assert.equal(await expired, undefined);
    assert.deepEqual(f.redirects, ['https://example.test/runalyze/en/login']);
    assert.equal(f.indicator.hidden, true);
});


test('native configuration preferences preserve CSRF, shared-view exclusions and request completion', async () => {
    const f = requestFixture();
    const preference = {
        browser: f.browser, url: 'settings/activity-form/field-visibility', token: 'token & value',
        data: {key: 'WEATHER', value: 'false'}, isSharedView: () => false
    };
    await postConfigurationPreference({...preference, token: ''});
    await postConfigurationPreference({...preference, url: ''});
    await postConfigurationPreference({...preference, isSharedView: () => true});
    assert.equal(f.requests.length, 0);

    const pending = postConfigurationPreference(preference);
    const xhr = {};
    f.legacyBegin(xhr, 'plugin/1');
    f.show();
    assert.equal(f.indicator.hidden, false);
    assert.equal(f.requests[0].options.method, 'POST');
    assert.equal(f.requests[0].options.credentials, 'same-origin');
    assert.equal(f.requests[0].options.headers['X-Requested-With'], 'XMLHttpRequest');
    assert.deepEqual(Object.fromEntries(f.requests[0].options.body), {key: 'WEATHER', value: 'false', _token: 'token & value'});
    f.requests[0].resolve(new Response(null, {status: 204}));
    await pending;
    assert.equal(f.indicator.hidden, false);
    f.legacyEnd(xhr);
    assert.equal(f.indicator.hidden, true);

    const failed = postConfigurationPreference(preference);
    f.show();
    f.requests[1].resolve(new Response('Denied', {status: 403}));
    await failed;
    assert.equal(f.indicator.hidden, true);

    const expired = postConfigurationPreference(preference);
    f.show();
    f.requests[2].resolve(new Response('Login', {status: 401, headers: {'X-Runalyze-Login-Url': '/runalyze/en/login'}}));
    await expired;
    assert.deepEqual(f.redirects, ['https://example.test/runalyze/en/login']);
    assert.equal(f.indicator.hidden, true);
});


test('native HTML requests retain progress through body reading and same-origin redirects', async () => {
    const f = requestFixture();
    const xhr = {};
    const pending = requestText(f.browser, 'activity/42/edit', {method: 'POST', body: new URLSearchParams([['tag', 'A & B'], ['tag', 'C']])});
    f.legacyBegin(xhr, 'plugin/1');
    f.show();
    const {options, resolve} = f.requests[0];
    assert.equal(options.headers.Accept, 'text/html, */*; q=0.01');
    assert.equal(options.mode, 'same-origin');
    assert.equal(options.credentials, 'same-origin');
    assert.equal(options.body.toString(), 'tag=A+%26+B&tag=C');
    let read;
    resolve({ok: true, redirected: true, status: 200, headers: new Headers(), text: () => new Promise(done => { read = done; })});
    await Promise.resolve();
    f.legacyEnd(xhr);
    assert.equal(f.indicator.hidden, false);
    read('<form>Next activity</form>');
    assert.equal(await pending, '<form>Next activity</form>');
    assert.equal(f.indicator.hidden, true);
});

test('native HTML requests distinguish no content, failed requests and login navigation', async () => {
    const f = requestFixture();
    for (const status of [204, 304]) {
        const pending = requestText(f.browser, 'fragment');
        f.requests.at(-1).resolve(new Response(null, {status}));
        assert.equal(await pending, null);
        assert.equal(f.timers.size, 0);
    }
    const failed = requestText(f.browser, 'fragment');
    f.show();
    f.requests.at(-1).resolve(new Response('Failure', {status: 503, statusText: 'Unavailable'}));
    await assert.rejects(failed, {status: 503, statusText: 'Unavailable'});
    assert.equal(f.indicator.hidden, true);
    const network = requestText(f.browser, 'fragment');
    f.show();
    f.requests.at(-1).reject(new TypeError('Network failure'));
    await assert.rejects(network, TypeError);
    assert.equal(f.indicator.hidden, true);
    const invalid = requestText(f.browser, 'fragment');
    f.requests.at(-1).resolve(new Response('Login', {status: 401, headers: {'X-Runalyze-Login-Url': '//other.example.test/login'}}));
    await assert.rejects(invalid, {status: 401});
    assert.deepEqual(f.redirects, []);
    const expired = requestText(f.browser, 'fragment');
    f.show();
    f.requests.at(-1).resolve({ok: false, status: 401, headers: new Headers({'X-Runalyze-Login-Url': '/runalyze/en/login'}), text: () => assert.fail('Login body must not be inserted')});
    assert.equal(await expired, undefined);
    assert.deepEqual(f.redirects, ['https://example.test/runalyze/en/login']);
    assert.equal(f.indicator.hidden, true);
    await assert.rejects(requestText(f.browser, 'https://other.example.test/fragment'), /same-origin/);
});


test('native write requests distinguish confirmed success from login navigation', async () => {
    const f = requestFixture();
    for (const response of [new Response('{}'), new Response(null, {status: 204})]) {
        const pending = requestNoContent(f.browser, 'activity/42/privacy', {method: 'POST', body: new URLSearchParams({_token: 'token & value'})});
        assert.equal(f.requests.at(-1).options.body.get('_token'), 'token & value');
        f.requests.at(-1).resolve(response);
        assert.equal(await pending, true);
    }
    const failed = requestNoContent(f.browser, 'activity/42/privacy', {method: 'POST'});
    f.requests.at(-1).resolve(new Response('Denied', {status: 403}));
    await assert.rejects(failed, {status: 403});
    const expired = requestNoContent(f.browser, 'activity/42/privacy', {method: 'POST'});
    f.requests.at(-1).resolve(new Response('Login', {status: 401, headers: {'X-Runalyze-Login-Url': '/runalyze/en/login'}}));
    assert.equal(await expired, undefined);
    assert.deepEqual(f.redirects, ['https://example.test/runalyze/en/login']);
    assert.equal(f.indicator.hidden, true);
});

function bootstrapFixture(readyState, marked = true) {
    const document = Object.assign(new EventTarget(), {
        readyState,
        defaultView: new EventTarget(),
        querySelector: () => marked ? {} : null
    });
    let count = 0;
    const runalyze = {
        isReady: () => count > 0,
        init: () => count++
    };
    return { document, runalyze, count: () => count };
}

test('page bootstrap waits for deferred scripts and initializes the marked page once', () => {
    const fixture = bootstrapFixture('interactive');
    registerPageBootstrap(fixture);
    assert.equal(fixture.count(), 0);
    fixture.document.dispatchEvent(new Event('DOMContentLoaded'));
    assert.equal(fixture.count(), 1);
    fixture.document.defaultView.dispatchEvent(new Event('load'));
    assert.equal(fixture.count(), 1);
});

test('page bootstrap handles late registration and leaves unmarked pages alone', () => {
    const late = bootstrapFixture('complete');
    registerPageBootstrap(late);
    assert.equal(late.count(), 1);
    registerPageBootstrap(late);
    assert.equal(late.count(), 1);

    const unmarked = bootstrapFixture('interactive', false);
    registerPageBootstrap(unmarked);
    unmarked.document.dispatchEvent(new Event('DOMContentLoaded'));
    unmarked.document.defaultView.dispatchEvent(new Event('load'));
    assert.equal(unmarked.count(), 0);

    const afterReady = bootstrapFixture('interactive');
    registerPageBootstrap(afterReady);
    afterReady.document.defaultView.dispatchEvent(new Event('load'));
    assert.equal(afterReady.count(), 1);
});
