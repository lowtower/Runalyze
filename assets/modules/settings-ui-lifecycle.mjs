import { initializeSportForms } from './sport.mjs';

export function registerSettingsUiLifecycle() {
    const initialize = () => initializeSportForms(document);

    initialize();
    return initialize;
}
