// Full runtime qualification entry. The existing app entry remains available for hybrid consumers.
import './runtime-base.js';
import './legacy/overlay.js';
import './legacy/panels.js';
import './legacy/databrowser.js';
import './legacy/statistics.js';
import './legacy/training.js';
import './legacy/activity-form.js';
import './legacy/feature.js';
import './legacy/notifications.js';
import './runtime-maps-and-vendors.js';
import { registerApplicationLifecycle } from './modules/application-lifecycle.mjs';

// Static imports may be moved into shared chunks. Register only after the runtime is ready.
registerApplicationLifecycle();
