export function createNotifications({ $, overlay, document, onEvery, now, getNotification, schedule }) {
    const self = {};
    let notificationSince = 1;
    let lastPollStartedAt = null;
    let pollInFlight = false;
    let initialized = false;
    const seenIds = new Set();
    const confirmedReadIds = new Set();
    const pendingReadIds = new Set();
    let readAllPending = false;
    let readGeneration = 0;
    let activeList = $();
    let permissionPending = false;

    const elements = {
        menu: [],
        newIndicator: [],
        noNewMessage: [],
        internalLink: [],
        externalLink: [],
        noLink: []
    };

    function initElements() {
        elements.menu = $('#new-notifications-menu');
        elements.newIndicator = elements.menu.find('.new-notifications-indicator');
        elements.noNewMessage = elements.menu.find('.no-notifications-messages');
        elements.internalLink = $('#tpl-notification-message-with-internal-link').remove().prop('hidden', false).removeAttr('id');
        elements.externalLink = $('#tpl-notification-message-with-external-link').remove().prop('hidden', false).removeAttr('id');
        elements.noLink = $('#tpl-notification-message-without-link').remove().prop('hidden', false).removeAttr('id');

        bindNotificationLinks();
        bindPermissionControl();
    }

    function updatePermissionControl() {
        const Notification = getNotification();
        const button = elements.menu.find('[data-notifications-permission]');
        const canRequest = Notification?.permission === 'default' && typeof Notification.requestPermission === 'function';
        button.parent().prop('hidden', !canRequest);
        button.prop('disabled', permissionPending);
    }

    function bindPermissionControl() {
        const button = elements.menu.find('[data-notifications-permission]');
        button.on('click.notifications', async function () {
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
        });
        updatePermissionControl();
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
                icon: elements.menu.attr('data-notifications-icon') || undefined,
                timestamp: message.createdAt * 1000
            });
            schedule(() => notification.close(), 3500);
        } catch {
            // Some browsers expose the API but do not support the constructor.
        }
    }

    function initCronjob() {
        onEvery(60, checkForNewMessages);
    }

    function postReadRequest(preference, id) {
        const url = document.querySelector('meta[name="runalyze-notifications-' + preference + '-url"]')?.content;
        const token = document.querySelector('meta[name="runalyze-notifications-read-token"]')?.content;
        if (!url || !token) {
            return;
        }

        return $.ajax({
            url: id === undefined ? url : url.replace('notification-id', encodeURIComponent(String(id))),
            type: 'POST',
            data: { _token: token }
        });
    }

    function matchingRows(rows, id) {
        return rows.filter(function () {
            return $(this).data('id') === id;
        });
    }

    function syncListReadState() {
        activeList.find('.is-new[data-id]').each(function () {
            if (confirmedReadIds.has($(this).data('id'))) {
                $(this).removeClass('is-new');
            }
        });
    }

    function markRead(id) {
        if (id === undefined || confirmedReadIds.has(id) || pendingReadIds.has(id) || readAllPending) {
            return;
        }

        const request = postReadRequest('read', id);
        if (!request) {
            return;
        }

        pendingReadIds.add(id);
        readGeneration++;
        request.done(function () {
            confirmedReadIds.add(id);
            matchingRows(elements.menu.find('.notification-message'), id).removeClass('is-new');
            syncListReadState();
            checkNewState();
        }).always(function () {
            pendingReadIds.delete(id);
        });

        return request;
    }

    function markAllRead() {
        if (readAllPending || pendingReadIds.size) {
            return;
        }

        const ids = new Set(seenIds);
        activeList.find('.is-new[data-id]').each(function () {
            ids.add($(this).data('id'));
        });

        const request = postReadRequest('read-all');
        if (!request) {
            return;
        }

        readAllPending = true;
        readGeneration++;
        request.done(function () {
            for (const id of ids) {
                confirmedReadIds.add(id);
            }

            syncListReadState();
            if (!activeList.find('.is-new').length) {
                activeList.find('.read-all-notifications-link').parent().hide();
            }
            clearMenu();
        }).always(function () {
            readAllPending = false;
        });
    }

    function bindReadLinks(rows) {
        rows.off('click.notifications').on('click.notifications', function () {
            if ($(this).hasClass('is-new')) {
                markRead($(this).data('id'));
            }
        });

        rows.find('a.internal').off('click.notifications').on('click.notifications', function (event) {
            const row = $(this).closest('li');
            const request = row.hasClass('is-new') ? markRead(row.data('id')) : undefined;

            if ($(this).data('size') === 'page') {
                if (request && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                    const href = this.href;
                    request.always(() => document.defaultView.location.assign(href));
                    return false;
                }

                return;
            }

            overlay.load($(this).attr('href'), { size: $(this).data('size') || 'normal' });
            return false;
        });
    }

    function bindNotificationLinks() {
        bindReadLinks(elements.menu.find('.notification-message'));
        overlay.bindLinks();
    }

    function checkForNewMessages() {
        updatePermissionControl();
        const startedAt = Math.floor(now() / 1000);
        const elapsed = startedAt - lastPollStartedAt;
        if (document.hidden || pollInFlight || readAllPending || pendingReadIds.size || (lastPollStartedAt !== null && elapsed >= 0 && elapsed < 30)) {
            return;
        }

        pollInFlight = true;
        lastPollStartedAt = startedAt;
        const generation = readGeneration;

        // Keep the unread query's lower bound stable: a later commit can have an older creation timestamp.
        $.getJSON('_internal/notifications?last_request=' + notificationSince).always(function () {
            pollInFlight = false;
        }).done(function (data) {
            if (generation !== readGeneration) {
                return;
            }

            $.each(data, function (key, val) {
                if (seenIds.has(val.id) || confirmedReadIds.has(val.id)) {
                    return;
                }

                let li;

                if ('' == val.link) {
                    li = elements.noLink.clone();
                } else if ('external' == val.size) {
                    li = elements.externalLink.clone();
                    li.find('a').attr('href', val.link);
                } else {
                    li = elements.internalLink.clone();
                    li.find('a').attr('href', val.link).data('size', val.size || 'normal');
                }

                li.data('id', val.id);
                li.find('span:not(.no-link)').text(val.text);

                li.insertAfter(elements.noNewMessage);
                elements.noNewMessage.prop('hidden', true);
                seenIds.add(val.id);

                showDesktopNotification(val);
            });

            checkNewState();
            bindNotificationLinks();
        });
    }

    function checkNewState() {
        const status = elements.menu.find('.notification-message.is-new').length == 0;

        elements.newIndicator.prop('hidden', status);
    }

    function clearMenu() {
        elements.menu.find('.notification-message').remove();
        elements.noNewMessage.prop('hidden', false);
        elements.newIndicator.prop('hidden', true);
    }

    self.init = function() {
        if (initialized) {
            return;
        }

        const menu = document.getElementById('new-notifications-menu');
        if (!menu) {
            return;
        }

        const initialRequestTime = menu.dataset.notificationsSince;
        if (initialRequestTime !== undefined) {
            notificationSince = Number(initialRequestTime);
        }

        initElements();
        initialized = true;
        initCronjob();
        checkNewState();
        checkForNewMessages(); // As long as base_logged_in.twig.html does not include current notifications
    };

    self.setLastRequestTime = function (timestamp) {
        notificationSince = timestamp;
    };

    self.bindToList = function (selector) {
        activeList = $(selector);
        syncListReadState();
        bindReadLinks(activeList.find('li[data-id]'));

        const readAllLink = activeList.find('.read-all-notifications-link');
        readAllLink.off('click.notifications').on('click.notifications', function (event) {
            event.preventDefault();
            markAllRead();
        });

        if (!activeList.find('.is-new').length) {
            readAllLink.parent().hide();
        }
    };

    return self;
}
