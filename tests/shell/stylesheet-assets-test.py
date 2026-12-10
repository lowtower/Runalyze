"""Verify local resources referenced by generated application and installer CSS."""

import json
import re
from pathlib import Path
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"
STYLESHEETS = (
    "assets/css/runalyze-style.css",
)
CSS_URL = re.compile(
    r"""url\(\s*(?:"([^"]*)"|'([^']*)'|([^)]*))\s*\)""",
    re.IGNORECASE,
)


def check_stylesheet(stylesheet):
    css = stylesheet.read_text(encoding="utf-8")
    references = {
        next(group for group in match.groups() if group is not None).strip()
        for match in CSS_URL.finditer(css)
    }
    resources = set()
    for reference in sorted(references):
        if not reference or reference.startswith("#") or reference.lower().startswith("data:"):
            continue

        url = urlsplit(reference)
        if url.scheme or url.netloc:
            raise AssertionError(f"{stylesheet.relative_to(ROOT)}: unexpected external CSS URL {reference}")

        path = unquote(url.path)
        if not path or path.startswith("/"):
            raise AssertionError(f"{stylesheet.relative_to(ROOT)}: expected relative CSS URL, got {reference}")

        resource = (stylesheet.parent / path).resolve()
        if not resource.is_relative_to(PUBLIC.resolve()) or not resource.is_file():
            raise AssertionError(f"{stylesheet.relative_to(ROOT)}: missing public resource {reference}")
        if resource.stat().st_size == 0:
            raise AssertionError(f"{stylesheet.relative_to(ROOT)}: empty public resource {reference}")
        resources.add(resource)

    if not resources:
        raise AssertionError(f"{stylesheet.relative_to(ROOT)}: no local CSS resource references found")

    print(f"{stylesheet.relative_to(ROOT)}: {len(resources)} local CSS resources verified")
    return resources


def check_vite_installer():
    manifest = json.loads((PUBLIC / "build/entrypoints.json").read_text(encoding="utf-8"))
    assert manifest["isProd"] is True, "Expected production entrypoints"
    entry = manifest["entryPoints"]["installer"]
    assert entry["js"] == [], f"Unexpected installer JavaScript: {entry}"
    assert len(entry["css"]) == 1, f"Expected a single installer stylesheet: {entry}"

    stylesheet = (PUBLIC / entry["css"][0].lstrip("/")).resolve()
    assert stylesheet.is_relative_to(PUBLIC / "build"), f"Unexpected installer stylesheet path: {stylesheet}"
    resources = check_stylesheet(stylesheet)
    expected_logo = (PUBLIC / "assets/images/runalyze.png").read_bytes()
    assert {resource.read_bytes() for resource in resources} == {expected_logo}, (
        "Vite installer stylesheet does not reference the original logo bytes"
    )
    print("Vite installer CSS-only entry and logo verified")


def main():
    retired = PUBLIC / "assets/css/runalyze-installer.css"
    assert not retired.exists() and not retired.is_symlink(), f"Retired installer stylesheet exists: {retired}"
    for path in STYLESHEETS:
        check_stylesheet(PUBLIC / path)
    check_vite_installer()


if __name__ == "__main__":
    main()
