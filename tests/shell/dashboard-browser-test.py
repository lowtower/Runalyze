"""Characterize dashboard compatibility APIs and the AJAX load lifecycle in Chromium."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

from stylesheet_browser_fixture import run_browser_fixture, run_dom_result_fixture

from native_dom_fixture import DOM_HELPERS

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<meta name="runalyze-panel-toggle-url" content="/subdir/_internal/plugin/toggle/panel-id">
<meta name="runalyze-panel-move-up-url" content="/subdir/_internal/plugin/move/panel-id/up">
<meta name="runalyze-panel-move-down-url" content="/subdir/_internal/plugin/move/panel-id/down">
<meta name="runalyze-panel-write-token" content="panel-token">
<meta name="runalyze-activity-delete-url" content="/subdir/activity/0/delete">
<meta name="runalyze-activity-delete-token" content="delete-token">
<meta name="runalyze-activity-privacy-url" content="/subdir/activity/0/privacy">
<meta name="runalyze-activity-privacy-token" content="privacy-token">
<div hidden data-runalyze-options data-shared-view="false"></div>
<div id="container">
    <div id="statistics"><div id="statistics-inner"><span id="statistics-refresh" data-runalyze-statistics-reload>Refresh</span><button id="toolbar-privacy" data-runalyze-activity-action="privacy" data-activityid="42">Privacy</button><button id="toolbar-delete" data-runalyze-activity-action="delete" data-activityid="42" data-confirm="Delete?">Delete</button></div></div>
    <div id="data-browser"><div id="data-browser-inner">
        <a id="refreshDataBrowser" href="databrowser?start=100&end=200">Refresh</a>
        <table><tbody><tr class="training" id="training_42"><td><a class="training" rel="42" href="activity/42">Run</a>
            <div class="submenu"><span id="delete" class="link" data-action="delete" data-activityid="42" data-confirm="Delete?">Delete</span>
            <span id="privacy" class="link" data-action="privacy" data-activityid="42">Privacy</span></div>
        </td></tr></tbody></table>
    </div></div>
    <div id="panels">
        <div class="panel" id="panel-1"><button data-runalyze-panel-action="toggle" aria-expanded="true">Toggle</button><div class="panel-heading"><details data-runalyze-menu><summary>Menu</summary><ul data-runalyze-menu-content></ul></details></div><button data-runalyze-panel-action="move-down">Down</button><span data-runalyze-plugin-reload="1"><i>Reload panel</i></span><div class="panel-content">Panel one</div></div>
        <div class="panel skip" id="panel-2"><button data-runalyze-panel-action="move-up">Up</button><div class="panel-content">Panel two</div></div>
    </div>
</div>
<pre id="result">pending</pre>
"""

FETCH_FIXTURE = r"""
function openActivity(url) {
    const link = document.createElement('a');
    link.className = 'training';
    link.rel = url.match(/\d+/)[0];
    link.dataset.runalyzeTrainingUrl = url;
    document.body.append(link);
    link.click();
    link.remove();
}

function captureFragmentRequests(requests) {
    window.fetch = (url, options) => {
        const address = new URL(url, document.baseURI);
        if (options.headers['X-Requested-With'] !== 'XMLHttpRequest' || options.mode !== 'same-origin'
            || options.credentials !== 'same-origin' || !options.headers.Accept.includes('text/html')) {
            throw new Error('Expected a same-origin HTML fragment request');
        }
        return new Promise((resolve, reject) => {
            const settled = () => new Promise(done => setTimeout(done, 0));
            requests.push({
                url: address.pathname + address.search,
                options,
                async resolve(html, status = 200) {
                    resolve({ok: status >= 200 && status < 300, status, statusText: '', redirected: false, headers: new Headers(), text: async () => html});
                    await settled();
                },
                async rejectHttp(status, statusText) {
                    resolve({ok: false, status, statusText, redirected: false, headers: new Headers()});
                    await settled();
                },
                async rejectNetwork() {
                    reject(new TypeError('Network failure'));
                    await settled();
                }
            });
        });
    };
}
"""

