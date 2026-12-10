import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import * as common from '../../assets/modules/common.mjs';
import { createFormatter } from '../../assets/modules/formatter.mjs';
import { createMapLifecycle, prepareRoute } from '../../assets/modules/map-lifecycle.mjs';
import { createHookRegistry } from '../../assets/modules/hook-registry.mjs';
import { createReloadOrchestrator, registerLoginRedirect } from '../../assets/modules/reload-orchestrator.mjs';

const root = new URL('../../', import.meta.url);

function read(path) {
    return readFileSync(new URL(path, root), 'utf8');
}

function legacyCommonAndFormatter() {
    const source = JSON.parse(read('public/assets/js/scripts.min.js.map')).sourcesContent[0];
    const chunks = source.split(/^\/\/ ---- (.+) ----\n/gm);
    const commonIndex = chunks.indexOf('module:assets/legacy/common.js');
    const formatterIndex = chunks.indexOf('module:assets/legacy/formatter.js');
    assert.ok(commonIndex > 0, 'Compiled Common adapter is missing');
    assert.ok(formatterIndex > commonIndex, 'Compiled Formatter adapter must follow Common');
    const adapter = chunks[commonIndex + 1];
    const formatterAdapter = chunks[formatterIndex + 1];
    const context = vm.createContext({Runalyze: {}, jQuery: {}});
    context.window = context;
    vm.runInContext(adapter, context);
    vm.runInContext(formatterAdapter, context);
    assert.equal(context.moment, undefined);
    loadMoment(context);
    return context;
}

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

test('compiled legacy adapter preserves synchronous Common and Formatter access', () => {
    const context = legacyCommonAndFormatter();
    const legacy = context.Runalyze;
    checkFormatter(legacy.Formatter, context.moment);
    assert.deepEqual(Object.keys(legacy.Common), ['parseDate', 'stringToSeconds', 'secondsToString']);
    checkDates(legacy.Common);
    checkDurations(legacy.Common);
    assert.equal(legacy.Formatter.formatPace(300, 0, true), '5:00min/km');
    assert.equal(legacy.Formatter.formatPace(300, 6, true), '12.0km/h');
    assert.equal(legacy.Formatter.formatPace(599.5, 0, true), '10:00min/km');
    legacy.Common.secondsToString = () => 'custom';
    assert.equal(legacy.Formatter.formatPace(300, 0, false), 'custom');
});

function loadMoment(context) {
    vm.runInContext(read('public/vendor/moment/moment.js'), context);
    vm.runInContext(read('public/vendor/moment-duration-format/lib/moment-duration-format.js'), context);
}

function checkFormatter(formatter, moment) {
    assert.equal(formatter.formatValue(1.234, 2, ' km'), '1.23 km');
    assert.equal(formatter.formatValue(1.234, false, false), '1.234');
    assert.equal(formatter.formatDate(null), '-');
    assert.equal(formatter.formatDate(new Date(2025, 1, 13)), '13.02.2025');
    assert.equal(formatter.formatKilometer(1.234), '1.23 km');
    assert.equal(formatter.formatRaceDistance(0.4, true), '400m');
    assert.equal(formatter.formatRaceDistance(21.1, false), '21.1 km');

    for (const [seconds, pattern] of [
        [59.25, 's.SS[s]'], [60.25, 'm:ss.SS'], [600, 'mm:ss'], [3600, 'h:mm:ss']
    ]) {
        assert.equal(formatter.formatRaceDuration(seconds), moment.duration(seconds, 'seconds').format(pattern));
    }

    assert.equal(formatter.formatPace(300, 0, true), '5:00min/km');
    assert.equal(formatter.formatPace(300, 0, 'short'), '5:00/km');
    assert.equal(formatter.formatPace(300, 0, false), '5:00');
    assert.equal(formatter.formatPace(300, 99, false), '5:00');
    assert.equal(formatter.formatPace(0, 0, false), '-:--');
    assert.equal(formatter.formatPace(0, 6, false), '-');
    assert.equal(formatter.formatPace(300, 6, true), '12.0km/h');
    assert.equal(formatter.getPaceObject(300, 6).isDecimal, true);
}

