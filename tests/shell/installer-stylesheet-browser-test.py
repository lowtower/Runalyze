"""Verify installer layout and resource delivery in Chromium."""

import json
import subprocess
import sys
import tempfile
from functools import partial
from html import escape
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Event, Thread
from time import monotonic
from urllib.parse import urlsplit

ROOT = Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"

MARKUP = """
<div class="main">
    <div class="container">
        <div class="logo"></div>
        <p>Installation and update</p>
        <div class="button-group"><a class="button success" href="#install">Install</a></div>
        <table>
            <thead><tr><th>Version</th><th>Status</th></tr></thead>
            <tbody><tr><td>1.0</td><td><span class="badge latest">Latest</span></td></tr></tbody>
        </table>
        <div class="console-output"><pre>Installation complete</pre></div>
        <p><code>bin/console</code></p>
    </div>
</div>
<div class="footer">
    <div class="container">
        <ul class="footer-links right"><li><a href="#blog">Blog</a></li></ul>
        <ul class="footer-links"><li>RUNALYZE</li><li><a href="#help">Help</a></li></ul>
    </div>
</div>
"""

CHECKS = r"""
const assert = (condition, message) => {
    if (!condition) throw new Error(message);
};
const equal = (actual, expected, message) => {
    if (JSON.stringify(actual) !== JSON.stringify(expected)) {
        throw new Error(message + '\n' + JSON.stringify({actual, expected}));
    }
};
const properties = {
    body: ['margin', 'fontFamily', 'fontSize', 'lineHeight', 'color'],
    '.main .container': ['width', 'maxWidth', 'margin'],
    '.logo': ['width', 'height', 'margin', 'backgroundSize', 'backgroundPosition', 'backgroundRepeat'],
    p: ['width', 'maxWidth', 'margin', 'textAlign'],
    '.button-group': ['margin', 'textAlign'],
    '.button': ['display', 'padding', 'border', 'lineHeight', 'fontWeight', 'backgroundColor', 'color'],
    table: ['width', 'marginTop', 'border', 'borderSpacing', 'borderRadius'],
    th: ['padding', 'textAlign'],
    td: ['padding', 'borderTop', 'textAlign'],
    '.badge': ['display', 'padding', 'fontSize', 'borderRadius', 'backgroundColor'],
    '.console-output': ['width', 'maxWidth', 'padding', 'backgroundColor', 'color', 'overflowY'],
    code: ['fontFamily', 'fontSize', 'padding', 'color', 'backgroundColor'],
    '.footer': ['marginTop', 'padding', 'borderTop', 'fontSize', 'color'],
    '.footer-links.right': ['float', 'margin', 'listStyleType'],
    '.footer-links li': ['display', 'lineHeight']
};
const resources = [];
async function snapshot(prefix, width) {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'display:block;border:0;height:1200px;width:' + width + 'px';
    const loaded = new Promise((resolve, reject) => {
        frame.onload = resolve;
        frame.onerror = reject;
    });
    frame.src = prefix + '/installer.html';
    document.body.append(frame);
    try {
        await loaded;
        const browser = frame.contentWindow;
        const page = frame.contentDocument;
        equal(browser.innerWidth, width, 'Unexpected fixture viewport');
        const link = page.querySelector('link[rel="stylesheet"]');
        assert(link.sheet?.cssRules.length > 0, 'Installer CSS did not load: ' + link.href);
        const stylesheet = new URL(link.href).pathname;
        equal(stylesheet, prefix + '/' + STYLESHEET, 'Incorrect stylesheet URL');
        const logo = browser.getComputedStyle(page.querySelector('.logo'));
        const background = /^url\("([^"]+)"\)$/.exec(logo.backgroundImage);
        assert(background, 'Missing logo background: ' + logo.backgroundImage);
        const image = new URL(background[1]);
        assert(image.origin === location.origin, 'Unexpected logo origin');
        assert(image.pathname.startsWith(prefix + '/build/runalyze-') && image.pathname.endsWith('.png'),
            'Incorrect Vite logo URL: ' + image.pathname);
        const decoded = new Image();
        decoded.src = image.href;
        await decoded.decode();
        assert(decoded.naturalWidth > 0 && decoded.naturalHeight > 0, 'Logo did not decode');
        resources.push(stylesheet, image.pathname);

        equal(logo.width, '200px', 'Logo width changed');
        equal(logo.height, '200px', 'Logo height changed');
        const computed = selector => browser.getComputedStyle(page.querySelector(selector));
        equal(computed('body').margin, '0px', 'Body margin changed');
        equal(computed('body').fontSize, '16px', 'Body font size changed');
        equal(computed('body').lineHeight, '24px', 'Body line height changed');
        equal(computed('body').color, 'rgb(51, 51, 51)', 'Body color changed');
        equal(logo.backgroundSize, '200px 200px', 'Logo background size changed');
        equal(logo.backgroundRepeat, 'no-repeat', 'Logo background repeat changed');
        equal(computed('.main .container').maxWidth, '90%', 'Container max width changed');
        const containerWidth = page.querySelector('.main .container').getBoundingClientRect().width;
        assert(Math.abs(containerWidth - Math.min(980, width * 0.9)) < 1, 'Container width changed');
        equal(computed('p').textAlign, 'center', 'Paragraph alignment changed');
        equal(computed('.button').display, 'inline-block', 'Button display changed');
        equal(computed('.button').padding, '12px 20px', 'Button padding changed');
        equal(computed('.button').backgroundColor, 'rgb(202, 236, 186)', 'Success button background changed');
        equal(computed('table').marginTop, '40px', 'Table margin changed');
        equal(computed('th').padding, '12px 10px', 'Table header padding changed');
        equal(computed('td').textAlign, 'center', 'Table cell alignment changed');
        equal(computed('.badge').fontSize, '11px', 'Badge font size changed');
        equal(computed('.badge').backgroundColor, 'rgb(202, 236, 186)', 'Latest badge background changed');
        equal(computed('.console-output').backgroundColor, 'rgb(24, 23, 27)', 'Console background changed');
        equal(computed('.console-output').overflowY, 'scroll', 'Console scrolling changed');
        equal(computed('code').backgroundColor, 'rgb(247, 247, 249)', 'Code background changed');
        equal(computed('.footer').marginTop, '120px', 'Footer margin changed');
        equal(computed('.footer-links li').display, 'inline-block', 'Footer link layout changed');
        equal(browser.getComputedStyle(page.querySelector('.footer-links.right')).float,
            width <= 640 ? 'none' : 'right', 'Responsive footer layout changed');

        return Object.fromEntries(Object.entries(properties).map(([selector, names]) => {
            const element = page.querySelector(selector);
            assert(element, 'Missing fixture element ' + selector);
            const style = browser.getComputedStyle(element);
            const rect = element.getBoundingClientRect();
            return [selector, {
                styles: names.map(name => style[name]),
                rect: [rect.x, rect.y, rect.width, rect.height]
            }];
        }));
    } finally {
        frame.remove();
    }
}

async function run() {
    try {
        for (const width of [1024, 480]) {
            const baseline = await snapshot('', width);
            equal(await snapshot('/runalyze', width), baseline,
                'Installer layout differs below the web root: ' + width);
        }
        await report({passed: true, resources});
    } catch (error) {
        await report({error: error.stack || String(error), resources});
    }
}
const report = result => fetch('/result', {method: 'POST', body: JSON.stringify(result)});
run();
"""


