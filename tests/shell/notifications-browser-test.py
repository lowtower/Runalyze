"""Verify notifications in Chromium against the legacy adapter and ES module."""
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<meta name="runalyze-notifications-read-url" content="/subdir/_internal/notifications/read/notification-id">
<meta name="runalyze-notifications-read-all-url" content="/subdir/_internal/notifications/read/all">
<meta name="runalyze-notifications-read-token" content="fixture-token">
<div id="new-notifications-menu">
    <span class="new-notifications-indicator"></span>
    <ul>
        <li class="no-notifications-messages">No new notifications</li>
        <li id="tpl-notification-message-with-internal-link" class="hide notification-message is-new"><a class="internal"><span></span></a></li>
        <li id="tpl-notification-message-with-external-link" class="hide notification-message is-new"><a><span></span></a></li>
        <li id="tpl-notification-message-without-link" class="hide notification-message is-new"><span></span></li>
    </ul>
</div>
<div id="full-notifications-list">
    <p><a class="read-all-notifications-link" href="#">Read all</a></p>
    <ul>
        <li class="is-new" data-id="21"><a class="internal" href="/activity/21">Activity</a></li>
        <li class="is-new" data-id="22"><span>No link</span></li>
    </ul>
</div>
<pre id="result">pending</pre>
"""

SCRIPT = """
try {
    const $ = window.jQuery;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    const overlays = [];
    $.ajax = settings => {
        requests.push(settings);
        return $.Deferred().resolve().promise();
    };
    let poll;
    window.ifvisible.onEvery = (interval, callback) => {
        equal(interval, 60);
        poll = callback;
    };
    Runalyze.Overlay.load = (url, options) => overlays.push({url, size: options.size});
    let pollRequests = 0;
    $.getJSON = (url, callback) => {
        pollRequests++;
        equal(url, '_internal/notifications?last_request=1');
        callback([
            {id: 11, link: '/activity/11', text: 'Internal', size: 'small', createdAt: 10},
            {id: 12, link: '', text: 'No link', size: 'external', createdAt: 10},
            {id: 13, link: '', text: 'Another', size: 'external', createdAt: 10}
        ]);
    };
    const notifications = window.notificationsUnderTest || Runalyze.Notifications;
    equal(Object.keys(notifications).sort().join(','), 'bindToList,init,setLastRequestTime');
    notifications.setLastRequestTime(1);
    notifications.init();
    equal(typeof poll, 'function');
    equal(pollRequests, 1);
    poll();
    equal(pollRequests, 1);
    equal($('#new-notifications-menu .notification-message').length, 3);
    const menuItem = id => $('#new-notifications-menu .notification-message').filter(function () {
        return $(this).data('id') === id;
    });
    const check = (index, suffix) => {
        equal(requests[index].url, '/subdir/_internal/notifications/read/' + suffix);
        equal(requests[index].type, 'POST');
        equal(requests[index].data._token, 'fixture-token');
    };

    menuItem(11).find('a').trigger('click');
    equal(overlays[0].url, '/activity/11');
    equal(overlays[0].size, 'small');
    check(0, '11');
    equal(menuItem(11).hasClass('is-new'), false);

    menuItem(12).trigger('click');
    check(1, '12');
    menuItem(12).trigger('click');
    equal(requests.length, 2);

    const token = $('meta[name="runalyze-notifications-read-token"]');
    token.removeAttr('content');
    menuItem(13).trigger('click');
    equal(requests.length, 2);
    token.attr('content', 'fixture-token');

    notifications.bindToList('#full-notifications-list');
    $('#full-notifications-list [data-id="21"] a').trigger('click');
    check(2, '21');
    equal(overlays[1].url, '/activity/21');
    $('#full-notifications-list [data-id="22"]').trigger('click');
    check(3, '22');
    $('#full-notifications-list .read-all-notifications-link').trigger('click');
    check(4, 'all');
    equal(requests.length, 5);
    equal($('#new-notifications-menu .notification-message').length, 0);
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


def main():
    browser = sys.argv[1]
    bundle = (ROOT / "public/assets/js/scripts.min.js").as_uri()
    module = (ROOT / "assets/modules/notifications.mjs").as_uri()
    for mode in ("legacy", "module"):
        run(browser, bundle, module, mode)
    print("Notification read requests and polling passed in Chromium in both modes.")


def run(browser, bundle, module, mode):
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "notifications.html"
        setup = (
            f'<script type="module">import {{ createNotifications }} from "{module}";'
            + ("""
window.notificationsUnderTest = createNotifications({
    $: window.jQuery,
    overlay: window.Runalyze.Overlay,
    document: window.document,
    onEvery: (interval, callback) => window.ifvisible.onEvery(interval, callback),
    now: () => Date.now(),
    getNotification: () => window.Notification,
    schedule: (callback, delay) => window.setTimeout(callback, delay)
});
""" if mode == "module" else "")
            + f'{SCRIPT}</script>'
        )
        page.write_text(FIXTURE + f'<script src="{bundle}"></script>' + setup, encoding="utf-8")
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
             "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True,
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            raise AssertionError(mode + "\n" + completed.stdout + "\n" + completed.stderr)


if __name__ == "__main__":
    main()
