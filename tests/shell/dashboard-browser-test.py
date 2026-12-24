"""Characterize dashboard compatibility APIs and the AJAX load lifecycle in Chromium."""
import json
import subprocess
import sys
import tempfile
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Event, Thread
from time import monotonic

from stylesheet_browser_fixture import run_browser_fixture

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
    <ul id="statistics-nav"><li id="stat-one"><a href="my/plugin/1">One</a></li><li id="stat-two"><a href="my/plugin/2">Two</a></li></ul>
    <div id="statistics"><div id="statistics-inner"><span id="statistics-refresh" data-runalyze-statistics-reload>Refresh</span><span id="statistics-plugin-refresh" data-runalyze-plugin-reload="2"><i>Reload plugin</i></span><button id="toolbar-privacy" data-runalyze-activity-action="privacy" data-activityid="42">Privacy</button><button id="toolbar-delete" data-runalyze-activity-action="delete" data-activityid="42" data-confirm="Delete?">Delete</button></div></div>
    <div id="data-browser"><div id="data-browser-inner">
        <a id="refreshDataBrowser" href="call/call.DataBrowser.display.php?start=100&end=200">Refresh</a>
        <table><tbody><tr class="training" id="training_42"><td><a class="training" rel="42" href="activity/42">Run</a>
            <div class="submenu"><span id="delete" class="link" data-action="delete" data-activityid="42" data-confirm="Delete?">Delete</span>
            <span id="privacy" class="link" data-action="privacy" data-activityid="42">Privacy</span></div>
        </td></tr></tbody></table>
    </div></div>
    <div id="panels">
        <div class="panel" id="panel-1"><span class="clap" rel="1">Toggle</span><span class="down" rel="1">Down</span><span data-runalyze-plugin-reload="1"><i>Reload panel</i></span><div class="panel-content">Panel one</div></div>
        <div class="panel skip" id="panel-2"><span class="up" rel="2">Up</span><div class="panel-content">Panel two</div></div>
    </div>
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

    equal(window.L.version, '1.9.4');
    const leaflet = window.RunalyzeLeaflet;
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
        equal(firstMap.find('.leaflet-control-zoom-full').attr('href'), '#');
        firstMap.find('.leaflet-control-zoom-full').trigger('click');
        equal(firstMap.hasClass('fullscreen'), true);
        equal(first.getSize().x, firstMap[0].clientWidth);
        equal(first.getSize().y, firstMap[0].clientHeight);
        equal(secondMap.hasClass('fullscreen'), false);
        firstMap.find('.leaflet-control-zoom-full').trigger('click');
        equal(firstMap.hasClass('fullscreen'), false);
        equal(first.getSize().x, firstMap[0].clientWidth);
        equal(first.getSize().y, firstMap[0].clientHeight);
        equal(first.scrollWheelZoom.enabled(), true);
        first.fire('baselayerchange', {name: 'Alternative'});
        equal(layerWrites.length, 0);
        first.fire('baselayerchange', {name: 'OpenStreetMap'});
        equal(layerWrites.join(','), 'OpenStreetMap');
        first.fire('mouseover');
        first.fire('mouseover');
        equal(firstMap.find('#polyline-info').length, 1);
        first.fire('mouseout');
        equal(firstMap.find('#polyline-info').length, 0);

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
            if (typeof layer.getLatLngs === 'function' && typeof layer.getBounds === 'function' &&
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
                routeOptions: {autofit: false, options: {color: '#FF5500'}, tooltip: '<strong>Course</strong>'}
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
                if (layer instanceof L.Polyline) renderedRoutes.push(layer);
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

    const windowLink = $('<a class="window" href="/fixture/window" data-size="big" data-confirm="Continue?">Open</a>').appendTo('#container');
    let overlayConfirmed = false;
    window.confirm = () => overlayConfirmed;
    Runalyze.reinit();
    Runalyze.reinit();
    const beforeWindow = loads.length;
    windowLink.trigger('click');
    equal(loads.length, beforeWindow);
    overlayConfirmed = true;
    windowLink.trigger('click');
    equal(loads.length, beforeWindow + 1);
    equal(loads.at(-1).target, 'ajax');
    equal(loads.at(-1).url, '/fixture/window');
    equal(overlay.container().hasClass('big-window'), true);
    equal($('body').hasClass('overlay'), true);

    overlay.toggleFullscreen();
    equal(overlay.container().hasClass('fullscreen'), true);
    overlay.setSmallSize();
    equal(overlay.container().hasClass('small-window'), true);
    equal(overlay.container().hasClass('fullscreen'), false);
    overlay.setBigSize();
    equal(overlay.container().hasClass('small-window'), false);
    equal(overlay.container().hasClass('big-window'), true);

    overlay.container().html('<div class="glossary"><a href="/fixture/glossary">Glossary</a><a class="external" href="#external">External</a></div>');
    Runalyze.reinit();
    const beforeGlossary = loads.length;
    $('#ajax .glossary a:not(.external)').trigger('click');
    equal(loads.length, beforeGlossary + 1);
    equal(loads.at(-1).url, '/fixture/glossary');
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
    const savedAjax = $.ajax;
    const savedLoadDiv = $.fn.loadDiv;
    const refreshRequests = [];
    $.ajax = settings => {
        const response = $.Deferred();
        refreshRequests.push({settings, response});
        return response.promise();
    };
    $.fn.loadDiv = originalLoadDiv;
    try {
        overlay.load('/fixture/edit/42', {latestOnly: true});
        refreshRequests.at(-1).response.resolve(editContent, 'success', {});
        $('#gps-results').loadDiv('/fixture/correction');
        refreshRequests.at(-1).response.resolve(refreshMarker, 'success', {});
        equal(refreshRequests.at(-1).settings.url, '/fixture/edit/42');
        const refreshEdit = refreshRequests.at(-1);
        const afterEdit = refreshRequests.length;
        Runalyze.reinit();
        equal(refreshRequests.length, afterEdit);
        refreshEdit.response.resolve(editContent, 'success', {});

        overlay.load('/fixture/elevation/42', {latestOnly: true});
        refreshRequests.at(-1).response.resolve(elevationContent, 'success', {});
        $('#gps-results').loadDiv('/fixture/correction');
        refreshRequests.at(-1).response.resolve(refreshMarker, 'success', {});
        equal(refreshRequests.at(-1).settings.url, '/fixture/elevation/42');
        refreshRequests.at(-1).response.resolve(elevationContent, 'success', {});

        $('#gps-results').loadDiv('/fixture/correction');
        const closedCorrection = refreshRequests.at(-1);
        overlay.close();
        const afterClose = refreshRequests.length;
        closedCorrection.response.resolve(refreshMarker, 'success', {});
        equal(refreshRequests.length, afterClose);
        equal($('#ajax').is(':visible'), false);

        overlay.load('/fixture/edit/42', {latestOnly: true});
        refreshRequests.at(-1).response.resolve(editContent, 'success', {});
        $('#gps-results').loadDiv('/fixture/correction');
        const switchedCorrection = refreshRequests.at(-1);
        overlay.load('/fixture/other', {latestOnly: true});
        const other = refreshRequests.at(-1);
        const afterSwitch = refreshRequests.length;
        switchedCorrection.response.resolve(refreshMarker, 'success', {});
        equal(refreshRequests.length, afterSwitch);
        other.response.resolve('<p>Other window</p>', 'success', {});
        equal($('#ajax').text(), 'Other window');

        overlay.load('/fixture/edit/42', {latestOnly: true});
        refreshRequests.at(-1).response.resolve(editContent, 'success', {});
        $('#gps-results').loadDiv('/fixture/correction');
        const detachedCorrection = refreshRequests.at(-1);
        overlay.load('/fixture/other', {latestOnly: true});
        refreshRequests.at(-1).response.resolve('<p>Replacement window</p>', 'success', {});
        const afterReplacement = refreshRequests.length;
        detachedCorrection.response.resolve(refreshMarker, 'success', {});
        equal(refreshRequests.length, afterReplacement);
        equal($('#ajax').text(), 'Replacement window');

        const outside = $('<div id="gps-results">').appendTo('#container').append(refreshMarker);
        Runalyze.reinit();
        equal(refreshRequests.length, afterReplacement);
        equal(outside.find('template').length, 0);
        outside.remove();
    } finally {
        overlay.close();
        $.ajax = savedAjax;
        $.fn.loadDiv = savedLoadDiv;
        overlay.container().empty();
    }
    windowLink.remove();
    loads.length = 0;

    const { DataBrowser, Panels, Statistics, Training } = Runalyze;
    equal(Runalyze.Options.isSharedView(), false);
    equal(Statistics.currentUrl(), 'my/plugin/1');
    equal(Statistics.shows(1), true);
    equal(Statistics.currentId(), '1');
    $('#stat-two a').trigger('click');
    equal(loads.length, 1);
    equal(loads.at(-1).target, 'statistics-inner');
    equal(loads.at(-1).url, 'my/plugin/2');
    equal(Statistics.currentId(), '2');
    equal($('#stat-two').hasClass('active'), true);
    equal($('#stat-one').hasClass('active'), false);
    $('a.training').trigger('click');
    equal(loads.length, 2);
    equal(Statistics.showsTraining(), true);
    equal(Statistics.currentId(), '42');
    equal($('#training_42').hasClass('highlight'), true);
    equal($('#statistics-nav .active').length, 0);
    $('#statistics-refresh').trigger('click');
    equal(loads.at(-1).url, 'activity/42');
    $('#training_42').replaceWith($('#training_42').clone().removeClass('highlight'));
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
    Runalyze.Overlay.load = (url, settings, data) => writes.push({url, settings, data});
    let activityWriteSucceeds = true;
    $.ajax = (url, settings) => {
        writes.push({url, settings});
        settings.beforeSend?.();
        if (activityWriteSucceeds) {
            settings.success?.();
        } else {
            settings.error?.();
        }
    };
    $('#delete').trigger('click');
    equal(writes.length, 0);
    allowed = true;
    $('#delete').trigger('click');
    equal(writes.length, 1);
    equal(writes.at(-1).url, '/subdir/activity/42/delete');
    equal(writes.at(-1).settings.useOverlay, true);
    equal(writes.at(-1).data._token, 'delete-token');
    $('#privacy').trigger('click');
    equal(writes.length, 2);
    equal(writes.at(-1).url, '/subdir/activity/42/privacy');
    equal(writes.at(-1).settings.type, 'POST');
    equal(writes.at(-1).settings.data._token, 'privacy-token');
    equal(refreshes, 2);
    $('#privacy').replaceWith('<span id="privacy" class="link" data-action="privacy" data-activityid="43">Privacy</span>');
    Runalyze.reinit();
    Runalyze.reinit();
    $('#privacy').trigger('click');
    equal(writes.length, 3);
    equal(writes.at(-1).url, '/subdir/activity/43/privacy');
    equal(refreshes, 3);
    activityWriteSucceeds = false;
    $('#privacy').trigger('click');
    equal(refreshes, 3);
    equal($('#data-browser-inner').hasClass('loading'), false);
    activityWriteSucceeds = true;
    const beforeToolbar = writes.length;
    $('#toolbar-privacy').trigger('click');
    equal(writes.length, beforeToolbar + 1);
    equal(writes.at(-1).url, '/subdir/activity/42/privacy');
    equal(refreshes, 4);
    $('#toolbar-delete').trigger('click');
    equal(writes.at(-1).url, '/subdir/activity/42/delete');
    Training.deleteActivity(42, 'Delete?', { success: () => {} });
    equal(writes.at(-1).settings.type, 'POST');
    equal(writes.at(-1).settings.data._token, 'delete-token');
    const beforeBlockedActivity = writes.length;
    $('meta[name="runalyze-activity-privacy-token"]').removeAttr('content');
    $('#privacy').trigger('click');
    equal(writes.length, beforeBlockedActivity);
    $('meta[name="runalyze-activity-privacy-token"]').attr('content', 'privacy-token');
    Runalyze.Options.setSharedView(true);
    $('#toolbar-delete, #toolbar-privacy').trigger('click');
    equal(writes.length, beforeBlockedActivity);
    Runalyze.Options.setSharedView(false);
    const panelRequests = [];
    $.ajax = settings => {
        const response = $.Deferred();
        panelRequests.push({settings, response});
        return response.promise();
    };
    $('#panel-1 .clap').trigger('click');
    equal(panelRequests.at(-1).settings.url, '/subdir/_internal/plugin/toggle/1');
    equal(panelRequests.at(-1).settings.type, 'POST');
    equal(panelRequests.at(-1).settings.data._token, 'panel-token');
    equal($('#panel-1 .panel-content').is(':visible'), true);
    $('#panel-1 .clap').trigger('click');
    equal(panelRequests.length, 1);
    panelRequests.at(-1).response.reject();
    equal($('#panel-1 .panel-content').is(':visible'), true);
    $('#panel-1 .clap').trigger('click');
    panelRequests.at(-1).response.resolve();
    equal($('#panel-1 .panel-content').is(':visible'), false);
    // Delegated handlers also work after a panel has been replaced without a load hook.
    $('#panel-1').replaceWith($('#panel-1').clone());
    $('#panel-1 .panel-content').append('<div class="panel-content">Nested content</div>');
    $('#panel-1 .clap').trigger('click');
    equal(panelRequests.length, 3);
    panelRequests.at(-1).response.resolve();
    equal($('#panel-1 > .panel-content').is(':visible'), true);
    equal($('#panel-1 > .panel-content > .panel-content').is(':visible'), true);
    $('#panel-1 .down').trigger('click');
    equal(panelRequests.at(-1).settings.url, '/subdir/_internal/plugin/move/1/down');
    equal($('#panels .panel').first().attr('id'), 'panel-1');
    panelRequests.at(-1).response.reject();
    equal($('#panels .panel').first().attr('id'), 'panel-1');
    $('#panel-1 .down').trigger('click');
    panelRequests.at(-1).response.resolve();
    equal($('#panels .panel').first().attr('id'), 'panel-2');
    const beforeBlocked = panelRequests.length;
    $('meta[name="runalyze-panel-write-token"]').removeAttr('content');
    $('#panel-2 .up').trigger('click');
    equal(panelRequests.length, beforeBlocked);
    $('meta[name="runalyze-panel-write-token"]').attr('content', 'panel-token');
    Runalyze.Options.setSharedView(true);
    $('#panel-2 .up, #panel-1 .clap').trigger('click');
    equal(panelRequests.length, beforeBlocked);
    Runalyze.Options.setSharedView(false);
    Panels.load(1);
    equal(loads.at(-1).target, 'panel-1');
    equal(loads.at(-1).url, 'my/plugin/1');
    const before = loads.length;
    Panels.reloadAll('skip');
    equal(loads.length, before + 1);
    equal(loads.at(-1).target, 'panel-1');
    Panels.reloadAll();
    equal(loads.at(-1).target, 'panels');
    equal(loads.at(-1).url, '_internal/plugin/all-panels');
    Statistics.load('app_dev.php/my/plugin/2?period=week');
    equal(Statistics.currentUrl(), 'my/plugin/2?period=week');
    equal(Statistics.currentId(), '2');
    equal(Statistics.shows(2), true);
    equal($('#stat-two').hasClass('active'), true);
    equal($('#training_42').hasClass('highlight'), false);
    Runalyze.reinit();
    Runalyze.reinit();
    const beforePluginReload = loads.length;
    $('#statistics-plugin-refresh i').trigger('click');
    equal(loads.length, beforePluginReload + 1);
    equal(loads.at(-1).target, 'statistics-inner');
    equal(loads.at(-1).url, 'my/plugin/2?period=week');
    $('#panel-1 [data-runalyze-plugin-reload] i').trigger('click');
    equal(loads.length, beforePluginReload + 2);
    equal(loads.at(-1).target, 'panel-1');
    equal(loads.at(-1).url, 'my/plugin/1');
    const replacementReload = $('<span data-runalyze-plugin-reload="2">Reload</span>');
    $('#statistics-plugin-refresh').replaceWith(replacementReload);
    replacementReload.trigger('click');
    equal(loads.length, beforePluginReload + 3);
    equal(loads.at(-1).url, 'my/plugin/2?period=week');
    for (const id of ['', '0', '-1', '1.5', 'invalid', '9007199254740992']) {
        replacementReload.attr('data-runalyze-plugin-reload', id).trigger('click');
    }
    equal(loads.length, beforePluginReload + 3);
    $('#statistics-nav').replaceWith('<ul id="statistics-nav"><li id="new-stat-two"><a href="my/plugin/2">Two</a></li></ul>');
    $('#statistics-inner').replaceWith('<div id="statistics-inner"></div>');
    Runalyze.reinit();
    Runalyze.reinit();
    equal(Runalyze.Statistics, Statistics);
    equal($('#new-stat-two').hasClass('active'), true);
    const beforeNewNav = loads.length;
    $('#new-stat-two a').trigger('click');
    equal(loads.length, beforeNewNav + 1);
    Statistics.setUrl('my/plugin/2?period=week');
    Statistics.reload();
    equal(loads.at(-1).target, 'statistics-inner');
    equal(loads.at(-1).url, 'my/plugin/2?period=week');
    Statistics.load('activity/42?tab=details');
    equal(Statistics.currentId(), '42');
    equal($('#statistics-nav .active').length, 0);
    let overlayCloses = 0;
    Runalyze.Overlay.close = () => { overlayCloses++; };
    let paceRestarts = 0;
    window.Pace = { restart: () => { paceRestarts++; } };
    $('#statistics-inner').append('<div id="shared-row" data-runalyze-training-id="43" data-runalyze-training-url="shared/43"><a id="close-overlay-training" class="training" rel="42" data-runalyze-close-overlay>Run</a></div>');
    Runalyze.reinit();
    Runalyze.reinit();
    $('#shared-row').append('<a id="open-tab" href="/dashboard?id=43" target="_blank" data-runalyze-stop-propagation><i>Open</i></a>' +
        '<div class="submenu"><a id="public-link" href="/shared/43" target="_blank" data-runalyze-stop-propagation>Public</a></div>');
    Runalyze.reinit();
    Runalyze.reinit();
    const beforeNewTab = loads.length;
    for (const selector of ['#open-tab i', '#public-link']) {
        const click = $.Event('click');
        $(selector).trigger(click);
        equal(click.isPropagationStopped(), true);
        equal(click.isDefaultPrevented(), false);
    }
    equal(loads.length, beforeNewTab);
    equal(paceRestarts, 0);
    $('#public-link').replaceWith('<a id="public-link" href="/shared/44" target="_blank" data-runalyze-stop-propagation>Replacement</a>');
    Runalyze.reinit();
    const replacementClick = $.Event('click');
    $('#public-link').trigger(replacementClick);
    equal(replacementClick.isPropagationStopped(), true);
    equal(replacementClick.isDefaultPrevented(), false);
    equal(loads.length, beforeNewTab);
    $('#shared-row').trigger('click');
    equal(loads.at(-1).url, 'shared/43');
    equal(paceRestarts, 1);
    $('#close-overlay-training').trigger('click');
    equal(loads.at(-1).url, 'activity/42');
    equal(overlayCloses, 1);
    equal(paceRestarts, 1);
    const reloadDashboard = Runalyze.reloadContent;
    let dashboardReloads = 0;
    Runalyze.reloadContent = () => { dashboardReloads++; };
    $('#statistics-inner').append('<div id="multi-edit-42"></div><div data-runalyze-activity-removed data-runalyze-multi-editor-id="42"></div>');
    Runalyze.reinit();
    Runalyze.reinit();
    equal($('#multi-edit-42').length, 0);
    equal(Statistics.currentUrl(), 'my/plugin/2');
    equal(dashboardReloads, 1);
    $('#statistics-nav, #statistics-inner, #refreshDataBrowser').remove();
    Statistics.resetUrl();
    Statistics.init();
    const beforeMissing = loads.length;
    Statistics.reload();
    Statistics.load(undefined);
    equal(loads.length, beforeMissing);
    equal(Statistics.showsTraining(), false);
    equal(Statistics.shows(2), false);
    equal(Statistics.currentId(), '');
    equal(Training.isUrl(undefined), false);
    equal(DataBrowser.currentTimes().start, undefined);
    equal(DataBrowser.currentTimes().end, undefined);

    Runalyze.reloadContent = reloadDashboard;
    const originalInit = Runalyze.init;
    const originalAjax = $.ajax;
    const dashboardRequests = [];
    let dashboardInits = 0;
    Runalyze.init = () => {
        dashboardInits++;
        equal($('#reloaded-fragment').length, 1);
    };
    $.ajax = settings => {
        const response = $.Deferred();
        dashboardRequests.push({settings, response});
        return response.promise();
    };
    $('#container').append('<a id="refreshDataBrowser" href="?start=100&end=200">Refresh</a>');
    Statistics.setUrl('activity/42');
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).settings.url, 'index.php?id=42&start=100&end=200#container > *');
    equal($('#container').hasClass(Runalyze.Options.loadingClass()), true);
    window.dashboardScriptExecuted = false;
    const dashboardScript = '<script>window.dashboardScriptExecuted = true;<' + '/script>';
    dashboardRequests.at(-1).response.resolve(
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
    Statistics.setUrl('my/plugin/2');
    Runalyze.reloadContent();
    equal(dashboardRequests.at(-1).settings.url, 'index.php?pluginid=2&start=100&end=200#container > *');
    dashboardRequests.at(-1).response.reject({status: 503, statusText: '<b>Unavailable</b>'});
    equal($('#container .error').text(), 'There was an error: 503 <b>Unavailable</b>');
    equal($('#container .error b').length, 0);
    equal($('#container').hasClass(Runalyze.Options.loadingClass()), false);
    staleDashboard.response.resolve('<div id="container"><p>Stale dashboard</p></div>');
    equal($('#container .error').length, 1);
    equal(dashboardInits, 1);

    Runalyze.reloadContent();
    const detachedDashboard = dashboardRequests.at(-1);
    $('#container').remove();
    detachedDashboard.response.resolve('<div id="container"><p>Detached dashboard</p></div>');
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
    equal(dashboardRequests.at(-1).settings.type, 'POST');
    equal(dashboardRequests.at(-1).settings.data.value, '1');
    window.transportScriptExecuted = false;
    const responseScript = '<script>window.transportScriptExecuted = true;<' + '/script>';
    dashboardRequests.at(-1).response.resolve('<p>POST' + responseScript + '</p>', 'success', {});
    equal(transportCalls.join(','), 'reinit:POST,complete:POST');
    equal(target.find('script').length, 0);
    equal(window.transportScriptExecuted, false);
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);

    target.loadDiv('/fixture/get .selected', 'value=2', {success});
    equal(dashboardRequests.at(-1).settings.type, 'GET');
    equal(dashboardRequests.at(-1).settings.url, '/fixture/get');
    equal(dashboardRequests.at(-1).settings.data, 'value=2');
    const fragment = '<p class="selected">Fragment</p><p>Ignore</p>' + responseScript;
    dashboardRequests.at(-1).response.resolve(fragment, 'success', {});
    equal(target.text(), 'Fragment');
    equal(window.transportScriptExecuted, false);

    const formData = [{name: 'value', value: '3'}, {name: 'value', value: '4'}];
    target.loadDiv('/fixture/form', formData, {success});
    equal(dashboardRequests.at(-1).settings.type, 'POST');
    equal(dashboardRequests.at(-1).settings.data, formData);
    dashboardRequests.at(-1).response.resolve('<p>Form' + responseScript + '</p>', 'success', {});
    equal(target.text(), 'Form');
    equal(window.transportScriptExecuted, false);

    target.loadDiv('/fixture/full-get', 'value=5', {success});
    equal(dashboardRequests.at(-1).settings.type, 'GET');
    equal(dashboardRequests.at(-1).settings.data, 'value=5');
    dashboardRequests.at(-1).response.resolve('<p>GET' + responseScript + '</p>', 'success', {});
    equal(target.text(), 'GET');
    equal(target.find('script').length, 0);
    equal(window.transportScriptExecuted, false);

    target.loadDiv('/fixture/no-content', null, {success});
    dashboardRequests.at(-1).response.resolve(undefined, 'nocontent', {status: 204});
    equal(target.text(), 'GET');

    target.loadDiv('/fixture/unguarded-error', null, {success});
    dashboardRequests.at(-1).response.reject({status: 502, statusText: '<b>Bad Gateway</b>'}, 'error');
    equal(target.find('.error').text(), 'There was an error: 502 <b>Bad Gateway</b>');
    equal(target.find('b').length, 0);
    equal(transportCalls.at(-2), 'reinit:There was an error: 502 <b>Bad Gateway</b>');
    equal(transportCalls.at(-1), 'complete:There was an error: 502 <b>Bad Gateway</b>');
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);

    const multiTarget = $('<div class="transport-multi"></div><div class="transport-multi"></div>').appendTo('body');
    let multiCompletions = 0;
    const beforeMulti = transportCalls.length;
    equal(multiTarget.loadDiv('/fixture/multi', null, {success: () => { multiCompletions++; }}), multiTarget);
    dashboardRequests.at(-1).response.resolve('<p>Multiple' + responseScript + '</p>', 'success', {});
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
    equal(dashboardRequests.at(-1).settings.url, '/fixture/new');
    equal(dashboardRequests.at(-1).settings.type, 'GET');
    dashboardRequests.at(-1).response.resolve(fragment, 'success', {});
    const afterLatest = transportCalls.length;
    oldRequest.response.resolve('<p>Stale response</p>', 'success', {});
    equal(transportCalls.length, afterLatest);
    equal(target.text(), 'Fragment');
    equal(window.transportScriptExecuted, false);

    target.loadDiv('/fixture/full', null, {latestOnly: true, success});
    dashboardRequests.at(-1).response.resolve(
        '<div class="full">Complete' + fragment + '</div>', 'success', {}
    );
    equal(target.find('.full').length, 1);
    equal(target.find('.selected').text(), 'Fragment');
    equal(target.text(), 'CompleteFragmentIgnore');
    equal(target.find('script').length, 0);
    equal(window.transportScriptExecuted, false);
    equal(transportCalls.at(-2), 'reinit:CompleteFragmentIgnore');
    equal(transportCalls.at(-1), 'complete:CompleteFragmentIgnore');

    target.loadDiv('/fixture/no-content', null, {latestOnly: true, success});
    dashboardRequests.at(-1).response.resolve(undefined, 'nocontent', {status: 204});
    equal(target.text(), 'CompleteFragmentIgnore');
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);

    target.loadDiv('/fixture/error', null, {latestOnly: true, success});
    dashboardRequests.at(-1).response.reject({status: 500, statusText: '<b>Failure</b>'}, 'error');
    equal(target.find('.error').text(), 'There was an error: 500 <b>Failure</b>');
    equal(target.find('b').length, 0);
    equal(target.hasClass(Runalyze.Options.loadingClass()), false);
    equal(transportCalls.at(-1), 'complete:There was an error: 500 <b>Failure</b>');

    target.loadDiv('/fixture/invalidated', null, {latestOnly: true, success});
    equal(target.invalidateLoadDiv(), target);
    const afterInvalidation = transportCalls.length;
    dashboardRequests.at(-1).response.resolve('<p>Invalidated</p>', 'success', {});
    equal(transportCalls.length, afterInvalidation);
    equal(target.find('.error').length, 1);
    target.remove();
    Runalyze.reinit = originalReinit;
    $.ajax = originalAjax;
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


