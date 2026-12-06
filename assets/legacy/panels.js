import { createPanels } from '../modules/panels.mjs';

const runalyze = window.Runalyze;
runalyze.Panels = createPanels({
    $: window.jQuery,
    runalyze,
    getPlot: () => window.RunalyzePlot
});

runalyze.addLoadHook('init-panels', runalyze.Panels.init);
