import { createNotifications } from '../modules/notifications.mjs';

window.Runalyze.Notifications = createNotifications({
    $: window.jQuery,
    overlay: window.Runalyze.Overlay,
    document: window.document,
    onEvery: (interval, callback) => window.ifvisible.onEvery(interval, callback),
    now: () => Date.now(),
    getNotification: () => window.isSecureContext ? window.Notification : undefined,
    schedule: (callback, delay) => window.setTimeout(callback, delay)
});