ANIMATION_CHECKS = """
(async () => {
    const $ = window.jQuery;
    const result = document.getElementById('result');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    const originalAjax = $.ajax;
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
    const resolve = (request, html) => request.response.resolve(html, 'success', {});
    try {
        Runalyze.init();
        equal($.fx.off === true, false);
        if (Runalyze.Options.fadeSpeed() <= 0) throw new Error('Expected nonzero production fade speed');
        // Headless virtual time advances timers but may not deliver compositor frames.
        // Use jQuery's built-in timer scheduler without disabling animations.
        window.requestAnimationFrame = undefined;
        const overlay = Runalyze.Overlay;
        $.ajax = settings => {
            const response = $.Deferred();
            requests.push({settings, response});
            return response.promise();
        };

        result.textContent = 'waiting for initial opening animation';
        const openingStarted = performance.now();
        overlay.load('/fixture/edit/42', {size: 'big', latestOnly: true});
        resolve(requests.at(-1), edit);
        equal($('#ajax').is(':animated'), true);
        await settle();
        if (performance.now() - openingStarted < Runalyze.Options.fadeSpeed() - 20) {
            throw new Error('Opening animation finished before its configured duration');
        }
        visible();
        result.textContent = 'checking close during correction';

        $('#gps-results').loadDiv('/fixture/correction');
        const closingCorrection = requests.at(-1);
        $('<div id="ajax-navigation">Navigation</div>').appendTo('#ajax-outer');
        overlay.close();
        equal($('#ajax').is(':animated'), true);
        equal($('#ajax').is(':visible'), true);
        const afterClose = requests.length;
        resolve(closingCorrection, marker);
        equal(requests.length, afterClose);
        equal($('#gps-results template').length, 0);
        await settle();
        closed();
        result.textContent = 'checking reopen during close animation';

        overlay.load('/fixture/edit/42', {size: 'big', latestOnly: true});
        resolve(requests.at(-1), edit);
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
        resolve(reopeningCorrection, marker);
        equal(requests.length, afterReopen);
        resolve(other, '<p id="replacement">Other window</p>');
        await settle();
        visible();
        equal($('#ajax').hasClass('small-window'), true);
        equal($('#ajax').hasClass('big-window'), false);
        equal($('#ajax-navigation').length, 1);
        equal($('#replacement').text(), 'Other window');
        equal($('#ajax').hasClass(Runalyze.Options.loadingClass()), false);
        result.textContent = 'checking detached correction response';

        overlay.load('/fixture/edit/42', {size: 'big', latestOnly: true});
        resolve(requests.at(-1), edit);
        await settle();
        $('#gps-results').loadDiv('/fixture/correction');
        const detachedCorrection = requests.at(-1);
        overlay.load('/fixture/other', {size: 'small', latestOnly: true});
        resolve(requests.at(-1), '<p id="replacement">Replacement window</p>');
        const afterReplacement = requests.length;
        resolve(detachedCorrection, marker);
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
        $.ajax = originalAjax;
        window.requestAnimationFrame = originalRequestAnimationFrame;
    }
})();
"""


