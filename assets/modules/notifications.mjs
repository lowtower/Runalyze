import { redirectToLogin } from './reload-orchestrator.mjs';

export function createNotifications({ fetch, overlay, document, onEvery, now, getNotification, schedule }) {
    let lastPollStartedAt = null;
    let pollInFlight = false;
    let initialized = false;
    const seenIds = new Set();
    const confirmedReadIds = new Set();
    const pendingReadIds = new Map();
    let readAllPending = false;
    let readGeneration = 0;
    let activeList;
    let permissionPending = false;
    let menu;
    let newIndicator;
    let noNewMessage;
    let internalLink;
    let externalLink;
    let noLink;
    let permissionButton;

    const meta = name => document.querySelector('meta[name="runalyze-notifications-' + name + '"]')?.content;
    const rows = root => root?.querySelectorAll('li[data-id]') || [];
    const readId = row => Number(row.dataset.id);
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const loginRedirect = response => redirectToLogin(document.defaultView, response.headers?.get('X-Runalyze-Login-Url'));

    function takeTemplate(id) {
        const template = document.getElementById(id);
        template.remove();
        template.hidden = false;
        template.removeAttribute('id');
        return template;
    }

    function updatePermissionControl() {
        const Notification = getNotification();
        const canRequest = Notification?.permission === 'default' && typeof Notification.requestPermission === 'function';
        permissionButton.parentElement.hidden = !canRequest;
        permissionButton.disabled = permissionPending;
    }

    async function requestPermission() {
        const Notification = getNotification();
        if (permissionPending || Notification?.permission !== 'default' || typeof Notification.requestPermission !== 'function') {
            return;
        }

        permissionPending = true;
        updatePermissionControl();
        try {
            await Notification.requestPermission();
        } catch {
            // Permission requests may be rejected by the browser.
        } finally {
            permissionPending = false;
            updatePermissionControl();
        }
    }

    function showDesktopNotification(message) {
        const Notification = getNotification();
        if (typeof Notification !== 'function' || Notification.permission !== 'granted'
            || Math.floor(now() / 1000) - message.createdAt >= 86400) {
            return;
        }

        try {
            const notification = new Notification('RUNALYZE', {
                body: message.text,
                icon: menu.dataset.notificationsIcon || undefined,
                timestamp: message.createdAt * 1000
            });
            schedule(() => notification.close(), 3500);
        } catch {
            // Some browsers expose the API but do not support the constructor.
        }
    }

    function postReadRequest(preference, id) {
        const url = meta(preference + '-url');
        const token = meta('read-token');
        if (!url || !token) {
            return;
        }

        return fetch(id === undefined ? url : url.replace('notification-id', encodeURIComponent(String(id))), {
            method: 'POST',
            body: new URLSearchParams({ _token: token }),
            headers,
            keepalive: true
        }).then(async response => {
            if (loginRedirect(response)) {
                return 'login';
            }
            if (!response.ok || response.redirected) {
                return false;
            }
            await response.json();
            return true;
        }).catch(() => false);
    }

    function syncListReadState() {
        for (const row of rows(activeList)) {
            if (confirmedReadIds.has(readId(row))) {
                row.classList.remove('is-new');
            }
        }

        const readAllLink = activeList?.querySelector('.read-all-notifications-link');
        if (readAllLink) {
            readAllLink.parentElement.hidden = !activeList.querySelector('.is-new');
        }
    }

    function checkNewState() {
        newIndicator.hidden = !menu.querySelector('.notification-message.is-new');
    }

    function markRead(id) {
        if (pendingReadIds.has(id)) {
            return pendingReadIds.get(id);
        }
        if (!Number.isInteger(id) || confirmedReadIds.has(id) || readAllPending) {
            return;
        }

        const request = postReadRequest('read', id);
        if (!request) {
            return;
        }

        readGeneration++;
        const completion = request.then(success => {
            if (success === true) {
                confirmedReadIds.add(id);
                for (const row of rows(menu)) {
                    if (readId(row) === id) {
                        row.classList.remove('is-new');
                    }
                }
                syncListReadState();
                checkNewState();
            }
            return success;
        }).finally(() => pendingReadIds.delete(id));
        pendingReadIds.set(id, completion);
        return completion;
    }

    function clearMenu() {
        for (const row of rows(menu)) {
            row.remove();
        }
        noNewMessage.hidden = false;
        newIndicator.hidden = true;
    }

    async function markAllRead() {
        if (readAllPending || pendingReadIds.size) {
            return;
        }

        const ids = new Set(seenIds);
        for (const row of rows(activeList)) {
            if (row.classList.contains('is-new')) {
                ids.add(readId(row));
            }
        }

        const request = postReadRequest('read-all');
        if (!request) {
            return;
        }

        readAllPending = true;
        readGeneration++;
        try {
            if (await request === true) {
                for (const id of ids) {
                    confirmedReadIds.add(id);
                }
                syncListReadState();
                clearMenu();
            }
        } finally {
            readAllPending = false;
        }
    }

    function handleClick(event) {
        const target = event.target;
        const readAllLink = target.closest('.read-all-notifications-link');
        if (activeList?.contains(readAllLink)) {
            event.preventDefault();
            markAllRead();
            return;
        }

        const row = target.closest('li[data-id]');
        if (!row || (!menu.contains(row) && !activeList?.contains(row))) {
            return;
        }

        const request = row.classList.contains('is-new') ? markRead(readId(row)) : undefined;
        const link = target.closest('a.internal');
        if (!link || !row.contains(link) || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        if (link.dataset.size === 'page') {
            if (request) {
                event.preventDefault();
                const href = link.href;
                request.then(result => {
                    if (result !== 'login') {
                        document.defaultView.location.assign(href);
                    }
                });
            }
            return;
        }

        event.preventDefault();
        overlay.load(link.getAttribute('href'), { size: link.dataset.size || 'normal' });
    }

    async function checkForNewMessages() {
        updatePermissionControl();
        const startedAt = Math.floor(now() / 1000);
        const elapsed = startedAt - lastPollStartedAt;
        if (document.hidden || pollInFlight || readAllPending || pendingReadIds.size || (lastPollStartedAt !== null && elapsed >= 0 && elapsed < 30)) {
            return;
        }

        const url = meta('list-url');
        if (!url) {
            return;
        }

        pollInFlight = true;
        lastPollStartedAt = startedAt;
        const generation = readGeneration;

        try {
            // Keep the unread query's lower bound stable: a later commit can have an older creation timestamp.
            const response = await fetch(url + '?' + new URLSearchParams({ last_request: menu.dataset.notificationsSince || '1' }), {
                method: 'GET',
                headers
            });
            if (loginRedirect(response) || !response.ok || response.redirected) {
                return;
            }
            const data = await response.json();
            if (generation !== readGeneration || !Array.isArray(data)) {
                return;
            }

            for (const message of data) {
                if (seenIds.has(message.id) || confirmedReadIds.has(message.id)) {
                    continue;
                }

                const row = (message.link === '' ? noLink : (message.size === 'external' ? externalLink : internalLink)).cloneNode(true);
                if (message.link !== '') {
                    const link = row.querySelector('a');
                    link.setAttribute('href', message.link);
                    if (message.size !== 'external') {
                        link.dataset.size = message.size || 'normal';
                    }
                }

                row.dataset.id = message.id;
                row.querySelector('span:not(.no-link)').textContent = message.text;
                noNewMessage.after(row);
                noNewMessage.hidden = true;
                seenIds.add(message.id);

                showDesktopNotification(message);
            }

            checkNewState();
        } catch {
            // A failed poll leaves the existing unread state intact.
        } finally {
            pollInFlight = false;
        }
    }

    return {
        init() {
            if (initialized) {
                return;
            }

            menu = document.getElementById('new-notifications-menu');
            if (!menu) {
                return;
            }

            newIndicator = menu.querySelector('.new-notifications-indicator');
            noNewMessage = menu.querySelector('.no-notifications-messages');
            internalLink = takeTemplate('tpl-notification-message-with-internal-link');
            externalLink = takeTemplate('tpl-notification-message-with-external-link');
            noLink = takeTemplate('tpl-notification-message-without-link');
            permissionButton = menu.querySelector('[data-notifications-permission]');
            permissionButton.addEventListener('click', requestPermission);
            document.addEventListener('click', handleClick);

            initialized = true;
            onEvery(60, checkForNewMessages);
            checkNewState();
            checkForNewMessages();
        },

        bindToList(list) {
            activeList = list;
            syncListReadState();
        }
    };
}
