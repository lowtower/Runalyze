import { pollWhileVisible } from '../modules/visible-polling.mjs';
import { createNotifications } from '../modules/notifications.mjs';

window.Runalyze.Notifications = createNotifications({
    $: window.jQuery,
    overlay: window.Runalyze.Overlay,
    document: window.document,
    onEvery: (interval, callback) => pollWhileVisible({
        document: window.document,
        setInterval: (tick, delay) => window.setInterval(tick, delay),
        clearInterval: id => window.clearInterval(id)
    }, interval, callback),
    now: () => Date.now(),
    getNotification: () => window.isSecureContext ? window.Notification : undefined,
    schedule: (callback, delay) => window.setTimeout(callback, delay)
});
