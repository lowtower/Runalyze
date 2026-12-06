import { createPanels } from '../modules/panels.mjs';

const runalyze = window.Runalyze;
runalyze.Panels = createPanels({
    $: window.jQuery,
    runalyze
});

runalyze.addLoadHook('init-panels', runalyze.Panels.init);
