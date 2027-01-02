import { createConfig } from './config-preferences.mjs';
import { pageOptions } from './options.mjs';
import { registerActivityFieldsetControls, registerActivityFormLifecycle } from './activity-form-initializer.mjs';
import { registerMultiEditorLifecycle } from './multi-editor.mjs';
import { registerNotificationsLifecycle } from './notifications-lifecycle.mjs';
import { registerFieldsetControls } from './fieldset-controls.mjs';
import { registerSettingsUiLifecycle } from './settings-ui-lifecycle.mjs';
import { registerChartLifecycle } from './charts/register.mjs';
import { registerMapLoader } from './map-loader.mjs';
import { createFeature } from './feature.mjs';

export function registerApplicationLifecycle({ browser, fragmentLoader, dashboard }) {
    const { document } = browser;
    const activityForm = registerActivityFormLifecycle();
    registerActivityFieldsetControls(document);
    const multiEditor = registerMultiEditorLifecycle(fragmentLoader);
    const notifications = registerNotificationsLifecycle();
    const settings = registerSettingsUiLifecycle();
    const config = createConfig({ document, isSharedView: pageOptions.isSharedView });
    registerFieldsetControls(document, config.setActivityFormLegend);
    const feature = createFeature({ browser, fragmentLoader, training: dashboard.training });
    const maps = registerMapLoader(browser, config);
    const charts = registerChartLifecycle(maps.getRuntime);

    function refresh() {
        activityForm();
        multiEditor();
        notifications();
        settings();
        dashboard.statistics.synchronizeSelection();
        dashboard.training.initLinks();
        feature.init();
        charts();
        maps.initialize();
    }

    return { refresh, getMap: maps.getRuntime };
}
