import { createFeature } from './feature.mjs';

export function registerFeatureLifecycle(fragmentLoader) {
    let registeredRuntime;

    const register = () => {
        const $ = globalThis.jQuery;
        const runalyze = globalThis.Runalyze;
        if (typeof $?.fn?.jquery !== 'string' || typeof runalyze?.addLoadHook !== 'function' || registeredRuntime === runalyze) {
            return;
        }

        const feature = createFeature({
            $,
            fragmentLoader,
            runalyze,
            browser: globalThis
        });

        // Replace the legacy hook in place: navigation handlers must retain their
        // ordering relative to Overlay, Panels and Training during migration.
        runalyze.addLoadHook('init-feature', feature.init);
        registeredRuntime = runalyze;
    };

    document.addEventListener('runalyze:before-load-hooks', register);
    register();
}
