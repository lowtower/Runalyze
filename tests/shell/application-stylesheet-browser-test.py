"""Verify Vite application stylesheet layout and resource delivery in Chromium."""

import json
import re
import sys
import tempfile
from html import escape
from pathlib import Path

from stylesheet_browser_fixture import run_browser_fixture

ROOT = Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"

DASHBOARD = """
<div id="main">
    <div id="container">
        <div id="data-browser" class="panel">
            <div id="data-browser-inner">
                <h1>Activities <span class="right">December</span></h1>
                <div id="data-browser-container">
                    <table class="zebra-style sortable" id="activities">
                        <thead><tr><th class="tablesorter-header"><div>Sport</div></th><th>Distance</th></tr></thead>
                        <tbody><tr><td>Run</td><td>10 km</td></tr><tr class="highlight"><td>Ride</td><td>20 km</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div id="statistics" class="panel">
            <ul id="statistics-nav"><li class="active"><a href="#summary">Summary</a></li><li><a href="#other">Other</a></li></ul>
            <div id="statistics-inner" class="panel-content">
                <p class="okay">Saved</p>
                <div class="leaflet-container" id="map" style="width: 200px; height: 100px">
                    <div class="leaflet-top leaflet-left">
                        <div class="leaflet-control leaflet-bar"><a href="#zoom">+</a></div>
                        <div class="leaflet-control"><a class="leaflet-control-layers-toggle" href="#layers"></a></div>
                    </div>
                </div>
                <div id="icons">
                    <i class="fa fa-check" id="solid-icon"></i>
                    <i class="far fa-clock" id="regular-icon"></i>
                    <i class="fa fab fa-github" id="brand-icon"></i>
                    <i class="icons8-Running" id="sport-icon"></i>
                    <i class="weather weather-fair" id="weather-icon"></i>
                </div>
                <div class="loading" id="loading"></div>
            </div>
        </div>
        <div id="panels">
            <div class="panel"><div class="panel-heading"><h1>Calendar</h1></div><div class="panel-content">Panel content</div></div>
        </div>
    </div>
</div>
<div id="overlay"></div>
<div id="ajax-outer">
    <div id="ajax" class="panel" style="display: block">
        <a id="close" class="black-rounded-icon">x</a>
        <form>
            <fieldset>
                <legend data-runalyze-fieldset-toggle><button type="button">Search</button></legend>
                <div class="w50"><label for="distance">Distance</label><input id="distance" class="full-size" value="10"></div>
                <div class="w50"><label for="sport">Sport</label><select id="sport"><option>Run</option></select></div>
                <div class="w100">
                    <label for="sport-icon-choice">Icon</label>
                    <select id="sport-icon-choice" name="sport[img]" data-runalyze-sport-icon required>
                        <option value="icons8-Running" selected>icons8-Running</option>
                        <option value="icons8-Swimming">icons8-Swimming</option>
                    </select><details data-runalyze-sport-icon-picker open>
                        <summary aria-label="Icon: Running"><i class="icons8-Running" aria-hidden="true"></i><span>Running</span></summary>
                        <div>
                            <button type="button" aria-label="Running" aria-pressed="true"><i class="icons8-Running" aria-hidden="true"></i></button>
                            <button type="button" aria-label="Swimming" aria-pressed="false"><i class="icons8-Swimming" aria-hidden="true"></i></button>
                        </div>
                    </details>
                </div>
            </fieldset>
            <fieldset class="collapsed"><legend>Advanced</legend><div id="collapsed-fields">Hidden</div></fieldset>
            <input type="submit" value="Search">
        </form>
    </div>
</div>
"""

LOGIN = """
<header id="headline"><a class="tab logo" href="#home">RUNALYZE</a></header>
<div id="login-window" class="panel">
    <div class="installer-window-container">
        <form><fieldset><legend>Login</legend>
            <div class="w50"><label for="username">Username</label><input id="username" value="Runner"></div>
            <div class="w50"><label for="password">Password</label><input id="password" type="password"></div>
        </fieldset><input type="submit" value="Login"></form>
        <div id="login-panel"><a href="#register">Register</a></div>
        <div class="installer-footer-links">Links</div>
    </div>
</div>
"""

