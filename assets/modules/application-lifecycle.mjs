import { initializePasswordReveal } from './password-reveal.js';

import { initializeRegistrationTimezone } from './registration-timezone.js';
import { registerActivityFieldsetControls, registerActivityFormLifecycle } from './activity-form-initializer.mjs';

import { registerMultiEditorLifecycle } from './multi-editor.mjs';
import { registerNotificationsLifecycle } from './notifications-lifecycle.mjs';
import { registerSettingsUiLifecycle } from './settings-ui-lifecycle.mjs';
import { registerFeatureLifecycle } from './feature-lifecycle.mjs';
import { registerDashboardLifecycle } from './dashboard-lifecycle.mjs';
import { registerChartLifecycle } from './charts/register.mjs';

export function registerApplicationLifecycle() {
    initializePasswordReveal();
    initializeRegistrationTimezone();
    registerActivityFormLifecycle();
    registerActivityFieldsetControls();
    registerMultiEditorLifecycle();
    registerNotificationsLifecycle();
    registerSettingsUiLifecycle();
    registerFeatureLifecycle();
    registerDashboardLifecycle();
    registerChartLifecycle();
}
