import { registerMapLoader } from './modules/map-loader.mjs';
import { initializeOptions, pageOptions } from './modules/options.mjs';

initializeOptions(pageOptions, document);
registerMapLoader();
