import { createDataBrowser } from '../modules/databrowser.mjs';

const runalyze = window.Runalyze;
runalyze.DataBrowser = createDataBrowser({
    $: window.jQuery,
    runalyze
});

runalyze.addInitHook('init-databrowser', runalyze.DataBrowser.init);
runalyze.addLoadHook('init-databrowser', runalyze.DataBrowser.reinit);
