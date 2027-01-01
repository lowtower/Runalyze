"""Characterize dashboard compatibility APIs and the AJAX load lifecycle in Chromium."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

from stylesheet_browser_fixture import run_browser_fixture, run_dom_result_fixture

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

FETCH_FIXTURE = """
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

CHECKS = """
(async () => {
const fixtureFetch = window.fetch;
try {
    const $ = window.jQuery;
    $.fx.off = true;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const loads = [];
    const writes = [];
    const originalLoadDiv = $.fn.loadDiv;
    $.fn.loadDiv = function (url, data, settings) {
        loads.push({target: this.attr('id'), url, data});
        settings?.success?.();
        return this;
    };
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
        [Runalyze.DataBrowser, 'reload', 'data-browser'],
        [Runalyze.Training, 'reload', 'training'],
        [Runalyze, 'reloadDataBrowserAndTraining', 'combined'],
        [Runalyze, 'reloadAllPlugins', 'plugins'],
        [Runalyze, 'reloadContent', 'content'],
        [Runalyze, 'reloadPage', 'page'],
        [Runalyze.Overlay, 'close', 'close']
    ].map(([owner, method, label]) => {
        const original = owner[method];
        owner[method] = (...args) => commands.push([label, ...args]);
        return [owner, method, original];
    });
    try {
        $('#ajax').append(
            '<template data-runalyze-command="reload-data-browser"></template>' +
            '<template data-runalyze-command="reload-training"></template>' +
            '<template data-runalyze-command="reload-data-browser-and-training"></template>' +
            '<template data-runalyze-command="reload-plugins"></template>' +
            '<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="42"></template>' +
            '<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="invalid"></template>' +
            '<template data-runalyze-command="close-overlay"></template>' +
            '<template data-runalyze-command="reload-content"></template>' +
            '<template data-runalyze-command="reload-page"></template>' +
            '<template data-runalyze-command="unknown"></template>'
        );
        Runalyze.reinit();
        Runalyze.reinit();
        equal(JSON.stringify(commands), JSON.stringify([
            ['data-browser'], ['training'], ['combined'], ['plugins'], ['plugins', 42],
            ['close'], ['content'], ['page']
        ]));
        equal($('template[data-runalyze-command]').length, 0);
        const record = Runalyze.reloadContent;
        Runalyze.reloadContent = () => {
            record();
            Runalyze.reinit();
        };
        $('#ajax').append('<template data-runalyze-command="reload-content"></template>');
        Runalyze.reinit();
        equal(commands.filter(entry => entry[0] === 'content').length, 2);
    } finally {
        for (const [owner, method, original] of originals) {
            owner[method] = original;
        }
    }

    equal(typeof window.L, 'undefined');
    const mapProbe = $('<div hidden data-runalyze-map="{}"></div>').appendTo('#container');
    Runalyze.reinit();
    for (let attempt = 0; !window.Runalyze.Maps?.Routes && attempt < 100; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    mapProbe.remove();
    equal(window.Runalyze.Maps.leaflet.version, '1.9.4');
    const leaflet = window.Runalyze.Maps;
    const L = leaflet.leaflet;
    equal(window.L, undefined);
    equal(window.RunalyzeLeaflet, undefined);
    const originalLayers = leaflet.getNewLayers;
    const originalSetLeafletLayer = Runalyze.Config.setLeafletLayer;
    const layerWrites = [];
    let layers;
    leaflet.getNewLayers = () => {
        layers = {OpenStreetMap: L.layerGroup(), Alternative: L.layerGroup()};
        return layers;
    };
    Runalyze.Config.setLeafletLayer = layer => layerWrites.push(layer);
    const firstMap = $('<div id="fixture-map-first" style="width:300px;height:180px"></div>').appendTo('#container');
    const secondMap = $('<div id="fixture-map-second" style="width:300px;height:180px"></div>').appendTo('#container');
    try {
        equal(leaflet.setDefaultLayer('Alternative'), leaflet);
        equal(leaflet.init('fixture-map-first', {scrollWheelZoom: true}), leaflet);
        const first = leaflet.map();
        first.setView([50, 8], 13);
        equal(leaflet.id(), 'fixture-map-first');
        equal(first.hasLayer(layers.Alternative), true);
        equal(first.scrollWheelZoom.enabled(), true);
        equal(firstMap.find('.leaflet-control-zoom-full').length, 1);
        const fullscreen = firstMap[0].querySelector('button.leaflet-control-zoom-full');
        equal(fullscreen.type, 'button');
        equal(fullscreen.getAttribute('aria-pressed'), 'false');
        equal(firstMap.find('.leaflet-control-zoom-full').attr('title'), 'Fullscreen');
        fullscreen.click();
        equal(firstMap.hasClass('fullscreen'), true);
        equal(fullscreen.getAttribute('aria-pressed'), 'true');
        equal(first.getSize().x, firstMap[0].clientWidth);
        equal(first.getSize().y, firstMap[0].clientHeight);
        equal(secondMap.hasClass('fullscreen'), false);
        fullscreen.click();
        equal(firstMap.hasClass('fullscreen'), false);
        equal(fullscreen.getAttribute('aria-pressed'), 'false');
        equal(first.getSize().x, firstMap[0].clientWidth);
        equal(first.getSize().y, firstMap[0].clientHeight);
        equal(first.scrollWheelZoom.enabled(), true);
        first.fire('baselayerchange', {name: 'Alternative'});
        equal(layerWrites.length, 0);
        first.fire('baselayerchange', {name: 'OpenStreetMap'});
        equal(layerWrites.join(','), 'OpenStreetMap');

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
        equal(firstMap.find('.leaflet-control-zoom-full').length, 0);
        equal(secondMap.find('.leaflet-control-zoom-full').length, 1);
        equal(second.scrollWheelZoom.enabled(), false);
        leaflet.enterFullscreen();
        equal(second.scrollWheelZoom.enabled(), true);
        leaflet.exitFullscreen();
        equal(second.scrollWheelZoom.enabled(), false);
        leaflet.setDefaultLayer('unknown-layer');
        leaflet.init('fixture-map-second', {scrollWheelZoom: false});
        leaflet.map().setView([50, 8], 13);
        equal(leaflet.map().hasLayer(layers.OpenStreetMap), true);
        equal(secondMap.find('.leaflet-control-zoom-full').length, 1);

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
        firstMap.attr('data-runalyze-map', JSON.stringify(configuration));
        Runalyze.reinit();
        const declarative = leaflet.map();
        equal(declarative.getContainer(), firstMap[0]);
        equal(declarative.hasLayer(layers.Alternative), true);
        equal(declarative.scrollWheelZoom.enabled(), true);
        equal(leaflet.Routes.routeid, 0);
        leaflet.Routes.movePosMarker(0.5);
        Runalyze.reinit();
        equal(leaflet.map(), declarative);
        const replacement = firstMap.clone().empty().removeAttr('tabindex');
        firstMap.replaceWith(replacement);
        try {
            Runalyze.reinit();
            equal(leaflet.map().getContainer(), replacement[0]);
            equal(leaflet.map() === declarative, false);
            equal(leaflet.Routes.routeid, 0);
            equal(replacement.find('.leaflet-control-zoom-full').length, 1);
        } finally {
            replacement.remove();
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
        secondMap.attr('data-runalyze-map', JSON.stringify(networkConfiguration));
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
        Runalyze.Config.setLeafletLayer = originalSetLeafletLayer;
        leaflet.setDefaultLayer('OpenStreetMap');
        firstMap.remove();
        secondMap.remove();
    }

    const overlay = Runalyze.Overlay;
    equal(overlay.init(), overlay);
    equal(overlay.init(), overlay);
    equal($('#ajax-outer').length, 1);
    equal($('#overlay').length, 1);
    equal(overlay.container()[0], $('#ajax')[0]);
    $('#ajax, #overlay').hide();

    const originalClose = overlay.close;
    let closeCalls = 0;
    overlay.close = () => { closeCalls++; originalClose(); };
    $(document).trigger($.Event('keyup', {key: 'Enter', keyCode: 13}));
    equal(closeCalls, 0);
    $(document).trigger($.Event('keyup', {key: 'Escape', keyCode: 27}));
    equal(closeCalls, 1);

    const windowLink = $('<a class="window" href="#fixture-window">Open</a>').appendTo('#container');
    Runalyze.reinit();
    Runalyze.reinit();
    const beforeWindow = loads.length;
    windowLink[0].click();
    equal(window.location.hash, '#fixture-window');
    equal(loads.length, beforeWindow);
    equal(typeof overlay.toggleFullscreen, 'undefined');
    equal(typeof overlay.setBigSize, 'undefined');

    overlay.load('/fixture/window', {size: 'small'});
    equal(loads.length, beforeWindow + 1);
    equal(loads.at(-1).target, 'ajax');
    equal(loads.at(-1).url, '/fixture/window');
    equal(overlay.container().hasClass('small-window'), true);
    equal($('body').hasClass('overlay'), true);

    overlay.container().html('<div class="glossary"><a href="#fixture-glossary">Glossary</a><a class="external" href="#external">External</a></div>');
    Runalyze.reinit();
    const beforeGlossary = loads.length;
    $('#ajax .glossary a:not(.external)')[0].click();
    equal(window.location.hash, '#fixture-glossary');
    equal(loads.length, beforeGlossary);
    history.replaceState(null, '', location.pathname + location.search);
    overlay.addCloseButton();
    overlay.addCloseButton();
    equal($('#ajax #close').length, 1);
    equal($('#ajax #close').attr('onclick'), undefined);
    $('<div id="ajax-navigation"></div>').appendTo('#ajax-outer');
    $('#ajax').trigger('click');
    equal(closeCalls, 1);
    $('#close').trigger('click');
    equal(closeCalls, 2);
    equal($('#ajax-navigation').length, 0);
    equal($('#ajax').is(':visible'), false);
    equal($('body').hasClass('overlay'), false);
    equal(overlay.container().hasClass('big-window'), false);

    overlay.load('/fixture/reopen', {size: 'small'});
    $('#ajax-outer').trigger('click');
    equal(closeCalls, 3);
    equal($('#ajax').is(':visible'), false);
    overlay.close = originalClose;
    overlay.container().empty();

    const refreshMarker = '<template data-runalyze-command="refresh-activity-overlay" ' +
        'data-runalyze-edit-url="/fixture/edit/42" data-runalyze-elevation-url="/fixture/elevation/42"></template>';
    const editContent = '<form id="activity"><div id="gps-results">Elevation</div></form>';
    const elevationContent = '<div id="gps-results">Elevation</div>';
    const savedFetch = window.fetch;
    const savedLoadDiv = $.fn.loadDiv;
    const refreshRequests = [];
    captureFragmentRequests(refreshRequests);
    $.fn.loadDiv = originalLoadDiv;
    try {
        overlay.load('/fixture/edit/42', {latestOnly: true});
        await refreshRequests.at(-1).resolve(editContent);
        $('#gps-results').loadDiv('/fixture/correction');
        await refreshRequests.at(-1).resolve(refreshMarker);
        equal(refreshRequests.at(-1).url, '/fixture/edit/42');
        const refreshEdit = refreshRequests.at(-1);
        const afterEdit = refreshRequests.length;
        Runalyze.reinit();
        equal(refreshRequests.length, afterEdit);
        await refreshEdit.resolve(editContent);

        overlay.load('/fixture/elevation/42', {latestOnly: true});
        await refreshRequests.at(-1).resolve(elevationContent);
        $('#gps-results').loadDiv('/fixture/correction');
        await refreshRequests.at(-1).resolve(refreshMarker);
        equal(refreshRequests.at(-1).url, '/fixture/elevation/42');
        await refreshRequests.at(-1).resolve(elevationContent);

        $('#gps-results').loadDiv('/fixture/correction');
        const closedCorrection = refreshRequests.at(-1);
        overlay.close();
        const afterClose = refreshRequests.length;
        await closedCorrection.resolve(refreshMarker);
        equal(refreshRequests.length, afterClose);
        equal($('#ajax').is(':visible'), false);

        overlay.load('/fixture/edit/42', {latestOnly: true});
        await refreshRequests.at(-1).resolve(editContent);
        $('#gps-results').loadDiv('/fixture/correction');
        const switchedCorrection = refreshRequests.at(-1);
        overlay.load('/fixture/other', {latestOnly: true});
        const other = refreshRequests.at(-1);
        const afterSwitch = refreshRequests.length;
        await switchedCorrection.resolve(refreshMarker);
        equal(refreshRequests.length, afterSwitch);
        await other.resolve('<p>Other window</p>');
        equal($('#ajax').text(), 'Other window');

        overlay.load('/fixture/edit/42', {latestOnly: true});
        await refreshRequests.at(-1).resolve(editContent);
        $('#gps-results').loadDiv('/fixture/correction');
        const detachedCorrection = refreshRequests.at(-1);
        overlay.load('/fixture/other', {latestOnly: true});
        await refreshRequests.at(-1).resolve('<p>Replacement window</p>');
        const afterReplacement = refreshRequests.length;
        await detachedCorrection.resolve(refreshMarker);
        equal(refreshRequests.length, afterReplacement);
        equal($('#ajax').text(), 'Replacement window');

        const outside = $('<div id="gps-results">').appendTo('#container').append(refreshMarker);
        Runalyze.reinit();
        equal(refreshRequests.length, afterReplacement);
        equal(outside.find('template').length, 0);
        outside.remove();
    } finally {
        overlay.close();
        window.fetch = savedFetch;
        $.fn.loadDiv = savedLoadDiv;
        overlay.container().empty();
    }
    windowLink.remove();
    const nativeRequests = [];
    captureFragmentRequests(nativeRequests);
    const assertNative = async (target, url) => {
        equal(nativeRequests.at(-1).url, url);
        equal(nativeRequests.at(-1).options.method, 'GET');
        equal(document.getElementById(target).classList.contains(Runalyze.Options.loadingClass()), true);
        await nativeRequests.at(-1).resolve(null, 204);
        equal(document.getElementById(target).classList.contains(Runalyze.Options.loadingClass()), false);
    };

    const { DataBrowser, Panels, Statistics, Training } = Runalyze;
    equal(Runalyze.Options.isSharedView(), false);
    equal(Statistics.currentUrl(), '');
    equal(Statistics.currentId(), '');
    const trainingLink = document.querySelector('a.training');
    const beforeModifiedClick = nativeRequests.length;
    const modifiedClick = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true });
    trainingLink.dispatchEvent(modifiedClick);
    equal(modifiedClick.defaultPrevented, false);
    equal(nativeRequests.length, beforeModifiedClick);
    const beforeLegacy = loads.length;
    trainingLink.click();
    equal(loads.length, beforeLegacy);
    equal(nativeRequests.length, 1);
    await assertNative('statistics-inner', '/activity/42');
    equal(Statistics.showsTraining(), true);
    equal(Statistics.currentId(), '42');
    equal($('#training_42').hasClass('highlight'), true);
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
    $('#training_42').replaceWith($('#training_42').clone().removeClass('highlight'));
    const beforeReplacementLink = nativeRequests.length;
    document.querySelector('#training_42 a.training').click();
    equal(nativeRequests.length, beforeReplacementLink + 1);
    await assertNative('statistics-inner', '/activity/42');
    Runalyze.reinit();
    equal($('#training_42').hasClass('highlight'), true);
    equal(DataBrowser.currentTimes().start, '100');
    equal(DataBrowser.currentTimes().end, '200');
    let refreshes = 0;
    $('#refreshDataBrowser').on('click', event => { event.preventDefault(); refreshes++; });
    DataBrowser.reload();
    equal(refreshes, 1);
    let allowed = false;
    window.confirm = () => allowed;
    Runalyze.Overlay.load = () => { throw new Error('Deleting an activity must not open an overlay'); };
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
    const previousAjax = $.ajax;
    const previousFetch = window.fetch;
    $.ajax = () => { throw new Error('Panel and activity writes must use Fetch'); };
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
    equal(document.querySelector('[data-runalyze-activity-feedback] [role="alert"]').textContent, Runalyze.Options.text('loadError'));
    document.getElementById('privacy').click();
    equal(writes.length, 2);
    equal(writes.at(-1).url, '/subdir/activity/42/privacy');
    equal(writes.at(-1).options.method, 'POST');
    equal(writes.at(-1).options.body.get('_token'), 'privacy-token');
    equal($('#data-browser-inner').hasClass('loading'), true);
    equal(refreshes, 1);
    await writes.at(-1).resolve();
    equal(refreshes, 2);
    $('#privacy').replaceWith('<span id="privacy" class="link" data-action="privacy" data-activityid="43">Privacy</span>');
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
    equal($('#data-browser-inner').hasClass('loading'), false);
    document.getElementById('privacy').click();
    await writes.at(-1).rejectNetwork();
    equal(refreshes, 3);
    equal($('#data-browser-inner').hasClass('loading'), false);
    const beforeToolbar = writes.length;
    document.getElementById('toolbar-privacy').click();
    equal(writes.length, beforeToolbar + 1);
    equal(writes.at(-1).url, '/subdir/activity/42/privacy');
    await writes.at(-1).resolve();
    equal(refreshes, 4);
    await assertNative('statistics-inner', '/activity/42');
    const reloadAfterDelete = Runalyze.reloadContent;
    const selectionAfterDelete = [];
    Runalyze.reloadContent = () => selectionAfterDelete.push(Statistics.currentId());

    // Deleting another activity preserves the currently viewed activity.
    document.getElementById('delete').dataset.activityid = '43';
    document.getElementById('delete').click();
    equal(writes.at(-1).url, '/subdir/activity/43/delete');
    await writes.at(-1).resolve(null, 204);
    equal(selectionAfterDelete.join(','), '42');
    equal(document.querySelector('[data-runalyze-activity-feedback] [role="status"]').textContent, Runalyze.Options.text('activityDeleted'));
    document.getElementById('delete').dataset.activityid = '42';

    // Only the deleted selection is cleared when reloading the dashboard.
    document.getElementById('toolbar-delete').click();
    equal(writes.at(-1).url, '/subdir/activity/42/delete');
    await writes.at(-1).rejectNetwork();
    equal(selectionAfterDelete.length, 1);
    equal(Statistics.currentId(), '42');
    document.getElementById('toolbar-delete').click();
    await writes.at(-1).resolve(null, 204);
    equal(selectionAfterDelete.join(','), '42,');
    equal(Statistics.currentId(), '');
    equal($('#training_42').hasClass('highlight'), false);
    const afterDelete = writes.length;
    document.getElementById('toolbar-delete').click();
    document.getElementById('delete').click();
    equal(writes.length, afterDelete);
    Runalyze.reloadContent = reloadAfterDelete;

    let deleted = 0;
    Training.deleteActivity(44, 'Delete?', { success: () => deleted++ });
    equal(writes.at(-1).options.method, 'POST');
    equal(writes.at(-1).options.body.get('_token'), 'delete-token');
    equal(deleted, 0);
    await writes.at(-1).resolve(null, 204);
    equal(deleted, 1);
    const beforeBlockedActivity = writes.length;
    $('meta[name="runalyze-activity-privacy-token"]').removeAttr('content');
    document.getElementById('privacy').click();
    equal(writes.length, beforeBlockedActivity);
    $('meta[name="runalyze-activity-privacy-token"]').attr('content', 'privacy-token');
    Runalyze.Options.setSharedView(true);
    document.getElementById('toolbar-delete').click();
    document.getElementById('toolbar-privacy').click();
    equal(writes.length, beforeBlockedActivity);
    Runalyze.Options.setSharedView(false);
    const panelRequests = [];
    captureWrites(panelRequests);
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    equal(panelRequests.at(-1).url, '/subdir/_internal/plugin/toggle/1');
    equal(panelRequests.at(-1).options.method, 'POST');
    equal(panelRequests.at(-1).options.body.get('_token'), 'panel-token');
    equal($('#panel-1 .panel-content').is(':visible'), true);
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    equal(panelRequests.length, 1);
    await panelRequests.at(-1).rejectHttp();
    equal($('#panel-1 .panel-content').is(':visible'), true);
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    await panelRequests.at(-1).resolve('{}');
    equal($('#panel-1 .panel-content').is(':visible'), false);
    equal($('#panel-1 [data-runalyze-panel-action="toggle"]').attr('aria-expanded'), 'false');
    // Delegated handlers also work after a panel has been replaced without a load hook.
    $('#panel-1').replaceWith($('#panel-1').clone());
    $('#panel-1 .panel-content').append('<div class="panel-content">Nested content</div>');
    document.querySelector('#panel-1 [data-runalyze-panel-action="toggle"]').click();
    equal(panelRequests.length, 3);
    await panelRequests.at(-1).resolve('{}');
    equal($('#panel-1 > .panel-content').is(':visible'), true);
    equal($('#panel-1 > .panel-content > .panel-content').is(':visible'), true);
    document.querySelector('#panel-1 [data-runalyze-panel-action="move-down"]').click();
    equal(panelRequests.at(-1).url, '/subdir/_internal/plugin/move/1/down');
    equal($('#panels .panel').first().attr('id'), 'panel-1');
    await panelRequests.at(-1).rejectNetwork();
    equal($('#panels .panel').first().attr('id'), 'panel-1');
    document.querySelector('#panel-1 [data-runalyze-panel-action="move-down"]').click();
    await panelRequests.at(-1).resolve('{}');
    equal($('#panels .panel').first().attr('id'), 'panel-2');
    equal(document.activeElement, $('#panel-1 [data-runalyze-menu] > summary')[0]);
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
    $('meta[name="runalyze-panel-write-token"]').removeAttr('content');
    document.querySelector('#panel-2 [data-runalyze-panel-action="move-up"]').click();
    equal(panelRequests.length, beforeBlocked);
    $('meta[name="runalyze-panel-write-token"]').attr('content', 'panel-token');
    Runalyze.Options.setSharedView(true);
    document.querySelectorAll('#panel-2 [data-runalyze-panel-action="move-up"], #panel-1 [data-runalyze-panel-action="toggle"]').forEach(button => button.click());
    equal(panelRequests.length, beforeBlocked);
    Runalyze.Options.setSharedView(false);
    window.fetch = previousFetch;
    $.ajax = previousAjax;
    Panels.load(1);
    await assertNative('panel-1', '/plugin/1');
    const before = nativeRequests.length;
    Panels.reloadAll('skip');
    equal(nativeRequests.length, before + 1);
    await assertNative('panel-1', '/plugin/1');
    Panels.reloadAll();
    await assertNative('panels', '/_internal/plugin/all-panels');
    Runalyze.reinit();
    Runalyze.reinit();
    const beforePluginReload = nativeRequests.length;
    document.querySelector('#panel-1 [data-runalyze-plugin-reload] i').click();
    equal(nativeRequests.length, beforePluginReload + 1);
    await assertNative('panel-1', '/plugin/1');
    const replacementReload = $('<span data-runalyze-plugin-reload="1">Reload</span>');
    $('#panel-1 [data-runalyze-plugin-reload]').replaceWith(replacementReload);
    replacementReload[0].click();
    equal(nativeRequests.length, beforePluginReload + 2);
    await assertNative('panel-1', '/plugin/1');
    for (const id of ['', '0', '-1', '1.5', 'invalid', '9007199254740992']) {
        replacementReload.attr('data-runalyze-plugin-reload', id)[0].click();
    }
    equal(nativeRequests.length, beforePluginReload + 2);
    Panels.load(1);
    const stalePanel = nativeRequests.at(-1);
    Panels.load(1);
    await nativeRequests.at(-1).resolve('<p>Current panel</p>');
    await stalePanel.rejectHttp(503, 'Obsolete panel error');
    equal($('#panel-1').text(), 'Current panel');
    equal($('#panel-1').hasClass(Runalyze.Options.loadingClass()), false);
    Panels.load(1);
    const detachedPanel = nativeRequests.at(-1);
    const oldPanel = document.getElementById('panel-1');
    Panels.reloadAll();
    await nativeRequests.at(-1).resolve('<div id="panel-1" class="panel">Replacement panel</div>');
    equal(oldPanel.isConnected, false);
    await detachedPanel.resolve('<p>Detached response</p>');
    equal($('#panel-1').text(), 'Replacement panel');
    equal(oldPanel.textContent, 'Current panel');
    $('#statistics-inner').replaceWith('<div id="statistics-inner"></div>');
    Runalyze.reinit();
    Runalyze.reinit();
    equal(Runalyze.Statistics, Statistics);
    Statistics.load('activity/42?tab=details');
    equal(Statistics.currentId(), '42');
    await assertNative('statistics-inner', '/activity/42?tab=details');
    Statistics.reload();
    await assertNative('statistics-inner', '/activity/42?tab=details');
    $.fn.loadDiv = originalLoadDiv;
    const statisticsTarget = $('#statistics-inner');
    Statistics.load('activity/41');
    const obsoleteNative = nativeRequests.at(-1);
    statisticsTarget.loadDiv('activity/42', null, {latestOnly: true});
    await nativeRequests.at(-1).resolve('<p>Latest legacy fragment</p>');
    await obsoleteNative.resolve('<p>Obsolete native fragment</p>');
    equal(statisticsTarget.text(), 'Latest legacy fragment');
    statisticsTarget.loadDiv('activity/41', null, {latestOnly: true});
    const obsoleteLegacy = nativeRequests.at(-1);
    Statistics.load('activity/42');
    await nativeRequests.at(-1).resolve('<p>Latest native fragment</p>');
    await obsoleteLegacy.rejectHttp(500, 'Obsolete error');
    equal(statisticsTarget.text(), 'Latest native fragment');
    Statistics.load('activity/42');
    const invalidatedNative = nativeRequests.at(-1);
    statisticsTarget.invalidateLoadDiv();
    await invalidatedNative.resolve('<p>Invalidated native fragment</p>');
    equal(statisticsTarget.text(), 'Latest native fragment');
    equal(statisticsTarget.hasClass(Runalyze.Options.loadingClass()), false);
    $.fn.loadDiv = savedLoadDiv;
    let overlayCloses = 0;
    Runalyze.Overlay.close = () => { overlayCloses++; };
    $('#statistics-inner').append('<div id="shared-row"><a id="shared-training" class="training" rel="43" href="shared/43" data-runalyze-training-url="shared/43">Shared run</a><a id="close-overlay-training" class="training" rel="42" data-runalyze-close-overlay>Run</a></div>');
    Runalyze.reinit();
    Runalyze.reinit();
    const beforeNewTab = nativeRequests.length;
    $('#shared-row').trigger('click');
    equal(nativeRequests.length, beforeNewTab);
    document.getElementById('shared-training').click();
    await assertNative('statistics-inner', '/shared/43');
    document.getElementById('close-overlay-training').click();
    await assertNative('statistics-inner', '/activity/42');
    equal(overlayCloses, 1);
    const reloadDashboard = Runalyze.reloadContent;
    $('#statistics-inner, #refreshDataBrowser').remove();
    Statistics.resetUrl();
    Statistics.init();
    const beforeMissing = nativeRequests.length;
    Statistics.reload();
    Statistics.load(undefined);
    equal(nativeRequests.length, beforeMissing);
    equal(Statistics.showsTraining(), false);
    equal(Statistics.currentId(), '');
    equal(Training.isUrl(undefined), false);
    equal(DataBrowser.currentTimes().start, undefined);
    equal(DataBrowser.currentTimes().end, undefined);

    Runalyze.reloadContent = reloadDashboard;
    const originalInit = Runalyze.init;
    const originalFetch = fixtureFetch;
    const dashboardRequests = [];
    let dashboardInits = 0;
    Runalyze.init = () => {
        dashboardInits++;
        equal($('#reloaded-fragment').length, 1);
    };
    captureFragmentRequests(dashboardRequests);
    $('#container').append('<a id="refreshDataBrowser" href="?start=100&end=200">Refresh</a>');
    $('#container').append('<div id="statistics-inner"></div>');
    Statistics.load('activity/42');
    await dashboardRequests.at(-1).resolve(null, 204);
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).url, '/dashboard?id=42&start=100&end=200');
    equal($('#container').hasClass(Runalyze.Options.loadingClass()), true);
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
    equal($('#container script').length, 0);
    equal($('#reloaded-fragment').text(), 'Loaded');
    equal($('#outside-fragment').length, 0);
    equal($('#container').hasClass(Runalyze.Options.loadingClass()), false);

    Runalyze.reloadContent();
    const staleDashboard = dashboardRequests.at(-1);
    Statistics.resetUrl();
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).url, '/dashboard?start=100&end=200');
    document.getElementById('container').dataset.runalyzeContentUrl = '/activities';
    $('#refreshDataBrowser').attr('href', '/activities/list?page=3');
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).url, '/activities?page=3');
    delete document.getElementById('container').dataset.runalyzeContentUrl;
    $('#refreshDataBrowser').attr('href', 'databrowser?start=100&end=200');
    await dashboardRequests.at(-1).rejectHttp(503, '<b>Unavailable</b>');
    equal($('#container .error').text(), 'There was an error: 503 <b>Unavailable</b>');
    equal($('#container .error b').length, 0);
    equal($('#container').hasClass(Runalyze.Options.loadingClass()), false);
    await staleDashboard.resolve('<div id="container"><p>Stale dashboard</p></div>');
    equal($('#container .error').length, 1);
    equal(dashboardInits, 1);

    Runalyze.reloadContent();
    const detachedDashboard = dashboardRequests.at(-1);
    $('#container').remove();
    await detachedDashboard.resolve('<div id="container"><p>Detached dashboard</p></div>');
    equal(dashboardInits, 1);
    const beforeMissingDashboard = dashboardRequests.length;
    Runalyze.reloadContent();
    equal(dashboardRequests.length, beforeMissingDashboard);
    Runalyze.init = originalInit;

    $.fn.loadDiv = originalLoadDiv;
    const target = $('<div id="transport-fixture">').appendTo('body');
    const transportCalls = [];
    const originalReinit = Runalyze.reinit;
    Runalyze.reinit = () => transportCalls.push('reinit:' + target.text());
    const success = () => transportCalls.push('complete:' + target.text());
    const requestCount = dashboardRequests.length;
    equal(target.loadDiv('#'), target);
    equal(dashboardRequests.length, requestCount);

    equal(target.loadDiv('/fixture/post', {value: '1'}, {success}), target);
    equal(dashboardRequests.at(-1).options.method, 'POST');
    equal(dashboardRequests.at(-1).options.body.get('value'), '1');
    window.transportScriptExecuted = false;
    const responseScript = '<script>window.transportScriptExecuted = true;<' + '/script>';
    await dashboardRequests.at(-1).resolve('<p>POST' + responseScript + '</p>');
    equal(transportCalls.join(','), 'reinit:POST,complete:POST');
    equal(target.find('script').length, 0);
    equal(window.transportScriptExecuted, false);
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);

    target.loadDiv('/fixture/get .selected', 'value=2', {success});
    equal(dashboardRequests.at(-1).options.method, 'GET');
    equal(dashboardRequests.at(-1).url, '/fixture/get?value=2');
    equal(dashboardRequests.at(-1).options.body, undefined);
    const fragment = '<p class="selected">Fragment</p><p>Ignore</p>' + responseScript;
    await dashboardRequests.at(-1).resolve(fragment);
    equal(target.text(), 'Fragment');
    equal(window.transportScriptExecuted, false);

    const formData = [{name: 'value', value: '3'}, {name: 'value', value: '4'}];
    target.loadDiv('/fixture/form', formData, {success});
    equal(dashboardRequests.at(-1).options.method, 'POST');
    equal(dashboardRequests.at(-1).options.body.toString(), 'value=3&value=4');
    await dashboardRequests.at(-1).resolve('<p>Form' + responseScript + '</p>');
    equal(target.text(), 'Form');
    equal(window.transportScriptExecuted, false);

    target.loadDiv('/fixture/full-get', 'value=5', {success});
    equal(dashboardRequests.at(-1).options.method, 'GET');
    equal(dashboardRequests.at(-1).url, '/fixture/full-get?value=5');
    equal(dashboardRequests.at(-1).options.body, undefined);
    await dashboardRequests.at(-1).resolve('<p>GET' + responseScript + '</p>');
    equal(target.text(), 'GET');
    equal(target.find('script').length, 0);
    equal(window.transportScriptExecuted, false);

    target.loadDiv('/fixture/no-content', null, {success});
    await dashboardRequests.at(-1).resolve(null, 204);
    equal(target.text(), 'GET');

    target.loadDiv('/fixture/unguarded-error', null, {success});
    await dashboardRequests.at(-1).rejectHttp(502, '<b>Bad Gateway</b>');
    equal(target.find('.error').text(), 'There was an error: 502 <b>Bad Gateway</b>');
    equal(target.find('b').length, 0);
    equal(transportCalls.at(-2), 'reinit:There was an error: 502 <b>Bad Gateway</b>');
    equal(transportCalls.at(-1), 'complete:There was an error: 502 <b>Bad Gateway</b>');
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);

    const multiTarget = $('<div class="transport-multi"></div><div class="transport-multi"></div>').appendTo('body');
    let multiCompletions = 0;
    const beforeMulti = transportCalls.length;
    equal(multiTarget.loadDiv('/fixture/multi', null, {success: () => { multiCompletions++; }}), multiTarget);
    await dashboardRequests.at(-1).resolve('<p>Multiple' + responseScript + '</p>');
    equal(multiTarget.find('p').length, 2);
    equal(multiTarget.find('script').length, 0);
    equal(multiCompletions, 2);
    equal(transportCalls.length, beforeMulti + 2);
    equal(window.transportScriptExecuted, false);
    multiTarget.remove();

    const emptyTarget = $('.transport-missing');
    const beforeEmpty = dashboardRequests.length;
    equal(emptyTarget.loadDiv('/fixture/missing', null, {success}), emptyTarget);
    equal(dashboardRequests.length, beforeEmpty);

    target.loadDiv('/fixture/old', null, {latestOnly: true, success});
    const oldRequest = dashboardRequests.at(-1);
    target.loadDiv('/fixture/new .selected', null, {latestOnly: true, success});
    equal(dashboardRequests.at(-1).url, '/fixture/new');
    equal(dashboardRequests.at(-1).options.method, 'GET');
    await dashboardRequests.at(-1).resolve(fragment);
    const afterLatest = transportCalls.length;
    await oldRequest.resolve('<p>Stale response</p>');
    equal(transportCalls.length, afterLatest);
    equal(target.text(), 'Fragment');
    equal(window.transportScriptExecuted, false);

    target.loadDiv('/fixture/full', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).resolve(
        '<div class="full">Complete' + fragment + '</div>'
    );
    equal(target.find('.full').length, 1);
    equal(target.find('.selected').text(), 'Fragment');
    equal(target.text(), 'CompleteFragmentIgnore');
    equal(target.find('script').length, 0);
    equal(window.transportScriptExecuted, false);
    equal(transportCalls.at(-2), 'reinit:CompleteFragmentIgnore');
    equal(transportCalls.at(-1), 'complete:CompleteFragmentIgnore');

    target.loadDiv('/fixture/no-content', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).resolve(null, 204);
    equal(target.text(), 'CompleteFragmentIgnore');
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);

    target.loadDiv('/fixture/error', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).rejectHttp(500, '<b>Failure</b>');
    equal(target.find('.error').text(), 'There was an error: 500 <b>Failure</b>');
    equal(target.find('b').length, 0);
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);
    equal(transportCalls.at(-1), 'complete:There was an error: 500 <b>Failure</b>');

    target.loadDiv('/fixture/network', null, {latestOnly: true, success});
    await dashboardRequests.at(-1).rejectNetwork();
    equal(target.find('.error').text(), 'There was an error: 0 error');
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);
    equal(transportCalls.at(-1), 'complete:There was an error: 0 error');

    target.loadDiv('/fixture/old-error', null, {latestOnly: true, success});
    const oldError = dashboardRequests.at(-1);
    target.loadDiv('/fixture/current', null, {latestOnly: true, success});
    await oldError.rejectHttp(503, 'Stale failure');
    equal(target.hasClass(Runalyze.Options.loadingClass()), true);
    await dashboardRequests.at(-1).resolve('<p>Current</p>');
    equal(target.text(), 'Current');
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);

    target.loadDiv('/fixture/invalidated', null, {latestOnly: true, success});
    equal(target.invalidateLoadDiv(), target);
    const afterInvalidation = transportCalls.length;
    await dashboardRequests.at(-1).resolve('<p>Invalidated</p>');
    equal(transportCalls.length, afterInvalidation);
    equal(target.text(), 'Current');
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);
    target.remove();
    Runalyze.reinit = originalReinit;
    window.fetch = originalFetch;
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    window.fetch = fixtureFetch;
    document.getElementById('result').textContent = error.stack || String(error);
}
})();
"""


