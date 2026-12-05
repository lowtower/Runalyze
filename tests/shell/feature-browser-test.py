"""Exercise the Feature compatibility API and Vite load lifecycle in Chromium."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

FIXTURE = """
<!doctype html><meta charset="utf-8">
<div id="container">
    <div id="headline"><span id="menu-link" data-runalyze-toggle-target="#headline"
        data-runalyze-toggle-class="menu-expanded">Menu</span></div>
    <a class="toggle" rel="toggle-target" href="#">Toggle</a><div id="toggle-target">Content</div>
    <div id="toolbar"><div><span class="toolbar-opener">Toolbar</span></div></div>
    <div id="statistics-inner"></div>
    <a id="ajax-link" class="ajax" href="/statistics" target="statistics-inner" data-size="big" data-confirm="Continue?">Load</a>
    <a id="noop" class="ajax" href="#" target="statistics-inner">No request</a>
    <ul><li><a class="change" target="feature-tabs" href="#first-tab">First</a></li>
    <li><a class="change" target="feature-tabs" href="#second-tab">Second</a></li></ul>
    <div id="feature-tabs"><div id="first-tab" class="change">First content</div>
    <div id="second-tab" class="change" style="display:none">Second content</div></div>
    <input id="toggle-active-splits" type="checkbox" checked
        data-runalyze-visibility-target="#rounds-info-window tr.unimportant">
    <table id="rounds-info-window"><tbody><tr id="active-lap"><td>Active</td></tr>
        <tr id="rest-lap" class="unimportant"><td>Rest</td></tr></tbody></table>
    <select id="tags" class="chosen-select" multiple><option value="1">One</option><option value="2">Two</option></select>
    <button class="chosen-select-all" data-target="tags">All</button>
    <button class="chosen-select-none" data-target="tags">None</button>
    <input id="date-input" class="pick-a-date" value="05.12.2026">
    <span id="tooltip" rel="tooltip" title="Hint">Hint</span>
    <div id="progress"><div class="inset"></div><div class="fill"></div><div class="fill fix"></div></div>
</div>
<pre id="result">pending</pre>
"""

CHECKS = """
try {
    const $ = window.jQuery;
    $.fx.off = true;
    const equal = (actual, expected) => {
        if (actual !== expected) throw new Error(JSON.stringify({actual, expected}));
    };
    const requests = [];
    let reloads = 0;
    let allow = false;
    window.confirm = () => allow;
    $.fn.loadDiv = function (url, data, settings) {
        requests.push({target: this.attr('id'), url, data});
        settings?.success?.();
        return this;
    };
    Runalyze.reloadContent = () => { reloads++; };
    Runalyze.createFlot = () => {};
    RunalyzePlot.resizeAll = () => {};
    if (mode === 'vite') {
        Runalyze.init();
    } else {
        $('<div id="ajax"></div>').appendTo('body');
    }
    $('#ajax').html('<form class="ajax" id="feature-form" action="/save"><input name="name" value="run"><input type="submit"></form>');
    const initialize = () => mode === 'vite' ? Runalyze.reinit() : Runalyze.Feature.init();
    initialize();
    initialize();
    const visible = selector => $(selector).is(':visible');

    $('#menu-link').trigger('click');
    equal($('#headline').hasClass('menu-expanded'), true);
    $('#menu-link').trigger('click');
    equal($('#headline').hasClass('menu-expanded'), false);
    $('.toggle').trigger('click');
    equal(visible('#toggle-target'), false);
    Runalyze.Feature.initToggle();
    $('.toggle').trigger('click');
    equal(visible('#toggle-target'), true);
    $('.toolbar-opener').trigger('click');
    equal($('#toolbar').hasClass('open'), true);

    $('#toggle-active-splits').prop('checked', false).trigger('change');
    equal(visible('#rest-lap'), false);
    equal(visible('#active-lap'), true);
    initialize();
    $('#toggle-active-splits').prop('checked', true).trigger('change');
    equal(visible('#rest-lap'), true);
    $('#toggle-active-splits').replaceWith('<input id="toggle-active-splits" type="checkbox" checked data-runalyze-visibility-target="#rounds-info-window tr.unimportant">');
    initialize();
    $('#toggle-active-splits').prop('checked', false).trigger('change');
    equal(visible('#rest-lap'), false);

    $('#ajax-link').trigger('click');
    equal(requests.length, 0);
    allow = true;
    $('#ajax-link').trigger('click');
    equal(requests.length, 1);
    equal(requests[0].target, 'statistics-inner');
    equal(requests[0].url, '/statistics');
    equal(requests[0].data, 'big');
    equal(Runalyze.Statistics.currentUrl(), '/statistics');
    $('#noop').trigger('click');
    equal(requests.length, 1);

    equal($('a.change').first().hasClass('triggered'), true);
    $('a.change').last().trigger('click');
    equal($('a.change').last().hasClass('triggered'), true);
    equal(visible('#first-tab'), false);
    equal(visible('#second-tab'), true);

    $('.chosen-select-all').trigger('click');
    equal($('#tags').val().join(','), '1,2');
    $('.chosen-select-none').trigger('click');
    equal($('#tags').val().length, 0);
    equal($('#date-input').hasClass('has-a-datepicker'), true);
    Runalyze.Feature.radialProgress($('#progress'), 0.25, 12.34);
    equal($('#progress .inset').text(), '12.3');

    $('#feature-form').trigger('submit');
    equal(requests.length, 2);
    equal(requests[1].target, 'ajax');
    equal(requests[1].url, '/save');
    equal(JSON.stringify(requests[1].data), JSON.stringify([{name: 'name', value: 'run'}, {name: 'submit', value: 'submit'}]));
    equal(reloads, 1);
    $('#feature-form').addClass('no-automatic-reload').trigger('submit');
    equal(reloads, 1);
    $('#ajax').html('<form class="ajax" id="search" action="/search"><input type="checkbox" name="send-to-multi-editor" value="1"><input type="submit"></form><div id="searchResult"></div>');
    initialize();
    $('#search').trigger('submit');
    equal(requests.at(-1).target, 'searchResult');
    equal(requests.at(-1).url, '/search?pager=true');
    $('#search input[type=checkbox]').prop('checked', true);
    $('#search').trigger('submit');
    equal(requests.at(-1).target, 'ajax');
    equal(requests.at(-1).url, '/search');
    equal(reloads, 1);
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
        page = directory / "feature.html"
        page.write_text(
            FIXTURE + f'<script defer src="{bundle}"></script>' + tags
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
    print("Feature passed in Chromium in both modes.")
