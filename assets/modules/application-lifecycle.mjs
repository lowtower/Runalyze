
import { registerActivityFieldsetControls, registerActivityFormLifecycle } from './activity-form-initializer.mjs';

import { registerMultiEditorLifecycle } from './multi-editor.mjs';
import { registerNotificationsLifecycle } from './notifications-lifecycle.mjs';
import { registerFieldsetControls } from './fieldset-controls.mjs';
import { registerSettingsUiLifecycle } from './settings-ui-lifecycle.mjs';
import { registerFeatureLifecycle } from './feature-lifecycle.mjs';
import { registerDashboardLifecycle } from './dashboard-lifecycle.mjs';
import { registerChartLifecycle } from './charts/register.mjs';
import { registerMapLoader } from './map-loader.mjs';

export function registerApplicationLifecycle(fragmentLoader) {
    registerActivityFormLifecycle();
    registerActivityFieldsetControls();
    registerMultiEditorLifecycle(fragmentLoader);
    registerNotificationsLifecycle();
    registerSettingsUiLifecycle();
    registerFieldsetControls(document, (key, expanded) => globalThis.Runalyze.Config.setActivityFormLegend(key, expanded));
    registerFeatureLifecycle(fragmentLoader);
    registerDashboardLifecycle();
    registerChartLifecycle(() => globalThis.Runalyze.Maps);
    registerMapLoader();
}
