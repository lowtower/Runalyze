import { pollWhileVisible } from './visible-polling.mjs';
import { createNotifications } from './notifications.mjs';

export function registerNotificationsLifecycle() {
    const notifications = createNotifications({
        fetch: (...args) => window.fetch(...args),
        overlay: globalThis.Runalyze.Overlay,
        document,
        onEvery: (interval, callback) => pollWhileVisible({
            document,
            setInterval: (tick, delay) => window.setInterval(tick, delay),
            clearInterval: id => window.clearInterval(id)
        }, interval, callback),
        now: () => Date.now(),
        getNotification: () => window.isSecureContext ? window.Notification : undefined,
        schedule: (callback, delay) => window.setTimeout(callback, delay)
    });

    const initialize = () => {
        if (!document.querySelector('#new-notifications-menu[data-notifications-since]')) {
            return;
        }

        notifications.init();
        notifications.bindToList(document.querySelector('#full-notifications-list[data-notifications-list]'));
    };

    document.addEventListener('runalyze:before-load-hooks', initialize);

    if (globalThis.Runalyze.isReady()) {
        initialize();
    }
}