ANIMATION_CHECKS = """
(async () => {
    const $ = window.jQuery;
    const result = document.getElementById('result');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    const originalFetch = window.fetch;
    const originalRequestAnimationFrame = window.requestAnimationFrame;
    const marker = '<template data-runalyze-command="refresh-activity-overlay" ' +
        'data-runalyze-edit-url="/fixture/edit/42" data-runalyze-elevation-url="/fixture/elevation/42"></template>';
    const edit = '<form id="activity"><div id="gps-results">Elevation</div></form>';
    const settle = () => new Promise(resolve => $('#ajax, #overlay, #ajax-navigation, #gps-results').promise().done(resolve));
    const visible = () => {
        equal($('#ajax').is(':visible'), true);
        equal($('#overlay').is(':visible'), true);
        equal($('body').hasClass('overlay'), true);
        equal(Number($('#ajax').css('opacity')), 1);
    };
    const closed = () => {
        equal($('#ajax').is(':visible'), false);
        equal($('#overlay').is(':visible'), false);
        equal($('body').hasClass('overlay'), false);
        equal($('#ajax').hasClass('big-window'), false);
        equal($('#ajax').hasClass('small-window'), false);
        equal($('#ajax-navigation').length, 0);
    };
    const resolve = (request, html) => request.resolve(html);
    try {
        Runalyze.init();
        equal($.fx.off === true, false);
        if (Runalyze.Options.fadeSpeed() <= 0) throw new Error('Expected nonzero production fade speed');
        // Headless virtual time advances timers but may not deliver compositor frames.
        // Use jQuery's built-in timer scheduler without disabling animations.
        window.requestAnimationFrame = undefined;
        const overlay = Runalyze.Overlay;
        captureFragmentRequests(requests);

        result.dataset.phase = 'waiting for initial opening animation';
        const openingStarted = performance.now();
        overlay.load('/fixture/edit/42', {size: 'small', latestOnly: true});
        await resolve(requests.at(-1), edit);
        equal($('#ajax').is(':animated'), true);
        await settle();
        if (performance.now() - openingStarted < Runalyze.Options.fadeSpeed() - 20) {
            throw new Error('Opening animation finished before its configured duration');
        }
        visible();
        result.dataset.phase = 'checking close during correction';

        $('#gps-results').loadDiv('/fixture/correction');
        const closingCorrection = requests.at(-1);
        $('<div id="ajax-navigation">Navigation</div>').appendTo('#ajax-outer');
        overlay.close();
        equal($('#ajax').is(':animated'), true);
        equal($('#ajax').is(':visible'), true);
        const afterClose = requests.length;
        await resolve(closingCorrection, marker);
        equal(requests.length, afterClose);
        equal($('#gps-results template').length, 0);
        await settle();
        closed();
        result.dataset.phase = 'checking reopen during close animation';

        overlay.load('/fixture/edit/42', {size: 'small', latestOnly: true});
        await resolve(requests.at(-1), edit);
        await settle();
        $('#gps-results').loadDiv('/fixture/correction');
        const reopeningCorrection = requests.at(-1);
        $('<div id="ajax-navigation">Navigation</div>').appendTo('#ajax-outer');
        overlay.close();
        equal($('#ajax').is(':animated'), true);
        overlay.load('/fixture/other', {size: 'small', latestOnly: true});
        const other = requests.at(-1);
        equal($('#ajax').is(':animated'), true);
        const afterReopen = requests.length;
        await resolve(reopeningCorrection, marker);
        equal(requests.length, afterReopen);
        await resolve(other, '<p id="replacement">Other window</p>');
        await settle();
        visible();
        equal($('#ajax').hasClass('small-window'), true);
        equal($('#ajax').hasClass('big-window'), false);
        equal($('#ajax-navigation').length, 1);
        equal($('#replacement').text(), 'Other window');
        equal($('#ajax').hasClass(Runalyze.Options.loadingClass()), false);
        result.dataset.phase = 'checking detached correction response';

        overlay.load('/fixture/edit/42', {size: 'small', latestOnly: true});
        await resolve(requests.at(-1), edit);
        await settle();
        $('#gps-results').loadDiv('/fixture/correction');
        const detachedCorrection = requests.at(-1);
        overlay.load('/fixture/other', {size: 'small', latestOnly: true});
        await resolve(requests.at(-1), '<p id="replacement">Replacement window</p>');
        const afterReplacement = requests.length;
        await resolve(detachedCorrection, marker);
        equal(requests.length, afterReplacement);
        await settle();
        visible();
        equal($('#replacement').text(), 'Replacement window');
        equal($('#ajax').hasClass('small-window'), true);

        overlay.close();
        equal($('#ajax').is(':animated'), true);
        await settle();
        closed();
        result.textContent = 'passed';
    } catch (error) {
        result.textContent = error.stack || String(error);
    } finally {
        window.fetch = originalFetch;
        window.requestAnimationFrame = originalRequestAnimationFrame;
    }
})();
"""


