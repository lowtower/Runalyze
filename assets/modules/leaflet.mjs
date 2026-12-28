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

    function initTooltip() {
        object.on('mouseover', () => {
            const target = container();
            if (!target.find('#polyline-info').length) {
                $('<div id="polyline-info" class="tooltip right" style="display:none;"><div class="tooltip-arrow"></div><div class="tooltip-inner"></div></div>').appendTo(target);
            }
        });
        object.on('mouseout', () => {
            container().find('#polyline-info').remove();
        });
    }

    self.init = function (newId, options) {
        if (object !== null) {
            self.Routes.removeAllRoutes();
            self.Routes.deletePosMarker();

            try {
                object.remove();
            } catch (error) {
                // Preserve recovery when the previous container was removed by AJAX.
            }
        }

        self.Layers = self.getNewLayers();
        mapOptions = $.extend({scrollWheelZoom: false}, options);
        id = newId;
        object = leaflet.map(id, mapOptions).addLayer(self.Layers[defaultLayer] || self.Layers[Object.keys(self.Layers)[0]]);

        initControls();
        initTooltip();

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
        object.invalidateSize({debounceMoveend: true});
    };

    self.exitFullscreen = function () {
        container().removeClass('fullscreen').find('.leaflet-control-zoom-full > i').addClass('fa-expand').removeClass('fa-compress');
        if (!mapOptions.scrollWheelZoom) {
            object.scrollWheelZoom.disable();
        }
        object.invalidateSize({debounceMoveend: true});
    };

    return self;
}
