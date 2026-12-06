"""Validate the modular ECharts renderer and benchmark representative datasets."""
import json
import subprocess
import sys
import tempfile
from html.parser import HTMLParser
from pathlib import Path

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


if __name__ == "__main__":
    main()
