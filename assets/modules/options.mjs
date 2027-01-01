/*
 * Options (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */

export function createOptions() {
    let sharedView = false;
    let cartoApiKey = '';
    let thunderforestApiKey = '';
    let mapboxApiKey = '';
    const texts = {
        activityDeleted: 'Activity has been deleted.',
        addTag: 'Add a tag',
        fullscreen: 'Fullscreen',
        loadError: 'There was an error',
        noResults: 'No results match',
        remove: 'Remove',
        selectOptions: 'Select some options'
    };

    const self = {
        setCartoLayerAuth(apiKey) {
            cartoApiKey = apiKey;
            return self;
        },
        cartoAuth: () => cartoApiKey,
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
        setTexts(translations) {
            Object.assign(texts, translations);
            return self;
        },
        text: key => texts[key],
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
    if (data.texts) {
        options.setTexts(JSON.parse(data.texts));
    }
    if (data.cartoApiKey) {
        options.setCartoLayerAuth(data.cartoApiKey);
    }
    if (data.thunderforestApiKey) {
        options.setThunderforestLayerAuth(data.thunderforestApiKey);
    }
    if (data.mapboxApiKey) {
        options.setMapboxLayerAuth(data.mapboxApiKey);
    }
    return options;
}

export const pageOptions = createOptions();
