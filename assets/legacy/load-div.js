import { createFragmentLoader, installLoadDiv } from '../modules/load-div.mjs';

export const fragmentLoader = createFragmentLoader({
    browser: window,
    runalyze: window.Runalyze,
    reveal: target => window.jQuery(target).hide().fadeIn()
});

installLoadDiv({ $: window.jQuery, loader: fragmentLoader });
