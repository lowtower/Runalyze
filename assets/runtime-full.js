// Complete application runtime entry.
import { fragmentLoader, runalyze, training } from './runtime-base.js';
import './runtime-maps-and-vendors.js';
import { createFeature } from './modules/feature.mjs';
import { registerApplicationLifecycle } from './modules/application-lifecycle.mjs';
import { registerPageBootstrap } from './modules/page-bootstrap.mjs';

const feature = createFeature({ fragmentLoader, training, browser: window });
runalyze.addLoadHook('init-feature', feature.init);

// Static imports may be moved into shared chunks. Register only after the runtime is ready.
registerApplicationLifecycle(fragmentLoader);
registerPageBootstrap({ runalyze, document });
