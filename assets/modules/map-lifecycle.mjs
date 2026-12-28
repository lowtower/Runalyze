function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[character]);
}

function formatterFor(descriptor) {
    switch (descriptor.kind) {
        case 'distance':
            if (!Number.isFinite(descriptor.multiplier) || typeof descriptor.unit !== 'string') {
                throw new Error('Invalid distance formatter');
            }
            return value => (value * descriptor.multiplier).toFixed(2) + '&nbsp;' + escapeHtml(descriptor.unit);
        case 'elapsed-time':
            return value => new Date(value * 1000).toISOString().slice(11, 19);
        default:
            throw new Error('Unknown route formatter');
    }
}

function iconFor(descriptor, routes) {
    switch (descriptor.type) {
        case 'distance':
            if (!Number.isFinite(descriptor.distance)) {
                throw new Error('Invalid distance marker');
            }
            return routes.distIcon(descriptor.distance);
        case 'start':
            return routes.startIcon();
        case 'end':
            return routes.endIcon();
        case 'pause':
            return routes.pauseIcon();
        default:
            throw new Error('Unknown route marker');
    }
}

export function prepareRoute(data, leaflet, routes) {
    if (!Number.isSafeInteger(data.id) || !Array.isArray(data.segments)) {
        throw new Error('Invalid route data');
    }

    const options = data.routeOptions || {};
    const route = {
        segments: data.segments,
        segmentsInfo: data.segmentsInfo || [],
        segmentsInfoLabels: (data.segmentsInfoLabels || []).map(label => label === false ? false : escapeHtml(label)),
        segmentsInfoFunctions: (data.segmentsInfoFormatters || []).map(formatterFor),
        markertopush: (data.markers || []).map(marker => leaflet.marker(marker.position, {
            icon: iconFor(marker.icon, routes),
            keyboard: false,
            tooltip: marker.tooltip
        }))
    };

    for (const key of ['autofit', 'visible', 'hoverable', 'options', 'tooltip']) {
        if (Object.prototype.hasOwnProperty.call(options, key)) {
            route[key] = options[key];
        }
    }

    return route;
}

export function createMapLifecycle({ $, browser, leaflet, runtime }) {
    const initialized = new WeakSet();
    const observed = new Set();
    let iframeContainer = null;

    function hasSize(container) {
        return container.clientWidth > 0 && container.clientHeight > 0;
    }

    function stopObserving(container) {
        observer.unobserve(container);
        observed.delete(container);
    }

    const observer = new browser.ResizeObserver(entries => {
        for (const {target: container} of entries) {
            if (!container.isConnected) {
                stopObserving(container);
                continue;
            }

            if (!hasSize(container)) {
                continue;
            }

            if (!initialized.has(container)) {
                initializeMaps();
            } else if (runtime.map()?.getContainer() === container) {
                // Keep the user's zoom and geographic center when the layout changes.
                runtime.map().invalidateSize({animate: false, debounceMoveend: true});
            } else {
                stopObserving(container);
            }
        }
    });

    function resizeIframe() {
        if (!iframeContainer?.isConnected || runtime.map()?.getContainer() !== iframeContainer) {
            return;
        }

        const map = $(iframeContainer);
        map.height($(browser).innerHeight() - $('body').outerHeight() + map.height() - 20);
        runtime.map().invalidateSize();
        runtime.Routes.fitTo(runtime.Routes.routeid);
    }

    function mount(container) {
        const data = JSON.parse(container.getAttribute('data-runalyze-map'));
        const routes = runtime.Routes;
        const prepared = (data.routes || []).map(route => [route.id, prepareRoute(route, leaflet, routes)]);

        runtime.setDefaultLayer(data.layer);
        runtime.init(container.id, { scrollWheelZoom: data.scroll === true });

        const map = runtime.map();
        const fitBounds = () => map.fitBounds(data.bounds, {
            animate: false,
            padding: data.boundsPadding || [0, 0]
        });

        if (data.boundsBeforeRoutes && data.bounds?.length) {
            fitBounds();
        }

        for (const [id, route] of prepared) {
            routes.addRoute(id, route);
        }

        if (!data.boundsBeforeRoutes && data.bounds?.length) {
            map.invalidateSize({pan: false, animate: false});
            fitBounds();
        }

        if (data.activeRoute !== undefined && data.activeRoute !== null) {
            routes.routeid = data.activeRoute;
        }

        if (data.resizeIframe && prepared.some(([id]) => id === data.activeRoute)) {
            iframeContainer = container;
            browser.addEventListener('resize', resizeIframe);
            resizeIframe();
        }
    }

    function initializeMaps() {
        if (iframeContainer && (!iframeContainer.isConnected || runtime.map()?.getContainer() !== iframeContainer)) {
            browser.removeEventListener('resize', resizeIframe);
            iframeContainer = null;
        }

        for (const container of observed) {
            if (!container.isConnected || (initialized.has(container) && runtime.map()?.getContainer() !== container)) {
                stopObserving(container);
            }
        }

        for (const container of browser.document.querySelectorAll('[data-runalyze-map]')) {
            if (initialized.has(container)) {
                continue;
            }

            if (!observed.has(container)) {
                observer.observe(container);
                observed.add(container);
            }

            // Leaflet must measure the actual map dimensions before its first fit.
            if (!hasSize(container)) {
                continue;
            }

            initialized.add(container);

            try {
                mount(container);
            } catch (error) {
                stopObserving(container);
                container.style.height = 'auto';
                container.textContent = container.getAttribute('data-map-error') || 'There was a problem trying to show the map.';
                browser.console.error(error);
            }
        }
    }

    return initializeMaps;
}
