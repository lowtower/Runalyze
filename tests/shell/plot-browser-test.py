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
<div id="mixed" class="flot wait-img"></div>
<div id="stacked" class="flot wait-img"></div>
<div id="empty" class="flot wait-img"></div>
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

    prepare('mixed', [
        {label: 'Pace', data: [[0, 300000], [60000, 400000], [120000, 600000]], yaxis: 1},
        {label: 'Heart rate', data: [[0, 120], [60000, null], [120000, 160]], yaxis: 2},
        {label: 'Load', data: [[0, 10], [60000, 20], [120000, 30]], yaxis: 3,
            lines: {show: false}, bars: {show: true, barWidth: 20000}},
        {label: 'Result', data: [[60000, 80]], yaxis: 4,
            lines: {show: false}, points: {show: true}}
    ], {
        xaxis: {mode: 'time', timeformat: '%M:%S', min: 0, max: 180000},
        yaxes: [
            {mode: 'time', timeformat: '%M:%S', min: 240000, max: 720000,
                transform: value => 1 / value, inverseTransform: value => 1 / value},
            {position: 'right', min: 0, max: 200},
            {position: 'right', min: 0, max: 100},
            {position: 'right', min: 0, max: 100}
        ],
        series: {lines: {show: true}, curvedLines: {apply: false}},
        grid: {markings: [{xaxis: {from: 30000, to: 90000}, color: '#dddddd'}]}
    });
    prepare('stacked', [
        {label: 'Run', data: [[0, 2], [1, 3]]},
        {label: 'Bike', data: [[0, 4], [1, 5]]}
    ], {
        xaxis: {ticks: [[0, 'Mon'], [1, 'Tue']]},
        series: {stack: 'stack', bars: {show: true}, lines: {show: false}}
    });
    RunalyzePlot.preparePlot('empty', 480, 190, () => {
        $('#empty').append('<div class="flot-error">No data available.</div>');
    });
    Runalyze.createFlot();

    const mixed = RunalyzePlot.getPlot('mixed');
    equal(mixed.getData().length, 4);
    equal(mixed.getData()[2].bars.show, true);
    equal(mixed.getData()[3].points.show, true);
    equal(mixed.getData()[1].data[1][1], null);
    equal(mixed.getOptions().grid.markings.length, 1);
    const pace = mixed.getData()[0].yaxis;
    equal(Math.round(pace.c2p(pace.p2c(400000))), 400000);
    equal(pace.p2c(300000) < pace.p2c(600000), true);
    equal(Math.abs(pace.p2c(400000) - (pace.p2c(300000) + pace.p2c(600000)) / 2) < 0.001, true);
    equal(pace.tickFormatter(300000, pace), '05:00');
    equal(mixed.getAxes().xaxis.tickFormatter(60000, mixed.getAxes().xaxis), '01:00');

    const stacked = RunalyzePlot.getPlot('stacked');
    const stackedData = stacked.getData()[1].datapoints;
    equal(stackedData.points[1], 6);
    equal(stackedData.points[2], 2);
    equal(stacked.getAxes().xaxis.ticks[0].label, 'Mon');
    equal($('#empty .flot-error').text(), 'No data available.');
    equal(RunalyzePlot.getPlot('empty'), undefined);

    const png = $('#mixed canvas.flot-base')[0].toDataURL('image/png');
    equal(png.startsWith('data:image/png;base64,'), true);

    RunalyzePlot.remove('activity');
    equal(RunalyzePlot.getPlot('activity'), undefined);
    const originalElement = document.getElementById('activity');
    $('#activity').replaceWith('<div id="activity" class="flot wait-img"></div>');
    prepare('activity', [{label: 'Replacement', data: [[0, 7], [1, 8]]}], {
        series: {lines: {show: true}}
    });
    Runalyze.createFlot();
    equal(document.getElementById('activity') === originalElement, false);
    equal(RunalyzePlot.getPlot('activity').getData()[0].label, 'Replacement');
    equal($('#activity canvas.flot-base').length, 1);
    equal($('#activity .flot-options').length, 1);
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
