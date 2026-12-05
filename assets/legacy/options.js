import { createOptions, initializeOptions } from '../modules/options.mjs';

window.Runalyze.Options = initializeOptions(createOptions(), window.document);
