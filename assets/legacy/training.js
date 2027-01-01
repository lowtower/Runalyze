import { createTraining } from '../modules/training.mjs';

const runalyze = window.Runalyze;
runalyze.Training = createTraining({
    post: (url, settings) => window.jQuery.ajax(url, settings),
    runalyze,
    browser: window
});

runalyze.addLoadHook('init-training-links', runalyze.Training.initLinks);
