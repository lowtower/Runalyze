"""Prepare candidate build configuration for the pinned npm compatibility candidate."""
from pathlib import Path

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
