"""Characterize the real Flot activity plot before replacing its renderer."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<style>
    .flot-hide { display: none; }
    .flot { width: 480px; height: 190px; position: relative; }
</style>
<div class="training-row-plot">
    <div id="activity" class="flot wait-img"></div>
</div>
<div id="tabs">
    <div id="visible" class="flot wait-img"></div>
    <div id="hidden" class="flot wait-img flot-hide"></div>
</div>
<pre id="result">pending</pre>
"""

CHECKS = """
try {
    const $ = window.jQuery;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const prepare = (id, series, options, annotations = []) => {
        RunalyzePlot.preparePlot(id, 480, 190, () => {
            RunalyzePlot.addPlot(id, series, options, {}, annotations);
        });
    };
    const activityData = [
        {label: 'Heart rate', data: [[1, 100], [2, 120], [3, 140]]},
        {label: 'Average', data: [[1, 110], [2, 110], [3, 110]]}
    ];
    prepare('activity', activityData, {
        xaxis: {min: 0, max: 4, tickFormatter: value => value + ' km'},
        yaxis: {min: 0, max: 200, tickFormatter: value => value + ' bpm'},
        series: {lines: {show: true}},
        legend: {hidden: ['Average']}
    }, [{x: 2, y: 120, text: 'Average annotation', toX: 0, toY: 0}]);
    for (const id of ['visible', 'hidden']) {
        prepare(id, [{label: 'Value', data: [[0, 1], [1, 2]]}], {
            series: {lines: {show: true}}
        });
    }

    Runalyze.createFlot();
    const plot = RunalyzePlot.getPlot('activity');
    equal(Boolean(plot), true);
    equal($('#activity canvas.flot-base').length, 1);
    equal($('#activity').hasClass('wait-img'), false);
    equal(plot.getData()[1].lines.show, false);
    equal($('#activity .annotation').text(), 'Average annotation');

    Runalyze.createFlot();
    equal(RunalyzePlot.getPlot('activity'), plot);
    equal($('#activity .flot-options').length, 1);

    plot.setSelection({xaxis: {from: 1, to: 3}});
    equal(plot.selection, true);
    equal($('#activity .tooltip-inner').text().includes('120 bpm'), true);
    plot.clearSelection();
    equal(plot.selection, false);

    const markerPositions = [];
    let markerClears = 0;
    RunalyzeLeaflet.Routes.routeid = 'fixture';
    RunalyzeLeaflet.Routes.movePosMarker = value => markerPositions.push(value);
    RunalyzeLeaflet.Routes.unsetPosMarker = () => { markerClears++; };
    $('#activity').trigger('plothover', [{x: 2, y: 120, pageX: 50, pageY: 50}, null]);
    equal(markerPositions.at(-1), 2);
    $('#activity').trigger('mouseleave');
    equal(markerClears, 1);

    equal(Boolean(RunalyzePlot.getPlot('visible')), true);
    equal(RunalyzePlot.getPlot('hidden'), undefined);
    Runalyze.flotChange('tabs', 'hidden');
    equal(Boolean(RunalyzePlot.getPlot('hidden')), true);
    equal($('#hidden canvas.flot-base').length, 1);

    RunalyzePlot.remove('activity');
    equal(RunalyzePlot.getPlot('activity'), undefined);
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


def run(browser, mode):
    bundle = (ROOT / "public/assets/js/scripts.min.js").as_uri()
    tags = ""
    if mode == "vite":
        manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
        tags = "".join(
            f'<script type="module" src="{(ROOT / "public" / path.lstrip("/")).as_uri()}"></script>'
            for path in manifest["entryPoints"]["app"]["js"]
        )
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "plot.html"
        page.write_text(
            FIXTURE + f'<script id="legacy-bundle" defer src="{bundle}"></script>'
            + tags
            + "<script>document.addEventListener('DOMContentLoaded', () => {"
            + "const mode = " + json.dumps(mode) + ";" + CHECKS + "});</script>",
            encoding="utf-8",
        )
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
             "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True,
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            raise AssertionError(mode + "\n" + completed.stdout + "\n" + completed.stderr)


if __name__ == "__main__":
    for mode in ("legacy", "vite"):
        run(sys.argv[1], mode)
    print("Plot characterization passed in Chromium in both modes.")
