import { createConfig } from '../modules/config-preferences.mjs';

window.Runalyze.Config = createConfig({
    $: window.jQuery,
    document: window.document,
    isSharedView: () => window.Runalyze.Options.isSharedView()
});
