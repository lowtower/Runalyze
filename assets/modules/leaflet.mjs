/*
 * Additional features for Leaflet
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
import { pageOptions } from './options.mjs';
import { createLayers } from './leaflet-layers.mjs';
import { createRoutes } from './leaflet-routes.mjs';

export function createLeaflet({ leaflet, config, browser }) {
    let object = null;
    const self = {
        leaflet,
        getNewLayers: () => createLayers(leaflet, pageOptions),
        Routes: createRoutes(leaflet, () => object)
    };
    let id = '';
    let defaultLayer = 'OpenStreetMap';
    let mapOptions = {scrollWheelZoom: false};
    // One finger scrolls the page, two fingers move and zoom the map.
    const isTouchscreen = browser.matchMedia('(pointer: coarse)').matches;

    let fullscreenButton;

    function initControls() {
        leaflet.control.layers(self.Layers).addTo(object);
        leaflet.control.scale({imperial: false}).addTo(object);

        fullscreenButton = browser.document.createElement('button');
        fullscreenButton.type = 'button';
        fullscreenButton.className = 'leaflet-control-zoom-full';
        fullscreenButton.title = pageOptions.text('fullscreen');
        fullscreenButton.setAttribute('aria-label', fullscreenButton.title);
        fullscreenButton.setAttribute('aria-pressed', 'false');
        const icon = browser.document.createElement('i');
        icon.className = 'fa fa-expand';
        icon.setAttribute('aria-hidden', 'true');
        fullscreenButton.append(icon);
        fullscreenButton.addEventListener('click', self.toggleFullscreen);
        object.getContainer().querySelector('.leaflet-control-zoom-in')?.after(fullscreenButton);

        object.on('baselayerchange', event => {
            if (defaultLayer !== event.name) {
                self.setDefaultLayer(event.name);
                config?.setLeafletLayer(event.name);
            }
        });
    }

    self.destroy = function () {
        if (object !== null) {
            object.getContainer().classList.remove('fullscreen');
            fullscreenButton = null;
            self.Routes.removeAllRoutes();
            self.Routes.deletePosMarker();

            try {
                object.remove();
            } catch (error) {
                // Preserve recovery when the previous container was removed by AJAX.
            }
            object = null;
            id = '';
        }
    };

    self.init = function (newId, options) {
        self.destroy();

        self.Layers = self.getNewLayers();
        mapOptions = {scrollWheelZoom: false, dragging: !isTouchscreen, ...options};
        id = newId;
        object = leaflet.map(id, mapOptions).addLayer(self.Layers[defaultLayer] || self.Layers[Object.keys(self.Layers)[0]]);

        initControls();

        return self;
    };

    self.map = () => object;
    self.id = () => id;

    self.setDefaultLayer = function (layer) {
        defaultLayer = layer;
        return self;
    };

    function setFullscreen(enabled) {
        object.getContainer().classList.toggle('fullscreen', enabled);
        fullscreenButton.setAttribute('aria-pressed', String(enabled));
        const icon = fullscreenButton.firstElementChild;
        icon.classList.toggle('fa-expand', !enabled);
        icon.classList.toggle('fa-compress', enabled);
        for (const handler of ['scrollWheelZoom', 'dragging']) {
            if (enabled || mapOptions[handler]) {
                object[handler].enable();
            } else {
                object[handler].disable();
            }
        }
        object.invalidateSize({debounceMoveend: true});
    }

    self.toggleFullscreen = () => setFullscreen(!object.getContainer().classList.contains('fullscreen'));
    self.enterFullscreen = () => setFullscreen(true);
    self.exitFullscreen = () => setFullscreen(false);

    return self;
}