RESPONSE_CHECKS = """
try {
    const $ = window.jQuery;
    $.fx.off = true;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    const calls = [];
    const originalAjax = $.ajax;
    const originalReload = Runalyze.DataBrowser.reload;
    const originalTrainingReload = Runalyze.Training.reload;
    const marker = '<template data-runalyze-command="reload-data-browser"></template>';
    const excluded = '<template data-runalyze-command="reload-training"></template>';
    const complete = () => calls.push('complete');
    const resolve = (request, html) => request.response.resolve(html, 'success', {});
    Runalyze.init();
    Runalyze.addInitHook('fixture-response-init', () => calls.push('init'));
    Runalyze.addLoadHook('fixture-response-load', () => calls.push('load'));
    $.ajax = settings => {
        const response = $.Deferred();
        requests.push({settings, response});
        return response.promise();
    };
    Runalyze.DataBrowser.reload = () => {
        equal(document.querySelectorAll('template[data-runalyze-command="reload-data-browser"]').length, 0);
        calls.push('command');
    };
    Runalyze.Training.reload = () => calls.push('excluded');
    try {
        const target = $('<div id="response-fixture">').appendTo('#container');

        target.loadDiv('/fixture/post', {value: '1'}, {success: complete});
        equal(requests.at(-1).settings.type, 'POST');
        resolve(requests.at(-1), '<p>Saved</p>' + marker);
        equal(target.text(), 'Saved');
        equal(calls.join(','), 'load,command,complete');
        Runalyze.reinit();
        equal(calls.join(','), 'load,command,complete,load');

        calls.length = 0;
        target.loadDiv('/fixture/get .selected', null, {success: complete});
        equal(requests.at(-1).settings.type, 'GET');
        resolve(requests.at(-1), '<section class="selected">Selected' + marker + '</section>' + excluded);
        equal(target.text(), 'Selected');
        equal(calls.join(','), 'load,command,complete');

        calls.length = 0;
        target.loadDiv('/fixture/stale', null, {latestOnly: true, success: complete});
        const stale = requests.at(-1);
        target.loadDiv('/fixture/current .selected', null, {latestOnly: true, success: complete});
        resolve(stale, marker + excluded);
        equal(calls.length, 0);
        resolve(requests.at(-1), '<section class="selected">Current' + marker + '</section>' + excluded);
        equal(target.text(), 'Current');
        equal(calls.join(','), 'load,command,complete');

        calls.length = 0;
        target.loadDiv('/fixture/invalidated', null, {latestOnly: true, success: complete});
        target.invalidateLoadDiv();
        resolve(requests.at(-1), marker + excluded);
        equal(calls.length, 0);
        equal(target.text(), 'Current');

        calls.length = 0;
        const rangeLinks = $('<div class="panel-heading"><a class="ajax" rel="week-link" href="/fixture/week" target="data-browser-inner">Week</a><a class="ajax" rel="month-link" href="/fixture/month" target="data-browser-inner">Month</a></div>').prependTo('#data-browser');
        const rangeMarker = range => '<template data-runalyze-command="change-data-browser-range" data-runalyze-range="' + range + '"></template>';
        const backgroundMarker = '<template data-runalyze-command="set-background-image" data-runalyze-background="assets/v2.x/img/backgrounds/A &amp; &quot;B&quot;.png"></template>';
        const beforeRange = requests.length;
        target.loadDiv('/fixture/preferences', {mode: 'month'}, {success: complete});
        resolve(requests.at(-1), rangeMarker('month') + marker + backgroundMarker);
        equal(requests.length, beforeRange + 2);
        equal(requests.at(-1).settings.url, '/fixture/month');
        equal(calls.join(','), 'load,command,complete');
        equal(document.body.style.backgroundImage.includes('assets/v2.x/img/backgrounds/A%20%26%20%22B%22.png'), true);
        resolve(requests.at(-1), '<p>Month</p>');
        equal($('#data-browser-inner').text(), 'Month');

        calls.length = 0;
        target.loadDiv('/fixture/preferences', {mode: 'week'}, {success: complete});
        resolve(requests.at(-1), rangeMarker('week'));
        equal(requests.at(-1).settings.url, '/fixture/week');
        resolve(requests.at(-1), '<p>Week</p>');
        equal($('#data-browser-inner').text(), 'Week');

        const currentBackground = document.body.style.backgroundImage;
        const beforeInvalid = requests.length;
        target.html(rangeMarker('invalid') + '<template data-runalyze-command="set-background-image" data-runalyze-background="https://example.invalid/image.png"></template>' +
            '<template data-runalyze-command="set-background-image" data-runalyze-background="assets/v2.x/img/backgrounds/../image.png"></template>');
        Runalyze.reinit();
        Runalyze.reinit();
        equal(requests.length, beforeInvalid);
        equal(document.body.style.backgroundImage, currentBackground);
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        rangeLinks.remove();
        document.body.style.backgroundImage = '';

        calls.length = 0;
        const overlay = Runalyze.Overlay;
        overlay.load('/fixture/settings', {size: 'big', success: complete});
        overlay.toggleFullscreen();
        equal(overlay.container().hasClass('big-window'), true);
        equal(overlay.container().hasClass('fullscreen'), true);
        resolve(requests.at(-1), '<p>Settings</p>' + '<template data-runalyze-command="reset-overlay-classes"></template>');
        equal(overlay.container().hasClass('big-window'), false);
        equal(overlay.container().hasClass('small-window'), false);
        equal(overlay.container().hasClass('fullscreen'), false);
        equal(overlay.container().is(':visible'), true);
        equal($('body').hasClass('overlay'), true);
        equal(calls.join(','), 'load,complete');
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        overlay.setSmallSize();
        Runalyze.reinit();
        equal(overlay.container().hasClass('small-window'), true);
        overlay.close();

        const bigSizeMarker = '<template data-runalyze-command="set-overlay-big-size"></template>';
        overlay.load('/fixture/vo2max-analysis', {size: 'small'});
        overlay.toggleFullscreen();
        resolve(requests.at(-1), '<div class="panel-content">VO2max' + bigSizeMarker + '</div>');
        equal(overlay.container().hasClass('big-window'), true);
        equal(overlay.container().hasClass('small-window'), false);
        equal(overlay.container().hasClass('fullscreen'), false);
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        overlay.setSmallSize();
        Runalyze.reinit();
        equal(overlay.container().hasClass('small-window'), true);
        $('#statistics-inner').append(bigSizeMarker);
        Runalyze.reinit();
        equal(overlay.container().hasClass('small-window'), true);
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
        overlay.close();

        calls.length = 0;
        Runalyze.reloadContent();
        const oldDashboard = requests.at(-1);
        Runalyze.reloadContent();
        resolve(oldDashboard, '<div id="container">' + marker + excluded + '</div>');
        equal(calls.length, 0);
        resolve(requests.at(-1), '<div id="container"><p id="reloaded-dashboard">Reloaded</p>' + marker +
            '<script>throw new Error("Dashboard response script executed");<' + '/script></div>' + excluded);
        equal($('#reloaded-dashboard').text(), 'Reloaded');
        equal(calls.join(','), 'init,load,command');
        equal($('#container').hasClass(Runalyze.Options.loadingClass()), false);
        Runalyze.reinit();
        equal(calls.join(','), 'init,load,command,load');
        equal(document.querySelectorAll('template[data-runalyze-command]').length, 0);
    } finally {
        $.ajax = originalAjax;
        Runalyze.DataBrowser.reload = originalReload;
        Runalyze.Training.reload = originalTrainingReload;
    }
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""

def run(browser, *, animation=False, response_commands=False):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        f'<script type="module" src="{(ROOT / "public" / path.lstrip("/")).as_uri()}"></script>'
        for path in scripts
    )
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "dashboard.html"
        entries = json.loads((ROOT / "public/build/entrypoints.json").read_text())
        stylesheet_path = entries["entryPoints"]["application"]["css"][0].lstrip("/")
        stylesheet = (ROOT / "public" / stylesheet_path).as_uri()
        styles = f'<link rel="stylesheet" href="{stylesheet}">' if animation else ""
        checks = ANIMATION_CHECKS if animation else RESPONSE_CHECKS if response_commands else CHECKS
        page.write_text(
            FIXTURE + styles + tags
            + "<script>document.addEventListener('DOMContentLoaded', () => {"
            + checks + "});</script>",
            encoding="utf-8",
        )
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
             *(["--virtual-time-budget=5000"] if animation else []),
             "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True,
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            scenario = " overlay animation" if animation else " response commands" if response_commands else ""
            raise AssertionError("Vite runtime" + scenario + "\n" + completed.stdout + "\n" + completed.stderr)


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
    const leaflet = window.RunalyzeLeaflet;
    if (window.$ !== $ || $.fn.jquery !== '4.1.0' || $.tablesorter.version !== '2.32.0'
        || window.L.version !== '1.9.4') {
        throw new Error('Unexpected shared vendor runtime or version');
    }

    if (typeof $.metadata !== 'undefined' || typeof $.fn.metadata !== 'undefined') {
        throw new Error('Retired Metadata plugin is still installed');
    }

    const functions = {
        trim: $.trim,
        isArray: $.isArray,
        isFunction: $.isFunction,
        tooltip: $.fn.tooltip,
        DatePicker: $.fn.DatePicker,
        chosen: $.fn.chosen,
        tablesorter: $.fn.tablesorter,
        tablesorterPager: $.fn.tablesorterPager,
        tablesorterAutosort: $.fn.tablesorterAutosort,
        loadDiv: $.fn.loadDiv,
        timeago: $.fn.timeago,
        FineUploader: window.qq.FineUploader,
        template: window.tmpl,
        encodeGeohash: window.Geohash.encode,
        decodeGeohash: window.Geohash.decode,
        moment: window.moment,
        timezone: window.moment.tz,
        durationFormat: window.moment.duration.fn.format,
        onEvery: window.ifvisible.onEvery,
        regression: window.regression,
        map: window.L.map,
        layers: leaflet.getNewLayers,
        addRoute: leaflet.Routes.addRoute
    };
    for (const [name, value] of Object.entries(functions)) {
        if (typeof value !== 'function') {
            throw new Error('Missing synchronous runtime function: ' + name);
        }
    }

    const modules = Object.fromEntries([
        'Common', 'Formatter', 'Tablesorter', 'Options', 'Config', 'Overlay',
        'Panels', 'DataBrowser', 'Statistics', 'Training', 'ActivityForm',
        'Feature', 'Notifications', 'Sport'
    ].map(name => {
        if (!runalyze[name]) throw new Error('Missing runtime module: ' + name);
        return [name, runalyze[name]];
    }));

    return {
        jQuery: $, Runalyze: runalyze, L: window.L, RunalyzeLeaflet: leaflet,
        Routes: leaflet.Routes, ...functions, ...modules
    };
}

document.addEventListener('DOMContentLoaded', () => {
    const dependencies = runtimeDependencies();
    const position = window.Geohash.decode(window.Geohash.encode(50, 8, 10));
    if (Math.abs(position.lat - 50) > 0.00001 || Math.abs(position.lon - 8) > 0.00001
        || window.moment.tz('2025-01-01 12:00', 'Europe/Berlin').utcOffset() !== 60
        || window.regression('linear', [[0, 1], [1, 3], [2, 5]]).equation.join(',') !== '2,1') {
        throw new Error('Unexpected vendor calculation result');
    }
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


def run_iframe_resize(browser):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    stylesheet = "/" + manifest["entryPoints"]["application"]["css"][0].lstrip("/")
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        f'<script type="module" src="/{path.lstrip("/")}"></script>'
        for path in scripts
    )
    configuration = json.dumps({
        "layer": "OpenStreetMap",
        "scroll": False,
        "bounds": [],
        "boundsBeforeRoutes": True,
        "routes": [{"id": 0, "segments": [[[50, 8], [50.01, 8.01]]]}],
        "activeRoute": 0,
        "resizeIframe": True,
    })
    reports = []
    finished = Event()

    class Handler(SimpleHTTPRequestHandler):
        def do_POST(self):
            if self.path != "/result":
                self.send_error(404)
                return
            reports.append(json.loads(self.rfile.read(int(self.headers["Content-Length"]))))
            self.send_response(204)
            self.end_headers()
            if "passed" in reports[-1] or "error" in reports[-1]:
                finished.set()

        def log_message(self, format, *args):
            pass

    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        (directory / "assets").symlink_to(ROOT / "public/assets", target_is_directory=True)
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        (directory / "vendor").symlink_to(ROOT / "public/vendor", target_is_directory=True)
        child = directory / "shared-iframe.html"
        child.write_text(
            '<!doctype html><meta charset="utf-8">'
            + f'<link rel="stylesheet" href="{stylesheet}">'
            + tags
            + '<body id="shared-iframe">'
            + '<div hidden data-runalyze-bootstrap data-runalyze-options data-shared-view="true"></div>'
            + '<div id="statistics-inner" class="panel" style="width:97%;margin:0 auto;">'
            + '<div id="training-overview" class="training-row fullwidth" style="height:100px">Activity overview</div>'
            + '<div class="panel-heading panel-inner-heading"><h2>Course</h2></div>'
            + '<div class="training-row fullwidth" id="training-map">'
            + f"<div id=\"map-42\" class=\"map\" data-runalyze-map='{configuration}'></div>"
            + '</div></div><br class="clear">'
            + """
