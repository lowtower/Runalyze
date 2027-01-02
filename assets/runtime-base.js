import './runtime/jquery.js';
import './modules/navigation.mjs';
import './legacy/runalyze-core.js';
import { initializeOptions, pageOptions } from './modules/options.mjs';

initializeOptions(pageOptions, document);
