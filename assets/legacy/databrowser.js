import { createDataBrowser } from '../modules/databrowser.mjs';

const runalyze = window.Runalyze;
runalyze.DataBrowser = createDataBrowser({
    document: window.document,
    runalyze
});

runalyze.addInitHook('init-databrowser', runalyze.DataBrowser.init);
