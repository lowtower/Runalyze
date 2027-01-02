"""Verify notification APIs and lifecycle with the production Vite runtime."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

from native_dom_fixture import DOM_HELPERS

from stylesheet_browser_fixture import application_script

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

SCRIPT = (DOM_HELPERS + r"""
try {
    if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];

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
    changeElements(selectElements('#new-notifications-menu'), element => element.setAttribute('data-notifications-icon', '/subdir/favicon.ico'));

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
    equal(selectElements('#new-notifications-menu .notification-message').length, 3);
    const menuItem = id => selectElements('#new-notifications-menu .notification-message').filter(element => Number(element.dataset.id) === id);
    const check = (index, suffix) => {
        equal(requests[index].url, '/subdir/_internal/notifications/read/' + suffix);
        equal(requests[index].options.method, 'POST');
        equal(requests[index].options.body.get('_token'), 'fixture-token');
        equal(requests[index].options.keepalive, true);
        equal(requests[index].options.headers['X-Requested-With'], 'XMLHttpRequest');
    };

    notifications.bindToList(document.getElementById('full-notifications-list'));
    const listItem = id => selectElements('#full-notifications-list [data-id="' + id + '"]');
    const readAll = selectElements('#full-notifications-list .read-all-notifications-link');

    changeElements(menuItem(11).flatMap(element => selectElements('a', element)), element => element.setAttribute('data-size', 'big')).at(0).click();
    equal(typeof fixtureApp.Overlay, 'undefined');
    equal(window.location.hash, '');
    check(0, '11');
    equal(menuItem(11).some(element => element.classList.contains('is-new')), true);
    equal(listItem(11).some(element => element.classList.contains('is-new')), true);
    listItem(11).at(0).click();
    equal(requests.length, 1);
    pendingWrites.shift().reject();
    await flush();
    equal(window.location.hash, '#activity-11');
    equal(menuItem(11).some(element => element.classList.contains('is-new')), true);
    equal(listItem(11).some(element => element.classList.contains('is-new')), true);

    listItem(11).at(0).click();
    check(1, '11');
    pendingWrites.shift().resolve();
    await flush();
    equal(menuItem(11).some(element => element.classList.contains('is-new')), false);
    equal(listItem(11).some(element => element.classList.contains('is-new')), false);

    menuItem(12).at(0).click();
    check(2, '12');
    menuItem(12).at(0).click();
    readAll.at(0).click();
    equal(requests.length, 3);
    clock += 60000;
    poll();
    equal(pollRequests, 1);
    pendingWrites.shift().resolve();
    await flush();
    equal(menuItem(12).some(element => element.classList.contains('is-new')), false);

    const token = selectElements('meta[name="runalyze-notifications-read-token"]');
    changeElements(token, element => element.removeAttribute('content'));
    menuItem(13).at(0).click();
    readAll.at(0).click();
    equal(requests.length, 3);
    equal(menuItem(13).some(element => element.classList.contains('is-new')), true);
    changeElements(token, element => element.setAttribute('content', 'fixture-token'));
    menuItem(13).at(0).click();
    check(3, '13');
    pendingWrites.shift().resolve();
    await flush();
    equal(menuItem(13).some(element => element.classList.contains('is-new')), false);

    poll();
    equal(pollRequests, 2);
    listItem(21).flatMap(element => selectElements('a', element)).at(0).click();
    check(4, '21');
    equal(typeof fixtureApp.Overlay, 'undefined');
    equal(window.location.hash, '#activity-11');
    equal(listItem(21).some(element => element.classList.contains('is-new')), true);
    pendingWrites.shift().resolve();
    await flush();
    equal(listItem(21).some(element => element.classList.contains('is-new')), false);
    equal(window.location.hash, '#activity-21');
    pending.shift().resolve([{id: 21, link: '', text: 'Stale read response', internal: false, createdAt: 10}]);
    await flush();
    equal(menuItem(21).length, 0);

    listItem(22).at(0).click();
    check(5, '22');
    pendingWrites.shift().networkError();
    await flush();
    equal(listItem(22).some(element => element.classList.contains('is-new')), true);

    clock += 60000;
    poll();
    equal(pollRequests, 3);
    readAll.at(0).click();
    check(6, 'all');
    readAll.at(0).click();
    listItem(22).at(0).click();
    equal(requests.length, 7);
    equal(listItem(22).some(element => element.classList.contains('is-new')), true);
    pendingWrites.shift().reject();
    await flush();
    equal(listItem(22).some(element => element.classList.contains('is-new')), true);
    equal(selectElements('#new-notifications-menu .notification-message').length, 3);
    equal(readAll.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], false);

    readAll.at(0).click();
    check(7, 'all');
    pendingWrites.shift().resolve();
    await flush();
    equal(listItem(22).some(element => element.classList.contains('is-new')), false);
    equal(selectElements('#new-notifications-menu .notification-message').length, 0);
    equal(readAll.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], true);
    pending.shift().resolve([{id: 99, link: '', text: 'Stale read-all response', internal: false, createdAt: 10}]);
    await flush();
    equal(menuItem(99).length, 0);

    const replacement = selectElements('#full-notifications-list').map(element => element.cloneNode(true));
    changeElements(replacement.flatMap(element => selectElements('li[data-id]', element)), element => { for (const name of ('is-new').split(/\s+/).filter(Boolean)) element.classList.add(name); });
    changeElements(selectElements('#full-notifications-list'), element => element.replaceWith(...fixtureContent(replacement)));
    notifications.bindToList(replacement[0]);
    equal(replacement.flatMap(element => selectElements('.is-new', element)).length, 0);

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
    equal(selectElements('#new-notifications-menu .notification-message').length, 0);

    clock += 60000;
    poll();
    equal(pollRequests, 6);
    const lateMessage = {id: 9, link: '', text: 'Late commit', internal: false, createdAt: 10};
    pending.shift().resolve([...initialMessages, lateMessage, lateMessage]);
    await flush();
    equal(selectElements('#new-notifications-menu .notification-message').length, 1);
    equal(menuItem(9).length, 1);
    equal(menuItem(9).map(element => element.textContent).join(''), 'Late commit');

    clock -= 120000;
    poll();
    equal(pollRequests, 7);
    pending.shift().resolve([lateMessage, {id: 14, link: '', text: 'Same timestamp', internal: false, createdAt: 10}]);
    await flush();
    equal(selectElements('#new-notifications-menu .notification-message').length, 2);
    equal(menuItem(14).length, 1);

    const permissionButton = selectElements('[data-notifications-permission]');
    equal(permissionButton.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], false);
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

    permissionButton.at(0).click();
    equal(permissionRequests, 1);
    equal(permissionButton[0]?.['disabled'], true);
    permissionButton.at(0).click();
    equal(permissionRequests, 1);
    permissionResult.reject(new Error('Permission rejected'));
    await Promise.resolve();
    equal(permissionButton[0]?.['disabled'], false);
    equal(permissionButton.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], false);

    permissionButton.at(0).click();
    equal(permissionRequests, 2);
    FakeNotification.permission = 'denied';
    permissionResult.resolve('denied');
    await Promise.resolve();
    equal(permissionButton.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], true);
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
    equal(permissionButton.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], false);
    permissionButton.at(0).click();
    equal(permissionRequests, 3);
    FakeNotification.permission = 'granted';
    permissionResult.resolve('granted');
    await Promise.resolve();
    equal(permissionButton.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], true);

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
    equal(permissionButton.map(element => element.parentElement).filter(Boolean)[0]?.['hidden'], true);
    equal(shown.length, 1);
    equal(menuItem(35).length, 1);

    clock += 60000;
    poll();
    pending.shift().resolve([{id: 36, link: '#native-tools', text: 'Tools page', internal: true, createdAt: 10}]);
    await flush();

    const nativeReadIndex = requests.length;
    menuItem(36).flatMap(element => selectElements('a', element)).at(0).click();
    check(nativeReadIndex, '36');
    equal(typeof fixtureApp.Overlay, 'undefined');
    pendingWrites.shift().resolve();
    await flush();
    equal(window.location.hash, '#native-tools');
    equal(menuItem(36).some(element => element.classList.contains('is-new')), false);

    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
