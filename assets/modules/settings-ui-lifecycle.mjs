import { initializeSportForms } from './sport.mjs';

export function registerSettingsUiLifecycle() {
    const initialize = () => initializeSportForms(document);

    document.addEventListener('runalyze:before-load-hooks', initialize);
    initialize();
}