RESPONSE_CHECKS = """
(async () => {
try {
    const $ = window.jQuery;
    $.fx.off = true;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    const calls = [];
    const originalFetch = window.fetch;
    const originalReload = Runalyze.DataBrowser.reload;
    const originalTrainingReload = Runalyze.Training.reload;
    const marker = '<template data-runalyze-command="reload-data-browser"></template>';
    const excluded = '<template data-runalyze-command="reload-training"></template>';
    const complete = () => calls.push('complete');
    const resolve = (request, html) => request.resolve(html);
    Runalyze.init();
    Runalyze.addInitHook('fixture-response-init', () => calls.push('init'));
    Runalyze.addLoadHook('fixture-response-load', () => calls.push('load'));
    captureFragmentRequests(requests);
    Runalyze.DataBrowser.reload = () => {
        equal(document.querySelectorAll('template[data-runalyze-command="reload-data-browser"]').length, 0);
        calls.push('command');
    };
    Runalyze.Training.reload = () => calls.push('excluded');
    try {
        const target = $('<div id="response-fixture">').appendTo('#container');

        target.loadDiv('/fixture/post', {value: '1'}, {success: complete});
        equal(requests.at(-1).options.method, 'POST');
        await resolve(requests.at(-1), '<p>Saved</p>' + marker);
        equal(target.text(), 'Saved');
        equal(calls.join(','), 'load,command,complete');
        Runalyze.reinit();
        equal(calls.join(','), 'load,command,complete,load');

        calls.length = 0;
        target.loadDiv('/fixture/get .selected', null, {success: complete});
        equal(requests.at(-1).options.method, 'GET');
        await resolve(requests.at(-1), '<section class="selected">Selected' + marker + '</section>' + excluded);
        equal(target.text(), 'Selected');
        equal(calls.join(','), 'load,command,complete');

        calls.length = 0;
        target.loadDiv('/fixture/stale', null, {latestOnly: true, success: complete});
        const stale = requests.at(-1);
        target.loadDiv('/fixture/current .selected', null, {latestOnly: true, success: complete});
        await resolve(stale, marker + excluded);
        equal(calls.length, 0);
        await resolve(requests.at(-1), '<section class="selected">Current' + marker + '</section>' + excluded);
        equal(target.text(), 'Current');
        equal(calls.join(','), 'load,command,complete');

        calls.length = 0;
        target.loadDiv('/fixture/invalidated', null, {latestOnly: true, success: complete});
        target.invalidateLoadDiv();
        await resolve(requests.at(-1), marker + excluded);
        equal(calls.length, 0);
        equal(target.text(), 'Current');

        calls.length = 0;
        const rangeLinks = $('<div class="panel-heading"><a class="ajax" rel="week-link" href="/fixture/week" data-target="data-browser-inner">Week</a><a class="ajax" rel="month-link" href="/fixture/month" target="data-browser-inner">Month</a></div>').prependTo('#data-browser');
        const rangeMarker = range => '<template data-runalyze-command="change-data-browser-range" data-runalyze-range="' + range + '"></template>';
        const beforeRange = requests.length;
        target.loadDiv('/fixture/preferences', {mode: 'month'}, {success: complete});
        await resolve(requests.at(-1), rangeMarker('month') + marker);
        equal(requests.length, beforeRange + 2);
        equal(requests.at(-1).url, '/fixture/month');
        equal(calls.join(','), 'load,command,complete');
        await resolve(requests.at(-1), '<p>Month</p>');
        equal($('#data-browser-inner').text(), 'Month');

        calls.length = 0;
        target.loadDiv('/fixture/preferences', {mode: 'week'}, {success: complete});
        await resolve(requests.at(-1), rangeMarker('week'));
        equal(requests.at(-1).url, '/fixture/week');
        await resolve(requests.at(-1), '<p>Week</p>');
        equal($('#data-browser-inner').text(), 'Week');

        const beforeInvalid = requests.length;
        target.html(rangeMarker('invalid'));
        Runalyze.reinit();
        Runalyze.reinit();
        equal(requests.length, beforeInvalid);
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        rangeLinks.remove();

        calls.length = 0;
        const overlay = Runalyze.Overlay;
        overlay.load('/fixture/settings', {size: 'small', success: complete});
        equal(overlay.container().hasClass('small-window'), true);
        await resolve(requests.at(-1), '<p>Settings</p>' + '<template data-runalyze-command="reset-overlay-classes"></template>');
        equal(overlay.container().hasClass('big-window'), false);
        equal(overlay.container().hasClass('small-window'), false);
        equal(overlay.container().hasClass('fullscreen'), false);
        equal(overlay.container().is(':visible'), true);
        equal($('body').hasClass('overlay'), true);
        equal(calls.join(','), 'load,complete');
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        overlay.close();

        const bigSizeMarker = '<template data-runalyze-command="set-overlay-big-size"></template>';
        overlay.load('/fixture/vo2max-analysis', {size: 'small'});
        await resolve(requests.at(-1), '<div class="panel-content">VO2max' + bigSizeMarker + '</div>');
        equal(overlay.container().hasClass('big-window'), false);
        equal(overlay.container().hasClass('small-window'), true);
        equal(overlay.container().hasClass('fullscreen'), false);
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        $('#statistics-inner').append(bigSizeMarker);
        Runalyze.reinit();
        equal(overlay.container().hasClass('small-window'), true);
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        overlay.close();

        calls.length = 0;
        Runalyze.reloadContent();
        const oldDashboard = requests.at(-1);
        Runalyze.reloadContent();
        await resolve(oldDashboard, '<div id="container">' + marker + excluded + '</div>');
        equal(calls.length, 0);
        await resolve(requests.at(-1), '<div id="container"><p id="reloaded-dashboard">Reloaded</p>' + marker +
            '<script>throw new Error("Dashboard response script executed");<' + '/script></div>' + excluded);
        equal($('#reloaded-dashboard').text(), 'Reloaded');
        equal(calls.join(','), 'init,load,command');
        equal($('#container').hasClass(Runalyze.Options.loadingClass()), false);
        Runalyze.reinit();
        equal(calls.join(','), 'init,load,command,load');
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
    } finally {
        window.fetch = originalFetch;
        Runalyze.DataBrowser.reload = originalReload;
        Runalyze.Training.reload = originalTrainingReload;
    }
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
})();
"""