CHECKS = r"""
const assert = (condition, message) => {
    if (!condition) throw new Error(message);
};
const equal = (actual, expected, message) => {
    if (JSON.stringify(actual) !== JSON.stringify(expected)) {
        throw new Error(message + '\n' + JSON.stringify({actual, expected}));
    }
};
const common = {
    body: ['margin', 'padding', 'minWidth', 'fontFamily', 'fontSize', 'lineHeight', 'color', 'backgroundSize']
};
const dashboard = {
    '#container': ['position', 'minWidth'],
    '.panel': ['position', 'backgroundColor', 'margin', 'border'],
    '.panel-heading': ['padding', 'borderBottom', 'lineHeight'],
    '.panel-heading h1': ['display', 'fontSize', 'textTransform', 'color'],
    '#data-browser': ['overflowX', 'overflowY'],
    '#data-browser-inner h1': ['textAlign', 'color', 'borderBottom'],
    '#data-browser-inner h1 .right': ['display', 'float'],
    '#activities': ['borderCollapse', 'borderSpacing', 'margin', 'whiteSpace'],
    '#activities th': ['padding', 'backgroundColor', 'border', 'cursor'],
    '#activities tbody td': ['padding', 'verticalAlign'],
    '#activities tbody tr': ['backgroundColor'],
    '#activities .highlight': ['backgroundColor'],
    '#statistics-nav a': ['display', 'height', 'padding', 'color', 'borderRight'],
    'p.okay': ['padding', 'color', 'backgroundColor'],
    '#loading': ['minHeight', 'backgroundPosition', 'backgroundRepeat'],
    '#map': ['position', 'overflow', 'fontFamily'],
    '.leaflet-control': ['position', 'zIndex'],
    '.leaflet-bar a': ['width', 'height', 'lineHeight', 'backgroundColor', 'borderBottom'],
    '.leaflet-control-layers-toggle': ['width', 'height', 'backgroundImage'],
    '#overlay': ['display', 'position', 'backgroundColor', 'zIndex'],
    '#ajax-outer': ['display', 'position', 'overflowY', 'zIndex'],
    '#ajax': ['position', 'width', 'margin', 'overflowY', 'zIndex'],
    '#close': ['position', 'top', 'right', 'borderRadius', 'backgroundColor', 'color'],
    'fieldset': ['padding', 'borderTop'],
    'legend': ['color', 'margin', 'cursor'],
    'legend button': ['backgroundColor', 'fontFamily', 'color', 'padding', 'border'],
    'fieldset .w50': ['display', 'float', 'width', 'minHeight'],
    'fieldset label': ['display', 'float', 'width', 'fontWeight'],
    '#distance': ['padding', 'margin', 'border', 'borderRadius', 'backgroundColor', 'fontSize'],
    '#sport': ['padding', 'border', 'backgroundColor'],
    'input[type=submit]': ['backgroundColor', 'color', 'padding', 'minWidth'],
    '#collapsed-fields': ['display'],
    '#sport-icon-choice': ['display', 'visibility', 'padding', 'border']
};
const login = {
    '#headline': ['position', 'zIndex', 'backgroundColor', 'borderBottom', 'lineHeight'],
    '#headline .logo': ['display', 'width', 'height', 'margin', 'backgroundPosition', 'backgroundRepeat'],
    '#login-window': ['margin', 'backgroundColor', 'border'],
    '.installer-window-container': ['padding', 'position'],
    '#login-panel': ['position', 'width', 'borderLeft', 'borderTop', 'margin'],
    '#login-panel a': ['display', 'lineHeight', 'borderBottom'],
    'fieldset label': ['float', 'display', 'width'],
    '#username': ['width', 'margin', 'padding', 'border'],
    '.installer-footer-links': ['display', 'borderTop']
};
const pseudoProperties = ['content', 'fontFamily', 'fontWeight', 'fontSize', 'color', 'display', 'lineHeight'];
const icons = [
    ['#solid-icon', '::before', 'Font Awesome 7 Free', '900', 'node_modules/@fortawesome/fontawesome-free/webfonts/fa-solid-900.woff2'],
    ['#regular-icon', '::before', 'Font Awesome 7 Free', '400', 'node_modules/@fortawesome/fontawesome-free/webfonts/fa-regular-400.woff2'],
    ['#brand-icon', '::before', 'Font Awesome 7 Brands', '400', 'node_modules/@fortawesome/fontawesome-free/webfonts/fa-brands-400.woff2']
];
const resources = new Set();
const markerResources = {};
const assetPath = (source, prefix) => prefix + '/' + ASSETS['build/' + source].replace(/^\/+/, '');
const styleSnapshot = (style, keys) => Object.fromEntries(keys.map(key => [key, style[key]]));

async function checkSvgMask(browser, element, prefix, pseudo = '::before') {
    const style = browser.getComputedStyle(element, pseudo);
    const mask = /^url\("([^"]+)"\)$/.exec(style.maskImage);
    assert(mask, 'SVG mask missing: ' + element.className + pseudo);
    const url = new URL(mask[1]);
    assert(url.origin === location.origin && url.pathname.startsWith(prefix + '/build/'),
        'SVG mask must use a local build asset: ' + url);
    assert(parseFloat(style.width) > 0 && parseFloat(style.height) > 0, 'SVG mask has no size: ' + element.className);
    equal(style.backgroundColor, browser.getComputedStyle(element).color, 'Icon must inherit text color: ' + element.className);
    const image = new Image();
    image.src = url.href;
    await image.decode();
    assert(image.naturalWidth > 0 && image.naturalHeight > 0, 'SVG did not decode: ' + url);
    resources.add(url.pathname);
    return url.pathname;
}

async function snapshot(prefix, scenario, width) {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'display:block;border:0;height:1200px;width:' + width + 'px';
    const loaded = new Promise((resolve, reject) => {
        frame.onload = resolve;
        frame.onerror = reject;
    });
    frame.src = prefix + '/' + scenario + '.html';
    document.body.append(frame);
    try {
        await loaded;
        const browser = frame.contentWindow;
        const page = frame.contentDocument;
        equal(browser.innerWidth, width, 'Unexpected fixture viewport');
        const link = page.querySelector('link[rel="stylesheet"]');
        assert(link.sheet?.cssRules.length > 0, 'Application CSS did not load: ' + link.href);
        const stylesheet = prefix + '/' + STYLESHEET;
        equal(new URL(link.href).pathname, stylesheet, 'Incorrect stylesheet URL');
        resources.add(stylesheet);
        const computed = (selector, pseudo) => browser.getComputedStyle(page.querySelector(selector), pseudo);
        const images = scenario === 'dashboard'
            ? [['#loading', 'public/assets/v2.x/img/wait.gif']]
            : [['#headline .logo', 'public/assets/images/runalyze-logo-dark.svg']];
        for (const [selector, source] of images) {
            const background = /^url\("([^"]+)"\)$/.exec(computed(selector).backgroundImage);
            assert(background, 'Missing background: ' + selector);
            const url = new URL(background[1]);
            assert(url.origin === location.origin, 'Unexpected image origin: ' + url);
            equal(url.pathname, assetPath(source, prefix), 'Incorrect background URL: ' + selector);
            const image = new Image();
            image.src = url.href;
            await image.decode();
            assert(image.naturalWidth > 0 && image.naturalHeight > 0, 'Image did not decode: ' + url);
            resources.add(url.pathname);
        }

        const result = {};
        if (scenario === 'dashboard') {
            equal(computed('body').fontSize, '11px', 'Dashboard font size changed');
            equal(computed('body').paddingTop, '0px', 'Header spacing changed');
            equal(computed('.panel').position, 'relative', 'Panel positioning changed');
            equal(computed('#activities').borderCollapse, 'collapse', 'Table borders changed');
            equal(computed('#overlay').display, 'block', 'Overlay visibility changed');
            equal(computed('#ajax').position, width <= 800 ? 'fixed' : 'absolute', 'Overlay positioning changed');
            equal(computed('#collapsed-fields').display, 'none', 'Collapsed fieldset changed');
            equal(computed('.leaflet-control-layers-toggle').backgroundImage, 'none', 'Leaflet override changed');
            for (const [selector, pseudo, family, weight, source] of icons) {
                const style = computed(selector, pseudo);
                equal(style.fontFamily.replace(/["']/g, ''), family, 'Wrong icon family: ' + selector);
                equal(style.fontWeight, weight, 'Wrong icon weight: ' + selector);
                assert(style.content !== 'none' && style.content !== 'normal' && style.content.length > 2,
                    'Missing icon glyph: ' + selector);
                const faces = await page.fonts.load(weight + ' 16px "' + family + '"', style.content.slice(1, -1));
                assert(faces.length > 0 && faces.every(face => face.status === 'loaded'), 'Font failed to load: ' + family);
                const expected = assetPath(source, prefix);
                assert(browser.performance.getEntriesByType('resource').some(entry => new URL(entry.name).pathname === expected),
                    'Expected font not requested: ' + expected);
                resources.add(expected);
                result[selector + pseudo] = styleSnapshot(style, pseudoProperties);
            }
            for (const selector of ['#sport-icon', '#weather-icon', '[data-runalyze-sport-icon-picker] summary i']) {
                const element = page.querySelector(selector);
                await checkSvgMask(browser, element, prefix);
                result[selector + '::before'] = styleSnapshot(computed(selector, '::before'),
                    ['content', 'width', 'height', 'backgroundColor', 'display', 'verticalAlign']);
            }
            for (const [selector, pseudo] of [['legend', '::before'], ['p.okay', '::before'],
                ['#activities th div', '::after'], ['.leaflet-control-layers-toggle', '::before']]) {
                result[selector + pseudo] = styleSnapshot(computed(selector, pseudo), pseudoProperties);
            }
        } else {
            equal(computed('body').fontSize, '12px', 'Login font size changed');
            equal(computed('body').paddingTop, '41px', 'Header spacing changed');
            equal(computed('#headline').position, 'fixed', 'Header position changed');
            equal(computed('#login-panel').position, width <= 800 ? 'static' : 'absolute', 'Login panel layout changed');
        }

        await page.fonts.ready;
        await new Promise(resolve => browser.requestAnimationFrame(resolve));
        for (const [selector, keys] of Object.entries({...common, ...(scenario === 'dashboard' ? dashboard : login)})) {
            const element = page.querySelector(selector);
            assert(element, 'Missing fixture element ' + selector);
            const rect = element.getBoundingClientRect();
            result[selector] = {
                styles: styleSnapshot(browser.getComputedStyle(element), keys),
                rect: [rect.x, rect.y, rect.width, rect.height]
            };
        }
        return result;
    } finally {
        frame.remove();
    }
}

async function loadMapRuntime(browser) {
    const probe = browser.document.createElement('div');
    probe.hidden = true;
    probe.dataset.runalyzeMap = '{}';
    browser.document.body.append(probe);
    browser.Runalyze.reinit();
    for (let attempt = 0; !browser.RunalyzeLeaflet?.Routes && attempt < 100; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    probe.remove();
    browser.Runalyze.reinit();
    assert(browser.RunalyzeLeaflet?.Routes, 'Deferred map runtime did not load');
}

async function checkLeafletMarkers(prefix) {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'display:block;border:0;height:250px;width:300px';
    const loaded = new Promise((resolve, reject) => {
        frame.onload = resolve;
        frame.onerror = reject;
    });
    frame.src = prefix + '/leaflet-markers.html';
    document.body.append(frame);
    try {
        await loaded;
        const browser = frame.contentWindow;
        await loadMapRuntime(browser);
        const L = browser.L;
        equal(L.version, '1.9.4', 'Unexpected Leaflet version');
        const map = L.map(frame.contentDocument.getElementById('marker-map')).setView([50, 8], 13);
        try {
            const pane = map.getPane('overlayPane');
            pane.style.cssText = 'width:250px;height:200px;background:#ddd;pointer-events:auto';
            const submenu = frame.contentDocument.querySelector('#marker-menu .submenu');
            submenu.style.display = 'block';
            const link = submenu.querySelector('a');
            const rect = link.getBoundingClientRect();
            const x = rect.left + rect.width / 2;
            const y = rect.top + rect.height / 2;
            const mapRect = map.getContainer().getBoundingClientRect();
            assert(x > mapRect.left && x < mapRect.right && y > mapRect.top && y < mapRect.bottom,
                'Menu link must overlap the map in this regression fixture');
            assert(link.contains(frame.contentDocument.elementFromPoint(x, y)),
                'Leaflet pane obscures application dropdown');
            submenu.style.removeProperty('display');
            const zoom = map.getContainer().querySelector('.leaflet-control-zoom-in');
            const zoomRect = zoom.getBoundingClientRect();
            assert(zoom.contains(frame.contentDocument.elementFromPoint(
                zoomRect.left + zoomRect.width / 2, zoomRect.top + zoomRect.height / 2)),
                'Leaflet pane obscures native zoom controls');
            pane.style.cssText = '';

            const mapContainer = map.getContainer();
            const wasTouch = mapContainer.classList.contains('leaflet-touch');
            for (const touch of [false, true]) {
                mapContainer.classList.toggle('leaflet-touch', touch);
                const style = browser.getComputedStyle(zoom);
                const expected = touch ? '30px' : '26px';
                equal([style.width, style.height, style.lineHeight], [expected, expected, expected],
                    'Native zoom control dimensions changed');
            }
            mapContainer.classList.toggle('leaflet-touch', wasTouch);

            const marker = L.marker([50, 8]).addTo(map);
            const icon = marker.getElement();
            const shadow = map.getContainer().querySelector('img.leaflet-marker-shadow');
            assert(icon && shadow, 'Default Leaflet marker or shadow missing');
            const base = prefix + '/build/leaflet/images/';
            const defaults = L.Icon.Default.prototype.options;
            const urls = Object.fromEntries([
                ['marker-icon.png', defaults.iconUrl],
                ['marker-icon-2x.png', defaults.iconRetinaUrl],
                ['marker-shadow.png', defaults.shadowUrl]
            ].map(([name, url]) => [name, new URL(url, frame.contentDocument.baseURI).pathname]));
            equal(new URL(icon.src).pathname, urls[L.Browser.retina ? 'marker-icon-2x.png' : 'marker-icon.png'],
                'Incorrect default marker URL');
            equal(new URL(shadow.src).pathname, urls['marker-shadow.png'], 'Incorrect marker shadow URL');
            await Promise.all([icon.decode(), shadow.decode()]);
            for (const [name, url] of Object.entries(urls)) {
                assert(url.startsWith(prefix + '/build/'), 'Marker outside the mounted build directory: ' + url);
                const image = new browser.Image();
                image.src = url;
                await image.decode();
                assert(image.naturalWidth > 0 && image.naturalHeight > 0, 'Leaflet image failed to decode: ' + name);
                resources.add(url);
                markerResources[url] = name;
            }
        } finally {
            map.remove();
        }
    } finally {
        frame.remove();
    }
}

async function checkActivityMap(prefix) {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'display:block;border:0;height:500px;width:600px';
    const loaded = new Promise((resolve, reject) => {
        frame.onload = resolve;
        frame.onerror = reject;
    });
    frame.src = prefix + '/leaflet-markers.html';
    document.body.append(frame);
    try {
        await loaded;
        const browser = frame.contentWindow;
        const page = frame.contentDocument;
        await loadMapRuntime(browser);
        const {L, Runalyze, RunalyzeLeaflet: runtime} = browser;
        const host = page.createElement('div');
        host.id = 'container';
        host.style.cssText = 'display:none;min-width:0;padding:0';
        const container = page.createElement('div');
        container.id = 'activity-map';
        container.className = 'map';
        container.style.cssText = 'width:400px;height:250px';
        const positions = [[50, 8], [50.025, 8.035]];
        container.dataset.runalyzeMap = JSON.stringify({
            layer: 'Stamen', scroll: false, bounds: [],
            routes: [{id: 42, segments: [positions], routeOptions: {tooltip: '<strong>Course</strong>'}}],
            activeRoute: 42
        });
        host.append(container);
        page.body.append(host);

        const waitFor = async (condition, message) => {
            const deadline = browser.performance.now() + 3000;
            while (!condition()) {
                assert(browser.performance.now() < deadline, message);
                await new Promise(resolve => browser.requestAnimationFrame(resolve));
            }
        };

        Runalyze.Options.setMapboxLayerAuth('fixture-key');
        const mapbox = runtime.getNewLayers().MapboxOutdoor;
        Runalyze.Options.setMapboxLayerAuth('');
        mapbox.createTile = () => page.createElement('div');
        runtime.getNewLayers = () => ({OpenStreetMap: L.layerGroup()});
        Runalyze.init();
        assert(runtime.map() === null, 'Map mounted before its container was visible');
        host.style.display = 'block';
        await waitFor(() => runtime.map()?.getContainer() === container, 'Visible map did not initialize');
        const map = runtime.map();
        assert(map.hasLayer(runtime.Layers.OpenStreetMap), 'Retired stored layer did not fall back to OpenStreetMap');
        mapbox.addTo(map);
        const logo = container.querySelector('.leaflet-control-attribution .mapbox-attribution-logo');
        assert(logo, 'Mapbox attribution logo missing');
        const logoStyle = browser.getComputedStyle(logo);
        assert(logoStyle.backgroundImage.includes('mapbox-attribution-logo'), 'Mapbox logo asset not loaded');
        assert(logo.getBoundingClientRect().width > 0 && logo.getBoundingClientRect().height > 0, 'Mapbox logo not visible');
        mapbox.remove();
        assert(!container.querySelector('.mapbox-attribution-logo'), 'Mapbox logo remained after layer removal');
        const size = map.getSize();
        equal([size.x, size.y], [400, 250], 'Wrong initial map dimensions');
        for (const position of positions) {
            const point = map.latLngToContainerPoint(position);
            assert(point.x >= 15 && point.x <= size.x - 15 && point.y >= 15 && point.y <= size.y - 15,
                'Single route does not fit inside padded viewport');
        }
        const routePath = container.querySelector('.leaflet-overlay-pane path.leaflet-interactive');
        assert(routePath, 'Route SVG path missing');
        const routeBox = routePath.getBBox();
        assert(routeBox.width > 20 && routeBox.height > 20, 'Route collapsed to a point');

        const leaflet = browser.L;
        const routes = runtime.Routes;
        const position = {latlng: leaflet.latLng(positions[0])};
        let touchline;
        map.eachLayer(layer => { if (layer instanceof leaflet.Polyline && layer.options.interactive) touchline = layer; });
        for (const event of ['mouseover', 'click']) {
            touchline.fire(event, position);
            equal(container.querySelector('.leaflet-tooltip').textContent, 'Course', 'Route tooltip after ' + event);
            touchline.fire('mouseout', position);
            assert(!touchline.isTooltipOpen(), 'Route tooltip not closed after ' + event);
        }
        const line = container.querySelector('path.route-line');
        page.documentElement.style.setProperty('--color-chart-1', 'rgb(1, 2, 3)');
        equal(browser.getComputedStyle(line).stroke, 'rgb(1, 2, 3)', 'Route ignores the theme');

        assert(map.dragging.enabled() && map.doubleClickZoom.enabled() && map.keyboard.enabled(),
            'Native map interaction disabled');
        assert(!map.scrollWheelZoom.enabled(), 'Configured scroll-wheel preference ignored');

        const wheel = (element, deltaY) => {
            const rect = element.getBoundingClientRect();
            const x = Math.round(rect.left + rect.width / 2);
            const y = Math.round(rect.top + rect.height / 2);
            const target = page.elementFromPoint(x, y);
            assert(element.contains(target), 'Wheel input target is not on the map');
            const event = new browser.WheelEvent('wheel', {
                bubbles: true, cancelable: true, deltaY, deltaMode: 0,
                clientX: x, clientY: y, view: browser
            });
            target.dispatchEvent(event);
            return event;
        };
        const assertWheelZoom = async (activeMap, deltaY) => {
            const previous = activeMap.getZoom();
            let finished = false;
            activeMap.once('zoomend', () => { finished = true; });
            assert(wheel(activeMap.getContainer(), deltaY).defaultPrevented, 'Enabled wheel event was not consumed');
            await waitFor(() => finished, 'Wheel zoom did not finish');
            assert(deltaY < 0 ? activeMap.getZoom() > previous : activeMap.getZoom() < previous,
                'Wheel zoom moved in the wrong direction');
        };
        const disabledZoom = map.getZoom();
        assert(!wheel(container, -120).defaultPrevented, 'Disabled wheel zoom prevented page scrolling');
        await new Promise(resolve => browser.setTimeout(resolve, map.options.wheelDebounceTime + 300));
        equal(map.getZoom(), disabledZoom, 'Disabled wheel changed the zoom');

        const initialZoom = map.getZoom();
        let zoomFinished = false;
        map.once('zoomend', () => { zoomFinished = true; });
        container.querySelector('.leaflet-control-zoom-in').click();
        // Leaflet updates getZoom() before its animated zoom has ended.
        await waitFor(() => zoomFinished, 'Zoom animation did not finish');
        equal(map.getZoom(), initialZoom + 1, 'Zoom button did not zoom');
        assert(!map.getPane('mapPane').classList.contains('leaflet-zoom-anim'),
            'Map pane is still blocking dragging after zoomend');

        map.options.inertia = false;
        const center = map.getCenter();
        const dragEvents = [];
        map.on('dragstart drag dragend', event => dragEvents.push(event.type));
        const rect = container.getBoundingClientRect();
        const x = rect.left + rect.width / 2;
        const y = rect.top + rect.height / 2;
        const target = page.elementFromPoint(x, y);
        assert(container.contains(target), 'Map cannot receive pointer input');
        const mouse = (type, dx, dy, buttons) => {
            const event = new browser.MouseEvent(type, {
                bubbles: true, cancelable: true, button: 0, buttons, clientX: x + dx, clientY: y + dy,
                view: browser
            });
            // Synthetic events do not populate the legacy MouseEvent.which property.
            Object.defineProperty(event, 'which', {value: buttons ? 1 : 0});
            return event;
        };
        target.dispatchEvent(mouse('mousedown', 0, 0, 1));
        target.dispatchEvent(mouse('mousemove', 25, 10, 1));
        target.dispatchEvent(mouse('mousemove', 75, 35, 1));
        await new Promise(resolve => browser.requestAnimationFrame(resolve));
        target.dispatchEvent(mouse('mouseup', 75, 35, 0));
        await waitFor(() => dragEvents.includes('dragend'), 'Drag gesture did not finish');
        equal(dragEvents[0], 'dragstart', 'Drag gesture did not start');
        assert(dragEvents.includes('drag'), 'Drag gesture did not move');
        assert(!map.getCenter().equals(center), 'Dragging did not pan the map');

        const pannedCenter = map.getCenter();
        const zoom = map.getZoom();
        container.style.width = '450px';
        await waitFor(() => map.getSize().x === 450, 'Map size was not invalidated after layout change');
        equal(map.getZoom(), zoom, 'Resize reset the user zoom');
        assert(map.getCenter().distanceTo(pannedCenter) < 100, 'Resize reset the panned map center');
        Runalyze.reinit();
        assert(runtime.map() === map, 'Reinit replaced the live map');
        equal(map.getZoom(), zoom, 'Reinit reset the user zoom');

        runtime.enterFullscreen();
        assert(map.scrollWheelZoom.enabled(), 'Fullscreen did not enable wheel zoom');
        await assertWheelZoom(map, -120);
        await assertWheelZoom(map, 120);
        runtime.exitFullscreen();
        assert(!map.scrollWheelZoom.enabled(), 'Fullscreen exit did not restore disabled preference');
        assert(!wheel(container, -120).defaultPrevented, 'Fullscreen exit prevented normal scrolling');

        const replacement = page.createElement('div');
        replacement.id = container.id;
        replacement.className = 'map';
        replacement.style.cssText = 'width:400px;height:250px';
        replacement.dataset.runalyzeMap = JSON.stringify({
            ...JSON.parse(container.dataset.runalyzeMap), scroll: true
        });
        container.replaceWith(replacement);
        Runalyze.reinit();
        const enabledMap = runtime.map();
        assert(enabledMap.getContainer() === replacement, 'Replacement map did not initialize');
        assert(enabledMap.scrollWheelZoom.enabled(), 'Enabled preference did not reach Leaflet');
        await assertWheelZoom(enabledMap, -120);
        await assertWheelZoom(enabledMap, 120);
        runtime.enterFullscreen();
        runtime.exitFullscreen();
        assert(enabledMap.scrollWheelZoom.enabled(), 'Fullscreen exit disabled an enabled preference');
        equal(browser.L === leaflet && browser.RunalyzeLeaflet === runtime && runtime.Routes === routes,
            true, 'Map replacement changed the Leaflet runtime');

        const network = page.createElement('div');
        network.id = 'route-network';
        network.className = 'map';
        network.style.cssText = 'width:400px;height:250px';
        const networkPositions = [[[48.1, 11.5], [48.2, 11.6]], [[52.4, 8], [52.5, 13.3]]];
        network.dataset.runalyzeMap = JSON.stringify({
            layer: 'OpenStreetMap', scroll: true, bounds: [[48.1, 8], [52.5, 13.3]],
            boundsBeforeRoutes: false, boundsPadding: [16, 16],
            routes: networkPositions.map((segment, id) => ({
                id, segments: [segment], routeOptions: {autofit: false}
            }))
        });
        replacement.replaceWith(network);
        Runalyze.reinit();
        const networkMap = runtime.map();
        assert(networkMap.getContainer() === network, 'Route network did not initialize');
        let routeCount = 0;
        networkMap.eachLayer(layer => { if (layer.options.className === 'route-line') routeCount++; });
        equal(routeCount, 2, 'Expected two network routes');
        const networkSize = networkMap.getSize();
        for (const position of networkPositions.flat()) {
            const point = networkMap.latLngToContainerPoint(position);
            assert(point.x >= 15 && point.x <= networkSize.x - 15
                && point.y >= 15 && point.y <= networkSize.y - 15, 'Network route outside padded viewport');
        }
    } finally {
        frame.remove();
    }
}

async function checkAllSvgIcons(prefix) {
    const frame = document.createElement('iframe');
    const loaded = new Promise((resolve, reject) => {
        frame.onload = resolve;
        frame.onerror = reject;
    });
    frame.src = prefix + '/svg-icons.html';
    document.body.append(frame);
    try {
        await loaded;
        const browser = frame.contentWindow;
        const page = frame.contentDocument;
        const weather = ['weather-sun', 'weather-moon', 'weather-fair', 'weather-fair-night',
            'weather-cloudy', 'weather-cloudy weather-night', 'weather-changeable', 'weather-changeable-night',
            'weather-drizzle', 'weather-drizzle weather-night', 'weather-snowy', 'weather-snowy weather-night',
            'weather-showers', 'weather-showers weather-night', 'weather-mist', 'weather-thunder',
            'weather-thunder-night', 'weather-windy'];
        for (const mode of ['legacy', 'ui']) {
            const container = page.createElement('div');
            container.className = mode === 'ui' ? 'ui' : '';
            page.body.append(container);
            for (const theme of ['light', 'dark']) {
                page.documentElement.dataset.theme = theme;
                const color = theme === 'light' ? 'rgb(35, 40, 45)' : 'rgb(220, 225, 230)';
                container.replaceChildren();
                const add = classes => {
                    const icon = page.createElement('i');
                    icon.className = classes;
                    icon.style.color = color;
                    container.append(icon);
                    return icon;
                };
                const fallback = await checkSvgMask(browser, add('icons8-Unknown'), prefix);
                for (const classes of SPORT_CLASSES) {
                    const icon = add(classes);
                    const mask = await checkSvgMask(browser, icon, prefix);
                    const selected = {'icons8-Running': 'directions_run', 'icons8-Regular-Biking': 'directions_bike'}[classes];
                    if (selected) equal(mask, assetPath('lib/material-symbols-rounded/' + selected + '.svg', prefix),
                        'Selected Material Symbols sport icon: ' + classes);
                    if (classes !== 'icons8-Sports-Mode') {
                        assert(mask !== fallback, 'Known sport unexpectedly uses fallback: ' + classes);
                    }
                }
                for (const classes of weather) {
                    const icon = add('weather ' + classes);
                    const mask = await checkSvgMask(browser, icon, prefix);
                    const selected = {'weather-sun': 'sunny', 'weather-cloudy': 'cloud'}[classes];
                    if (selected) equal(mask, assetPath('lib/material-symbols-rounded/' + selected + '.svg', prefix),
                        'Selected Material Symbols weather icon: ' + classes);
                    if (classes.endsWith(' weather-night') || ['weather-changeable', 'weather-changeable-night', 'weather-thunder-night'].includes(classes)) {
                        const overlay = await checkSvgMask(browser, icon, prefix, '::after');
                        const symbol = classes === 'weather-changeable' ? 'sunny' : 'bedtime';
                        equal(overlay, assetPath('lib/material-symbols-rounded/' + symbol + '.svg', prefix), 'Day/night weather marker: ' + classes);
                    }
                }
                const unknown = add('weather');
                equal(browser.getComputedStyle(unknown, '::before').maskImage, 'none', 'Unknown weather should be blank');
            }
            container.remove();
        }
    } finally {
        frame.remove();
    }
}

async function run() {
    try {
        for (const scenario of ['dashboard', 'login']) {
            for (const width of [1280, 900, 480]) {
                const baseline = await snapshot('', scenario, width);
                const actual = await snapshot('/runalyze', scenario, width);
                for (const selector of Object.keys(baseline)) {
                    equal(actual[selector], baseline[selector],
                        [scenario, width, '/runalyze', selector].join(' '));
                }
            }
        }
        await checkAllSvgIcons('');
        await checkAllSvgIcons('/runalyze');
        await checkLeafletMarkers('');
        await checkLeafletMarkers('/runalyze');
        await checkActivityMap('');
        await checkActivityMap('/runalyze');
        await report({passed: true, resources: [...resources], markerResources});
    } catch (error) {
        await report({error: error.stack || String(error), resources: [...resources]});
    }
}
const report = result => fetch('/result', {method: 'POST', body: JSON.stringify(result)});
run();
"""