CHECKS = (DOM_HELPERS + r"""
(async () => {
const fixtureFetch = window.fetch;
try {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const writes = [];
    equal(typeof Runalyze.Overlay, 'undefined');
    const { createFragmentLoader } = await import('/source/fragment-loader.mjs');
    const nativeLoader = createFragmentLoader({browser: window, runalyze: Runalyze});
    const load = (target, ...args) => { void nativeLoader.load(target, ...args); };
    const lifecycle = [];
    const beforeLoad = () => {
        lifecycle.push('before-load');
        Runalyze.addLoadHook('fixture-event-hook', () => lifecycle.push('event-hook'));
    };
    document.addEventListener('runalyze:before-load-hooks', beforeLoad);
    Runalyze.addInitHook('fixture-init', () => lifecycle.push('init'));
    Runalyze.addLoadHook('fixture-first', () => lifecycle.push('obsolete'));
    Runalyze.addLoadHook('fixture-second', () => lifecycle.push('second'));
    Runalyze.addLoadHook('fixture-first', () => lifecycle.push('first'));
    equal(Runalyze.isReady(), false);
    Runalyze.init();
    equal(Runalyze.isReady(), true);
    equal(typeof Runalyze.body, 'undefined');
    equal(typeof Runalyze.hasContainer, 'undefined');
    equal(typeof Runalyze.try, 'undefined');
    Runalyze.reinit();
    Runalyze.reinit();
    document.removeEventListener('runalyze:before-load-hooks', beforeLoad);
    equal(JSON.stringify(lifecycle), JSON.stringify([
        'init', 'before-load', 'first', 'second', 'event-hook',
        'before-load', 'first', 'second', 'event-hook',
        'before-load', 'first', 'second', 'event-hook',
    ]));

    const commands = [];
    const originals = [
        [Runalyze, 'reloadDataBrowserAndTraining', 'combined'],
        [Runalyze, 'reloadAllPlugins', 'plugins'],
        [Runalyze, 'reloadContent', 'content'],
        [Runalyze, 'reloadPage', 'page']
    ].map(([owner, method, label]) => {
        const original = owner[method];
        owner[method] = (...args) => commands.push([label, ...args]);
        return [owner, method, original];
    });
    try {
        changeElements(selectElements('#container'), element => element.append(...fixtureContent('<template data-runalyze-command="reload-data-browser-and-training"></template>' +
            '<template data-runalyze-command="reload-plugins"></template>' +
            '<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="42"></template>' +
            '<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="invalid"></template>' +
            '<template data-runalyze-command="close-overlay"></template>' +
            '<template data-runalyze-command="reload-content"></template>' +
            '<template data-runalyze-command="reload-page"></template>' +
            '<template data-runalyze-command="unknown"></template>')));
        Runalyze.reinit();
        Runalyze.reinit();
        equal(JSON.stringify(commands), JSON.stringify([
            ['combined'], ['plugins'], ['plugins', 42],
            ['content'], ['page']
        ]));
        equal(selectElements('template[data-runalyze-command]').length, 0);
        const record = Runalyze.reloadContent;
        Runalyze.reloadContent = () => {
            record();
            Runalyze.reinit();
        };
        changeElements(selectElements('#container'), element => element.append(...fixtureContent('<template data-runalyze-command="reload-content"></template>')));
        Runalyze.reinit();
        equal(commands.filter(entry => entry[0] === 'content').length, 2);
    } finally {
        for (const [owner, method, original] of originals) {
            owner[method] = original;
        }
    }

    equal(typeof window.L, 'undefined');
    const mapProbe = placeElements(parseMarkup('<div hidden data-runalyze-map="{}"></div>'), '#container', false);
    Runalyze.reinit();
    for (let attempt = 0; !window.Runalyze.Maps?.Routes && attempt < 100; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    changeElements(mapProbe, element => element.remove());
    equal(window.Runalyze.Maps.leaflet.version, '1.9.4');
    const leaflet = window.Runalyze.Maps;
    const L = leaflet.leaflet;
    equal(window.L, undefined);
    equal(window.RunalyzeLeaflet, undefined);
    const originalLayers = leaflet.getNewLayers;
    const originalLayerFetch = window.fetch;
    const layerMeta = placeElements(parseMarkup('<meta name="runalyze-map-layer-url" content="/map-layer"><meta name="runalyze-map-layer-token" content="token">'), 'head', false);
    const layerWrites = [];
    let layers;
    leaflet.getNewLayers = () => {
        layers = {OpenStreetMap: L.layerGroup(), Alternative: L.layerGroup()};
        return layers;
    };
    window.fetch = async (url, {body}) => {
        layerWrites.push([url, body.get('value'), body.get('_token')]);
        return new Response(null, {status: 204});
    };
    const firstMap = placeElements(parseMarkup('<div id="fixture-map-first" style="width:300px;height:180px"></div>'), '#container', false);
    const secondMap = placeElements(parseMarkup('<div id="fixture-map-second" style="width:300px;height:180px"></div>'), '#container', false);
    try {
        equal(leaflet.setDefaultLayer('Alternative'), leaflet);
        equal(leaflet.init('fixture-map-first', {scrollWheelZoom: true}), leaflet);
        const first = leaflet.map();
        first.setView([50, 8], 13);
        equal(leaflet.id(), 'fixture-map-first');
        equal(first.hasLayer(layers.Alternative), true);
        equal(first.scrollWheelZoom.enabled(), true);
        equal(firstMap.flatMap(element => selectElements('.leaflet-control-zoom-full', element)).length, 1);
        const fullscreen = firstMap[0].querySelector('button.leaflet-control-zoom-full');
        equal(fullscreen.type, 'button');
        equal(fullscreen.getAttribute('aria-pressed'), 'false');
        equal((firstMap.flatMap(element => selectElements('.leaflet-control-zoom-full', element))[0]?.getAttribute('title') ?? undefined), 'Fullscreen');
        fullscreen.click();
        equal(firstMap.some(element => element.classList.contains('fullscreen')), true);
        equal(fullscreen.getAttribute('aria-pressed'), 'true');
        equal(first.getSize().x, firstMap[0].clientWidth);
        equal(first.getSize().y, firstMap[0].clientHeight);
        equal(secondMap.some(element => element.classList.contains('fullscreen')), false);
        fullscreen.click();
        equal(firstMap.some(element => element.classList.contains('fullscreen')), false);
        equal(fullscreen.getAttribute('aria-pressed'), 'false');
        equal(first.getSize().x, firstMap[0].clientWidth);
        equal(first.getSize().y, firstMap[0].clientHeight);
        equal(first.scrollWheelZoom.enabled(), true);
        first.fire('baselayerchange', {name: 'Alternative'});
        equal(layerWrites.length, 0);
        first.fire('baselayerchange', {name: 'OpenStreetMap'});
        equal(JSON.stringify(layerWrites), '[["/map-layer","OpenStreetMap","token"]]');

        const segments = [[[50, 8], [50.01, 8.01]], [[50.02, 8.02], [50.03, 8.03]]];
        const marker = L.marker([50, 8], {icon: leaflet.Routes.distIcon(1.2)});
        leaflet.Routes.addRoute('fixture', {
            segments, markertopush: [marker], autofit: false,
            options: {color: '#123456'}
        });
        equal(first.hasLayer(marker), true);
        equal(marker.options.icon.options.html, '2');
        const route = [];
        first.eachLayer(layer => {
            if (layer.options.color === '#123456' &&
                layer.getBounds().contains(L.latLng(50, 8)) && layer.getBounds().contains(L.latLng(50.03, 8.03))) {
                route.push(layer);
            }
        });
        equal(route.length, 1);
        equal(route[0] instanceof L.Polyline, true);
        equal(route[0].getLatLngs().length, 2);
        equal(first.hasLayer(layers.Alternative), true);
        leaflet.Routes.hideRoute('fixture');
        equal(first.hasLayer(marker), false);
        first.fire('zoomend');
        equal(first.hasLayer(marker), false);
        leaflet.Routes.showRoute('fixture');
        equal(first.hasLayer(marker), true);

        const initiallyHidden = L.marker([50.01, 8.01], {icon: leaflet.Routes.startIcon()});
        leaflet.Routes.addRoute('hidden-fixture', {
            segments, markertopush: [initiallyHidden], autofit: false, visible: false
        });
        equal(first.hasLayer(initiallyHidden), false);
        first.fire('zoomend');
        equal(first.hasLayer(initiallyHidden), false);
        leaflet.Routes.showRoute('hidden-fixture');
        equal(first.hasLayer(initiallyHidden), true);
        leaflet.Routes.hideRoute('hidden-fixture');
        equal(first.hasLayer(initiallyHidden), false);
        equal(leaflet.init('fixture-map-second'), leaflet);
        const second = leaflet.map();
        second.setView([50, 8], 13);
        equal(second === first, false);
        equal(second.hasLayer(layers.OpenStreetMap), true);
        equal(firstMap.flatMap(element => selectElements('.leaflet-control-zoom-full', element)).length, 0);
        equal(secondMap.flatMap(element => selectElements('.leaflet-control-zoom-full', element)).length, 1);
        equal(second.scrollWheelZoom.enabled(), false);
        leaflet.enterFullscreen();
        equal(second.scrollWheelZoom.enabled(), true);
        leaflet.exitFullscreen();
        equal(second.scrollWheelZoom.enabled(), false);
        leaflet.setDefaultLayer('unknown-layer');
        leaflet.init('fixture-map-second', {scrollWheelZoom: false});
        leaflet.map().setView([50, 8], 13);
        equal(leaflet.map().hasLayer(layers.OpenStreetMap), true);
        equal(secondMap.flatMap(element => selectElements('.leaflet-control-zoom-full', element)).length, 1);

        const configuration = {
            layer: 'Alternative', scroll: true, bounds: [],
            routes: [{
                id: 0, segments: [[[50, 8], [50.01, 8.01]]],
                markers: [{position: [50, 8], icon: {type: 'start'}, tooltip: '<strong>Start</strong>'}],
                segmentsInfo: [[[0, 0], [1, 300]]],
                segmentsInfoLabels: ['Distance', 'Time'],
                segmentsInfoFormatters: [{kind: 'distance', multiplier: 1, unit: 'km'}, {kind: 'elapsed-time'}]
            }],
            activeRoute: 0
        };
        changeElements(firstMap, element => element.setAttribute('data-runalyze-map', JSON.stringify(configuration)));
        Runalyze.reinit();
        const declarative = leaflet.map();
        equal(declarative.getContainer(), firstMap[0]);
        equal(declarative.hasLayer(layers.Alternative), true);
        equal(declarative.scrollWheelZoom.enabled(), true);
        equal(leaflet.Routes.routeid, 0);
        leaflet.Routes.movePosMarker(0.5);
        Runalyze.reinit();
        equal(leaflet.map(), declarative);
        const replacement = changeElements(changeElements(firstMap.map(element => element.cloneNode(true)), element => element.replaceChildren()), element => element.removeAttribute('tabindex'));
        changeElements(firstMap, element => element.replaceWith(...fixtureContent(replacement)));
        try {
            Runalyze.reinit();
            equal(leaflet.map().getContainer(), replacement[0]);
            equal(leaflet.map() === declarative, false);
            equal(leaflet.Routes.routeid, 0);
            equal(replacement.flatMap(element => selectElements('.leaflet-control-zoom-full', element)).length, 1);
        } finally {
            changeElements(replacement, element => element.remove());
        }

        const networkConfiguration = {
            layer: 'OpenStreetMap', scroll: false,
            bounds: [[48.1, 8], [52.5, 13.3]], boundsBeforeRoutes: false, boundsPadding: [16, 16],
            routes: [
                {id: 42, segments: [[[48.1, 11.5], [48.2, 11.6]]]},
                {id: 41, segments: [[[52.4, 8], [52.5, 13.3]]]}
            ].map(route => ({
                ...route,
                routeOptions: {autofit: false, tooltip: '<strong>Course</strong>'}
            })),
            activeRoute: 42
        };
        changeElements(secondMap, element => element.setAttribute('data-runalyze-map', JSON.stringify(networkConfiguration)));
        const originalFitTo = leaflet.Routes.fitTo;
        let routeFits = 0;
        leaflet.Routes.fitTo = function (...args) {
            routeFits++;
            return originalFitTo.apply(this, args);
        };
        try {
            Runalyze.reinit();
            const network = leaflet.map();
            equal(network.getContainer(), secondMap[0]);
            equal(network.getBounds().contains(L.latLng(48.1, 8)), true);
            equal(network.getBounds().contains(L.latLng(52.5, 13.3)), true);
            const renderedRoutes = [];
            network.eachLayer(layer => {
                if (layer.options.className === 'route-line') renderedRoutes.push(layer);
            });
            equal(renderedRoutes.length, 2);
            const size = network.getSize();
            for (const route of renderedRoutes) {
                for (const segment of route.getLatLngs()) {
                    for (const position of segment) {
                        const point = network.latLngToContainerPoint(position);
                        equal(point.x >= 15 && point.x <= size.x - 15, true);
                        equal(point.y >= 15 && point.y <= size.y - 15, true);
                    }
                }
            }
            equal(network.scrollWheelZoom.enabled(), false);
            equal(leaflet.Routes.routeid, 42);
            equal(routeFits, 0);
            Runalyze.reinit();
            equal(leaflet.map(), network);
        } finally {
            leaflet.Routes.fitTo = originalFitTo;
        }
    } finally {
        leaflet.getNewLayers = originalLayers;
        window.fetch = originalLayerFetch;
        changeElements(layerMeta, element => element.remove());
        leaflet.setDefaultLayer('OpenStreetMap');
        changeElements(firstMap, element => element.remove());
        changeElements(secondMap, element => element.remove());
    }

    const windowLink = placeElements(parseMarkup('<a class="window" href="#fixture-window">Open</a>'), '#container', false);
    const glossary = placeElements(parseMarkup('<a href="#fixture-glossary">Glossary</a>'), '#container', false);
    Runalyze.reinit();
    Runalyze.reinit();
    windowLink[0].click();
    equal(window.location.hash, '#fixture-window');
    glossary[0].click();
    equal(window.location.hash, '#fixture-glossary');
    history.replaceState(null, '', location.pathname + location.search);
    equal(document.querySelectorAll('#overlay, #ajax-outer, #ajax, #ajax-navigation').length, 0);
    equal(document.body.classList.contains('overlay'), false);
    changeElements(windowLink, element => element.remove());
    changeElements(glossary, element => element.remove());

    const nativeRequests = [];
    captureFragmentRequests(nativeRequests);
    const assertNative = async (target, url) => {
        equal(nativeRequests.at(-1).url, url);
        equal(nativeRequests.at(-1).options.method, 'GET');
        equal(document.getElementById(target).classList.contains('loading'), true);
        await nativeRequests.at(-1).resolve(null, 204);
        equal(document.getElementById(target).classList.contains('loading'), false);
    };

    for (const name of ['DataBrowser', 'Panels', 'Statistics', 'Training', 'Feature']) {
        equal(typeof Runalyze[name], 'undefined');
    }
    const trainingLink = document.querySelector('a.training');
    const beforeModifiedClick = nativeRequests.length;
    const modifiedClick = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true });
    trainingLink.dispatchEvent(modifiedClick);
    equal(modifiedClick.defaultPrevented, false);
    equal(nativeRequests.length, beforeModifiedClick);
    trainingLink.click();
    equal(nativeRequests.length, 1);
    await assertNative('statistics-inner', '/activity/42');
    equal(selectElements('#training_42').some(element => element.classList.contains('highlight')), true);
    const beforeRefresh = nativeRequests.length;
    document.getElementById('statistics-refresh').click();
    equal(nativeRequests.length, beforeRefresh + 1);
    await assertNative('statistics-inner', '/activity/42');
    const refreshedButton = document.createElement('button');
    refreshedButton.dataset.runalyzeStatisticsReload = '';
    refreshedButton.textContent = 'Refresh';
    document.getElementById('statistics-refresh').replaceWith(refreshedButton);
    refreshedButton.click();
    equal(nativeRequests.length, beforeRefresh + 2);
    await assertNative('statistics-inner', '/activity/42');
    changeElements(selectElements('#training_42'), element => element.replaceWith(...fixtureContent(changeElements(selectElements('#training_42').map(element => element.cloneNode(true)), element => element.classList.remove('highlight')))));
    const beforeReplacementLink = nativeRequests.length;
    document.querySelector('#training_42 a.training').click();
    equal(nativeRequests.length, beforeReplacementLink + 1);
    await assertNative('statistics-inner', '/activity/42');
    Runalyze.reinit();
    equal(selectElements('#training_42').some(element => element.classList.contains('highlight')), true);
    let refreshes = 0;
    changeElements(selectElements('#refreshDataBrowser'), element => element.addEventListener('click', event => { event.preventDefault(); refreshes++; }));
    changeElements(selectElements('#container'), element => element.append(...fixtureContent('<template data-runalyze-command="reload-data-browser"></template>')));
    Runalyze.reinit();
    equal(refreshes, 1);
    let allowed = false;
    window.confirm = () => allowed;
    equal(typeof Runalyze.Overlay, 'undefined');
    const captureWrites = requests => {
        window.fetch = (url, options) => {
            if (options.method === 'GET') {
                return previousFetch(url, options);
            }
            equal(options.method, 'POST');
            equal(options.credentials, 'same-origin');
            equal(options.mode, 'same-origin');
            equal(options.headers['X-Requested-With'], 'XMLHttpRequest');
            equal(options.headers.Accept, '*/*');
            equal(options.body instanceof URLSearchParams, true);
            return new Promise((resolve, reject) => {
                const settled = () => new Promise(done => setTimeout(done, 0));
                requests.push({
                    url, options,
                    async resolve(body = '', status = 200) {
                        resolve(new Response(body, {status}));
                        await settled();
                    },
                    async rejectHttp(status = 403) {
                        resolve(new Response('Denied', {status}));
                        await settled();
                    },
                    async rejectNetwork() {
                        reject(new TypeError('Network failure'));
                        await settled();
                    }
                });
            });
        };
    };
    const previousFetch = window.fetch;
    captureWrites(writes);
    document.getElementById('delete').click();
    equal(writes.length, 0);
    allowed = true;
    document.getElementById('delete').click();
    equal(writes.length, 1);
    equal(writes.at(-1).url, '/subdir/activity/42/delete');
    equal(writes.at(-1).options.body.get('_token'), 'delete-token');
    document.getElementById('delete').click();
    document.getElementById('toolbar-delete').click();
    equal(writes.length, 1);
    await writes.at(-1).rejectHttp();
    equal(document.querySelector('[data-runalyze-activity-feedback] [role="alert"]').textContent, 'There was an error');
    document.getElementById('privacy').click();
    equal(writes.length, 2);
    equal(writes.at(-1).url, '/subdir/activity/42/privacy');
    equal(writes.at(-1).options.method, 'POST');
    equal(writes.at(-1).options.body.get('_token'), 'privacy-token');
    equal(selectElements('#data-browser-inner').some(element => element.classList.contains('loading')), true);
    equal(refreshes, 1);
    await writes.at(-1).resolve();
    equal(refreshes, 2);
    changeElements(selectElements('#privacy'), element => element.replaceWith(...fixtureContent('<span id="privacy" class="link" data-action="privacy" data-activityid="43">Privacy</span>')));
    document.getElementById('privacy').click();
    Runalyze.reinit();
    Runalyze.reinit();
    equal(writes.length, 3);
    equal(writes.at(-1).url, '/subdir/activity/43/privacy');
    await writes.at(-1).resolve(null, 204);
    equal(refreshes, 3);
    document.getElementById('privacy').click();
    await writes.at(-1).rejectHttp();
    equal(refreshes, 3);
    equal(selectElements('#data-browser-inner').some(element => element.classList.contains('loading')), false);
    document.getElementById('privacy').click();
    await writes.at(-1).rejectNetwork();
    equal(refreshes, 3);
    equal(selectElements('#data-browser-inner').some(element => element.classList.contains('loading')), false);
    const beforeToolbar = writes.length;
    document.getElementById('toolbar-privacy').click();
    equal(writes.length, beforeToolbar + 1);
    equal(writes.at(-1).url, '/subdir/activity/42/privacy');
    await writes.at(-1).resolve();
    equal(refreshes, 4);
    await assertNative('statistics-inner', '/activity/42');
    const beforeDelete = nativeRequests.length;

    // Deleting another activity preserves the currently viewed activity.
    document.getElementById('delete').dataset.activityid = '43';
    document.getElementById('delete').click();
    equal(writes.at(-1).url, '/subdir/activity/43/delete');
    await writes.at(-1).resolve(null, 204);
    equal(nativeRequests.length, beforeDelete + 1);
    await assertNative('container', '/dashboard?id=42&start=100&end=200');
    equal(document.querySelector('[data-runalyze-activity-feedback] [role="status"]').textContent, 'Activity has been deleted.');
    document.getElementById('delete').dataset.activityid = '42';

    // Only the deleted selection is cleared when reloading the dashboard.
    document.getElementById('toolbar-delete').click();
    equal(writes.at(-1).url, '/subdir/activity/42/delete');
    await writes.at(-1).rejectNetwork();
    equal(nativeRequests.length, beforeDelete + 1);
    equal(selectElements('#training_42').some(element => element.classList.contains('highlight')), true);
    document.getElementById('toolbar-delete').click();
    await writes.at(-1).resolve(null, 204);
    equal(nativeRequests.length, beforeDelete + 2);
    await assertNative('container', '/dashboard?start=100&end=200');
    equal(selectElements('#training_42').some(element => element.classList.contains('highlight')), false);
    const afterDelete = writes.length;
    document.getElementById('toolbar-delete').click();
    document.getElementById('delete').click();
    equal(writes.length, afterDelete);
    const beforeBlockedActivity = writes.length;
    changeElements(selectElements('meta[name="runalyze-activity-privacy-token"]'), element => element.removeAttribute('content'));
    document.getElementById('privacy').click();
    equal(writes.length, beforeBlockedActivity);
    changeElements(selectElements('meta[name="runalyze-activity-privacy-token"]'), element => element.setAttribute('content', 'privacy-token'));
    const panelRequests = [];
    captureWrites(panelRequests);
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    equal(panelRequests.at(-1).url, '/subdir/_internal/plugin/toggle/1');
    equal(panelRequests.at(-1).options.method, 'POST');
    equal(panelRequests.at(-1).options.body.get('_token'), 'panel-token');
    equal(selectElements('#panel-1 .panel-content').some(element => element.getClientRects().length > 0), true);
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    equal(panelRequests.length, 1);
    await panelRequests.at(-1).rejectHttp();
    equal(selectElements('#panel-1 .panel-content').some(element => element.getClientRects().length > 0), true);
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    await panelRequests.at(-1).resolve('{}');
    equal(selectElements('#panel-1 .panel-content').some(element => element.getClientRects().length > 0), false);
    equal((selectElements('#panel-1 [data-runalyze-panel-action="toggle"]')[0]?.getAttribute('aria-expanded') ?? undefined), 'false');
    // Delegated handlers also work after a panel has been replaced without a load hook.
    changeElements(selectElements('#panel-1'), element => element.replaceWith(...fixtureContent(selectElements('#panel-1').map(element => element.cloneNode(true)))));
    changeElements(selectElements('#panel-1 .panel-content'), element => element.append(...fixtureContent('<div class="panel-content">Nested content</div>')));
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    equal(panelRequests.length, 3);
    await panelRequests.at(-1).resolve('{}');
    equal(selectElements('#panel-1 > .panel-content').some(element => element.getClientRects().length > 0), true);
    equal(selectElements('#panel-1 > .panel-content > .panel-content').some(element => element.getClientRects().length > 0), true);
    document.querySelector('#panel-1 [data-runalyze-panel-action="move-down"]').click();
    equal(panelRequests.at(-1).url, '/subdir/_internal/plugin/move/1/down');
    equal((selectElements('#panels .panel').slice(0, 1)[0]?.getAttribute('id') ?? undefined), 'panel-1');
    await panelRequests.at(-1).rejectNetwork();
    equal((selectElements('#panels .panel').slice(0, 1)[0]?.getAttribute('id') ?? undefined), 'panel-1');
    document.querySelector('#panel-1 [data-runalyze-panel-action="move-down"]').click();
    await panelRequests.at(-1).resolve('{}');
    equal((selectElements('#panels .panel').slice(0, 1)[0]?.getAttribute('id') ?? undefined), 'panel-2');
    equal(document.activeElement, selectElements('#panel-1 [data-runalyze-menu] > summary')[0]);
    const beforeBlocked = panelRequests.length;
    const invalidAction = document.createElement('button');
    invalidAction.dataset.runalyzePanelAction = 'invalid';
    document.getElementById('panel-1').append(invalidAction);
    invalidAction.click();
    const outsideAction = document.createElement('button');
    outsideAction.dataset.runalyzePanelAction = 'toggle';
    document.getElementById('container').append(outsideAction);
    outsideAction.click();
    equal(panelRequests.length, beforeBlocked);
    invalidAction.remove();
    outsideAction.remove();
    changeElements(selectElements('meta[name="runalyze-panel-write-token"]'), element => element.removeAttribute('content'));
    document.querySelector('#panel-2 [data-runalyze-panel-action="move-up"]').click();
    equal(panelRequests.length, beforeBlocked);
    changeElements(selectElements('meta[name="runalyze-panel-write-token"]'), element => element.setAttribute('content', 'panel-token'));
    window.fetch = previousFetch;
    Runalyze.reloadPlugin(1);
    await assertNative('panel-1', '/plugin/1');
    Runalyze.reloadAllPlugins();
    await assertNative('panels', '/_internal/plugin/all-panels');
    Runalyze.reinit();
    Runalyze.reinit();
    const beforePluginReload = nativeRequests.length;
    document.querySelector('#panel-1 [data-runalyze-plugin-reload] i').click();
    equal(nativeRequests.length, beforePluginReload + 1);
    await assertNative('panel-1', '/plugin/1');
    const replacementReload = parseMarkup('<span data-runalyze-plugin-reload="1">Reload</span>');
    changeElements(selectElements('#panel-1 [data-runalyze-plugin-reload]'), element => element.replaceWith(...fixtureContent(replacementReload)));
    replacementReload[0].click();
    equal(nativeRequests.length, beforePluginReload + 2);
    await assertNative('panel-1', '/plugin/1');
    for (const id of ['', '0', '-1', '1.5', 'invalid', '9007199254740992']) {
        changeElements(replacementReload, element => element.setAttribute('data-runalyze-plugin-reload', id))[0].click();
    }
    equal(nativeRequests.length, beforePluginReload + 2);
    Runalyze.reloadPlugin(1);
    const stalePanel = nativeRequests.at(-1);
    Runalyze.reloadPlugin(1);
    await nativeRequests.at(-1).resolve('<p>Current panel</p>');
    await stalePanel.rejectHttp(503, 'Obsolete panel error');
    equal(selectElements('#panel-1').map(element => element.textContent).join(''), 'Current panel');
    equal(selectElements('#panel-1').some(element => element.classList.contains('loading')), false);
    Runalyze.reloadPlugin(1);
    const detachedPanel = nativeRequests.at(-1);
    const oldPanel = document.getElementById('panel-1');
    Runalyze.reloadAllPlugins();
    await nativeRequests.at(-1).resolve('<div id="panel-1" class="panel">Replacement panel</div>');
    equal(oldPanel.isConnected, false);
    await detachedPanel.resolve('<p>Detached response</p>');
    equal(selectElements('#panel-1').map(element => element.textContent).join(''), 'Replacement panel');
    equal(oldPanel.textContent, 'Current panel');
    changeElements(selectElements('#statistics-inner'), element => element.replaceWith(...fixtureContent('<div id="statistics-inner"></div>')));
    Runalyze.reinit();
    Runalyze.reinit();
    openActivity('activity/42?tab=details');
    equal(selectElements('#training_42').some(element => element.classList.contains('highlight')), true);
    await assertNative('statistics-inner', '/activity/42?tab=details');
    changeElements(selectElements('#container'), element => element.append(...fixtureContent('<template data-runalyze-command="reload-training"></template>')));
    Runalyze.reinit();
    await assertNative('statistics-inner', '/activity/42?tab=details');
    const statisticsTarget = selectElements('#statistics-inner');
    openActivity('activity/41');
    const obsoleteNative = nativeRequests.at(-1);
    openActivity('activity/42');
    await nativeRequests.at(-1).resolve('<p>Latest native fragment</p>');
    await obsoleteNative.resolve('<p>Obsolete native fragment</p>');
    equal(statisticsTarget.map(element => element.textContent).join(''), 'Latest native fragment');
    openActivity('activity/41');
    const obsoleteError = nativeRequests.at(-1);
    openActivity('activity/42');
    await nativeRequests.at(-1).resolve('<p>Latest fragment</p>');
    await obsoleteError.rejectHttp(500, 'Obsolete error');
    equal(statisticsTarget.map(element => element.textContent).join(''), 'Latest fragment');
    openActivity('activity/42');
    const detachedRequest = nativeRequests.at(-1);
    changeElements(statisticsTarget, element => element.replaceWith(...fixtureContent('<div id="statistics-inner"></div>')));
    await detachedRequest.resolve('<p>Detached response</p>');
    equal(statisticsTarget.map(element => element.textContent).join(''), 'Latest fragment');
    changeElements(selectElements('#statistics-inner'), element => element.append(...fixtureContent('<div id="shared-row"><a id="shared-training" class="training" rel="43" href="shared/43" data-runalyze-training-url="shared/43">Shared run</a><a id="close-overlay-training" class="training" rel="42">Run</a></div>')));
    Runalyze.reinit();
    Runalyze.reinit();
    const beforeNewTab = nativeRequests.length;
    changeElements(selectElements('#shared-row'), element => element.click());
    equal(nativeRequests.length, beforeNewTab);
    document.getElementById('shared-training').click();
    await assertNative('statistics-inner', '/shared/43');
    document.getElementById('close-overlay-training').click();
    await assertNative('statistics-inner', '/activity/42');
    changeElements(selectElements('#statistics-inner, #refreshDataBrowser'), element => element.remove());
    const beforeMissing = nativeRequests.length;
    Runalyze.reloadDataBrowserAndTraining();
    equal(nativeRequests.length, beforeMissing);

    const originalInit = Runalyze.init;
    const originalFetch = fixtureFetch;
    const dashboardRequests = [];
    let dashboardInits = 0;
    Runalyze.init = () => {
        dashboardInits++;
        equal(selectElements('#reloaded-fragment').length, 1);
    };
    captureFragmentRequests(dashboardRequests);
    changeElements(selectElements('#container'), element => element.append(...fixtureContent('<a id="refreshDataBrowser" href="?start=100&end=200">Refresh</a>')));
    changeElements(selectElements('#container'), element => element.append(...fixtureContent('<div id="statistics-inner"></div>')));
    openActivity('activity/42');
    await dashboardRequests.at(-1).resolve(null, 204);
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).url, '/dashboard?id=42&start=100&end=200');
    equal(selectElements('#container').some(element => element.classList.contains('loading')), true);
    window.dashboardScriptExecuted = false;
    const dashboardScript = '<script>window.dashboardScriptExecuted = true;<' + '/script>';
    await dashboardRequests.at(-1).resolve(
        '<div id="container">' + dashboardScript +
        '<p id="reloaded-fragment">Loaded' + dashboardScript + '</p>' +
        '<a id="refreshDataBrowser" href="?start=100&end=200">Refresh</a></div>' +
        '<p id="outside-fragment">Ignore</p>' + dashboardScript
    );
    equal(dashboardInits, 1);
    equal(window.dashboardScriptExecuted, false);
    equal(selectElements('#container script').length, 0);
    equal(selectElements('#reloaded-fragment').map(element => element.textContent).join(''), 'Loaded');
    equal(selectElements('#outside-fragment').length, 0);
    equal(selectElements('#container').some(element => element.classList.contains('loading')), false);

    Runalyze.reloadContent();
    const staleDashboard = dashboardRequests.at(-1);
    changeElements(selectElements('#container'), element => element.append(...fixtureContent('<div id="statistics-inner"></div>')));
    openActivity('shared/43');
    await dashboardRequests.at(-1).resolve(null, 204);
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).url, '/dashboard?start=100&end=200');
    document.getElementById('container').dataset.runalyzeContentUrl = '/activities';
    changeElements(selectElements('#refreshDataBrowser'), element => element.setAttribute('href', '/activities/list?page=3'));
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).url, '/activities?page=3');
    delete document.getElementById('container').dataset.runalyzeContentUrl;
    changeElements(selectElements('#refreshDataBrowser'), element => element.setAttribute('href', 'databrowser?start=100&end=200'));
    await dashboardRequests.at(-1).rejectHttp(503, '<b>Unavailable</b>');
    equal(selectElements('#container .error').map(element => element.textContent).join(''), 'There was an error: 503 <b>Unavailable</b>');
    equal(selectElements('#container .error b').length, 0);
    equal(selectElements('#container').some(element => element.classList.contains('loading')), false);
    await staleDashboard.resolve('<div id="container"><p>Stale dashboard</p></div>');
    equal(selectElements('#container .error').length, 1);
    equal(dashboardInits, 1);

    Runalyze.reloadContent();
    const detachedDashboard = dashboardRequests.at(-1);
    changeElements(selectElements('#container'), element => element.remove());
    await detachedDashboard.resolve('<div id="container"><p>Detached dashboard</p></div>');
    equal(dashboardInits, 1);
    const beforeMissingDashboard = dashboardRequests.length;
    Runalyze.reloadContent();
    equal(dashboardRequests.length, beforeMissingDashboard);
    Runalyze.init = originalInit;

    const target = placeElements(parseMarkup('<div id="transport-fixture">'), 'body', false);
    const transportCalls = [];
    const originalReinit = Runalyze.reinit;
    Runalyze.reinit = () => transportCalls.push('reinit:' + target.map(element => element.textContent).join(''));
    const success = () => transportCalls.push('complete:' + target.map(element => element.textContent).join(''));
    const requestCount = dashboardRequests.length;
    load(target, '#');
    equal(dashboardRequests.length, requestCount);

    load(target, '/fixture/post', {value: '1'}, {success});
    equal(dashboardRequests.at(-1).options.method, 'POST');
    equal(dashboardRequests.at(-1).options.body.get('value'), '1');
    window.transportScriptExecuted = false;
    const responseScript = '<script>window.transportScriptExecuted = true;<' + '/script>';
    await dashboardRequests.at(-1).resolve('<p>POST' + responseScript + '</p>');
    equal(transportCalls.join(','), 'reinit:POST,complete:POST');
    equal(target.flatMap(element => selectElements('script', element)).length, 0);
    equal(window.transportScriptExecuted, false);
    equal(target.some(element => element.classList.contains('loading')), false);

    load(target, '/fixture/get .selected', 'value=2', {success});
    equal(dashboardRequests.at(-1).options.method, 'GET');
    equal(dashboardRequests.at(-1).url, '/fixture/get?value=2');
    equal(dashboardRequests.at(-1).options.body, undefined);
    const fragment = '<p class="selected">Fragment</p><p>Ignore</p>' + responseScript;
    await dashboardRequests.at(-1).resolve(fragment);
    equal(target.map(element => element.textContent).join(''), 'Fragment');
    equal(window.transportScriptExecuted, false);

    const formData = [{name: 'value', value: '3'}, {name: 'value', value: '4'}];
    load(target, '/fixture/form', formData, {success});
    equal(dashboardRequests.at(-1).options.method, 'POST');
    equal(dashboardRequests.at(-1).options.body.toString(), 'value=3&value=4');
    await dashboardRequests.at(-1).resolve('<p>Form' + responseScript + '</p>');
    equal(target.map(element => element.textContent).join(''), 'Form');
    equal(window.transportScriptExecuted, false);

    load(target, '/fixture/full-get', 'value=5', {success});
    equal(dashboardRequests.at(-1).options.method, 'GET');
    equal(dashboardRequests.at(-1).url, '/fixture/full-get?value=5');
    equal(dashboardRequests.at(-1).options.body, undefined);
    await dashboardRequests.at(-1).resolve('<p>GET' + responseScript + '</p>');
    equal(target.map(element => element.textContent).join(''), 'GET');
    equal(target.flatMap(element => selectElements('script', element)).length, 0);
    equal(window.transportScriptExecuted, false);

    load(target, '/fixture/no-content', null, {success});
    await dashboardRequests.at(-1).resolve(null, 204);
    equal(target.map(element => element.textContent).join(''), 'GET');

    load(target, '/fixture/unguarded-error', null, {success});
    await dashboardRequests.at(-1).rejectHttp(502, '<b>Bad Gateway</b>');
    equal(target.flatMap(element => selectElements('.error', element)).map(element => element.textContent).join(''), 'There was an error: 502 <b>Bad Gateway</b>');
    equal(target.flatMap(element => selectElements('b', element)).length, 0);
    equal(transportCalls.at(-2), 'reinit:There was an error: 502 <b>Bad Gateway</b>');
    equal(transportCalls.at(-1), 'complete:There was an error: 502 <b>Bad Gateway</b>');
    equal(target.some(element => element.classList.contains('loading')), false);

    const multiTarget = placeElements(parseMarkup('<div class="transport-multi"></div><div class="transport-multi"></div>'), 'body', false);
    let multiCompletions = 0;
    const beforeMulti = transportCalls.length;
    load(multiTarget, '/fixture/multi', null, {success: () => { multiCompletions++; }});
    await dashboardRequests.at(-1).resolve('<p>Multiple' + responseScript + '</p>');
    equal(multiTarget.flatMap(element => selectElements('p', element)).length, 2);
    equal(multiTarget.flatMap(element => selectElements('script', element)).length, 0);
    equal(multiCompletions, 2);
    equal(transportCalls.length, beforeMulti + 2);
    equal(window.transportScriptExecuted, false);
    changeElements(multiTarget, element => element.remove());

    const emptyTarget = selectElements('.transport-missing');
    const beforeEmpty = dashboardRequests.length;
    load(emptyTarget, '/fixture/missing', null, {success});
    equal(dashboardRequests.length, beforeEmpty);

    load(target, '/fixture/old', null, {latestOnly: true, success});
    const oldRequest = dashboardRequests.at(-1);
    load(target, '/fixture/new .selected', null, {latestOnly: true, success});
    equal(dashboardRequests.at(-1).url, '/fixture/new');
    equal(dashboardRequests.at(-1).options.method, 'GET');
    await dashboardRequests.at(-1).resolve(fragment);
    const afterLatest = transportCalls.length;
    await oldRequest.resolve('<p>Stale response</p>');
    equal(transportCalls.length, afterLatest);
    equal(target.map(element => element.textContent).join(''), 'Fragment');
    equal(window.transportScriptExecuted, false);

    load(target, '/fixture/full', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).resolve(
        '<div class="full">Complete' + fragment + '</div>'
    );
    equal(target.flatMap(element => selectElements('.full', element)).length, 1);
    equal(target.flatMap(element => selectElements('.selected', element)).map(element => element.textContent).join(''), 'Fragment');
    equal(target.map(element => element.textContent).join(''), 'CompleteFragmentIgnore');
    equal(target.flatMap(element => selectElements('script', element)).length, 0);
    equal(window.transportScriptExecuted, false);
    equal(transportCalls.at(-2), 'reinit:CompleteFragmentIgnore');
    equal(transportCalls.at(-1), 'complete:CompleteFragmentIgnore');

    load(target, '/fixture/no-content', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).resolve(null, 204);
    equal(target.map(element => element.textContent).join(''), 'CompleteFragmentIgnore');
    equal(target.some(element => element.classList.contains('loading')), false);

    load(target, '/fixture/error', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).rejectHttp(500, '<b>Failure</b>');
    equal(target.flatMap(element => selectElements('.error', element)).map(element => element.textContent).join(''), 'There was an error: 500 <b>Failure</b>');
    equal(target.flatMap(element => selectElements('b', element)).length, 0);
    equal(target.some(element => element.classList.contains('loading')), false);
    equal(transportCalls.at(-1), 'complete:There was an error: 500 <b>Failure</b>');

    load(target, '/fixture/network', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).rejectNetwork();
    equal(target.flatMap(element => selectElements('.error', element)).map(element => element.textContent).join(''), 'There was an error: 0 error');
    equal(target.some(element => element.classList.contains('loading')), false);
    equal(transportCalls.at(-1), 'complete:There was an error: 0 error');

    load(target, '/fixture/old-error', null, {latestOnly: true, success});
    const oldError = dashboardRequests.at(-1);
    load(target, '/fixture/current', null, {latestOnly: true, success});
    await oldError.rejectHttp(503, 'Stale failure');
    equal(target.some(element => element.classList.contains('loading')), true);
    await dashboardRequests.at(-1).resolve('<p>Current</p>');
    equal(target.map(element => element.textContent).join(''), 'Current');
    equal(target.some(element => element.classList.contains('loading')), false);

    load(target, '/fixture/invalidated', null, {latestOnly: true, success});
    nativeLoader.invalidate(target[0]);
    const afterInvalidation = transportCalls.length;
    await dashboardRequests.at(-1).resolve('<p>Invalidated</p>');
    equal(transportCalls.length, afterInvalidation);
    equal(target.map(element => element.textContent).join(''), 'Current');
    equal(target.some(element => element.classList.contains('loading')), false);
    changeElements(target, element => element.remove());
    Runalyze.reinit = originalReinit;
    window.fetch = originalFetch;
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    window.fetch = fixtureFetch;
    document.getElementById('result').textContent = error.stack || String(error);
}
})();
""")


