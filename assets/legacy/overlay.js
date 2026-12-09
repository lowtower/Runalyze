import { createOverlay } from '../modules/overlay.mjs';

const runalyze = window.Runalyze;
runalyze.Overlay = createOverlay({
    $: window.jQuery,
    runalyze,
    browser: window
});

// Keep the synchronous API and hook order until the core bootstrap is migrated.
runalyze.addInitHook('init-overlay', runalyze.Overlay.init);
runalyze.addLoadHook('init-overlay-links', runalyze.Overlay.bindLinks);