""")


def main():
    browser = sys.argv[1]
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    assert manifest["isProd"] is True
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        application_script((ROOT / "public" / path.lstrip("/")).as_uri())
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
            fixture + tags + (r"""<script>""" + DOM_HELPERS + r"""
document.addEventListener('DOMContentLoaded', async () => {
    try {
        if (window.jQuery !== undefined || window.$ !== undefined) throw new Error('Retired jQuery runtime is still loaded');
        const equal = (actual, expected) => {
            if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
        };
        let registrations = 0;
        let polls = 0;
        const writes = [];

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


        const menu = changeElements(selectElements('#new-notifications-menu'), element => element.remove());
        const list = changeElements(selectElements('#full-notifications-list'), element => element.remove());
        const listMarkup = list[0].outerHTML;
        fixtureApp.init();
        equal(registrations, 0);
        equal(polls, 0);

        placeElements(menu, 'body', false);
        changeElements(placeElements(parseMarkup('<div id="notification-page"></div>'), 'body', false), element => element.append(...fixtureContent(list)));
        fixtureApp.reinit();
        await flush();
        equal(registrations, 1);
        equal(polls, 1);
        equal(menu.flatMap(element => selectElements('.notification-message', element)).length, 1);

        fixtureApp.reinit();
        equal(fixtureApp.Notifications, undefined);
        await flush();
        equal(registrations, 1);
        equal(polls, 1);
        equal(menu.flatMap(element => selectElements('.notification-message', element)).length, 1);

        list.flatMap(element => selectElements('[data-id="21"] a', element)).at(0).click();
        equal(typeof fixtureApp.Overlay, 'undefined');
        equal(window.location.hash, '');
        equal(writes.length, 1);
        equal(writes[0].url, '/subdir/_internal/notifications/read/21');
        equal(writes[0].options.method, 'POST');
        equal(writes[0].options.body.get('_token'), 'fixture-token');
        await flush();
        equal(window.location.hash, '#activity-21');

        changeElements(selectElements('#notification-page'), element => { element.innerHTML = listMarkup; });
        fixtureApp.reinit();
        fixtureApp.reinit();
        selectElements('#full-notifications-list [data-id="22"]').at(0).click();
        equal(writes.length, 2);
        equal(writes[1].url, '/subdir/_internal/notifications/read/22');
        await flush();
        equal(registrations, 1);
        equal(polls, 1);

        selectElements('#full-notifications-list .read-all-notifications-link').at(0).click();
        equal(writes.length, 3);
        equal(writes[2].url, '/subdir/_internal/notifications/read/all');
        await flush();
        equal(menu.flatMap(element => selectElements('.notification-message', element)).length, 0);
        document.getElementById('result').textContent = 'passed';
    } catch (error) {
        document.getElementById('result').textContent = error.stack || String(error);
    }
});
</script>"""),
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
