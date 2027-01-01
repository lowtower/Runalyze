import { fragmentLoader } from './runalyze-core.js';
import { createStatistics } from '../modules/statistics.mjs';
import { initializeDashboardStatistics } from '../modules/dashboard-lifecycle.mjs';

const runalyze = window.Runalyze;
runalyze.Statistics = createStatistics({
    fragmentLoader,
    runalyze,
    document: window.document
});

runalyze.addInitHook('init-statistics', runalyze.Statistics.init);
runalyze.addLoadHook('init-statistics', () => initializeDashboardStatistics(window.document, runalyze));
