import { createStatistics } from '../modules/statistics.mjs';

const runalyze = window.Runalyze;
runalyze.Statistics = createStatistics({
    $: window.jQuery,
    runalyze
});

runalyze.addInitHook('init-statistics', runalyze.Statistics.init);
