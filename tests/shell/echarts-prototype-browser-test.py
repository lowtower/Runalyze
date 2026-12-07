"""Validate the modular ECharts renderer and benchmark representative datasets."""
import json
import subprocess
import sys
import tempfile
from functools import partial
from html.parser import HTMLParser
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Thread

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
const assert = (condition, message) => {
    if (!condition) throw new Error(message);
};
const waitFor = async (condition, message) => {
    for (let attempt = 0; attempt < 200; attempt++) {
        if (condition()) return;
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    throw new Error(message);
};

try {
    const group = document.createElement('section');
    group.setAttribute('data-runalyze-chart-group', '');
    group.innerHTML = '<button data-runalyze-chart-tab="empty">Empty</button>'
        + '<button data-runalyze-chart-tab="chart">Chart</button>'
        + '<div data-runalyze-chart-panel="empty"></div>'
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
    let element = makeChart();
    panel.append(element);
    await waitFor(() => performance.getEntriesByType('resource').some(
        entry => /\/renderer-[^/]+\.js$/.test(entry.name)
    ), 'Lazy renderer was not requested');
    assert(!element.querySelector('canvas'), 'Hidden chart initialized before tab selection');
    chartTab.click();
    await waitFor(() => element.querySelector('canvas'), 'Chart did not mount after tab selection');
    assert(chartTab.getAttribute('aria-pressed') === 'true', 'Tab selection state not updated');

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
    result.textContent = JSON.stringify({ passed: true });
} catch (error) {
    result.textContent = JSON.stringify({ error: error.stack || String(error) });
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

    class Handler(SimpleHTTPRequestHandler):
        def do_GET(self):
            requests.append(self.path)
            super().do_GET()

        def log_message(self, format, *args):
            pass

    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        (directory / "assets").symlink_to(ROOT / "public/assets", target_is_directory=True)
        (directory / "before-chart.txt").write_text("ready", encoding="utf-8")
        imports = "".join(f'import "/{path.lstrip("/")}";\n' for path in scripts)
        (directory / "index.html").write_text(
            '<!doctype html><meta charset="utf-8"><body><pre id="result">pending</pre>'
            '<script defer src="/assets/js/scripts.min.js"></script>'
            '<script type="module">' + imports + PRODUCTION_CHECKS + '</script>',
            encoding="utf-8",
        )
        with ThreadingHTTPServer(("127.0.0.1", 0), partial(Handler, directory=directory)) as server:
            thread = Thread(target=server.serve_forever, daemon=True)
            thread.start()
            try:
                completed = subprocess.run(
                    [browser, "--headless", "--disable-gpu", "--no-sandbox",
                     "--user-data-dir=" + str(directory / "profile"),
                     "--run-all-compositor-stages-before-draw", "--virtual-time-budget=15000",
                     "--dump-dom", f"http://127.0.0.1:{server.server_port}/index.html"],
                    capture_output=True, text=True, timeout=90, check=True,
                )
            finally:
                server.shutdown()
                thread.join()

        parser = ResultParser()
        parser.feed(completed.stdout)
        if parser.result != '{"passed":true}':
            raise AssertionError(parser.result + "\n" + completed.stdout + "\n" + completed.stderr)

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
