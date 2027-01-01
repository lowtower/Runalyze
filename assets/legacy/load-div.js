import { installLoadDiv } from '../modules/load-div.mjs';
import { fragmentLoader } from './runalyze-core.js';

export { fragmentLoader };

installLoadDiv({ $: window.jQuery, loader: fragmentLoader });
