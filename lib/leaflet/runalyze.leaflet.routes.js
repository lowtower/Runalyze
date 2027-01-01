/*
 * Additional features for Leaflet
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
RunalyzeLeaflet.Routes = (function($, parent, Math){

    // Public

    var self = {
        routeid: 0
    };


    // Private

    var positionMarker;
    var epsilonKM = 0.01;
    var maxBisectionIterations = 20;
    var minZoomForMarker = 13;

    var objects = {};

    var options = {
        // Routes without an own color use the theme, see lib/less/runalyze-leaflet.less.
        theme: {
            className: 'route-line'
        },

        defaults: {
            weight: 3,
            opacity: 1,
            interactive: false
        },

        casing: {
            className: 'route-casing',
            weight: 7,
            interactive: false
        },

        // The line itself is too thin for a finger.
        touch: {
            weight: 24,
            opacity: 0,
            bubblingMouseEvents: false
        }
    };


    // Private Methods

    function pushMarker(id, marker) {
        objects[id].marker.push(marker);

        if (marker.options.tooltip) {
            marker.bindTooltip(marker.options.tooltip, {direction: 'top', offset: [0, -8]});
        }
    }

    function decideMarkerVisibility() {
        for (var id in objects) {
            if (objects[id].visible && parent.map().getZoom() >= minZoomForMarker)
                parent.map().addLayer( objects[id].markergroup );
            else
                parent.map().removeLayer( objects[id].markergroup );
        }
    }

    function bindTooltip(route) {
        if (!route.segmentsInfo.length && !route.tooltip) {
            return;
        }

        route.touchline.bindTooltip(route.tooltip || '', {sticky: true});
        route.touchline.on('mouseover mousemove click', function(e) {
            route.polyline.setStyle({weight: route.options.weight + 2});

            if (route.segmentsInfo.length) {
                var nearest = nearestPoint(route, e.latlng);
                route.touchline.setTooltipContent(describe(route, nearest.info));
                setPositionMarker(nearest.position);
            }
        });
        route.touchline.on('mouseout', function() {
            route.polyline.setStyle({weight: route.options.weight});

            if (route.segmentsInfo.length) {
                self.unsetPosMarker();
            }
        });
    }

    function nearestPoint(route, latlng) {
        var longitudeScale = Math.cos(latlng.lat * Math.PI / 180);
        var nearest = {distance: Infinity};

        route.segments.forEach(function(segment, s) {
            segment.forEach(function(position, p) {
                var distance = Math.hypot(position[0] - latlng.lat, (position[1] - latlng.lng) * longitudeScale);

                if (distance < nearest.distance) {
                    nearest = {distance: distance, position: position, info: route.segmentsInfo[s][p]};
                }
            });
        });

        return nearest;
    }

    function describe(route, info) {
        return route.segmentsInfoLabels.map(function(label, i) {
            var format = route.segmentsInfoFunctions[i];

            return label ? '<strong>' + label + ':</strong> ' + (format ? format(info[i]) : info[i]) : '';
        }).filter(Boolean).join('<br>');
    }

    function setPositionMarker(pos) {
        if (parent.map()) {
            if (!positionMarker) {
                positionMarker = L.marker(pos, {
                    icon: self.posIcon(),
                    interactive: false,
                    keyboard: false
                }).addTo(parent.map());
            } else {
                positionMarker.setLatLng(pos);
            }
        }
    }


    // Public Methods

    self.addRoute = function(id, object) {
        object.segments = object.segments || [];
        object.segmentsInfoLabels = object.segmentsInfoLabels || [];
        object.segmentsInfoFunctions = object.segmentsInfoFunctions || [];
        object.segmentsInfo = object.segmentsInfo || [];
        object.marker = object.marker || [];
        object.markertopush = object.markertopush || [];
        object.markergroup = L.layerGroup();
        object.visible = object.visible !== false;
        object.hoverable = object.hoverable !== false;
        object.autofit = object.autofit !== false;
        object.options = $.extend({}, options.defaults, object.options && object.options.color ? {} : options.theme, object.options);
        object.polyline = L.polyline(object.segments, object.options);
        object.touchline = L.polyline(object.segments, options.touch);
        object.lines = L.layerGroup(object.casing === false ? [object.polyline] : [L.polyline(object.segments, options.casing), object.polyline]);

        objects[id] = object;

        for (var i in object.markertopush)
            pushMarker(id, object.markertopush[i]);

        objects[id].markergroup = L.layerGroup(objects[id].marker);

        if (object.hoverable) {
            object.lines.addLayer(object.touchline);
            bindTooltip(object);
        }

        if (object.visible)
            self.showRoute(id);

        parent.map().on('zoomend', decideMarkerVisibility);
    };

    self.fitTo = function(id) {
        var map = parent.map();
        map.invalidateSize({animate: false, debounceMoveend: true});
        map.fitBounds(objects[id].polyline.getBounds(), {animate: false, padding: [16, 16]});

        decideMarkerVisibility();
    };

    self.showRoute = function(id) {
        parent.map().addLayer( objects[id].lines );

        if (parent.map().getZoom() >= minZoomForMarker)
            parent.map().addLayer( objects[id].markergroup );

        objects[id].visible = true;

        if (objects[id].autofit)
            self.fitTo(id);
    };

    self.hideRoute = function(id) {
        parent.map().removeLayer( objects[id].lines );
        parent.map().removeLayer( objects[id].markergroup );
        objects[id].visible = false;
    };

    self.toggleRoute = function(id) {
        if (objects[id].visible)
            self.hideRoute(id);
        else
            self.showRoute(id);
    };

    self.showAllRoutes = function() {
        for (var id in objects)
            self.showRoute(id);
    };

    self.hideAllRoutes = function() {
        for (var id in objects)
            self.hideRoute(id);
    };

    self.toggleAllRoutes = function() {
        for (var id in objects)
            self.toggleRoute(id);
    };

    self.removeAllRoutes = function() {
        self.hideAllRoutes();

        objects = {};
    };

    self.segmentFromStrings = function(lats, lngs, sep) {
        lats = lats.split(sep);
        lngs = lngs.split(sep);

        var num = lats.length;
        var latlngs = [];

        for (var i = 0; i < num; i++)
            latlngs[i] = [parseFloat(lats[i]), parseFloat(lngs[i])];

        return latlngs;
    };

    self.distIcon = function(dist) {
        return L.divIcon({className: 'polyline-marker polyline-marker-dist', html: String(Math.ceil(dist)), iconSize: [20, 20]});
    };

    self.startIcon = function() {
        return L.divIcon({className: 'polyline-marker polyline-marker-start', iconSize: [20, 20]});
    };

    self.endIcon = function() {
        return L.divIcon({className: 'polyline-marker polyline-marker-end', iconSize: [20, 20]});
    };

    self.pauseIcon = function() {
        return L.divIcon({className: 'polyline-marker polyline-marker-pause', iconSize: [20, 20]});
    };

    self.posIcon = function() {
        return L.divIcon({className: 'polyline-marker polyline-marker-pos', iconSize: [16, 16]});
    };

    self.movePosMarker = function(km) {
        var id = self.routeid;

        if (typeof id === "undefined" || typeof objects[id] === "undefined")
            return;

        var upper;
        var index;
        var lower;
        var pos = [0,0];
        var counter = 0;

        for (var s = 0; s < objects[id].segmentsInfo.length; ++s) {
            var segmentLength = objects[id].segmentsInfo[s].length;

            if (objects[id].segmentsInfo[s][0][0] < km && km < objects[id].segmentsInfo[s][segmentLength-1][0]) {
                counter = 0;
                lower = 0;
                index = 0;
                upper = segmentLength - 1;

                while ((upper - lower) > 1 && counter < maxBisectionIterations && Math.abs(objects[id].segmentsInfo[s][index][0] - km) > epsilonKM) {
                    counter++;

                    index = Math.floor( (upper+lower)/2 );

                    if (objects[id].segmentsInfo[s][index][0] > km) {
                        upper = index;
                    } else {
                        lower = index;
                    }
                }

                if (lower != upper) {
                    var ratio = (km - objects[id].segmentsInfo[s][lower][0]) / (objects[id].segmentsInfo[s][upper][0] - objects[id].segmentsInfo[s][lower][0]);
                    pos = [
                        objects[id].segments[s][lower][0] + ratio * (objects[id].segments[s][upper][0] - objects[id].segments[s][lower][0]),
                        objects[id].segments[s][lower][1] + ratio * (objects[id].segments[s][upper][1] - objects[id].segments[s][lower][1])
                    ];
                } else {
                    pos = objects[id].segments[s][index];
                }
            }
        }

        setPositionMarker(pos);
    };

    self.unsetPosMarker = function() {
        if (positionMarker) {
            positionMarker.remove();
            positionMarker = null;
        }
    };

    self.deletePosMarker = function() {
        positionMarker = false;
    };

    return self;
}(jQuery, RunalyzeLeaflet, Math));
