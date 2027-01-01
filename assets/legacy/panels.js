import { fragmentLoader } from './runalyze-core.js';
import { createPanels } from '../modules/panels.mjs';

const runalyze = window.Runalyze;
runalyze.Panels = createPanels({
    fragmentLoader,
    runalyze,
    document: window.document
});

runalyze.Panels.init();
