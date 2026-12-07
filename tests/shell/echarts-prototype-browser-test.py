"""Validate the modular ECharts renderer and benchmark representative datasets."""
import json
import subprocess
import sys
import tempfile
from functools import partial
from html.parser import HTMLParser
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Event, Thread
from time import monotonic

ROOT = Path(__file__).resolve().parents[2]


class ResultParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.active = False
        self.result = ""

    def handle_starttag(self, tag, attrs):
        if tag == "pre" and dict(attrs).get("id") == "result":
            self.active = True

    def handle_endtag(self, tag):
        if tag == "pre":
            self.active = False

    def handle_data(self, data):
        if self.active:
            self.result += data


PRODUCTION_CHECKS = r"""
const result = document.getElementById('result');
const runtimeErrors = [];
const describeError = error => error?.stack || String(error);
window.addEventListener('error', event => runtimeErrors.push(describeError(event.error || event.message)));
window.addEventListener('unhandledrejection', event => runtimeErrors.push(describeError(event.reason)));
const logError = console.error.bind(console);
console.error = (...args) => {
    runtimeErrors.push(args.map(describeError).join(' '));
    logError(...args);
};
const report = async value => {
    result.textContent = JSON.stringify(value);
    const response = await fetch('/result', { method: 'POST', body: result.textContent });
    if (!response.ok) throw new Error('Failed to report fixture result');
};
const assert = (condition, message) => {
    if (!condition) throw new Error(message);
};
const waitFor = async (condition, message) => {
    const deadline = performance.now() + 10000;
    while (performance.now() < deadline) {
        if (condition()) return;
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    throw new Error(message + '\n' + runtimeErrors.join('\n'));
};

try {
    await Promise.all(APP_ENTRYPOINTS.map(path => import(path)));
    const group = document.createElement('section');
    group.setAttribute('data-runalyze-chart-group', '');
    group.innerHTML = '<button data-runalyze-chart-tab="visible">Visible</button>'
        + '<button data-runalyze-chart-tab="chart">Chart</button>'
        + '<div data-runalyze-chart-panel="visible"></div>'
        + '<div data-runalyze-chart-panel="chart" hidden></div>';
    document.body.append(group);
    const panel = group.querySelector('[data-runalyze-chart-panel="chart"]');
    const chartTab = group.querySelector('[data-runalyze-chart-tab="chart"]');
    const makeChart = () => {
        const element = document.createElement('div');
        element.style.cssText = 'width:480px;height:220px';
        element.setAttribute('data-runalyze-chart', JSON.stringify({
            xAxis: { type: 'value' },
            yAxes: [{ formatter: { unit: 'bpm' } }],
            series: [{ name: 'Heart rate', data: [[0, 120], [1, 150], [2, 140]] }]
        }));
        return element;
    };
    const response = await fetch('/before-chart.txt');
    assert(response.ok, 'Fixture marker request failed');
    const visible = makeChart();
    let element = makeChart();
    group.querySelector('[data-runalyze-chart-panel="visible"]').append(visible);
    panel.append(element);
    await waitFor(() => visible.querySelector('canvas'), 'Visible chart did not mount');
    assert(performance.getEntriesByType('resource').some(
        entry => /\/renderer-[^/]+\.js$/.test(entry.name)
    ), 'Lazy renderer was not requested');
    assert(!element.querySelector('canvas'), 'Hidden chart initialized before tab selection');
    chartTab.click();
    await waitFor(() => element.querySelector('canvas'), 'Chart did not mount after tab selection');
    assert(chartTab.getAttribute('aria-pressed') === 'true', 'Tab selection state not updated');

    visible.remove();
    await waitFor(() => !visible.querySelector('canvas'), 'Removed control chart was not disposed');

    const width = element.querySelector('canvas').width;
    element.style.width = '640px';
    await waitFor(() => element.querySelector('canvas')?.width > width,
        'ResizeObserver did not resize the canvas');

    for (let iteration = 0; iteration < 3; iteration++) {
        const previous = element;
        element = makeChart();
        previous.replaceWith(element);
        await waitFor(() => !previous.querySelector('canvas') && element.querySelector('canvas'),
            'MutationObserver did not dispose and replace the chart');
    }
    element.remove();
    await waitFor(() => !element.querySelector('canvas'), 'Detached chart was not disposed');
    await report({ passed: true });
} catch (error) {
    await report({ error: describeError(error), runtimeErrors });
}
"""


def check_production_lifecycle(browser):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    assert manifest["isProd"] is True
    entry = manifest["entryPoints"]["app"]
    scripts = entry["js"]
    renderers = [path for path in entry["dynamic"] if Path(path).name.startswith("renderer-")]
    assert len(renderers) == 1, entry
    renderer = "/" + renderers[0].lstrip("/")
    requests = []
    reports = []
    finished = Event()

    class Handler(SimpleHTTPRequestHandler):
        def do_GET(self):
            requests.append(self.path)
            super().do_GET()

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
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        (directory / "assets").symlink_to(ROOT / "public/assets", target_is_directory=True)
        (directory / "before-chart.txt").write_text("ready", encoding="utf-8")
        entrypoints = "const APP_ENTRYPOINTS = " + json.dumps(["/" + path.lstrip("/") for path in scripts]) + ";\n"
        (directory / "index.html").write_text(
            '<!doctype html><meta charset="utf-8"><body><pre id="result">pending</pre>'
            '<script defer src="/assets/js/scripts.min.js"></script>'
            '<script type="module">' + entrypoints + PRODUCTION_CHECKS + '</script>',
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
                    if reports != [{"passed": True}]:
                        log.seek(0)
                        raise AssertionError(
                            f"Production lifecycle failed: {reports}, requests={requests}\n{log.read()}"
                        )
            finally:
                server.shutdown()
                thread.join()

    assert requests.count(renderer) == 1, requests
    assert requests.index("/before-chart.txt") < requests.index(renderer), requests
    assert not any(Path(path).name.startswith(("d3-plot-", "climb-score-view-", "race-performance-chart-view-"))
                   for path in requests), requests
    print("Production Vite lazy chart loading, tab selection, resize and replacement checks passed.")


def main():
    browser = sys.argv[1]
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        bundle = directory / "prototype.js"
        subprocess.run(
            [str(ROOT / "node_modules/.bin/esbuild"),
             str(ROOT / "tests/shell/echarts-prototype.mjs"),
             "--bundle", "--format=iife", "--platform=browser", "--minify",
             "--outfile=" + str(bundle)],
            cwd=ROOT, check=True,
        )
        page = directory / "prototype.html"
        legacy = (ROOT / "public/assets/js/scripts.min.js").as_uri()
        page.write_text(
            '<!doctype html><meta charset="utf-8"><body><pre id="result">pending</pre>'
            + f'<script defer src="{legacy}"></script>'
            + f'<script defer src="{bundle.as_uri()}"></script>',
            encoding="utf-8",
        )
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
             "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=120, check=True,
        )
        parser = ResultParser()
        parser.feed(completed.stdout)
        result = json.loads(parser.result)
        if "error" in result:
            raise AssertionError(result["error"])
        if [row["count"] for row in result["timings"]] != [10000, 100000]:
            raise AssertionError(result)
        print("ECharts prototype (milliseconds; informational, not a performance gate):")
        print(json.dumps(result["timings"], indent=2))
        print(f"Test-only minified bundle: {bundle.stat().st_size} bytes")
    check_production_lifecycle(browser)


if __name__ == "__main__":
    main()
