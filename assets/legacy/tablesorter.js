import { installTablesorter } from '../modules/tablesorter.mjs';

window.Runalyze.Tablesorter = installTablesorter({
    $: window.jQuery,
    document: window.document,
    addLoadHook: (key, hook) => window.Runalyze.addLoadHook(key, hook)
});
