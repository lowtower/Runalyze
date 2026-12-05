import { createSport } from '../modules/sport.mjs';

window.Runalyze.Sport = createSport({ $: window.jQuery, document: window.document });
