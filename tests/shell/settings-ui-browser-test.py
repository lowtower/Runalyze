"""Exercise Options, Sport and Tablesorter in Chromium."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<div hidden data-runalyze-options data-shared-view="true"
 data-nokia-app-id="test-app" data-nokia-token="a&amp;b"
 data-thunderforest-api-key="forest" data-mapbox-api-key="map"></div>
<div id="container">
    <div id="SportForm">
        <input type="checkbox" id="sport_distances">
        <div><select id="sport_speed"><option>pace</option></select></div>
        <div id="hrZoneBounds">
            <ol class="bounds">
                <li><div class="zonebound-bpm"><input id="sport_hrZoneBounds_0" name="sport[hrZoneBounds][0]" value="150"></div>
                <span class="zonebound-copy">copy</span><span class="zonebound-remove">remove</span></li>
            </ol>
            <span class="zonebound-add">add</span>
            <div class="bound-prototype"><div class="zonebound-bpm"><input id="sport_hrZoneBounds___name__" name="sport[hrZoneBounds][__name__]"></div>
                <span class="zonebound-copy">copy</span><span class="zonebound-remove">remove</span></div>
        </div>
    </div>
    <table id="sortable" data-runalyze-tablesorter><thead><tr><th>Number</th></tr></thead>
        <tbody><tr><td>20</td></tr><tr><td>3</td></tr></tbody></table>
    <table id="unit-sortable" data-runalyze-tablesorter>
        <thead><tr><th data-sorter="distance">Distance</th><th data-sorter="resulttime">Time</th></tr></thead>
        <tbody>
            <tr data-row="short"><td>500 m</td><td>1:10:00</td></tr>
            <tr data-row="long"><td>2 km</td><td>9:59</td></tr>
            <tr data-row="medium"><td>1,2 km</td><td>1:00:00</td></tr>
        </tbody>
    </table>
    <table id="native-sort-options" data-runalyze-tablesorter data-sortlist="[[1,0]]">
        <thead><tr><th data-sorter="false">Action</th><th class="small" data-sorter="germandate">Date</th></tr></thead>
        <tbody>
            <tr data-row="latest"><td>A</td><td>01.02.2025</td></tr>
            <tr data-row="earliest"><td>B</td><td>31.12.2024</td></tr>
            <tr data-row="middle"><td>C</td><td>13.01.2025</td></tr>
        </tbody>
    </table>
    <table id="legacy-first" class="legacy-sortable"><thead><tr><th>Number</th></tr></thead>
        <tbody><tr><td>12</td></tr><tr><td>2</td></tr></tbody></table>
    <table id="legacy-second" class="legacy-sortable"><thead><tr><th>Number</th></tr></thead>
        <tbody><tr><td>8</td></tr><tr><td>1</td></tr></tbody></table>
    <template data-runalyze-tablesorter-selector=".legacy-sortable:first, #legacy-second"></template>
    <table id="paged"><thead><tr><th>Number</th></tr></thead><tbody></tbody></table>
    <div id="pager" data-runalyze-tablesorter-target="#paged:first">
        <span class="first">first</span><span class="prev">previous</span>
        <input class="pagedisplay"><span class="next">next</span><span class="last">last</span>
        <select class="pagesize"><option value="10">10</option><option value="20" selected>20</option></select>
    </div>
</div>
<pre id="result">pending</pre>
<script>
for (let i = 1; i <= 25; i++) {
    document.querySelector('#paged tbody').insertRow().insertCell().textContent = i;
}
</script>
"""

