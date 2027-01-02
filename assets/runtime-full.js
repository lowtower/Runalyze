import './runtime-base.js';
import './runtime-maps-and-vendors.js';
import { createRunalyze } from './modules/runalyze-core.mjs';
import { registerPageBootstrap } from './modules/page-bootstrap.mjs';

export const application = createRunalyze({ browser: window });
registerPageBootstrap({ runalyze: application, document });
