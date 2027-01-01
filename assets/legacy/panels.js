import { fragmentLoader } from './load-div.js';
import { createPanels } from '../modules/panels.mjs';

const runalyze = window.Runalyze;
runalyze.Panels = createPanels({
    fragmentLoader,
    runalyze,
    document: window.document
});

runalyze.Panels.init();
