/*
 * Options (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */

export function createOptions() {
    let sharedView = false;
    const nokiaAuth = { app: 'YOUR-APP-ID', token: 'YOUR-APP-TOKEN' };
    let thunderforestApiKey = '';
    let mapboxApiKey = '';

    const self = {
        setNokiaLayerAuth(appId, token) {
            nokiaAuth.app = appId;
            nokiaAuth.token = token;
            return self;
        },
        nokiaAuth: () => nokiaAuth,
        setThunderforestLayerAuth(apiKey) {
            thunderforestApiKey = apiKey;
            return self;
        },
        thunderforestAuth: () => thunderforestApiKey,
        setMapboxLayerAuth(apiKey) {
            mapboxApiKey = apiKey;
            return self;
        },
        MapboxAuth: () => mapboxApiKey,
        setSharedView(flag = true) {
            sharedView = Boolean(flag);
            return self;
        },
        isSharedView: () => sharedView,
        fadeSpeed: () => 200,
        loadingClass: () => 'loading'
    };

    return self;
}

export function initializeOptions(options, document) {
    const data = document.querySelector('[data-runalyze-options]')?.dataset;
    if (!data) {
        return options;
    }

    options.setSharedView(data.sharedView === 'true');
    if (data.nokiaAppId && data.nokiaToken) {
        options.setNokiaLayerAuth(data.nokiaAppId, data.nokiaToken);
    }
    if (data.thunderforestApiKey) {
        options.setThunderforestLayerAuth(data.thunderforestApiKey);
    }
    if (data.mapboxApiKey) {
        options.setMapboxLayerAuth(data.mapboxApiKey);
    }
    return options;
}