<script>
const report = message => parent.postMessage(message, '*');
const equal = (actual, expected) => {
    if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
};
window.addEventListener('error', event => report({error: event.message}));
// Install instrumentation before the first load hooks without relying on
// the relative timing of jQuery ready and DOMContentLoaded.
const fits = [];
document.addEventListener('runalyze:before-load-hooks', () => {
    const runtime = window.RunalyzeLeaflet;
    runtime.getNewLayers = () => ({OpenStreetMap: L.layerGroup()});
    const fitTo = runtime.Routes.fitTo;
    runtime.Routes.fitTo = function (id) {
        fits.push(id);
        return fitTo.call(this, id);
    };
}, {once: true});
document.addEventListener('DOMContentLoaded', () => {
    jQuery(function () {
        try {
            const runtime = window.RunalyzeLeaflet;
            const map = runtime.map();
            const container = document.getElementById('map-42');
            const height = () => $(container).height();
            const checkMap = () => {
                equal(runtime.map(), map);
                equal(map.getContainer(), container);
                equal(runtime.Routes.routeid, 0);
                equal(map.getSize().y, container.clientHeight);
                equal(map.getBounds().contains(L.latLng(50, 8)), true);
                equal(map.getBounds().contains(L.latLng(50.01, 8.01)), true);
                equal(map.scrollWheelZoom.enabled(), false);
                equal(container.querySelectorAll('.leaflet-control-zoom-full').length, 1);
                if (Math.abs($(window).innerHeight() - $('body').outerHeight() - 20) > 2) {
                    throw new Error('Map does not fill the available iframe height');
                }
            };
            equal(Runalyze.isReady(), true);
            equal(Runalyze.Options.isSharedView(), true);
            equal(window.innerHeight, 400);
            checkMap();
            const initialHeight = height();
            if (initialHeight <= 0) throw new Error('Map has no height');
            const initialFits = fits.length;
            if (initialFits < 2) {
                throw new Error('Initial iframe resize did not fit the active route: ' + JSON.stringify(fits));
            }
            equal(fits.every(id => id === 0), true);

            Runalyze.reinit();
            equal(fits.length, initialFits);
            map.setView([0, 0], map.getZoom(), {animate: false});
            equal(map.getBounds().contains(L.latLng(50, 8)), false);

            const onResize = event => {
                if (window.innerHeight !== 600) return;
                window.removeEventListener('resize', onResize);
                try {
                    equal(event.isTrusted, true);
                    checkMap();
                    if (Math.abs(height() - initialHeight - 200) > 2) {
                        throw new Error('Map height did not follow the iframe height change');
                    }
                    equal(fits.length, initialFits + 1);
                    equal(fits.at(-1), 0);
                    Runalyze.reinit();
                    equal(fits.length, initialFits + 1);
                    report({passed: true});
                } catch (error) {
                    report({error: error.stack || String(error)});
                }
            };
            window.addEventListener('resize', onResize);
            report({ready: true});
        } catch (error) {
            report({error: error.stack || String(error)});
        }
    });
});
</script>""",
            encoding="utf-8",
        )
        page = directory / "iframe-host.html"
        page.write_text(
            """<!doctype html><meta charset="utf-8">
