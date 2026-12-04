"""Prepare candidate build configuration after the exact npm release has been identified."""
from pathlib import Path
import sys

build = Path("scripts/build-js.js")
source = build.read_text()
old = "'assets/js/vendor/d3-annotation.js'"
new = "'npm:d3-svg-annotation'"
if source.count(old) != 1:
    raise SystemExit("Expected one legacy annotation path")
source = source.replace(old, new)
anchor = "    const root = packageRoot(pkg);\n"
if source.count(anchor) != 1:
    raise SystemExit("Expected one npm package resolution anchor")
source = source.replace(anchor, anchor +
    "    if (pkg === 'd3-svg-annotation') {\n"
    "      return path.join(root, 'd3-annotation.js');\n"
    "    }\n")
build.write_text(source)
