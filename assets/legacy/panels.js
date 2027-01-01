import { createPanels } from '../modules/panels.mjs';

const runalyze = window.Runalyze;
runalyze.Panels = createPanels({
    $: window.jQuery,
    runalyze,
    document: window.document
});

runalyze.Panels.init();
