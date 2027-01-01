import { requestNoContent } from './request-json.mjs';

export async function postConfigurationPreference({ browser, url, token, data, isSharedView }) {
    if (!url || !token || isSharedView()) {
        return;
    }

    try {
        await requestNoContent(browser, url, {
            method: 'POST',
            body: new URLSearchParams({ ...data, _token: token })
        });
    } catch {
        // The preference is optimistic; the current disclosure or map state stays usable.
    }
}

export function createConfig({ document, isSharedView }) {
    function update(preference, data) {
        const url = document.querySelector('meta[name="runalyze-' + preference + '-url"]')?.content;
        const token = document.querySelector('meta[name="runalyze-' + preference + '-token"]')?.content;

        return postConfigurationPreference({ browser: document.defaultView, url, token, data, isSharedView });
    }

    return {
        setLeafletLayer(layer) {
            return update('map-layer', { value: layer });
        },

        setActivityFormLegend(name, flag) {
            return update('field-visibility', { key: name, value: String(flag) });
        }
    };
}
