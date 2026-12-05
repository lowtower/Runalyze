import { initializePasswordReveal } from './modules/password-reveal.js';

import { initializeRegistrationTimezone } from './modules/registration-timezone.js';
import { registerActivityFieldsetControls, registerActivityFormLifecycle } from './modules/activity-form-initializer.mjs';

import { registerMultiEditorLifecycle } from './modules/multi-editor.mjs';
import { registerNotificationsLifecycle } from './modules/notifications-lifecycle.mjs';

initializePasswordReveal();
initializeRegistrationTimezone();
registerActivityFormLifecycle();
registerActivityFieldsetControls();
registerMultiEditorLifecycle();
registerNotificationsLifecycle();