<iframe id="activity" style="display:block;width:600px;height:400px;border:0"></iframe>
<pre id="result">pending</pre>
<script>
const frame = document.getElementById('activity');
const result = document.getElementById('result');
const report = value => fetch('/result', {method: 'POST', body: JSON.stringify(value)});
window.addEventListener('error', event => report({error: event.message}));
window.addEventListener('unhandledrejection', event => report({error: String(event.reason)}));
window.addEventListener('message', async event => {
    if (event.source !== frame.contentWindow) return;
    if (event.data.error) {
        result.textContent = event.data.error;
        await report({error: event.data.error});
    } else if (event.data.ready) {
        result.textContent = 'waiting for native iframe resize';
        await report({stage: result.textContent});
        frame.style.height = '600px';
    } else if (event.data.passed && result.textContent === 'waiting for native iframe resize') {
        result.textContent = 'passed';
        await report({passed: true});
    }
});
frame.src = 'shared-iframe.html';
</script>""",
            encoding="utf-8",
        )
        # Native resize events depend on rendering frames, not virtual timers.
        # Use the same real-time HTTP result handshake as the chart browser tests.
        with ThreadingHTTPServer(("127.0.0.1", 0), partial(Handler, directory=directory)) as server:
            thread = Thread(target=server.serve_forever, daemon=True)
            thread.start()
            try:
                with (directory / "browser.log").open("w+", encoding="utf-8") as log:
                    process = subprocess.Popen(
                        [browser, "--headless", "--disable-gpu", "--no-sandbox",
                         "--user-data-dir=" + str(directory / "profile"),
                         f"http://127.0.0.1:{server.server_port}/{page.name}"],
                        stdout=log, stderr=subprocess.STDOUT,
                    )
                    try:
                        deadline = monotonic() + 60
                        while not finished.wait(0.1):
                            if process.poll() is not None or monotonic() >= deadline:
                                break
                    finally:
                        if process.poll() is None:
                            process.terminate()
                            try:
                                process.wait(timeout=5)
                            except subprocess.TimeoutExpired:
                                process.kill()
                                process.wait()
                    if reports != [{"stage": "waiting for native iframe resize"}, {"passed": True}]:
                        log.seek(0)
                        raise AssertionError(f"Vite runtime iframe resize: {reports}\n{log.read()}")
            finally:
                server.shutdown()
                thread.join()


def run_vite_runtime(browser, prefix):
    public = ROOT / "public"
    manifest = json.loads((public / "build/entrypoints.json").read_text(encoding="utf-8"))
    assert set(manifest["entryPoints"]) == {"application", "installer", "runtime-full"}, manifest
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
            + 'data-nokia-app-id="test-app" data-nokia-token="a&amp;b"></div>'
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
        equal($.trim('  test  '), 'test', 'Compatibility trim');
        equal($.isArray([]), true, 'Compatibility isArray');
        equal($.isFunction(() => {}), true, 'Compatibility isFunction');
        equal(runtime.isReady(), false, 'No automatic bootstrap on unmarked page');
        equal(runtime.Options.isSharedView(), true, 'Declarative shared view');
        equal(runtime.Options.nokiaAuth().token, 'a&b', 'Declarative option decoding');
        equal(runtime.Common.stringToSeconds('1:02:03'), 3723, 'Common duration');
        equal(runtime.Formatter.formatPace(300, 0, false), '5:00', 'Formatter pace');
        equal(typeof runtime.Config.setLeafletLayer, 'function', 'Configuration API');
        equal(typeof $.fn.loadDiv, 'function', 'AJAX fragment API');

        const moment = window.moment;
        const timezone = moment.tz;
        const durationFormat = moment.duration.fn.format;
        const setup = window.momentDurationFormatSetup;
        const timeago = $.fn.timeago;
        equal(moment.version, '2.31.0', 'Moment version');
        equal(timezone.version, '0.6.6', 'Timezone version');
        equal(typeof durationFormat, 'function', 'Duration format installed on shared Moment');
        equal(typeof setup, 'function', 'Duration format setup compatibility');
        equal(moment.tz('2025-01-15 12:00', 'Europe/Berlin').utcOffset(), 60, 'Winter offset');
        equal(moment.tz('2025-07-15 12:00', 'Europe/Berlin').utcOffset(), 120, 'Summer offset');
        equal(moment.tz('2025-01-15 12:00', 'Asia/Kathmandu').utcOffset(), 345, 'Fractional offset');
        equal(moment.duration(3723, 'seconds').format('h:mm:ss'), '1:02:03', 'Duration formatting');
        equal(runtime.Formatter.formatRaceDuration(3723), '1:02:03', 'Runalyze race duration');
        equal(typeof timeago, 'function', 'Timeago installed on shared jQuery');
        equal($.timeago.inWords(5 * 60000), '5 minutes ago', 'Relative time formatting');
        const previousRefresh = $.timeago.settings.refreshMillis;
        $.timeago.settings.refreshMillis = 0;
        const time = $('<time class="timeago">Original time</time>').attr(
            'datetime', new Date(Date.now() - 5 * 60000).toISOString()
        ).appendTo(document.body);
        time.timeago();
        equal(time.text(), '5 minutes ago', 'Timeago rendered timestamp');
        time.timeago('update', new Date(Date.now() - 10 * 60000));
        equal(time.text(), '10 minutes ago', 'Timeago updated timestamp');
        time.timeago('dispose').remove();
        $.timeago.settings.refreshMillis = previousRefresh;

        const qq = window.qq;
        const uploaderConstructor = qq.FineUploaderBasic;
        equal(typeof uploaderConstructor, 'function', 'FineUploader basic API');
        equal(qq.supportedFeatures.ajaxUploading, true, 'Modern upload support');
        equal(qq.parseJson('{"success":true}').success, true, 'JSON response parsed');
        let rejectedInvalidJson = false;
        try {
            qq.parseJson('{success:true}');
        } catch (error) {
            rejectedInvalidJson = error instanceof SyntaxError;
        }
        equal(rejectedInvalidJson, true, 'Reject non-JSON object literals');
        const button = $('<div>').appendTo(document.body);
        const accepted = [];
        const rejected = [];
        const uploader = new uploaderConstructor({
            button: button[0],
            autoUpload: false,
            multiple: false,
            validation: {allowedExtensions: ['fit']},
            callbacks: {
                onSubmitted(id, name) { accepted.push({id, name}); },
                onError(id, name) { rejected.push(name); }
            }
        });
        equal(button.find('input[type=file]').length, 1, 'Real upload input');
        equal(button.find('input[type=file]').prop('multiple'), false, 'Single file input');
        uploader.addFiles(new File(['fixture'], 'activity.fit'));
        uploader.addFiles(new File(['fixture'], 'activity.txt'));
        equal(accepted.length, 1, 'Accepted file count');
        equal(accepted[0].name, 'activity.fit', 'Accepted filename');
        equal(uploader.getSize(accepted[0].id), 7, 'Accepted file size');
        equal(rejected.join(','), 'activity.txt', 'Rejected extension');
        equal(uploader.getInProgress(), 0, 'No upload started');
        uploader.reset();
        equal(button.find('input[type=file]').length, 1, 'Upload input after reset');
        button.remove();

        const geohash = window.Geohash;
        equal(geohash.encode(52.205, 0.119, 7), 'u120fxw', 'Known geohash');
        const hash = geohash.encode(50, 8, 10);
        const position = geohash.decode(hash);
        equal(Math.abs(position.lat - 50) < 0.00001, true, 'Latitude roundtrip');
        equal(Math.abs(position.lon - 8) < 0.00001, true, 'Longitude roundtrip');
        const bounds = geohash.bounds(hash);
        equal(bounds.sw.lat <= 50 && bounds.ne.lat >= 50, true, 'Geohash latitude bounds');
        equal(Object.keys(geohash.neighbours(hash)).length, 8, 'Geohash neighbours');
        const regression = window.regression;
        const line = regression('linear', [[0, 1], [1, 3], [2, 5]]);
        equal(line.equation.join(','), '2,1', 'Linear regression');
        equal(line.r2, 1, 'Linear regression fit');
        equal(JSON.stringify(line.points), '[[0,1],[1,3],[2,5]]', 'Regression points');

        const ifvisible = window.ifvisible;
        const states = [];
        const listener = event => states.push(event.status);
        ifvisible.on('statusChanged', listener);
        ifvisible.idle();
        equal(ifvisible.now('idle'), true, 'Idle state');
        ifvisible.wakeup();
        equal(ifvisible.now('active'), true, 'Active state');
        equal(states.join(','), 'idle,active', 'Visibility events');
        ifvisible.off('statusChanged', listener);
        ifvisible.idle().wakeup();
        equal(states.join(','), 'idle,active', 'Removed listener');
        const timer = ifvisible.onEvery(60, () => {});
        for (const method of ['pause', 'resume', 'stop']) {
            equal(typeof timer[method], 'function', 'Visibility timer ' + method);
            timer[method]();
        }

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
        await new Promise((resolve, reject) => {
            const timeout = setTimeout(() => reject(new Error('Fragment callback timed out')), 5000);
            $('#target').loadDiv('fragment.html #replacement', null, {success: () => {
                clearTimeout(timeout);
                resolve();
            }});
        });
        equal($('#target #replacement').text(), 'Loaded with native Vite runtime', 'AJAX content');
        equal($('#target').hasClass('loading'), false, 'Loading state cleared');
        equal(initCount, 1, 'AJAX does not repeat init hooks');
        equal(loadCount, 2, 'AJAX runs load hooks');
        equal(window.Runalyze, runtime, 'Runtime identity after AJAX');
        equal(window.jQuery, $, 'jQuery identity after AJAX');
        equal(runtime.Options, options, 'Options identity after AJAX');
        equal($.fn.loadDiv, loadDiv, 'Transport identity after AJAX');
        equal(window.moment, moment, 'Moment identity after AJAX');
        equal(moment.tz, timezone, 'Timezone identity after AJAX');
        equal(moment.duration.fn.format, durationFormat, 'Duration format identity after AJAX');
        equal(window.momentDurationFormatSetup, setup, 'Duration setup identity after AJAX');
        equal($.fn.timeago, timeago, 'Timeago identity after AJAX');
        equal(window.qq, qq, 'Uploader identity after AJAX');
        equal(qq.FineUploaderBasic, uploaderConstructor, 'Uploader constructor identity after AJAX');
        equal(window.Geohash, geohash, 'Geohash identity after AJAX');
        equal(window.regression, regression, 'Regression identity after AJAX');
        equal(window.ifvisible, ifvisible, 'Visibility identity after AJAX');
        equal(window.L.version, '1.9.4', 'Leaflet version');
        equal(typeof window.RunalyzeLeaflet.Routes.addRoute, 'function', 'Route API');
        equal(typeof window.RunalyzeLeaflet.getNewLayers, 'function', 'Layer API');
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
    assets = "".join(f'<link rel="stylesheet" href="/runalyze/{path.lstrip("/")}">' for path in entries["application"]["css"])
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
        if (document.querySelector('[data-runalyze-dashboard-url]')) {
            if (headline.closest('#ajax') || document.body.classList.contains('overlay')) {
                throw new Error('The admin page started inside a dialog');
            }
            headline.querySelector('a').click();
            return;
        }

        await until(() => document.querySelector('#ajax.small-window #account-settings'));
        if (headline.closest('#ajax') || !document.querySelector('#statistics-inner') || !document.querySelector('#panels .panel')) {
            throw new Error('The dialog replaced part of the dashboard');
        }
        document.querySelector('#ajax #close').click();
        await until(() => !document.body.classList.contains('overlay'));
        if (!jQuery('#headline, #statistics-inner, #panels .panel').toArray().every(element => jQuery(element).is(':visible'))) {
            throw new Error('Dashboard content is hidden after closing the dialog');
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
        (mount / "account-settings.html").write_text('<div id="account-settings">Account settings</div>', encoding="utf-8")
        _, responses = run_browser_fixture(browser, directory, "Admin menu")

    dashboard = responses.index(("/runalyze/dashboard.html", 200))
    dialog = responses.index(("/runalyze/account-settings.html", 200))
    assert dashboard < dialog, responses


if __name__ == "__main__":
    for prefix in ("", "/runalyze"):
        run_vite_runtime(sys.argv[1], prefix)
    run(sys.argv[1])
    run(sys.argv[1], animation=True)
    run(sys.argv[1], response_commands=True)
    run_bootstrap(sys.argv[1], standalone=False)
    run_bootstrap(sys.argv[1], standalone=True)
    run_iframe_resize(sys.argv[1])
    run_admin_menu(sys.argv[1])
    print("Dashboard, admin menu, response commands, overlay animations and shared iframe resize passed with the Vite runtime.")
