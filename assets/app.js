import { initializePasswordReveal } from './modules/password-reveal.js';

import { initializeRegistrationTimezone } from './modules/registration-timezone.js';
import { registerActivityFieldsetControls, registerActivityFormLifecycle } from './modules/activity-form-initializer.mjs';

import { registerMultiEditorLifecycle } from './modules/multi-editor.mjs';
import { registerNotificationsLifecycle } from './modules/notifications-lifecycle.mjs';
import { registerSettingsUiLifecycle } from './modules/settings-ui-lifecycle.mjs';
import { registerFeatureLifecycle } from './modules/feature-lifecycle.mjs';
import { registerDashboardLifecycle } from './modules/dashboard-lifecycle.mjs';
import { registerChartLifecycle } from './modules/charts/register.mjs';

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
