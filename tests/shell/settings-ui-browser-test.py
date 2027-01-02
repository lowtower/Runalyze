"""Exercise Options and Sport in Chromium."""
import json
import sys
import tempfile
from pathlib import Path

from stylesheet_browser_fixture import run_dom_result_fixture

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<meta name="runalyze-panel-toggle-url" content="/toggle/panel-id">
<meta name="runalyze-panel-write-token" content="token">
<meta name="runalyze-activity-privacy-url" content="/activity/0/privacy">
<meta name="runalyze-activity-privacy-token" content="token">
<meta name="runalyze-activity-delete-url" content="/activity/0/delete">
<meta name="runalyze-activity-delete-token" content="token">
<meta name="runalyze-field-visibility-url" content="/preferences">
<meta name="runalyze-field-visibility-token" content="token">
<div id="panels"><div class="panel" id="panel-1"><button data-runalyze-panel-action="toggle">Toggle</button></div></div>
<button data-runalyze-activity-action="privacy" data-activityid="42">Privacy</button>
<button data-runalyze-activity-action="delete" data-activityid="42">Delete</button>
<fieldset id="preference"><legend data-runalyze-fieldset-toggle="SPORT"><button>Sport</button></legend></fieldset>
<div hidden data-runalyze-options data-shared-view="true"
 data-carto-api-key="a&amp;b"
 data-thunderforest-api-key="forest" data-mapbox-api-key="map"></div>
<div id="container">
    <div id="SportForm"><form>
        <input type="checkbox" id="sport_distances">
        <div><select id="sport_speed"><option>pace</option></select></div>
        <div id="hrZoneBounds" class="zonebounds">
            <ol class="bounds">
                <li><div class="zonebound-bpm"><label for="sport_hrZoneBounds_0">Heart rate</label><input id="sport_hrZoneBounds_0" name="sport[hrZoneBounds][0]" value="150"></div>
                <span class="zonebound-copy">copy</span><span class="zonebound-remove">remove</span></li>
            </ol>
            <span class="zonebound-add">add</span>
            <template class="bound-prototype"><div class="zonebound-bpm"><label for="sport_hrZoneBounds___name__">Heart rate</label><input id="sport_hrZoneBounds___name__" name="sport[hrZoneBounds][__name__]"></div>
                <span class="zonebound-copy">copy</span><span class="zonebound-remove">remove</span></template>
        </div>
    </form></div>
</div>
<pre id="result">pending</pre>
"""

CHECKS = """
try {
    const $ = window.jQuery;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    equal(window.$, $);
    equal($.fn.jquery, '4.1.0');
    equal(typeof $.tablesorter, 'undefined');
    equal(typeof $.trim, 'undefined');
    const markup = document.querySelector('#SportForm').outerHTML;
    equal([...new FormData(document.querySelector('#SportForm form')).keys()].every(key => !key.includes('__name__')), true);
    initialize();
    for (const value of [$.trim, $.isArray, $.isFunction, $.metadata, $.fn.metadata, $.tablesorter,
        $.fn.tablesorter, $.fn.tablesorterPager, $.fn.tablesorterWithPager, $.fn.tablesorterAutosort, Runalyze.Tablesorter]) {
        equal(typeof value, 'undefined');
    }
    equal(typeof Runalyze.Sport, 'undefined');
    equal(typeof Runalyze.Options, 'undefined');
    const requests = [];
    const originalFetch = window.fetch;
    window.fetch = async url => {
        requests.push(url);
        return new Response(null, {status: 204});
    };
    try {
        document.querySelectorAll('[data-runalyze-panel-action], [data-runalyze-activity-action], #preference button')
            .forEach(button => button.click());
        equal(requests.length, 0);
        equal(document.querySelector('#preference').classList.contains('collapsed'), true);
    } finally {
        window.fetch = originalFetch;
    }

    initialize();
    initialize();
    const query = selector => document.querySelector(selector);
    const rows = () => [...document.querySelectorAll('.bounds > li')];
    const distances = query('#sport_distances');
    equal(query('#sport_speed').parentElement.hidden, true);
    distances.click();
    equal(query('#sport_speed').parentElement.hidden, false);
    rows()[0].querySelector('input').value = '165';
    rows()[0].querySelector('.zonebound-copy').click();
    query('.zonebound-add').click();
    equal(rows().length, 3);
    equal(rows()[1].querySelector('input').value, '165');
    equal(rows()[2].querySelector('input').value, '');
    rows()[0].querySelector('.zonebound-remove').click();
    for (const [index, row] of rows().entries()) {
        const input = row.querySelector('input');
        equal(input.name, 'sport[hrZoneBounds][' + index + ']');
        equal(input.id, 'sport_hrZoneBounds_' + index);
        equal(row.querySelector('label').htmlFor, input.id);
    }
    equal([...new FormData(query('#SportForm form')).keys()].join(','), 'sport[hrZoneBounds][0],sport[hrZoneBounds][1]');
    equal(typeof window.copyBound, 'undefined');
    equal(typeof window.removeBound, 'undefined');
    query('#SportForm').outerHTML = markup;
    initialize();
    query('.zonebound-add').click();
    equal(rows().length, 2);

    equal(window.jQuery, $);
    equal(window.$, $);
    equal(typeof Runalyze.Sport, 'undefined');
    for (const value of [$.trim, $.isArray, $.isFunction, $.tablesorter, $.fn.tablesorter, Runalyze.Tablesorter]) {
        equal(typeof value, 'undefined');
    }
    equal(typeof window.L, 'undefined');
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


def run(browser):
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    scripts = manifest["entryPoints"]["runtime-full"]["js"]
    assert scripts
    tags = "".join(
        f'<script type="module" src="/{path.lstrip("/")}"></script>'
        for path in scripts
    )
    setup = """
const initialize = () => Runalyze.isReady() ? Runalyze.reinit() : Runalyze.init();
"""
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        (directory / "build").symlink_to(ROOT / "public/build", target_is_directory=True)
        page = directory / "index.html"
        page.write_text(
            FIXTURE + tags
            + "<script>document.addEventListener('DOMContentLoaded', async () => {"
            + setup + CHECKS + "});</script>",
            encoding="utf-8",
        )
        run_dom_result_fixture(browser, directory, "Vite settings UI")


if __name__ == "__main__":
    run(sys.argv[1])
    print("Options and Sport passed with Vite; retired sorting globals are absent.")
