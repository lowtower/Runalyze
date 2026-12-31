"""Exercise Options and Sport in Chromium."""
import json
import sys
import tempfile
from pathlib import Path

from stylesheet_browser_fixture import run_dom_result_fixture

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<div hidden data-runalyze-options data-shared-view="true"
 data-carto-api-key="a&amp;b"
 data-thunderforest-api-key="forest" data-mapbox-api-key="map"></div>
<div id="container">
    <div id="SportForm">
        <input type="checkbox" id="sport_distances">
        <div><select id="sport_speed"><option>pace</option></select></div>
        <div id="hrZoneBounds" class="zonebounds">
            <ol class="bounds">
                <li><div class="zonebound-bpm"><input id="sport_hrZoneBounds_0" name="sport[hrZoneBounds][0]" value="150"></div>
                <span class="zonebound-copy">copy</span><span class="zonebound-remove">remove</span></li>
            </ol>
            <span class="zonebound-add">add</span>
            <div class="bound-prototype"><div class="zonebound-bpm"><input id="sport_hrZoneBounds___name__" name="sport[hrZoneBounds][__name__]"></div>
                <span class="zonebound-copy">copy</span><span class="zonebound-remove">remove</span></div>
        </div>
    </div>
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
    const markup = $('#SportForm')[0].outerHTML;
    initialize();
    for (const value of [$.trim, $.isArray, $.isFunction, $.metadata, $.fn.metadata, $.tablesorter,
        $.fn.tablesorter, $.fn.tablesorterPager, $.fn.tablesorterWithPager, $.fn.tablesorterAutosort, Runalyze.Tablesorter]) {
        equal(typeof value, 'undefined');
    }
    const sport = Runalyze.Sport;
    const options = Runalyze.Options;
    equal(options.isSharedView(), true);
    equal(options.cartoAuth(), 'a&b');
    equal(options.thunderforestAuth(), 'forest');
    equal(options.MapboxAuth(), 'map');
    equal(options.setSharedView(false), options);
    equal(options.isSharedView(), false);
    equal(options.setSharedView().isSharedView(), true);
    equal(options.fadeSpeed(), 200);
    equal(options.loadingClass(), 'loading');

    initialize();
    initialize();
    equal($('.bound-prototype').length, 0);
    equal($('#sport_speed').parent().prop('hidden'), true);
    $('#sport_distances').prop('checked', true).trigger('change');
    equal($('#sport_speed').parent().prop('hidden'), false);
    $('.zonebound-copy').first().trigger('click');
    $('.zonebound-add').trigger('click');
    equal($('.bounds li').length, 3);
    equal($('.bounds input').eq(1).val(), '150');
    $('.zonebound-remove').first().trigger('click');
    equal($('.bounds input').eq(0).attr('name'), 'sport[hrZoneBounds][0]');
    equal($('.bounds input').eq(1).attr('id'), 'sport_hrZoneBounds_1');
    equal(typeof window.copyBound, 'undefined');
    equal(typeof window.removeBound, 'undefined');
    $('#SportForm').replaceWith(markup);
    initialize();
    $('.zonebound-add').trigger('click');
    equal($('.bounds li').length, 2);

    equal(window.jQuery, $);
    equal(window.$, $);
    equal(Runalyze.Sport, sport);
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