def run(browser):
    manifest = json.loads((PUBLIC / "build/entrypoints.json").read_text(encoding="utf-8"))
    assert manifest["isProd"] is True
    entry = manifest["entryPoints"]["application"]
    assert entry["js"] == [] and len(entry["css"]) == 1, entry
    stylesheet = entry["css"][0].lstrip("/")
    assets = json.loads((PUBLIC / "build/manifest.json").read_text(encoding="utf-8"))

    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        for prefix in ("", "runalyze"):
            mount = directory / prefix
            mount.mkdir(exist_ok=True)
            for name in ("assets", "vendor", "build"):
                (mount / name).symlink_to(PUBLIC / name, target_is_directory=True)
            href = "/" + (prefix + "/" if prefix else "") + stylesheet
            base = "/" + (prefix + "/" if prefix else "")
            scripts = manifest["entryPoints"]["runtime-full"]["js"]
            assert scripts
            tags = "".join(
                f'<script type="module" src="{escape(base + path.lstrip("/"), quote=True)}"></script>'
                for path in scripts
            )
            (mount / "leaflet-markers.html").write_text(
                '<!doctype html><meta charset="utf-8">'
                + f'<link rel="stylesheet" href="{escape(href, quote=True)}">'
                + tags
                + '<div class="panel" style="width:250px">'
                + '<div class="panel-heading"><div class="panel-menu" id="marker-menu">'
                + '<ul><li class="with-submenu"><span class="link">Sport</span>'
                + '<ul class="submenu"><li><a href="#running">Running</a></li></ul></li></ul>'
                + '</div><h1>Routes</h1></div>'
                + '<div id="marker-map" style="width:250px;height:200px"></div></div>',
                encoding="utf-8",
            )
            ui = "/" + (prefix + "/" if prefix else "") + manifest["entryPoints"]["ui"]["css"][0].lstrip("/")
            (mount / "svg-icons.html").write_text(
                '<!doctype html><meta charset="utf-8">'
                + f'<link rel="stylesheet" href="{escape(href, quote=True)}">'
                + f'<link rel="stylesheet" href="{escape(ui, quote=True)}"><body></body>',
                encoding="utf-8",
            )
            for scenario, body_id, markup in (("dashboard", "home", DASHBOARD), ("login", "installer", LOGIN)):
                body_class = ' class="overlay"' if scenario == "dashboard" else ""
                (mount / f"{scenario}.html").write_text(
                    '<!doctype html><meta charset="utf-8">'
                    '<meta name="viewport" content="width=device-width, initial-scale=1">'
                    + f'<link rel="stylesheet" href="{escape(href, quote=True)}">'
                    + f'<body id="{body_id}"{body_class}>' + markup,
                    encoding="utf-8",
                )

        sport_type = (ROOT / "src/Form/Settings/SportType.php").read_text(encoding="utf-8")
        sport_classes = re.findall(r"'(icons8-[A-Za-z0-9-]+)'", sport_type.split("private const array ICON_CLASSES = [", 1)[1].split("];", 1)[0])
        assert len(sport_classes) == len(set(sport_classes)) == 35
        (directory / "index.html").write_text(
            '<!doctype html><meta charset="utf-8"><body><script>'
            + "const SPORT_CLASSES = " + json.dumps(sport_classes) + ";\n"
            + "const STYLESHEET = " + json.dumps(stylesheet) + ";\n"
            + "const ASSETS = " + json.dumps(assets) + ";\n"
            + CHECKS + "</script>",
            encoding="utf-8",
        )
        report, responses = run_browser_fixture(browser, directory, "Application stylesheet (Vite)")

    resources = set(report["resources"])
    svg_assets = {
        built for source, built in assets.items()
        if source.startswith(("build/lib/material-symbols-rounded/",
                              "build/node_modules/@fortawesome/fontawesome-free/svgs/solid/"))
    }
    assert svg_assets, "Expected built sport and weather SVGs"
    expected_masks = {prefix + "/" + built.lstrip("/") for prefix in ("", "/runalyze") for built in svg_assets}
    assert expected_masks <= resources, expected_masks - resources
    assert len(resources) == 2 * (9 + len(svg_assets)), resources
    assert all((resource, 200) in responses for resource in resources), (resources, responses)
    markers = report["markerResources"]
    assert len(markers) == 6, markers
    for url, name in markers.items():
        relative = url.removeprefix("/runalyze").lstrip("/")
        assert (PUBLIC / relative).read_bytes() == (ROOT / "node_modules/leaflet/dist/images" / name).read_bytes(), url
    assert not any("scripts.min.js" in path for path, _ in responses), responses
    for prefix in ("", "/runalyze"):
        assert all(
            (f"{prefix}/{path.lstrip('/')}", 200) in responses
            for path in manifest["entryPoints"]["runtime-full"]["js"]
        ), responses
    print("Application styles, map interactions and HTTP resources verified with Vite at root and /runalyze.")


if __name__ == "__main__":
    run(sys.argv[1])
