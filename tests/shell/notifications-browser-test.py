"""Verify notification APIs and lifecycle with the production Vite runtime."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<meta name="runalyze-notifications-list-url" content="/subdir/_internal/notifications">
<meta name="runalyze-notifications-read-url" content="/subdir/_internal/notifications/read/notification-id">
<meta name="runalyze-notifications-read-all-url" content="/subdir/_internal/notifications/read/all">
<meta name="runalyze-notifications-read-token" content="fixture-token">
<div id="new-notifications-menu">
    <span class="new-notifications-indicator"></span>
    <ul>
        <li hidden><button type="button" data-notifications-permission>Enable desktop notifications</button></li>
        <li class="no-notifications-messages">No new notifications</li>
        <li id="tpl-notification-message-with-internal-link" class="notification-message is-new" hidden><a class="internal"><span></span></a></li>
        <li id="tpl-notification-message-with-external-link" class="notification-message is-new" hidden><a><span></span></a></li>
        <li id="tpl-notification-message-without-link" class="notification-message is-new" hidden><span></span></li>
    </ul>
</div>
<div id="full-notifications-list">
    <p><a class="read-all-notifications-link" href="#">Read all</a></p>
    <ul>
        <li class="is-new" data-id="21"><a class="internal" href="#activity-21">Activity</a></li>
        <li class="is-new" data-id="22"><span>No link</span></li>
        <li class="is-new" data-id="11"><span>Shared message</span></li>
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
    const pendingWrites = [];
    const flush = async () => {
        for (let i = 0; i < 20; i++) await Promise.resolve();
    };
    const pending = [];
    let pollRequests = 0;
    window.fetch = (url, options) => new Promise((resolve, reject) => {
        if (options.method === 'POST') {
            requests.push({url: String(url), options});
            pendingWrites.push({resolve: () => resolve({ok: true, json: async () => ({})}), reject: () => resolve({ok: false}), networkError: reject});
        } else {
            pollRequests++;
            equal(String(url), '/subdir/_internal/notifications?last_request=1');
            pending.push({resolve: data => resolve({ok: true, json: async () => data}), reject});
        }
    });
    let poll;
    let registrations = 0;
    const setInterval = window.setInterval;
    window.setInterval = (callback, delay, ...args) => {
        if (delay === 60000) {
            registrations++;
            poll = callback;
            return 123;
        }
        return setInterval(callback, delay, ...args);
    };
    Runalyze.Overlay.load = (url, options) => overlays.push({url, size: options.size});
    let clock = 2000000000000;
    Date.now = () => clock;
    let permissionRequests = 0;
    let permissionResult;
    const shown = [];
    class FakeNotification {
        static permission = 'default';
        static requestPermission() {
            permissionRequests++;
            return new Promise((resolve, reject) => {
                permissionResult = {resolve, reject};
            });
        }
        constructor(title, options) {
            if (options.body === 'Unsupported constructor') {
                throw new TypeError('Unsupported');
            }
            shown.push({title, options});
        }
        close() {}
    }
    Object.defineProperty(window, 'Notification', {configurable: true, writable: true, value: FakeNotification});
    $('#new-notifications-menu').attr('data-notifications-icon', '/subdir/favicon.ico');

    const initialMessages = [
        {id: 11, link: '#activity-11', text: 'Internal', internal: true, createdAt: 10},
        {id: 12, link: '', text: 'No link', internal: false, createdAt: 10},
        {id: 13, link: '', text: 'Another', internal: false, createdAt: 10}
    ];
    const notifications = window.notificationsUnderTest;
    equal(Object.keys(notifications).sort().join(','), 'bindToList,init');
    notifications.init();
    equal(typeof poll, 'function');
    equal(pollRequests, 1);
    notifications.init();
    equal(registrations, 1);
    poll();
    equal(pollRequests, 1);
    pending.shift().resolve(initialMessages);
    await flush();
    poll();
    equal(pollRequests, 1);
    equal($('#new-notifications-menu .notification-message').length, 3);
    const menuItem = id => $('#new-notifications-menu .notification-message').filter(function () {
        return Number(this.dataset.id) === id;
    });
    const check = (index, suffix) => {
        equal(requests[index].url, '/subdir/_internal/notifications/read/' + suffix);
        equal(requests[index].options.method, 'POST');
        equal(requests[index].options.body.get('_token'), 'fixture-token');
        equal(requests[index].options.keepalive, true);
        equal(requests[index].options.headers['X-Requested-With'], 'XMLHttpRequest');
    };

    notifications.bindToList(document.getElementById('full-notifications-list'));
    const listItem = id => $('#full-notifications-list [data-id="' + id + '"]');
    const readAll = $('#full-notifications-list .read-all-notifications-link');

    menuItem(11).find('a').attr('data-size', 'big').get(0).click();
    equal(overlays.length, 0);
    equal(window.location.hash, '');
    check(0, '11');
    equal(menuItem(11).hasClass('is-new'), true);
    equal(listItem(11).hasClass('is-new'), true);
    listItem(11).get(0).click();
    equal(requests.length, 1);
    pendingWrites.shift().reject();
    await flush();
    equal(window.location.hash, '#activity-11');
    equal(menuItem(11).hasClass('is-new'), true);
    equal(listItem(11).hasClass('is-new'), true);

    listItem(11).get(0).click();
    check(1, '11');
    pendingWrites.shift().resolve();
    await flush();
    equal(menuItem(11).hasClass('is-new'), false);
    equal(listItem(11).hasClass('is-new'), false);

    menuItem(12).get(0).click();
    check(2, '12');
    menuItem(12).get(0).click();
    readAll.get(0).click();
    equal(requests.length, 3);
    clock += 60000;
    poll();
    equal(pollRequests, 1);
    pendingWrites.shift().resolve();
    await flush();
    equal(menuItem(12).hasClass('is-new'), false);

    const token = $('meta[name="runalyze-notifications-read-token"]');
    token.removeAttr('content');
    menuItem(13).get(0).click();
    readAll.get(0).click();
    equal(requests.length, 3);
    equal(menuItem(13).hasClass('is-new'), true);
    token.attr('content', 'fixture-token');
    menuItem(13).get(0).click();
    check(3, '13');
    pendingWrites.shift().resolve();
    await flush();
    equal(menuItem(13).hasClass('is-new'), false);

    poll();
    equal(pollRequests, 2);
    listItem(21).find('a').get(0).click();
    check(4, '21');
    equal(overlays.length, 0);
    equal(window.location.hash, '#activity-11');
    equal(listItem(21).hasClass('is-new'), true);
    pendingWrites.shift().resolve();
    await flush();
    equal(listItem(21).hasClass('is-new'), false);
    equal(window.location.hash, '#activity-21');
    pending.shift().resolve([{id: 21, link: '', text: 'Stale read response', internal: false, createdAt: 10}]);
    await flush();
    equal(menuItem(21).length, 0);

    listItem(22).get(0).click();
    check(5, '22');
    pendingWrites.shift().networkError();
    await flush();
    equal(listItem(22).hasClass('is-new'), true);

    clock += 60000;
    poll();
    equal(pollRequests, 3);
    readAll.get(0).click();
    check(6, 'all');
    readAll.get(0).click();
    listItem(22).get(0).click();
    equal(requests.length, 7);
    equal(listItem(22).hasClass('is-new'), true);
    pendingWrites.shift().reject();
    await flush();
    equal(listItem(22).hasClass('is-new'), true);
    equal($('#new-notifications-menu .notification-message').length, 3);
    equal(readAll.parent().prop('hidden'), false);

    readAll.get(0).click();
    check(7, 'all');
    pendingWrites.shift().resolve();
    await flush();
    equal(listItem(22).hasClass('is-new'), false);
    equal($('#new-notifications-menu .notification-message').length, 0);
    equal(readAll.parent().prop('hidden'), true);
    pending.shift().resolve([{id: 99, link: '', text: 'Stale read-all response', internal: false, createdAt: 10}]);
    await flush();
    equal(menuItem(99).length, 0);

    const replacement = $('#full-notifications-list').clone();
    replacement.find('li[data-id]').addClass('is-new');
    $('#full-notifications-list').replaceWith(replacement);
    notifications.bindToList(replacement[0]);
    equal(replacement.find('.is-new').length, 0);

    clock += 60000;
    poll();
    equal(pollRequests, 4);
    clock += 60000;
    poll();
    equal(pollRequests, 4);
    pending.shift().reject();
    await flush();

    poll();
    equal(pollRequests, 5);
    pending.shift().resolve([]);
    await flush();
    equal($('#new-notifications-menu .notification-message').length, 0);

    clock += 60000;
    poll();
    equal(pollRequests, 6);
    const lateMessage = {id: 9, link: '', text: 'Late commit', internal: false, createdAt: 10};
    pending.shift().resolve([...initialMessages, lateMessage, lateMessage]);
    await flush();
    equal($('#new-notifications-menu .notification-message').length, 1);
    equal(menuItem(9).length, 1);
    equal(menuItem(9).text(), 'Late commit');

    clock -= 120000;
    poll();
    equal(pollRequests, 7);
    pending.shift().resolve([lateMessage, {id: 14, link: '', text: 'Same timestamp', internal: false, createdAt: 10}]);
    await flush();
    equal($('#new-notifications-menu .notification-message').length, 2);
    equal(menuItem(14).length, 1);

    const permissionButton = $('[data-notifications-permission]');
    equal(permissionButton.parent().prop('hidden'), false);
    equal(permissionRequests, 0);
    equal(shown.length, 0);

    const message = (id, text, age = 0) => ({
        id, link: '', text, internal: false, createdAt: Math.floor(clock / 1000) - age
    });

    clock += 60000;
    poll();
    pending.shift().resolve([message(30, 'Default permission')]);
    await flush();
    equal(permissionRequests, 0);
    equal(shown.length, 0);

    permissionButton.get(0).click();
    equal(permissionRequests, 1);
    equal(permissionButton.prop('disabled'), true);
    permissionButton.get(0).click();
    equal(permissionRequests, 1);
    permissionResult.reject(new Error('Permission rejected'));
    await Promise.resolve();
    equal(permissionButton.prop('disabled'), false);
    equal(permissionButton.parent().prop('hidden'), false);

    permissionButton.get(0).click();
    equal(permissionRequests, 2);
    FakeNotification.permission = 'denied';
    permissionResult.resolve('denied');
    await Promise.resolve();
    equal(permissionButton.parent().prop('hidden'), true);
    clock += 60000;
    poll();
    pending.shift().resolve([message(31, 'Denied permission')]);
    await flush();
    equal(permissionRequests, 2);
    equal(shown.length, 0);

    FakeNotification.permission = 'default';
    clock += 60000;
    poll();
    pending.shift().resolve([]);
    await flush();
    equal(permissionButton.parent().prop('hidden'), false);
    permissionButton.get(0).click();
    equal(permissionRequests, 3);
    FakeNotification.permission = 'granted';
    permissionResult.resolve('granted');
    await Promise.resolve();
    equal(permissionButton.parent().prop('hidden'), true);

    clock += 60000;
    poll();
    const recent = message(32, 'Granted permission');
    pending.shift().resolve([
        message(33, 'Expired', 86400),
        message(34, 'Unsupported constructor'),
        recent,
        recent
    ]);
    await flush();
    equal(permissionRequests, 3);
    equal(shown.length, 1);
    equal(shown[0].title, 'RUNALYZE');
    equal(shown[0].options.body, recent.text);
    equal(shown[0].options.timestamp, recent.createdAt * 1000);
    equal(shown[0].options.icon, '/subdir/favicon.ico');
    equal(menuItem(34).length, 1);
    equal(menuItem(32).length, 1);

    window.Notification = undefined;
    clock += 60000;
    poll();
    pending.shift().resolve([message(35, 'No API')]);
    await flush();
    equal(permissionButton.parent().prop('hidden'), true);
    equal(shown.length, 1);
    equal(menuItem(35).length, 1);

    clock += 60000;
    poll();
    pending.shift().resolve([{id: 36, link: '#native-tools', text: 'Tools page', internal: true, createdAt: 10}]);
    await flush();
    const oldOverlayCount = overlays.length;
    const nativeReadIndex = requests.length;
    menuItem(36).find('a').get(0).click();
    check(nativeReadIndex, '36');
    equal(overlays.length, oldOverlayCount);
    pendingWrites.shift().resolve();
    await flush();
    equal(window.location.hash, '#native-tools');
    equal(menuItem(36).hasClass('is-new'), false);

    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


def main():
    browser = sys.argv[1]
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    assert manifest["isProd"] is True
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        f'<script type="module" src="{(ROOT / "public" / path.lstrip("/")).as_uri()}"></script>'
        for path in scripts
    )
    module = (ROOT / "assets/modules/notifications.mjs").as_uri()
    run(browser, tags, module, "module")
    run_lifecycle(browser, tags)
    print("Notification read requests and polling passed for the native module and Vite lifecycle.")


def run(browser, tags, module, mode):
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "notifications.html"
        setup = (
            f'<script type="module">import {{ createNotifications }} from "{module}";'
            + ("""
