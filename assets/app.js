import { initializePasswordReveal } from './modules/password-reveal.js';

import { initializeRegistrationTimezone } from './modules/registration-timezone.js';
import { registerActivityFormLifecycle } from './modules/activity-form-initializer.mjs';

initializePasswordReveal();
initializeRegistrationTimezone();
registerActivityFormLifecycle();
