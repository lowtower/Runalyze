export function registerSettingsUiLifecycle() {
    const initialize = () => {
        const $ = globalThis.jQuery;
        const sport = globalThis.Runalyze?.Sport;
        if (typeof $?.fn?.jquery !== 'string' || typeof sport?.init !== 'function') {
            return;
        }

        sport.init(document);
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);
    if (globalThis.Runalyze?.isReady?.() === true) {
        initialize();
    }
}
