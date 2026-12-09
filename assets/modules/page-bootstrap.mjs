export function registerPageBootstrap({ $, runalyze, document }) {
    if (!document.querySelector('[data-runalyze-bootstrap]')) {
        return;
    }

    // Deferred scripts finish before the ready callback runs.
    $(() => {
        if (!runalyze.isReady()) {
            runalyze.init();
        }
    });
}
