import { createTraining } from '../modules/training.mjs';

const runalyze = window.Runalyze;
runalyze.Training = createTraining({
    $: window.jQuery,
    runalyze,
    browser: window
});

runalyze.addLoadHook('init-training-links', runalyze.Training.initLinks);