CHECKS = """
try {
    const $ = window.jQuery;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    equal(window.$, $);
    equal($.fn.jquery, '4.1.0');
    equal($.tablesorter.version, '2.32.0');
    equal(typeof $.metadata, 'undefined');
    equal(typeof $.fn.metadata, 'undefined');
    const sorter = $.tablesorter;
    const pager = $.fn.tablesorterPager;
    const sport = Runalyze.Sport;
    const tablesorter = Runalyze.Tablesorter;
    equal(typeof $.fn.tablesorterPager, 'function');
    const options = Runalyze.Options;
    equal(options.isSharedView(), true);
    equal(options.nokiaAuth().app, 'test-app');
    equal(options.nokiaAuth().token, 'a&b');
    equal(options.thunderforestAuth(), 'forest');
    equal(options.MapboxAuth(), 'map');
    equal(options.setSharedView(false), options);
    equal(options.isSharedView(), false);
    equal(options.setSharedView().isSharedView(), true);
    equal(options.fadeSpeed(), 200);
    equal(options.loadingClass(), 'loading');

    const markup = $('#SportForm')[0].outerHTML;
    const tableMarkup = $('#sortable')[0].outerHTML;
    initialize();
    initialize();
    equal($('.bound-prototype').length, 0);
    equal($('#sport_speed').parent().hasClass('hide'), true);
    $('#sport_distances').prop('checked', true).trigger('change');
    equal($('#sport_speed').parent().hasClass('hide'), false);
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

    equal($('#sortable')[0].hasInitialized, true);
    $('#sortable').trigger('sorton', [[[0, 0]]]);
    equal($('#sortable tbody tr').first().text(), '3');
    equal(Runalyze.Tablesorter.has('sortable'), true);
    $('#sortable').replaceWith(tableMarkup);
    equal(Runalyze.Tablesorter.has('sortable'), false);
    initialize();
    equal($('#sortable')[0].hasInitialized, true);
    equal(Runalyze.Tablesorter.has('sortable'), true);
    $('#sortable tbody').html('<tr><td>30</td></tr><tr><td>4</td></tr>');
    $('#sortable').tablesorterAutosort();
    $('#sortable').trigger('sorton', [[[0, 0]]]);
    equal($('#sortable tbody tr').first().text(), '4');

    const unitTable = $('#unit-sortable');
    const unitOrder = () => unitTable.find('tbody tr').map(function () {
        return this.dataset.row;
    }).get().join(',');
    equal(unitTable[0].hasInitialized, true);
    unitTable.trigger('sorton', [[[0, 0]]]);
    equal(unitOrder(), 'short,medium,long');
    unitTable.trigger('sorton', [[[0, 1]]]);
    equal(unitOrder(), 'long,medium,short');
    unitTable.trigger('sorton', [[[1, 0]]]);
    equal(unitOrder(), 'long,medium,short');
    unitTable.trigger('sorton', [[[1, 1]]]);
    equal(unitOrder(), 'short,medium,long');

    equal($('#legacy-first')[0].hasInitialized, true);
    const nativeTable = $('#native-sort-options');
    const nativeOrder = () => nativeTable.find('tbody tr').map(function () {
        return this.dataset.row;
    }).get().join(',');
    equal(nativeTable[0].hasInitialized, true);
    equal(nativeTable.find('th').first()[0].sortDisabled, true);
    equal(nativeTable.find('th').first().attr('aria-disabled'), 'true');
    equal(nativeTable.find('th').last().hasClass('small'), true);
    equal(nativeOrder(), 'earliest,middle,latest');
    nativeTable.find('th').first().trigger('click');
    equal(nativeOrder(), 'earliest,middle,latest');
    nativeTable.trigger('sorton', [[[1, 1]]]);
    equal(nativeOrder(), 'latest,middle,earliest');

    equal($('#legacy-second')[0].hasInitialized, true);
    $('#legacy-second').trigger('sorton', [[[0, 0]]]);
    equal($('#legacy-second tbody tr').first().text(), '1');
    $('#legacy-first').replaceWith('<table id="legacy-first" class="legacy-sortable"><thead><tr><th>Number</th></tr></thead><tbody><tr><td>5</td></tr></tbody></table>');
    initialize();
    equal($('#legacy-first')[0].hasInitialized, true);

    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').length, 20);
    initialize();
    $('#pager .next').trigger('click');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').first().text(), '21');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').length, 5);
    $('#pager .first').trigger('click');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').first().text(), '1');
    $('#pager .pagesize').val('10').trigger('change');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').length, 10);
    $('#pager .next').trigger('click');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').first().text(), '11');
    $('#pager .last').trigger('click');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').first().text(), '21');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').length, 5);
    $('#pager .prev').trigger('click');
    equal($('#paged tbody tr:visible').not('.pagerSavedHeightSpacer').first().text(), '11');

    const parser = id => $.tablesorter.getParserById(id).format;
    equal(parser('resulttime')('1:02:03'), 3723);
    equal(parser('resulttime')('2d 01:02:03,5'), 176523.5);
    equal(parser('resulttime')('12.34s'), 12.34);
    equal(parser('distance')('1.234,5 km'), 1234.5);
    equal(parser('distance-en')('1,234 m'), 1.234);
    equal(parser('distance-en')('1 mi'), 1.609344);
    equal(parser('temperature')('0'), 0);
    equal(parser('temperature')('-5,5 °C'), -5.5);
    equal(parser('temperature')('-'), -99);
    equal(parser('x')('42x'), '42');
    equal(parser('order')('(2.)'), '999992');
    equal(new Date(parser('germandate')('13.02.2025')).getDate(), 13);
    equal(window.jQuery, $);
    equal(window.$, $);
    equal($.tablesorter, sorter);
    equal($.fn.tablesorterPager, pager);
    equal(Runalyze.Sport, sport);
    equal(Runalyze.Tablesorter, tablesorter);
    if (standalone) {
        equal(typeof window.qq.FineUploaderBasic, 'function');
        equal(window.L.version, '1.9.4');
        equal(typeof window.RunalyzeLeaflet.Routes.addRoute, 'function');
    }
    document.getElementById('result').textContent = 'passed';
} catch (error) {
    document.getElementById('result').textContent = error.stack || String(error);
}
"""


def run(browser, mode):
    standalone = mode == "standalone"
    bundle = (ROOT / "public/assets/js/scripts.min.js").as_uri()
    classic = "" if standalone else f'<script defer src="{bundle}"></script>'
    if mode in ("vite", "standalone"):
        manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
        entry = "runtime-foundation" if standalone else "app"
        scripts = manifest["entryPoints"][entry]["js"]
        assert scripts, entry
        tags = "".join(
            f'<script type="module" src="{(ROOT / "public" / path.lstrip("/")).as_uri()}"></script>'
            for path in scripts
        )
        setup = """
const initialize = () => Runalyze.isReady() ? Runalyze.reinit() : Runalyze.init();
"""
    else:
        tags = ""
        setup = """
const initialize = () => {
    Runalyze.Sport.init(document);
    $('[data-runalyze-tablesorter]').tablesorterAutosort();
    $(document).find('.legacy-sortable:first, #legacy-second').tablesorterAutosort(true);
    $('#paged').tablesorterWithPager(undefined, document.getElementById('pager'));
};
"""
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "settings-ui.html"
        page.write_text(
            FIXTURE + classic + tags
            + "<script>document.addEventListener('DOMContentLoaded', () => {"
            + "const standalone = " + json.dumps(standalone) + ";"
            + setup + CHECKS + "});</script>",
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
    for mode in ("legacy", "vite", "standalone"):
        run(sys.argv[1], mode)
    print("Options, Sport and Tablesorter passed in Chromium in all three modes.")
