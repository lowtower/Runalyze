/*
 * Additional features for Leaflet
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createLeaflet({ $, leaflet, runalyze }) {
    const self = {};
    let id = '';
    let object = null;
    let defaultLayer = 'OpenStreetMap';
    let mapOptions = {scrollWheelZoom: false};
    // One finger scrolls the page, two fingers move and zoom the map.
    const isTouchscreen = globalThis.matchMedia('(pointer: coarse)').matches;

    function container() {
        return $(object.getContainer());
    }

    function initControls() {
        leaflet.control.layers(self.Layers).addTo(object);
        leaflet.control.scale({imperial: false}).addTo(object);

        $('<a class="leaflet-control-zoom-full" href="#"><i class="fa fa-expand"></i></a>')
            .attr('title', runalyze.Options.text('fullscreen'))
            .on('click', event => {
                event.preventDefault();
                self.toggleFullscreen();
            })
            .insertAfter(container().find('.leaflet-control-zoom-in'));

        object.on('baselayerchange', event => {
            if (defaultLayer !== event.name) {
                self.setDefaultLayer(event.name);
                runalyze.Config.setLeafletLayer(event.name);
            }
        });
    }

    self.destroy = function () {
        if (object !== null) {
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
        mapOptions = $.extend({scrollWheelZoom: false, dragging: !isTouchscreen}, options);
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

    self.toggleFullscreen = function () {
        if (container().hasClass('fullscreen')) {
            self.exitFullscreen();
        } else {
            self.enterFullscreen();
        }
    };

    self.enterFullscreen = function () {
        container().addClass('fullscreen').find('.leaflet-control-zoom-full > i').removeClass('fa-expand').addClass('fa-compress');
        object.scrollWheelZoom.enable();
        object.dragging.enable();
        object.invalidateSize({debounceMoveend: true});
    };

    self.exitFullscreen = function () {
        container().removeClass('fullscreen').find('.leaflet-control-zoom-full > i').addClass('fa-expand').removeClass('fa-compress');
        if (!mapOptions.scrollWheelZoom) {
            object.scrollWheelZoom.disable();
        }
        if (!mapOptions.dragging) {
            object.dragging.disable();
        }
        object.invalidateSize({debounceMoveend: true});
    };

    return self;
}
