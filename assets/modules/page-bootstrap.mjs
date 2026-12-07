export function registerPageBootstrap({ $, runalyze, document }) {
    if (!document.querySelector('[data-runalyze-bootstrap]')) {
        return;
    }

    // Register before the legacy queue flush hands its remaining ready callbacks
    // to jQuery. Deferred scripts finish before the ready callback runs.
    $(() => {
        if (!runalyze.isReady()) {
            runalyze.init();
        }
    });
}
