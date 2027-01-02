// Complete application runtime entry.
import './runtime-base.js';
import { fragmentLoader } from './legacy/runalyze-core.js';
import './legacy/feature.js';
import './runtime-maps-and-vendors.js';
import { registerApplicationLifecycle } from './modules/application-lifecycle.mjs';

// Static imports may be moved into shared chunks. Register only after the runtime is ready.
registerApplicationLifecycle(fragmentLoader);
