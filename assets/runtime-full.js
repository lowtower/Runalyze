// Complete application runtime entry.
import './runtime-base.js';
import { fragmentLoader } from './legacy/load-div.js';
import './legacy/overlay.js';
import './legacy/panels.js';
import './legacy/databrowser.js';
import './legacy/statistics.js';
import './legacy/training.js';
import './legacy/feature.js';
import './runtime-maps-and-vendors.js';
import { registerApplicationLifecycle } from './modules/application-lifecycle.mjs';

// Static imports may be moved into shared chunks. Register only after the runtime is ready.
registerApplicationLifecycle(fragmentLoader);
