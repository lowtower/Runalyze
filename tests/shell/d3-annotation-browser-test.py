"""Verify the race chart annotation contract in a real browser."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path
from html.parser import HTMLParser

ROOT = Path(__file__).resolve().parents[2]

SCRIPT = """
const results = [];
try {
    for (const [x, y, title] of [[100, 40, 'Best result: 85.0%'], [600, 160, 'Best result: 55.2']]) {
        const svg = d3.select(document.body).append('svg').attr('width', 800).attr('height', 400);
        const data = {x, y};
        const annotation = d3.annotation().type(d3.annotationXYThreshold)
            .accessors({x: d => d.x, y: d => d.y})
            .annotations([{
                connector: {lineType: 'vertical', end: 'dot'},
                data, note: {label: '10 km: 40:00', title},
                dy: y < 65 ? 30 : -30, dx: x < 400 ? 0.1 : -0.1,
                subject: {x1: 10, x2: 790}, color: '#328593'
            }]);
        const group = svg.append('g').attr('class', 'annotation-group').call(annotation);
        const node = group.node();
        const readText = selector => {
            const element = node.querySelector(selector);
            if (!element) return '';
            const spans = [...element.querySelectorAll('tspan')];
            return (spans.length ? spans.map(span => span.textContent).join(' ') : element.textContent)
                .replace(/\\s+/g, ' ').trim();
        };
        const renderedTitle = readText('.annotation-note-title');
        const renderedLabel = readText('.annotation-note-label');
        const paths = [...node.querySelectorAll('path')].map(p => p.getAttribute('d'));
        if (renderedTitle !== title || renderedLabel !== '10 km: 40:00' ||
            !node.querySelector('.annotation-subject path') ||
            !node.querySelector('.annotation-connector path') ||
            !node.querySelector('.connector-dot') ||
            !paths.length || paths.some(p => !p || /NaN|Infinity|undefined/.test(p))) {
            throw new Error('Missing or invalid annotation SVG: ' + node.outerHTML);
        }
        results.push({title: renderedTitle, label: renderedLabel, paths, transform: node.querySelector('.annotation').getAttribute('transform')});
    }
    document.getElementById('result').textContent = JSON.stringify({results});
} catch (error) {
    document.getElementById('result').textContent = JSON.stringify({error: String(error)});
}
"""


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


def render(browser, distribution, directory, name, output):
    page = directory / (name + ".html")
    d3 = (ROOT / "public/vendor/d3/d3.js").as_uri()
    page.write_text(
        '<!doctype html><meta charset="utf-8"><body><pre id="result">pending</pre>'
        + f'<script src="{d3}"></script><script src="{distribution.as_uri()}"></script>'
        + '<script>' + SCRIPT + '</script>', encoding="utf-8"
    )
    completed = subprocess.run(
        [browser, "--headless", "--disable-gpu", "--no-sandbox",
         "--allow-file-access-from-files", "--user-data-dir=" + str(directory / (name + "-profile")),
         "--dump-dom", page.as_uri()],
        capture_output=True, text=True, timeout=60, check=True
    )
    (output / (name + ".html")).write_text(completed.stdout, encoding="utf-8")
    parser = ResultParser()
    parser.feed(completed.stdout)
    result = json.loads(parser.result)
    (output / (name + ".json")).write_text(json.dumps(result, indent=2) + "\n")
    if "error" in result:
        raise AssertionError(result["error"])
    return result


def main():
    browser, output = sys.argv[1], Path(sys.argv[2]).resolve()
    output.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        candidate = render(browser, ROOT / "node_modules/d3-svg-annotation/d3-annotation.js", directory, "candidate", output)
        for result, x, y, dx, dy in zip(candidate["results"], [100, 600], [40, 160], [0.1, -0.1], [30, -30], strict=True):
            if result["transform"] != f"translate({x}, {y})":
                raise AssertionError(result)
            if result["paths"][0] != f"M0,0L{dx},{dy}" or result["paths"][2] != f"M{10-x},0L{790-x},0":
                raise AssertionError(result)
    print("Both chart annotation scenarios passed in Chromium.")


if __name__ == "__main__":
    main()
