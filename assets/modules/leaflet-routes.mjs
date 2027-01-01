/*
 * Additional features for Leaflet
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createRoutes(leaflet, getMap) {

    const self = { routeid: 0 };

    let positionMarker;
    const epsilonKM = 0.01;
    const maxBisectionIterations = 20;
    const minZoomForMarker = 13;

    let objects = Object.create(null);

    const options = {
        // Routes without an own color use the theme, see assets/styles/maps.css.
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

    function pushMarker(id, marker) {
        objects[id].marker.push(marker);

        if (marker.options.tooltip) {
            marker.bindTooltip(marker.options.tooltip, {direction: 'top', offset: [0, -8]});
        }
    }

    function decideMarkerVisibility() {
        for (const id in objects) {
            if (objects[id].visible && getMap().getZoom() >= minZoomForMarker)
                getMap().addLayer(objects[id].markergroup);
            else
                getMap().removeLayer(objects[id].markergroup);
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
                const nearest = nearestPoint(route, e.latlng);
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
        const longitudeScale = Math.cos(latlng.lat * Math.PI / 180);
        let nearest = {distance: Infinity};

        route.segments.forEach(function(segment, s) {
            segment.forEach(function(position, p) {
                const distance = Math.hypot(position[0] - latlng.lat, (position[1] - latlng.lng) * longitudeScale);

                if (distance < nearest.distance) {
                    nearest = {distance: distance, position: position, info: route.segmentsInfo[s][p]};
                }
            });
        });

        return nearest;
    }

    function describe(route, info) {
        return route.segmentsInfoLabels.map(function(label, i) {
            const format = route.segmentsInfoFunctions[i];

            return label ? '<strong>' + label + ':</strong> ' + (format ? format(info[i]) : info[i]) : '';
        }).filter(Boolean).join('<br>');
    }

    function setPositionMarker(pos) {
        if (getMap()) {
            if (!positionMarker) {
                positionMarker = leaflet.marker(pos, {
                    icon: self.posIcon(),
                    interactive: false,
                    keyboard: false
                }).addTo(getMap());
            } else {
                positionMarker.setLatLng(pos);
            }
        }
    }

    self.addRoute = function(id, object) {
        object.segments = object.segments || [];
        object.segmentsInfoLabels = object.segmentsInfoLabels || [];
        object.segmentsInfoFunctions = object.segmentsInfoFunctions || [];
        object.segmentsInfo = object.segmentsInfo || [];
        object.marker = object.marker || [];
        object.markertopush = object.markertopush || [];
        object.visible = object.visible !== false;
        object.hoverable = object.hoverable !== false;
        object.autofit = object.autofit !== false;
        object.options = {
            ...options.defaults,
            ...(object.options?.color ? {} : options.theme),
            ...object.options
        };
        object.polyline = leaflet.polyline(object.segments, object.options);
        object.touchline = leaflet.polyline(object.segments, options.touch);
        object.lines = leaflet.layerGroup(object.casing === false ? [object.polyline] : [leaflet.polyline(object.segments, options.casing), object.polyline]);

        objects[id] = object;

        for (const marker of object.markertopush) {
            pushMarker(id, marker);
        }

        object.markergroup = leaflet.layerGroup(object.marker);

        if (object.hoverable) {
            object.lines.addLayer(object.touchline);
            bindTooltip(object);
        }

        if (object.visible)
            self.showRoute(id);

        getMap().on('zoomend', decideMarkerVisibility);
    };

    self.fitTo = function(id) {
        const map = getMap();
        map.invalidateSize({animate: false, debounceMoveend: true});
        map.fitBounds(objects[id].polyline.getBounds(), {animate: false, padding: [16, 16]});

        decideMarkerVisibility();
    };

    self.showRoute = function(id) {
        getMap().addLayer(objects[id].lines);

        if (getMap().getZoom() >= minZoomForMarker)
            getMap().addLayer(objects[id].markergroup);

        objects[id].visible = true;

        if (objects[id].autofit)
            self.fitTo(id);
    };

    self.hideRoute = function(id) {
        getMap().removeLayer(objects[id].lines);
        getMap().removeLayer(objects[id].markergroup);
        objects[id].visible = false;
    };

    self.toggleRoute = function(id) {
        if (objects[id].visible)
            self.hideRoute(id);
        else
            self.showRoute(id);
    };

    self.showAllRoutes = function() {
        for (const id in objects)
            self.showRoute(id);
    };

    self.hideAllRoutes = function() {
        for (const id in objects)
            self.hideRoute(id);
    };

    self.toggleAllRoutes = function() {
        for (const id in objects)
            self.toggleRoute(id);
    };

    self.removeAllRoutes = function() {
        self.hideAllRoutes();

        objects = Object.create(null);
    };

    self.segmentFromStrings = function(lats, lngs, sep) {
        lats = lats.split(sep);
        lngs = lngs.split(sep);

        const num = lats.length;
        const latlngs = [];

        for (let i = 0; i < num; i++)
            latlngs[i] = [parseFloat(lats[i]), parseFloat(lngs[i])];

        return latlngs;
    };

    self.distIcon = function(dist) {
        return leaflet.divIcon({className: 'polyline-marker polyline-marker-dist', html: String(Math.ceil(dist)), iconSize: [20, 20]});
    };

    self.startIcon = function() {
        return leaflet.divIcon({className: 'polyline-marker polyline-marker-start', iconSize: [20, 20]});
    };

    self.endIcon = function() {
        return leaflet.divIcon({className: 'polyline-marker polyline-marker-end', iconSize: [20, 20]});
    };

    self.pauseIcon = function() {
        return leaflet.divIcon({className: 'polyline-marker polyline-marker-pause', iconSize: [20, 20]});
    };

    self.posIcon = function() {
        return leaflet.divIcon({className: 'polyline-marker polyline-marker-pos', iconSize: [16, 16]});
    };

    self.movePosMarker = function(km) {
        const id = self.routeid;

        if (typeof id === "undefined" || typeof objects[id] === "undefined")
            return;

        let upper;
        let index;
        let lower;
        let pos = [0,0];
        let counter = 0;

        for (let s = 0; s < objects[id].segmentsInfo.length; ++s) {
            const segmentLength = objects[id].segmentsInfo[s].length;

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
                    const ratio = (km - objects[id].segmentsInfo[s][lower][0]) / (objects[id].segmentsInfo[s][upper][0] - objects[id].segmentsInfo[s][lower][0]);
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
}