VISIBILITY_CHECKS = (DOM_HELPERS + r"""
(async () => {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const result = document.getElementById('result');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    const originalFetch = window.fetch;
    try {
        Runalyze.init();
        captureFragmentRequests(requests);
        openActivity('activity/41');
        const obsolete = requests.at(-1);
        openActivity('activity/42');
        const current = requests.at(-1);
        equal(selectElements('#statistics-inner').some(element => element.classList.contains('loading')), true);
        await current.resolve('<p>Current</p>');
        equal(document.querySelector('#statistics-inner').style.opacity, '');
        equal(document.querySelector('#statistics-inner').style.display, '');
        equal(selectElements('#statistics-inner').map(element => element.textContent).join(''), 'Current');
        equal(selectElements('#statistics-inner').some(element => element.getClientRects().length > 0), true);
        equal(Number(getComputedStyle(selectElements('#statistics-inner')[0]).getPropertyValue('opacity')), 1);
        equal(selectElements('#statistics-inner').some(element => element.classList.contains('loading')), false);
        await obsolete.resolve('<p>Obsolete</p>');
        equal(selectElements('#statistics-inner').map(element => element.textContent).join(''), 'Current');

        openActivity('activity/43');
        const detached = requests.at(-1);
        const old = selectElements('#statistics-inner');
        changeElements(old, element => element.replaceWith(...fixtureContent('<div id="statistics-inner"><p>Replacement</p></div>')));
        await detached.resolve('<p>Detached</p>');
        equal(selectElements('#statistics-inner').map(element => element.textContent).join(''), 'Replacement');
        equal(old.map(element => element.textContent).join(''), 'Current');
        equal(document.querySelectorAll('#overlay, #ajax-outer, #ajax').length, 0);
        result.textContent = 'passed';
    } catch (error) {
        result.textContent = error.stack || String(error);
    } finally {
        window.fetch = originalFetch;
    }
})();
""")