def run(browser, *, animation=False, response_commands=False):
    entries = json.loads((ROOT / "public/build/entrypoints.json").read_text())["entryPoints"]
    scripts = entries["runtime-full"]["js"]
    assert scripts
    tags = "".join(f'<script type="module" src="/{path.lstrip("/")}"></script>' for path in scripts)
    styles = "".join(f'<link rel="stylesheet" href="/{path.lstrip("/")}">' for path in entries["ui"]["css"]) if animation else ""
    checks = ANIMATION_CHECKS if animation else RESPONSE_CHECKS if response_commands else CHECKS
    label = "Overlay animations" if animation else "Response commands" if response_commands else "Vite dashboard"
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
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
            + """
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
    const $ = window.jQuery;
    const runalyze = window.Runalyze;
    if (window.$ !== $ || $.fn.jquery !== '4.1.0' || $.tablesorter !== undefined || runalyze.Tablesorter !== undefined
        || window.L !== undefined || window.RunalyzeLeaflet !== undefined || runalyze.ActivityForm !== undefined) {
        throw new Error('Unexpected shared vendor runtime or version');
    }

    if (typeof $.metadata !== 'undefined' || typeof $.fn.metadata !== 'undefined') {
        throw new Error('Retired Metadata plugin is still installed');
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

    for (const value of [$.trim, $.isArray, $.isFunction, $.fn.tablesorter, $.fn.tablesorterPager, $.fn.tablesorterAutosort]) {
        if (value !== undefined) throw new Error('Table sorting code loaded on a page without tables');
    }
    const functions = { loadDiv: $.fn.loadDiv };
    for (const [name, value] of Object.entries(functions)) {
        if (typeof value !== 'function') {
            throw new Error('Missing synchronous runtime function: ' + name);
        }
    }

    const modules = Object.fromEntries([
        'Common', 'Formatter', 'Options', 'Config', 'Overlay',
        'Panels', 'DataBrowser', 'Statistics', 'Training',
        'Feature'
    ].map(name => {
        if (!runalyze[name]) throw new Error('Missing runtime module: ' + name);
        return [name, runalyze[name]];
    }));

    return {
        jQuery: $, Runalyze: runalyze, ...functions, ...modules
    };
}

document.addEventListener('DOMContentLoaded', () => {
    const dependencies = runtimeDependencies();
    let inits = 0;
    let loads = 0;
    Runalyze.addInitHook('fixture-bootstrap', () => { inits++; });
    Runalyze.addLoadHook('fixture-bootstrap', () => { loads++; });
    jQuery(checkBootstrap);
    function checkBootstrap() {
        try {
            if (!Runalyze.isReady() || inits !== 1 || loads !== 1 ||
                document.body.classList.contains('overlay') !== standalone ||
                Runalyze.Options.isSharedView() !== standalone ||
                document.querySelectorAll('#ajax-outer').length !== 1 ||
                document.querySelectorAll('#overlay').length !== 1 ||
                (standalone && !document.querySelector('#ajax #standalone-content'))) {
                throw new Error('Declarative bootstrap did not initialize before the ready callback');
            }
            if (touchFeedbackRegistrations !== 1) {
                throw new Error('Expected one capturing touch-feedback listener');
            }
            const touch = new Event('touchstart', {bubbles: true, cancelable: true});
            if (!document.body.dispatchEvent(touch) || touch.defaultPrevented) {
                throw new Error('Touch-feedback listener cancelled the event');
            }
            if (standalone) {
                Runalyze.Overlay.close();
                if (!document.body.classList.contains('overlay') || !document.querySelector('#ajax #standalone-content')) {
                    throw new Error('Standalone overlay must remain open');
                }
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
            + """
