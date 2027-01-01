import { createConfig } from '../modules/config-preferences.mjs';

window.Runalyze.Config = createConfig({
    document: window.document,
    isSharedView: () => window.Runalyze.Options.isSharedView()
});