def main():
    browser = sys.argv[1]
    manifest = json.loads((PUBLIC / "build/entrypoints.json").read_text(encoding="utf-8"))
    assert manifest["isProd"] is True
    entry = manifest["entryPoints"]["installer"]
    assert entry["js"] == [] and len(entry["css"]) == 1, entry
    stylesheet = entry["css"][0].lstrip("/")

    responses = []
    reports = []
    finished = Event()

    class Handler(SimpleHTTPRequestHandler):
        def send_response(self, code, message=None):
            if self.command == "GET":
                responses.append((urlsplit(self.path).path, code))
            super().send_response(code, message)

        def do_POST(self):
            if self.path != "/result":
                self.send_error(404)
                return
            reports.append(json.loads(self.rfile.read(int(self.headers["Content-Length"]))))
            self.send_response(204)
            self.end_headers()
            finished.set()

        def log_message(self, format, *args):
            pass

    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        for prefix in ("", "runalyze"):
            mount = directory / prefix
            mount.mkdir(exist_ok=True)
            (mount / "build").symlink_to(PUBLIC / "build", target_is_directory=True)
            href = "/" + (prefix + "/" if prefix else "") + stylesheet
            (mount / "installer.html").write_text(
                '<!doctype html><meta charset="utf-8">'
                '<meta name="viewport" content="width=device-width, initial-scale=1">'
                + f'<link rel="stylesheet" href="{escape(href, quote=True)}">'
                + MARKUP,
                encoding="utf-8",
            )

        (directory / "index.html").write_text(
            '<!doctype html><meta charset="utf-8"><body><script>'
            + "const STYLESHEET = " + json.dumps(stylesheet) + ";\n"
            + CHECKS + "</script>",
            encoding="utf-8",
        )
        with ThreadingHTTPServer(("127.0.0.1", 0), partial(Handler, directory=directory)) as server:
            thread = Thread(target=server.serve_forever, daemon=True)
            thread.start()
            try:
                with (directory / "browser.log").open("w+", encoding="utf-8") as log:
                    process = subprocess.Popen(
                        [browser, "--headless", "--disable-gpu", "--no-sandbox",
                         "--user-data-dir=" + str(directory / "profile"),
                         f"http://127.0.0.1:{server.server_port}/index.html"],
                        stdout=log, stderr=subprocess.STDOUT,
                    )
                    try:
                        deadline = monotonic() + 60
                        while not finished.wait(0.1):
                            if process.poll() is not None or monotonic() >= deadline:
                                break
                    finally:
                        if process.poll() is None:
                            process.terminate()
                            try:
                                process.wait(timeout=5)
                            except subprocess.TimeoutExpired:
                                process.kill()
                                process.wait()
                    if len(reports) != 1 or reports[0].get("passed") is not True:
                        log.seek(0)
                        raise AssertionError(f"Installer browser check: {reports}, responses={responses}\n{log.read()}")
            finally:
                server.shutdown()
                thread.join()

    resources = set(reports[0]["resources"])
    assert len(resources) == 4, resources
    assert all((resource, 200) in responses for resource in resources), (resources, responses)
    print("Installer styles, responsive layout and HTTP resources match in Chromium at root and /runalyze.")


if __name__ == "__main__":
    main()