window.notificationsUnderTest = createNotifications({
    fetch: (...args) => window.fetch(...args),
    document: window.document,
    onEvery: (interval, callback) => window.setInterval(callback, interval * 1000),
    now: () => Date.now(),
    getNotification: () => window.Notification,
    schedule: (callback, delay) => window.setTimeout(callback, delay)
});
""" if mode == "module" else "")
            + f'{SCRIPT}</script>'
        )
        page.write_text(FIXTURE + tags + setup, encoding="utf-8")
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
             "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True,
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            raise AssertionError(mode + "\n" + completed.stdout + "\n" + completed.stderr)



def run_lifecycle(browser, tags):
    fixture = FIXTURE.replace(
        '<div id="new-notifications-menu">',
        '<div id="new-notifications-menu" data-notifications-since="1">'
    ).replace(
        '<div id="full-notifications-list">',
        '<div id="full-notifications-list" data-notifications-list>'
    ).replace('<pre id="result">', '<div id="container"></div><pre id="result">')

    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "notifications-lifecycle.html"
        page.write_text(
            fixture + tags + """<script>
document.addEventListener('DOMContentLoaded', async () => {
    try {
        const $ = window.jQuery;
        const equal = (actual, expected) => {
            if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
        };
        let registrations = 0;
        let polls = 0;
        const writes = [];
        const overlays = [];
        const setInterval = window.setInterval;
        window.setInterval = (callback, delay, ...args) => {
            if (delay === 60000) {
                registrations++;
                return 123;
            }
            return setInterval(callback, delay, ...args);
        };
        const flush = async () => {
            for (let i = 0; i < 20; i++) await Promise.resolve();
        };
        window.fetch = async (url, options) => {
            if (options.method === 'POST') {
                writes.push({url: String(url), options});
                return {ok: true, json: async () => ({})};
            }
            equal(String(url), '/subdir/_internal/notifications?last_request=1');
            polls++;
            return {ok: true, json: async () => [{id: 11, link: '', text: 'New message', internal: false, createdAt: 10}]};
        };
        Runalyze.Overlay.load = (url, options) => overlays.push(url);

        const menu = $('#new-notifications-menu').detach();
        const list = $('#full-notifications-list').detach();
        const listMarkup = list[0].outerHTML;
        Runalyze.init();
        equal(registrations, 0);
        equal(polls, 0);

        menu.appendTo('body');
        list.appendTo('#ajax');
        Runalyze.reinit();
        await flush();
        equal(registrations, 1);
        equal(polls, 1);
        equal(menu.find('.notification-message').length, 1);

        Runalyze.reinit();
        equal(Runalyze.Notifications, undefined);
        await flush();
        equal(registrations, 1);
        equal(polls, 1);
        equal(menu.find('.notification-message').length, 1);

        list.find('[data-id="21"] a').get(0).click();
        equal(overlays.length, 0);
        equal(window.location.hash, '');
        equal(writes.length, 1);
        equal(writes[0].url, '/subdir/_internal/notifications/read/21');
        equal(writes[0].options.method, 'POST');
        equal(writes[0].options.body.get('_token'), 'fixture-token');
        await flush();
        equal(window.location.hash, '#activity-21');

        $('#ajax').html(listMarkup);
        Runalyze.reinit();
        Runalyze.reinit();
        $('#full-notifications-list [data-id="22"]').get(0).click();
        equal(writes.length, 2);
        equal(writes[1].url, '/subdir/_internal/notifications/read/22');
        await flush();
        equal(registrations, 1);
        equal(polls, 1);

        $('#full-notifications-list .read-all-notifications-link').get(0).click();
        equal(writes.length, 3);
        equal(writes[2].url, '/subdir/_internal/notifications/read/all');
        await flush();
        equal(menu.find('.notification-message').length, 0);
        document.getElementById('result').textContent = 'passed';
    } catch (error) {
        document.getElementById('result').textContent = error.stack || String(error);
    }
});
</script>""",
            encoding="utf-8",
        )
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
             "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True,
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            raise AssertionError("Vite lifecycle\n" + completed.stdout + "\n" + completed.stderr)


if __name__ == "__main__":
    main()
