export function registerPageBootstrap({ runalyze, document }) {
    function initialize() {
        const marker = document.querySelector('[data-runalyze-bootstrap]');
        if (!marker) return;
        if (!runalyze.isReady()) {
            runalyze.init();
        }
        marker.dataset.runalyzeReady = 'true';
    }

    if (document.readyState === 'complete') {
        initialize();
        return;
    }

    // Module scripts run while the document is interactive, before DOMContentLoaded.
    document.addEventListener('DOMContentLoaded', initialize, { once: true });
    // The load event also covers a runtime imported after DOMContentLoaded.
    document.defaultView.addEventListener('load', initialize, { once: true });
}
