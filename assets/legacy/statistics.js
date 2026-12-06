import { createStatistics } from '../modules/statistics.mjs';
import { initializeDashboardStatistics } from '../modules/dashboard-lifecycle.mjs';

const runalyze = window.Runalyze;
runalyze.Statistics = createStatistics({
    $: window.jQuery,
    runalyze
});

runalyze.addInitHook('init-statistics', runalyze.Statistics.init);
runalyze.addLoadHook('init-statistics', () => initializeDashboardStatistics(window.jQuery, runalyze));
