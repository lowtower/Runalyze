/*
 * Additional features for Leaflet
 *
 * @see https://github.com/leaflet-extras/leaflet-providers/blob/master/leaflet-providers.js
 * @see http://leaflet-extras.github.io/leaflet-providers/preview/
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
RunalyzeLeaflet.getNewLayers = function(){
    const osm = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
    const layers = {
        'OpenStreetMap': L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxNativeZoom: 19,
            attribution: osm
        }),
        'OpenStreetMap (de)': L.tileLayer('https://tile.openstreetmap.de/{z}/{x}/{y}.png', {
            maxNativeZoom: 19,
            attribution: osm + ', <a href="https://creativecommons.org/licenses/by-sa/2.0/">CC BY-SA 2.0</a>'
        })
    };

    if (Runalyze.Options.cartoAuth() !== '') {
        layers.Carto = L.tileLayer(
            'https://basemaps.cartocdn.com/rastertiles/light_all/{z}/{x}/{y}' + (L.Browser.retina ? '@2x' : '') + '.png?key={apikey}', {
                apikey: encodeURIComponent(Runalyze.Options.cartoAuth()),
                maxNativeZoom: 20,
                attribution: osm + ', &copy; <a href="https://carto.com/attribution/">CARTO</a>'
            }
        );
    }

    if (Runalyze.Options.MapboxAuth() !== '') {
        layers.MapboxOutdoor = L.tileLayer(
            'https://api.mapbox.com/styles/v1/mapbox/outdoors-v12/tiles/256/{z}/{x}/{y}' + (L.Browser.retina ? '@2x' : '') + '?access_token={accesstoken}', {
                accesstoken: encodeURIComponent(Runalyze.Options.MapboxAuth()),
                attribution: '<a href="https://www.mapbox.com/" class="mapbox-attribution-logo">Mapbox</a> ' +
                    '&copy; <a href="https://www.mapbox.com/about/maps/">Mapbox</a>, ' + osm +
                    ', <a href="https://apps.mapbox.com/feedback/">Improve this map</a>'
            }
        );
    }

    if (Runalyze.Options.thunderforestAuth() !== '') {
        const apikey = encodeURIComponent(Runalyze.Options.thunderforestAuth());
        const attribution = '&copy; <a href="https://www.thunderforest.com/">Thunderforest</a>, ' + osm;
        layers.OpenCycleMap = L.tileLayer('https://api.thunderforest.com/cycle/{z}/{x}/{y}.png?apikey={apikey}', {
            apikey,
            attribution
        });
        layers.Thunderforest = L.tileLayer('https://api.thunderforest.com/outdoors/{z}/{x}/{y}.png?apikey={apikey}', {
            apikey,
            attribution
        });
    }

    return layers;
};
