export function registerNotificationsLifecycle() {
    const initializedLists = new WeakSet();

    const initialize = () => {
        const $ = globalThis.jQuery;
        const notifications = globalThis.Runalyze?.Notifications;
        if (typeof $?.fn?.jquery !== 'string' || typeof notifications?.init !== 'function') {
            return;
        }

        if (!document.querySelector('#new-notifications-menu[data-notifications-since]')) {
            return;
        }

        notifications.init();

        const list = document.querySelector('#full-notifications-list[data-notifications-list]');
        if (list && !initializedLists.has(list)) {
            initializedLists.add(list);
            notifications.bindToList(list);
        }
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);

    if (typeof globalThis.jQuery?.fn?.jquery === 'string' && globalThis.Runalyze?.isReady?.()) {
        initialize();
    }
}