<script>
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
        const $ = window.jQuery;
        const runtime = window.Runalyze;
        equal(window.$, $, 'Shared jQuery instance');
        equal($.fn.jquery, '4.1.0', 'jQuery version');
        equal(typeof $.ajax, 'function', 'Full jQuery AJAX distribution');
        equal(typeof $.trim, 'undefined', 'Compatibility trim is deferred');
        equal(typeof $.isArray, 'undefined', 'Compatibility isArray is deferred');
        equal(typeof $.isFunction, 'undefined', 'Compatibility isFunction is deferred');
        equal(runtime.isReady(), false, 'No automatic bootstrap on unmarked page');
        equal(runtime.Options.isSharedView(), true, 'Declarative shared view');
        equal(runtime.Options.cartoAuth(), 'a&b', 'Declarative option decoding');
        equal(runtime.Options.text('loadError'), 'Fehler &lt;1&gt;', 'Declarative text');
        equal(runtime.Options.text('fullscreen'), 'Fullscreen', 'Default text');
        equal(runtime.Common.stringToSeconds('1:02:03'), 3723, 'Common duration');
        equal(runtime.Formatter.formatPace(300, 0, false), '5:00', 'Formatter pace');
        equal(typeof runtime.Config.setLeafletLayer, 'function', 'Configuration API');
        equal(typeof $.fn.loadDiv, 'function', 'AJAX fragment API');

        equal(runtime.Formatter.formatRaceDuration(3723), '1:02:03', 'Runalyze race duration');
        equal(typeof window.Pace, 'undefined', 'Retired Pace library is absent');
        const time = $('<relative-time lang="en" tense="past">Original time</relative-time>').attr(
            'datetime', new Date(Date.now() - 5 * 60000).toISOString()
        ).appendTo(document.body);
        await customElements.whenDefined('relative-time');
        await time[0].updateComplete;
        equal(time[0].shadowRoot.textContent, '5 minutes ago', 'Relative time rendered');
        time.remove();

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

        $.fx.off = true;
        const loadDiv = $.fn.loadDiv;
        const options = runtime.Options;
        const originalAjax = $.ajax;
        $.ajax = () => { throw new Error('Fragment requests must use Fetch'); };
        await new Promise((resolve, reject) => {
            const timeout = setTimeout(() => reject(new Error('Fragment callback timed out')), 5000);
            $('#target').loadDiv('fragment.html #replacement', null, {success: () => {
                clearTimeout(timeout);
                resolve();
            }});
        });
        $.ajax = originalAjax;
        equal($('#target #replacement').text(), 'Loaded with native Vite runtime', 'AJAX content');
        equal($('#target').hasClass('loading'), false, 'Loading state cleared');
        equal(initCount, 1, 'AJAX does not repeat init hooks');
        equal(loadCount, 2, 'AJAX runs load hooks');
        equal(window.Runalyze, runtime, 'Runtime identity after AJAX');
        equal(window.jQuery, $, 'jQuery identity after AJAX');
        equal(runtime.Options, options, 'Options identity after AJAX');
        equal($.fn.loadDiv, loadDiv, 'Transport identity after AJAX');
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
</script>""",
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
    run(sys.argv[1], animation=True)
    run(sys.argv[1], response_commands=True)
    run_bootstrap(sys.argv[1], standalone=False)
    run_bootstrap(sys.argv[1], standalone=True)
    run_admin_menu(sys.argv[1])
    print("Dashboard, admin menu, response commands and overlay animations passed with the Vite runtime.")