test('standalone Formatter imports Common and resolves Moment lazily', () => {
    const context = vm.createContext({});
    const formatter = createFormatter({ getMoment: () => context.moment });
    assert.equal(formatter.formatPace(300, 0, false), '5:00');
    assert.equal(context.moment, undefined);
    loadMoment(context);
    checkFormatter(formatter, context.moment);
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
    const runalyze = {
        Statistics: {
            shows: id => id === 2,
            reload: () => calls.push('statistics')
        },
        Panels: {
            reloadAll: () => calls.push('panels'),
            load: id => calls.push(['panel', id])
        }
    };
    Object.assign(runalyze, createReloadOrchestrator({ runalyze }));
    runalyze.reloadAllPlugins();
    runalyze.reloadAllPlugins('');
    runalyze.reloadAllPlugins(2);
    runalyze.reloadPlugin(3);
    assert.deepEqual(calls, ['statistics', 'panels', 'statistics', 'panels', 'statistics', ['panel', 3]]);
});

test('reload orchestration resolves the current runtime dependencies and public overrides', () => {
    const calls = [];
    const runalyze = {};
    const browser = { location: { reload: () => calls.push('page') } };
    Object.assign(runalyze, createReloadOrchestrator({ runalyze, browser }));
    runalyze.DataBrowser = { reload: () => calls.push('data-browser') };
    runalyze.Training = { reload: () => calls.push('training') };
    runalyze.reloadPlugin = id => calls.push(['override', id]);
    runalyze.reloadDataBrowserAndTraining();
    runalyze.reloadPage();
    runalyze.reloadAllPlugins(4);
    assert.deepEqual(calls, ['data-browser', 'training', 'page', ['override', 4]]);
});

test('dashboard reload does not send requests without a dashboard container', () => {
    const $ = selector => {
        assert.equal(selector, '#container');
        return { length: 0 };
    };
    $.ajax = () => assert.fail('Unexpected dashboard request');
    const orchestrator = createReloadOrchestrator({ $, runalyze: {} });
    orchestrator.reloadContent();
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
    assert.deepEqual(route.markertopush[0].options, { icon: ['distance', 1], tooltip: '<strong>1</strong>' });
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
        map: () => map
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
        ['layer', 'OpenStreetMap'], ['init', 'map', false],
        ['bounds', bounds], ['route', 0], ['route', 2]
    ]);
    assert.deepEqual([...observer.observed], [second]);
});

test('iframe map resizes the active route and removes its resize listener after replacement', () => {
    const calls = [];
    let nodes = [];
    const listeners = new Map();
    const observer = resizeObserverFixture();
    const browser = {
        document: { querySelectorAll: () => nodes },
        ResizeObserver: observer.ResizeObserver,
        addEventListener: (name, listener) => {
            assert.equal(listeners.has(name), false);
            listeners.set(name, listener);
        },
        removeEventListener: (name, listener) => {
            assert.equal(listeners.get(name), listener);
            listeners.delete(name);
        }
    };
    let height = 180;
    let viewport = 600;
    let container = null;
    const iframe = {
        id: 'iframe-map',
        clientWidth: 300,
        clientHeight: 180,
        isConnected: true,
        getAttribute: () => JSON.stringify({
            layer: 'OpenStreetMap', scroll: false, resizeIframe: true,
            routes: [{ id: 0, segments: [[[50, 8], [51, 9]]] }], activeRoute: 0
        })
    };
    const $ = value => {
        if (value === browser) return { innerHeight: () => viewport };
        if (value === 'body') return { outerHeight: () => 400 + height };
        assert.equal(value, iframe);
        return { height: value => value === undefined ? height : (height = value) };
    };
    const map = {
        getContainer: () => container,
        invalidateSize: () => calls.push('invalidate')
    };
    const runtime = {
        Routes: { addRoute: () => {}, fitTo: id => calls.push(['fit', id]) },
        setDefaultLayer: () => {},
        init: () => { container = nodes[0]; },
        map: () => map
    };
    const initialize = createMapLifecycle({ $, browser, runtime, leaflet: {} });
    nodes = [iframe];
    initialize();
    initialize();
    assert.equal(height, 180);
    assert.deepEqual(calls, ['invalidate', ['fit', 0]]);
    viewport = 700;
    listeners.get('resize')();
    assert.equal(height, 280);
    assert.deepEqual(calls, ['invalidate', ['fit', 0], 'invalidate', ['fit', 0]]);
    iframe.isConnected = false;
    nodes = [];
    initialize();
    assert.equal(listeners.size, 0);
    assert.equal(observer.observed.size, 0);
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
    finish('/runalyze/de/login');
    finish('/runalyze/en/login');
    assert.deepEqual(calls, ['https://example.test/runalyze/de/login']);
});