RESPONSE_CHECKS = (DOM_HELPERS + r"""
(async () => {
try {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    const calls = [];
    const { createFragmentLoader } = await import('/source/fragment-loader.mjs');
    const nativeLoader = createFragmentLoader({browser: window, runalyze: Runalyze});
    const load = (target, ...args) => { void nativeLoader.load(target, ...args); };
    const originalFetch = window.fetch;
    const originalReload = Runalyze.reloadAllPlugins;
    const originalTrainingReload = Runalyze.reloadDataBrowserAndTraining;
    const marker = '<template data-runalyze-command="reload-plugins"></template>';
    const excluded = '<template data-runalyze-command="reload-data-browser-and-training"></template>';
    const complete = () => calls.push('complete');
    const resolve = (request, html) => request.resolve(html);
    Runalyze.init();
    Runalyze.addInitHook('fixture-response-init', () => calls.push('init'));
    Runalyze.addLoadHook('fixture-response-load', () => calls.push('load'));
    captureFragmentRequests(requests);
    Runalyze.reloadAllPlugins = () => {
        equal(document.querySelectorAll('template[data-runalyze-command="reload-plugins"]').length, 0);
        calls.push('command');
    };
    Runalyze.reloadDataBrowserAndTraining = () => calls.push('excluded');
    try {
        const target = placeElements(parseMarkup('<div id="response-fixture">'), '#container', false);

        load(target, '/fixture/post', {value: '1'}, {success: complete});
        equal(requests.at(-1).options.method, 'POST');
        await resolve(requests.at(-1), '<p>Saved</p>' + marker);
        equal(target.map(element => element.textContent).join(''), 'Saved');
        equal(calls.join(','), 'load,command,complete');
        Runalyze.reinit();
        equal(calls.join(','), 'load,command,complete,load');

        calls.length = 0;
        load(target, '/fixture/get .selected', null, {success: complete});
        equal(requests.at(-1).options.method, 'GET');
        await resolve(requests.at(-1), '<section class="selected">Selected' + marker + '</section>' + excluded);
        equal(target.map(element => element.textContent).join(''), 'Selected');
        equal(calls.join(','), 'load,command,complete');

        calls.length = 0;
        load(target, '/fixture/stale', null, {latestOnly: true, success: complete});
        const stale = requests.at(-1);
        load(target, '/fixture/current .selected', null, {latestOnly: true, success: complete});
        await resolve(stale, marker + excluded);
        equal(calls.length, 0);
        await resolve(requests.at(-1), '<section class="selected">Current' + marker + '</section>' + excluded);
        equal(target.map(element => element.textContent).join(''), 'Current');
        equal(calls.join(','), 'load,command,complete');

        calls.length = 0;
        load(target, '/fixture/invalidated', null, {latestOnly: true, success: complete});
        nativeLoader.invalidate(target[0]);
        await resolve(requests.at(-1), marker + excluded);
        equal(calls.length, 0);
        equal(target.map(element => element.textContent).join(''), 'Current');

        calls.length = 0;
        const rangeLinks = placeElements(parseMarkup('<div class="panel-heading"><a class="ajax" rel="week-link" href="/fixture/week" data-target="data-browser-inner">Week</a><a class="ajax" rel="month-link" href="/fixture/month" target="data-browser-inner">Month</a></div>'), '#data-browser', true);
        const rangeMarker = range => '<template data-runalyze-command="change-data-browser-range" data-runalyze-range="' + range + '"></template>';
        const beforeRange = requests.length;
        load(target, '/fixture/preferences', {mode: 'month'}, {success: complete});
        await resolve(requests.at(-1), rangeMarker('month') + marker);
        equal(requests.length, beforeRange + 2);
        equal(requests.at(-1).url, '/fixture/month');
        equal(calls.join(','), 'load,command,complete');
        await resolve(requests.at(-1), '<p>Month</p>');
        equal(selectElements('#data-browser-inner').map(element => element.textContent).join(''), 'Month');

        calls.length = 0;
        load(target, '/fixture/preferences', {mode: 'week'}, {success: complete});
        await resolve(requests.at(-1), rangeMarker('week'));
        equal(requests.at(-1).url, '/fixture/week');
        await resolve(requests.at(-1), '<p>Week</p>');
        equal(selectElements('#data-browser-inner').map(element => element.textContent).join(''), 'Week');

        const beforeInvalid = requests.length;
        changeElements(target, element => { element.innerHTML = rangeMarker('invalid'); });
        Runalyze.reinit();
        Runalyze.reinit();
        equal(requests.length, beforeInvalid);
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        changeElements(rangeLinks, element => element.remove());

        calls.length = 0;
        changeElements(target, element => { element.innerHTML = '<template data-runalyze-command="refresh-activity" data-runalyze-edit-url="/activity/42/edit"></template>'; });
        const beforeOutside = requests.length;
        Runalyze.reinit();
        equal(requests.length, beforeOutside);
        equal(target.flatMap(element => selectElements('template', element)).length, 0);
        calls.length = 0;
        Runalyze.reloadContent();
        const oldDashboard = requests.at(-1);
        Runalyze.reloadContent();
        await resolve(oldDashboard, '<div id="container">' + marker + excluded + '</div>');
        equal(calls.length, 0);
        await resolve(requests.at(-1), '<div id="container"><p id="reloaded-dashboard">Reloaded</p>' + marker +
            '<script>throw new Error("Dashboard response script executed");<' + '/script></div>' + excluded);
        equal(selectElements('#reloaded-dashboard').map(element => element.textContent).join(''), 'Reloaded');
        equal(calls.join(','), 'init,load,command');
        equal(selectElements('#container').some(element => element.classList.contains('loading')), false);
        Runalyze.reinit();
        equal(calls.join(','), 'init,load,command,load');
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
    } finally {
        window.fetch = originalFetch;
        Runalyze.reloadAllPlugins = originalReload;
        Runalyze.reloadDataBrowserAndTraining = originalTrainingReload;
    }
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
})();
""")

