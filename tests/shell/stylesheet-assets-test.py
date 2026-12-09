"""Verify local resources referenced by generated application and installer CSS."""

import re
from pathlib import Path
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"
STYLESHEETS = (
    "assets/css/runalyze-style.css",
    "assets/css/runalyze-installer.css",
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


def main():
    for path in STYLESHEETS:
        check_stylesheet(PUBLIC / path)


if __name__ == "__main__":
    main()
