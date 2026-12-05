export function createNotifications({ $, overlay, document, onEvery, now, getNotification, schedule }) {
    const self = {};
    let lastRequest = Math.floor(now() / 1000);
    let initialized = false;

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
        elements.internalLink = $('#tpl-notification-message-with-internal-link').remove().removeClass('hide').removeAttr('id');
        elements.externalLink = $('#tpl-notification-message-with-external-link').remove().removeClass('hide').removeAttr('id');
        elements.noLink = $('#tpl-notification-message-without-link').remove().removeClass('hide').removeAttr('id');

        bindNotificationLinks();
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

        $.ajax({
            url: id === undefined ? url : url.replace('notification-id', encodeURIComponent(String(id))),
            type: 'POST',
            data: { _token: token }
        });
    }

    function bindNotificationLinks() {
        elements.menu.find('.notification-message').unbind('click').click(function (e) {
            if ($(this).hasClass('is-new')) {
                $(this).removeClass('is-new');
                postReadRequest('read', $(this).data('id'));

                checkNewState();
            }
        });

        elements.menu.find('.notification-message a.internal').unbind('click').click(function (e) {
            overlay.load($(this).attr('href'), { size: $(this).data('size') || 'normal' });

            if ($(this).parent().hasClass('is-new')) {
                $(this).parent().removeClass('is-new');
                postReadRequest('read', $(this).parent().data('id'));

                checkNewState();
            }

            return false;
        });

        overlay.bindLinks();
    }

    function checkForNewMessages() {
        if (lastRequest + 30 > Math.floor(now() / 1000)) {
            return;
        }

        $.getJSON('_internal/notifications?last_request=' + lastRequest, function (data) {
            // To be absolutely correct, the request itself should give this timestamp
            lastRequest = Math.floor(now() / 1000);

            if (data.length) {
                elements.noNewMessage.addClass('hide');
            }

            $.each(data, function (key, val) {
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

                const Notification = getNotification();
                if (Notification && Notification.permission !== "denied" && (lastRequest - val.createdAt) < 86400) {
                    Notification.requestPermission(function() {
                        const notification = new Notification('RUNALYZE', {
                            body: val.text,
                            icon: '/favicon.ico',
                            timestamp: val.createdAt,
                        });
                        schedule(notification.close.bind(notification), 3500);
                    });
                }

                li.insertAfter(elements.noNewMessage);
            });

            checkNewState();
            bindNotificationLinks();
        });
    }

    function checkNewState() {
        const status = elements.menu.find('.notification-message.is-new').length == 0;

        elements.newIndicator.toggleClass('hide', status);
    }

    function clearMenu() {
        elements.menu.find('.notification-message').remove();
        elements.noNewMessage.removeClass('hide');
        elements.newIndicator.addClass('hide');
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
            lastRequest = Number(initialRequestTime);
        }

        initElements();
        initialized = true;
        initCronjob();
        checkNewState();
        checkForNewMessages(); // As long as base_logged_in.twig.html does not include current notifications
    };

    self.setLastRequestTime = function (timestamp) {
        lastRequest = timestamp;
    };

    self.bindToList = function (selector) {
        const $list = $(selector);
        const $new = $list.find('.is-new');

        if ($new.length) {
            $list.find('.is-new').unbind('click').click(function (e) {
                const $el = $(this);

                $el.removeClass('is-new');
                postReadRequest('read', $el.data('id'));

                elements.menu.find('.notification-message.is-new').filter(function () {
                    return $(this).data('id') === $el.data('id');
                }).remove();

                checkNewState();
            });

            $list.find('.internal').unbind('click').click(function (e) {
                overlay.load($(this).attr('href'), { size: $(this).data('size') || 'normal' });

                if ($(this).parent().hasClass('is-new')) {
                    const $el = $(this).parent();

                    $el.removeClass('is-new');
                    postReadRequest('read', $el.data('id'));

                    elements.menu.find('.notification-message.is-new').filter(function () {
                        return $(this).data('id') === $el.data('id');
                    }).remove();

                    checkNewState();
                }

                return false;
            });

            $list.find('.read-all-notifications-link').unbind('click').click(function (e) {
                e.preventDefault();

                $list.find('.is-new').removeClass('is-new');
                postReadRequest('read-all');
                $(this).parent().fadeOut();

                clearMenu();
            });
        } else {
            $list.find('.read-all-notifications-link').parent().remove();
        }
    };

    return self;
}