def run(browser, *, visibility=False, response_commands=False):
    entries = json.loads((ROOT / "public/build/entrypoints.json").read_text())["entryPoints"]
    scripts = entries["runtime-full"]["js"]
    assert scripts
    tags = "".join(f'<script type="module" src="/{path.lstrip("/")}"></script>' for path in scripts)
    styles = "".join(f'<link rel="stylesheet" href="/{path.lstrip("/")}">' for path in entries["ui"]["css"]) if visibility else ""
    checks = VISIBILITY_CHECKS if visibility else RESPONSE_CHECKS if response_commands else CHECKS
    label = "Native fragment visibility" if visibility else "Response commands" if response_commands else "Vite dashboard"
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        (directory / "source").symlink_to(ROOT / "assets/modules", target_is_directory=True)
        (directory / "index.html").write_text(
            FIXTURE + styles + tags
            + "<script>document.addEventListener('DOMContentLoaded', () => {"
            + FETCH_FIXTURE + checks + "});</script>",
            encoding="utf-8",
        )
        run_dom_result_fixture(browser, directory, label)


def run_bootstrap(browser, standalone):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        f'<script type="module" src="{(ROOT / "public" / path.lstrip("/")).as_uri()}"></script>'
        for path in scripts
    )
    markup = '<div id="standalone-content">Content</div>' if standalone else '<div id="container">Dashboard</div>'
    shared = "true" if standalone else "false"
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "bootstrap.html"
        page.write_text(
            '<!doctype html><meta charset="utf-8">'
            + tags
            + f'<div hidden data-runalyze-bootstrap data-runalyze-options data-shared-view="{shared}"></div>'
            + markup + '<pre id="result">pending</pre>'
            + "<script>const standalone = " + json.dumps(standalone) + ";"
            + r"""
window.addEventListener("error", event => {
    document.getElementById("result").textContent = event.message;
});
let touchFeedbackRegistrations = 0;
const originalAddEventListener = document.addEventListener;
document.addEventListener = function (type, listener, options) {
    if (type === 'touchstart' && options === true) {
        touchFeedbackRegistrations++;
    }
    return originalAddEventListener.call(this, type, listener, options);
};
if (typeof window.Runalyze !== 'undefined' || typeof window.jQuery !== 'undefined' ||
    typeof window.$ !== 'undefined') {
    throw new Error('Runtime globals must not exist before the deferred bundle');
}
function runtimeDependencies() {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const runalyze = window.Runalyze;
    if (runalyze.Tablesorter !== undefined
        || window.L !== undefined || window.RunalyzeLeaflet !== undefined || runalyze.ActivityForm !== undefined) {
        throw new Error('Unexpected shared vendor runtime or version');
    }

    if (typeof runalyze.Notifications !== 'undefined') {
        throw new Error('Retired Notifications adapter is still installed');
    }
    if (typeof runalyze.Sport !== 'undefined') {
        throw new Error('Retired Sport adapter is still installed');
    }
    if (typeof window.Geohash !== 'undefined') {
        throw new Error('Retired Geohash library is still installed');
    }

    if (runalyze.Overlay !== undefined) {
        throw new Error('Retired overlay runtime or fragment adapter is still installed');
    }

    if (runalyze.Feature !== undefined) {
        throw new Error('Retired Feature adapter is still installed');
    }

    return { Runalyze: runalyze };
}

document.addEventListener('DOMContentLoaded', () => {
    const dependencies = runtimeDependencies();
    let inits = 0;
    let loads = 0;
    Runalyze.addInitHook('fixture-bootstrap', () => { inits++; });
    Runalyze.addLoadHook('fixture-bootstrap', () => { loads++; });
    setTimeout(checkBootstrap, 0);
    function checkBootstrap() {
        try {
            if (!Runalyze.isReady() || inits !== 1 || loads !== 1 ||
                document.body.classList.contains('overlay') ||
                document.querySelectorAll('#ajax-outer').length !== 0 ||
                document.querySelectorAll('#overlay').length !== 0 ||
                (standalone && !document.querySelector('body > #standalone-content'))) {
                throw new Error('Declarative bootstrap did not initialize before the ready callback');
            }
            if (touchFeedbackRegistrations !== 1) {
                throw new Error('Expected one capturing touch-feedback listener');
            }
            const touch = new Event('touchstart', {bubbles: true, cancelable: true});
            if (!document.body.dispatchEvent(touch) || touch.defaultPrevented) {
                throw new Error('Touch-feedback listener cancelled the event');
            }
            Runalyze.reinit();
            if (inits !== 1 || loads !== 2 || touchFeedbackRegistrations !== 1) {
                throw new Error('Reinitialization repeated the bootstrap');
            }
            const current = runtimeDependencies();
            for (const [name, value] of Object.entries(dependencies)) {
                if (current[name] !== value) {
                    throw new Error('Reinitialization replaced runtime dependency: ' + name);
                }
            }
            document.getElementById('result').textContent = 'passed';
        } catch (error) {
            document.getElementById('result').textContent = error.stack || String(error);
        }
    }
});
</script>""",
            encoding="utf-8",
        )
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--virtual-time-budget=1000",
             "--user-data-dir=" + str(directory / "profile"), "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True,
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            raise AssertionError("Vite runtime bootstrap\n" + completed.stdout + "\n" + completed.stderr)


