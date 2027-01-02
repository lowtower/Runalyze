"""Validate the modular ECharts renderer and benchmark representative datasets."""
import json
import subprocess
import sys
import tempfile
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Event, Thread
from time import monotonic

ROOT = Path(__file__).resolve().parents[2]


PRODUCTION_SETUP = r"""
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

"""

ECHARTS_CHECKS = r"""
try {
    await Promise.all(APP_ENTRYPOINTS.map(path => import(path)));
    const group = document.createElement('section');
    group.setAttribute('data-runalyze-chart-group', '');
    group.style.width = '900px';
    group.innerHTML = '<button data-runalyze-chart-tab="visible">Visible</button>'
        + '<button data-runalyze-chart-tab="chart">Chart</button>'
        + '<div data-runalyze-chart-panel="visible"></div>'
        + '<div data-runalyze-chart-panel="chart" hidden></div>';
    document.body.append(group);
    const panel = group.querySelector('[data-runalyze-chart-panel="chart"]');
    const chartTab = group.querySelector('[data-runalyze-chart-tab="chart"]');
    const makeChart = () => {
        const element = document.createElement('div');
        element.style.cssText = 'width:100%;max-width:100%;height:220px';
        element.setAttribute('data-runalyze-chart', JSON.stringify({
            xAxis: { type: 'value' },
            yAxes: [{ formatter: { unit: 'bpm' } }],
            series: [{ name: 'Heart rate', data: [[0, 120], [1, 150], [2, 140]] }]
        }));
        return element;
    };
    const response = await fetch('before-chart.txt');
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

    assert(element.clientWidth === 900, 'Responsive activity chart did not fill its container');
    await waitFor(() => element.querySelector('canvas')?.clientWidth === 900,
        'Canvas did not fill the initial container');
    group.style.width = '640px';
    await waitFor(() => element.querySelector('canvas')?.clientWidth === 640,
        'ResizeObserver did not shrink the canvas with its parent');
    group.style.width = '900px';
    await waitFor(() => element.querySelector('canvas')?.clientWidth === 900,
        'ResizeObserver did not expand the canvas with its parent');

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


D3_CHECKS = r"""
try {
    await Promise.all(APP_ENTRYPOINTS.map(path => import(path)));
    Runalyze.init();
    assert(window.jQuery === undefined && window.$ === undefined, 'Retired jQuery runtime still loaded');
    const marker = await fetch('before-chart.txt');
    assert(marker.ok, 'Fixture marker request failed');

    const climb = document.createElement('section');
    climb.innerHTML = '<div id="hill-score-elevation-plot"></div><div id="hill-score-progress"></div>'
        + '<span data-climb-hilly></span><span data-climb-flat></span><progress data-climb-ratio max="100"></progress>'
        + '<p data-climb-empty></p><ul id="climb-list"></ul><template data-climb-template><li><details><summary>'
        + ['start', 'elevation', 'length', 'gradient', 'category', 'fiets', 'duration', 'pace', 'vertical_pace']
            .map(key => '<span data-climb-value="' + key + '"></span>').join('')
        + '</summary><div data-climb-profile></div></details></li></template>';
    climb.setAttribute('data-runalyze-climb-score', JSON.stringify({
        distance: [0, 0.125, 0.25, 0.375, 0.5, 0.625],
        elevation: [100, 100, 125, 150, 175, 200],
        time: [0, 10, 25, 45, 70, 100],
        units: {
            distance: { kind: 'number', unit: 'mi', conversion: 'factor', multiplier: 0.621371192 },
            elevation: { kind: 'number', unit: 'ft', conversion: 'factor', multiplier: 3280.84 },
            pace: { kind: 'pace-seconds', unit: 'min/km', conversion: 'factor', multiplier: 1 }
        },
        error_message: 'Error'
    }));
    document.body.append(climb);
    Runalyze.reinit();
    Runalyze.reinit();
    await waitFor(() => climb.querySelector('#hill-score-elevation-plot svg'), 'Climb Score did not mount');
    const row = climb.querySelector('#climb-list > li');
    assert(row?.querySelector('[data-climb-value=start]').textContent === '0.08 mi', 'Climb distance changed');
    assert(row.querySelector('[data-climb-value=elevation]').textContent === '246.06 ft', 'Climb elevation changed');
    row.dispatchEvent(new MouseEvent('mouseenter'));
    assert(climb.querySelector('svg .climb.hover'), 'Climb hover not synchronized');
    row.dispatchEvent(new MouseEvent('mouseleave'));
    row.querySelector('summary').click();
    await waitFor(() => row.querySelector('[data-climb-profile] svg path.area'), 'Missing expanded climb gradient');

    const next = await fetch('before-race.txt');
    assert(next.ok, 'Race marker request failed');
    const race = document.createElement('section');
    race.innerHTML = '<input type="checkbox" data-runalyze-race-pb>'
        + '<input type="checkbox" data-runalyze-race-standard checked>'
        + '<select data-runalyze-race-value><option value="agegrade">Age grade</option></select>'
        + '<select data-runalyze-race-year><option value="all">All</option><option value="2025">2025</option></select>'
        + '<div data-runalyze-race-plot class="loading"></div>';
    race.setAttribute('data-runalyze-race-performance', JSON.stringify({
        url: 'races.json', sportId: 1,
        mainDistances: [0.4, 5, 10], mainDistanceTicks: [0.4, 5, 10],
        ageStandardTimes: [60, 1200, 2500], ageStandardVO2max: [null, 50, 48],
        ageStandardLabel: 'Age standard', labels: { ageGrade: 'Age grade', bestResult: 'Best result', date: 'Date', pace: 'Pace', result: 'Result' },
        noDataMessage: 'No races', errorMessage: 'Error'
    }));
    document.body.append(race);
    Runalyze.reinit();
    Runalyze.reinit();
    const plot = race.querySelector('[data-runalyze-race-plot]');
    await waitFor(() => plot.querySelectorAll('.race circle').length === 4, 'Race Performance did not mount');
    assert(!plot.classList.contains('loading'), 'Race loading state was not cleared');
    assert(plot.querySelector('.annotation-note-title')?.textContent === 'Best result: 75.0%', 'Missing race annotation');
    race.querySelector('[data-runalyze-race-pb]').click();
    assert(plot.querySelectorAll('.race circle').length === 3, 'PB filter changed');
    const point = plot.querySelector('.race circle');
    const bounds = point.getBoundingClientRect();
    point.dispatchEvent(new MouseEvent('click', {
        bubbles: true, clientX: bounds.x + bounds.width / 2, clientY: bounds.y + bounds.height / 2
    }));
    assert(point.classList.contains('clicked'), 'Race result was not pinned');
    assert(plot.querySelector('#crossbar-info .title')?.textContent === 'Race', 'Missing pinned race tooltip');

    const clips = [...document.querySelectorAll('svg clipPath[id^="clip-runalyze-d3-"]')];
    assert(clips.length === 3, 'Expected exactly three plot clip paths');
    assert(new Set(clips.map(clip => clip.id)).size === clips.length, 'Duplicate shared D3 clip ID');
    for (const clip of clips) {
        assert(clip.closest('svg').querySelectorAll('[clip-path="url(#' + clip.id + ')"]').length === 2,
            'Invalid local clip reference');
    }

    Runalyze.reinit();
    assert(climb.querySelectorAll('#hill-score-elevation-plot svg').length === 1, 'Duplicate climb plot');
    assert(plot.querySelectorAll('svg').length === 1, 'Duplicate race plot');
    assert(typeof window.d3 === 'undefined', 'Global D3 reintroduced');
    assert(typeof Runalyze.ClimbScoreView === 'undefined', 'Global Climb Score renderer reintroduced');
    assert(typeof Runalyze.RacePerformanceChartView === 'undefined', 'Global Race Performance renderer reintroduced');
    await report({ passed: true });
} catch (error) {
    await report({ error: describeError(error), runtimeErrors });
}
"""


def check_production_lifecycle(browser, scenario, prefix):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    assert manifest["isProd"] is True
    entry = manifest["entryPoints"]["runtime-full"]
    scripts = entry["js"]
    # Reprise 1.5.1 lists direct dynamic imports, not imports of shared chunks.
    # Discover the emitted files; the HTTP assertions below verify actual lazy loading.
    def emitted_chunk(name):
        matches = sorted((ROOT / "public/build").glob(f"{name}-*.js"))
        assert len(matches) == 1, (name, matches)
        return prefix + "/" + matches[0].relative_to(ROOT / "public").as_posix()

    renderer = emitted_chunk("renderer")
    climb_renderer = emitted_chunk("climb-score-view")
    race_renderer = emitted_chunk("race-performance-chart-view")
    d3_shared = emitted_chunk("d3-plot")
    formatter = emitted_chunk("formatter")
    lazy_chunks = {renderer, climb_renderer, race_renderer, d3_shared, formatter}
    eager_chunks = {prefix + "/" + path.lstrip("/") for path in entry["js"] + entry["preload"]}
    assert scripts and lazy_chunks.isdisjoint(eager_chunks), entry
    assert all((ROOT / "public" / path.lstrip("/")).is_file() for path in entry["dynamic"]), entry
    requests = []
    responses = []
    reports = []
    finished = Event()

    class Handler(SimpleHTTPRequestHandler):
        def do_GET(self):
            requests.append(self.path)
            super().do_GET()

        def send_response(self, code, message=None):
            if self.command == "GET":
                responses.append((self.path, code))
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
        mount = directory / prefix.lstrip("/")
        mount.mkdir(exist_ok=True)
        (mount / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        (mount / "assets").symlink_to(ROOT / "public/assets", target_is_directory=True)
        (mount / "before-chart.txt").write_text("ready", encoding="utf-8")
        (mount / "before-race.txt").write_text("ready", encoding="utf-8")
        (mount / "races.json").write_text(json.dumps([
            {"sport_id": 1, "distance": distance, "duration": duration, "date": date,
             "name": "Race", "age_grade": 0.75, "vo2max_by_time": 42, "is_fun": False}
            for distance, duration, date in [
                (0.4, 60, "2025-01-01T12:00:00Z"), (5, 1200, "2025-01-01T12:00:00Z"),
                (5, 1300, "2024-01-01T12:00:00Z"), (10, 2500, "2024-01-01T12:00:00Z"),
            ]
        ]), encoding="utf-8")
        checks = ECHARTS_CHECKS if scenario == "echarts" else D3_CHECKS
        entrypoints = "const APP_ENTRYPOINTS = " + json.dumps([prefix + "/" + path.lstrip("/") for path in scripts]) + ";\n"
        (mount / "index.html").write_text(
            '<!doctype html><meta charset="utf-8"><body><pre id="result">pending</pre>'
            + '<script type="module">'  + entrypoints + PRODUCTION_SETUP + checks + '</script>',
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
                         f"http://127.0.0.1:{server.server_port}{prefix}/index.html"],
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

    assert all(requests.count(prefix + "/" + path.lstrip("/")) == 1 for path in scripts), requests
    build_responses = [(path, status) for path, status in responses if "/build/" in path]
    assert build_responses, responses
    assert all(path.startswith(prefix + "/build/") and status == 200
               for path, status in build_responses), build_responses
    if prefix:
        assert not any(path.startswith("/build/") or path.startswith("/assets/") for path in requests), requests
    assert not any("scripts.min.js" in path for path in requests), requests
    if scenario == "echarts":
        assert formatter not in requests, requests
        assert requests.count(renderer) == 1, requests
        assert requests.index(prefix + "/before-chart.txt") < requests.index(renderer), requests
        assert not any(Path(path).name.startswith(("d3-plot-", "climb-score-view-", "race-performance-chart-view-"))
                       for path in requests), requests
        print(f"Production Vite lazy chart checks passed ({prefix or '/'}).")
    else:
        assert requests.count(formatter) == 1, requests
        assert requests.index(prefix + "/before-chart.txt") < requests.index(formatter), requests
        assert requests.count(d3_shared) == 1, requests
        assert requests.count(climb_renderer) == requests.count(race_renderer) == 1, requests
        assert requests.count(prefix + "/races.json") == 1, requests
        assert requests.index(prefix + "/before-chart.txt") < requests.index(climb_renderer), requests
        assert requests.index(prefix + "/before-chart.txt") < requests.index(d3_shared), requests
        assert requests.index(prefix + "/before-race.txt") < requests.index(prefix + "/races.json") < requests.index(race_renderer), requests
        assert renderer not in requests, requests
        print(f"Production Vite D3 lazy chart checks passed ({prefix or '/'}).")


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
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        bundle = directory / "prototype.js"
        subprocess.run(
            ["node", "--input-type=module", "-e", """
                import { build } from 'vite';
                await build({
                    configFile: false,
                    publicDir: false,
                    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
                    build: {
                        outDir: process.argv[1],
                        emptyOutDir: true,
                        minify: true,
                        lib: {
                            entry: 'tests/shell/echarts-prototype.mjs',
                            formats: ['es'],
                            fileName: () => 'prototype.js',
                        },
                    },
                });
            """, str(directory)],
            cwd=ROOT, check=True,
        )
        page = directory / "prototype.html"
        page.write_text(
            '<!doctype html><meta charset="utf-8"><body><pre id="result">pending</pre>'
            + """<script>
                const reportError = message => {
                    const result = document.getElementById('result');
                    if (result.textContent === 'pending') {
                        result.textContent = JSON.stringify({error: String(message)});
                    }
                };
                window.addEventListener('error', event => {
                    reportError(event.error?.stack || event.message
                        || 'Failed to load ' + (event.target.src || event.target.tagName));
                }, true);
                window.addEventListener('unhandledrejection', event => {
                    reportError(event.reason?.stack || event.reason);
                });
            </script>"""
            + tags
            + f'<script type="module" src="{bundle.as_uri()}"></script>',
            encoding="utf-8",
        )
        completed = subprocess.run(
            ["node", "--input-type=module", "-e", """
                import { chromium } from '@playwright/test';
                const browser = await chromium.launch({
                    executablePath: process.argv[1],
                    args: ['--disable-gpu', '--no-sandbox', '--allow-file-access-from-files'],
                });
                try {
                    const page = await browser.newPage();
                    page.on('pageerror', error => console.error(error));
                    await page.goto(process.argv[2]);
                    await page.waitForFunction(() => {
                        const result = document.getElementById('result');
                        return result && result.textContent !== 'pending';
                    }, undefined, { timeout: 60000 });
                    console.log(await page.locator('#result').textContent());
                } finally {
                    await browser.close();
                }
            """, browser, page.as_uri()],
            cwd=ROOT, capture_output=True, text=True, timeout=120,
        )
        if completed.returncode:
            raise AssertionError(f"Prototype browser failed:\n{completed.stdout}\n{completed.stderr}")
        try:
            result = json.loads(completed.stdout)
        except json.JSONDecodeError as error:
            raise AssertionError(
                f"Invalid prototype result: {completed.stdout!r}\n{completed.stderr}"
            ) from error
        if "error" in result:
            raise AssertionError(result["error"] + "\n" + completed.stderr)
        if [row["count"] for row in result["timings"]] != [10000, 100000]:
            raise AssertionError(result)
        print("ECharts prototype (milliseconds; informational, not a performance gate):")
        print(json.dumps(result["timings"], indent=2))
        print(f"Test-only minified bundle: {bundle.stat().st_size} bytes")
    for prefix in ("", "/runalyze"):
        check_production_lifecycle(browser, 'echarts', prefix)
        check_production_lifecycle(browser, 'd3', prefix)


if __name__ == "__main__":
    main()
