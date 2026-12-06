export function postConfigurationPreference({ $, url, token, data, isSharedView }) {
    if (!url || !token || isSharedView()) {
        return;
    }

    $.ajax({
        url,
        type: 'POST',
        data: { ...data, _token: token }
    });
}

export function createConfig({ $, document, isSharedView }) {
    function update(preference, data) {
        const url = document.querySelector('meta[name="runalyze-' + preference + '-url"]')?.content;
        const token = document.querySelector('meta[name="runalyze-' + preference + '-token"]')?.content;

        postConfigurationPreference({ $, url, token, data, isSharedView });
    }

    return {
        setLeafletLayer(layer) {
            update('map-layer', { value: layer });
        },

        setActivityFormLegend(name, flag) {
            update('field-visibility', { key: name, value: String(flag) });
        }
    };
}