def run_vite_runtime(browser, prefix):
    public = ROOT / "public"
    manifest = json.loads((public / "build/entrypoints.json").read_text(encoding="utf-8"))
    assert set(manifest["entryPoints"]) == {"registration", "runtime-full", "ui"}, manifest
    entry = manifest["entryPoints"]["runtime-full"]
    assert entry["js"] and not entry["css"], entry
    tags = "".join(
        f'<script type="module" src="{prefix}/{path.lstrip("/")}"></script>'
        for path in entry["js"]
    )
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        mount = directory / prefix.lstrip("/")
        mount.mkdir(exist_ok=True)
        (mount / "build").symlink_to(public / "build", target_is_directory=True)
        (mount / "fragment.html").write_text(
            '<div><p id="replacement">Loaded with native Vite runtime</p></div>',
            encoding="utf-8",
        )
        (mount / "runtime.html").write_text(
            '<!doctype html><meta charset="utf-8">'
            + tags
            + '<div hidden data-runalyze-options data-shared-view="true" '
            + 'data-texts="{&quot;loadError&quot;:&quot;Fehler &amp;lt;1&amp;gt;&quot;}" '
            + 'data-carto-api-key="a&amp;b"></div>'
            + '<div id="target">Initial content</div>'
            + (r"""
<script>""" + DOM_HELPERS + r"""
const report = result => fetch('/result', {method: 'POST', body: JSON.stringify(result)});
const equal = (actual, expected, message) => {
    if (actual !== expected) throw new Error(message + ': ' + JSON.stringify({actual, expected}));
};
let reported = false;
const finish = result => {
    if (!reported) {
        reported = true;
        return report(result);
    }
};
window.addEventListener('error', event => finish({error: event.message || 'Script load failed'}));
window.addEventListener('unhandledrejection', event => finish({error: String(event.reason)}));
document.addEventListener('DOMContentLoaded', async () => {
    try {
        if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
        const runtime = window.Runalyze;
        equal(runtime.isReady(), false, 'No automatic bootstrap on unmarked page');
        for (const name of ['Common', 'Formatter', 'Options', 'Config', 'ActivityForm', 'Panels', 'DataBrowser', 'Statistics', 'Training', 'Feature']) {
            equal(typeof runtime[name], 'undefined', 'Retired adapter ' + name);
        }
        equal(typeof runtime.Overlay, 'undefined', 'Retired overlay runtime');

        equal(typeof window.Pace, 'undefined', 'Retired Pace library is absent');
        equal(typeof customElements.get('relative-time'), 'undefined', 'Retired relative-time element is absent');
        const time = document.createElement('time');
        time.dateTime = '2023-11-14T17:13:20-05:00';
        time.textContent = 'Nov 14, 2023, 5:13 PM';
        document.body.append(time);

        equal(typeof window.Geohash, 'undefined', 'Retired Geohash library is absent');
        equal(typeof window.ifvisible, 'undefined', 'Retired visibility library is absent');

        let initCount = 0;
        let loadCount = 0;
        runtime.addInitHook('fixture-init', () => initCount++);
        runtime.addLoadHook('fixture-load', () => loadCount++);
        runtime.init();
        equal(runtime.isReady(), true, 'Runtime initialized');
        equal(initCount, 1, 'Initial hook count');
        equal(loadCount, 1, 'Initial load hook count');
        const link = document.createElement('a');
        link.className = 'ajax';
        link.setAttribute('href', 'fragment.html #replacement');
        link.dataset.target = 'target';
        document.body.append(link);
        link.click();
        for (let attempt = 0; !document.querySelector('#target #replacement') && attempt < 100; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 25));
        }
        equal(selectElements('#target #replacement').map(element => element.textContent).join(''), 'Loaded with native Vite runtime', 'AJAX content');
        equal(selectElements('#target').some(element => element.classList.contains('loading')), false, 'Loading state cleared');
        equal(initCount, 1, 'AJAX does not repeat init hooks');
        equal(loadCount, 2, 'AJAX runs load hooks');
        equal(time.dateTime, '2023-11-14T17:13:20-05:00', 'Native notification timestamp retains its date');
        equal(time.textContent, 'Nov 14, 2023, 5:13 PM', 'Native timestamp needs no script');
        equal(window.Runalyze, runtime, 'Runtime identity after AJAX');
        equal(typeof window.jQuery, 'undefined', 'Retired jQuery stays absent');
        equal(typeof window.$, 'undefined', 'Retired alias stays absent');
        equal(typeof window.Geohash, 'undefined', 'Retired Geohash library is absent after AJAX');
        equal(typeof window.ifvisible, 'undefined', 'Visibility library is absent after AJAX');
        equal(typeof window.L, 'undefined', 'Map library was not requested without a map');
        equal(typeof runtime.ActivityForm, 'undefined', 'Editor was not requested without a form');
        const mapProbe = document.createElement('div');
        mapProbe.hidden = true;
        mapProbe.dataset.runalyzeMap = '{}';
        document.body.append(mapProbe);
        runtime.reinit();
        for (let attempt = 0; !window.Runalyze.Maps?.Routes && attempt < 100; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 25));
        }
        equal(window.Runalyze.Maps.leaflet.version, '1.9.4', 'Leaflet version');
        equal(typeof window.Runalyze.Maps.Routes.addRoute, 'function', 'Route API');
        equal(typeof window.Runalyze.Maps.getNewLayers, 'function', 'Layer API');
        mapProbe.remove();
        runtime.reinit();
        await finish({passed: true});
    } catch (error) {
        await finish({error: error.stack || String(error)});
    }
});
</script>"""),
            encoding="utf-8",
        )
        (directory / "index.html").write_text(
            '<!doctype html><meta charset="utf-8">'
            + f'<iframe src="{prefix}/runtime.html"></iframe>',
            encoding="utf-8",
        )
        _, responses = run_browser_fixture(browser, directory, f"Vite runtime {prefix or '/'}")

    assert (f"{prefix}/fragment.html", 200) in responses, responses
    assert all((f"{prefix}/{path.lstrip('/')}", 200) in responses for path in entry["js"]), responses
    assert not any("scripts.min.js" in path for path, _ in responses), responses


def run_admin_menu(browser):
    public = ROOT / "public"
    manifest = json.loads((public / "build/entrypoints.json").read_text(encoding="utf-8"))
    entries = manifest["entryPoints"]
    assets = "".join(f'<link rel="stylesheet" href="/runalyze/{path.lstrip("/")}">' for path in entries["ui"]["css"])
    assets += "".join(f'<script type="module" src="/runalyze/{path.lstrip("/")}"></script>' for path in entries["runtime-full"]["js"])
    shell = (
        '<!doctype html><meta charset="utf-8"><base href="/runalyze/">'
        + assets
        + '<div hidden data-runalyze-bootstrap data-runalyze-options data-shared-view="false"></div>'
        + '<div id="headline"><a class="window" data-size="small" href="account-settings.html?tab=account">Account settings</a></div>'
    )
    checks = """
<script>
async function until(check) {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (check()) return;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('Timed out on ' + location.pathname + ' waiting for ' + check);
}
const report = result => fetch('/result', {method: 'POST', body: JSON.stringify(result)});
document.addEventListener('DOMContentLoaded', async () => {
    try {
        await until(() => window.Runalyze?.isReady());
        const headline = document.getElementById('headline');
        if (location.pathname.endsWith('/admin.html')) {
            if (headline.closest('#ajax') || document.body.classList.contains('overlay')) {
                throw new Error('The admin page started inside a dialog');
            }
            headline.querySelector('a').click();
            return;
        }

        if (!location.pathname.endsWith('/account-settings.html') ||
            new URLSearchParams(location.search).get('tab') !== 'account' ||
            !document.querySelector('#main #account-settings') ||
            document.body.classList.contains('overlay') ||
            !performance.getEntriesByType('navigation')[0]?.name.endsWith('/account-settings.html?tab=account')) {
            throw new Error('Account settings did not open as an ordinary page');
        }
        await report({passed: true});
    } catch (error) {
        await report({error: error.stack || String(error)});
    }
});
</script>
"""
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        mount = directory / "runalyze"
        mount.mkdir()
        (mount / "build").symlink_to(public / "build", target_is_directory=True)
        (directory / "index.html").write_text('<meta http-equiv="refresh" content="0;url=/runalyze/admin.html">', encoding="utf-8")
        (mount / "admin.html").write_text(
            shell + '<main data-runalyze-dashboard-url="/runalyze/dashboard.html">Administration</main>' + checks,
            encoding="utf-8",
        )
        (mount / "dashboard.html").write_text(
            shell + '<div id="container"><div id="statistics-inner">Statistics plugin</div>'
            '<div id="panels"><div class="panel">Dashboard panel</div></div></div>' + checks,
            encoding="utf-8",
        )
        (mount / "account-settings.html").write_text(
            shell + '<div id="container"><div id="main"><div id="account-settings">Account settings</div></div></div>' + checks,
            encoding="utf-8",
        )
        _, responses = run_browser_fixture(browser, directory, "Admin menu")

    assert responses.count(("/runalyze/account-settings.html", 200)) == 1, responses
    assert ("/runalyze/dashboard.html", 200) not in responses, responses


if __name__ == "__main__":
    for prefix in ("", "/runalyze"):
        run_vite_runtime(sys.argv[1], prefix)
    run(sys.argv[1])
    run(sys.argv[1], visibility=True)
    run(sys.argv[1], response_commands=True)
    run_bootstrap(sys.argv[1], standalone=False)
    run_bootstrap(sys.argv[1], standalone=True)
    run_admin_menu(sys.argv[1])
    print("Dashboard, admin menu, response commands and native fragment visibility passed with the Vite runtime.")
