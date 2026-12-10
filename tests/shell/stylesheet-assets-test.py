"""Verify local resources referenced by generated application and installer CSS."""

import json
import re
from hashlib import sha256
from pathlib import Path
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"
LEGACY_APPLICATION_STYLESHEET = PUBLIC / "assets/css/runalyze-style.css"
CSS_URL = re.compile(
    r"""url\(\s*(?:"([^"]*)"|'([^']*)'|([^)]*))\s*\)""",
    re.IGNORECASE,
)


def check_stylesheet(stylesheet):
    css = stylesheet.read_text(encoding="utf-8")
    assert not re.search(r"@import\s", css, re.IGNORECASE), f"Unresolved CSS import: {stylesheet.relative_to(ROOT)}"
    references = {
        next(group for group in match.groups() if group is not None).strip()
        for match in CSS_URL.finditer(css)
    }
    resources = {}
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
        resources.setdefault(resource, set()).add(url.fragment)

    if not resources:
        raise AssertionError(f"{stylesheet.relative_to(ROOT)}: no local CSS resource references found")

    print(f"{stylesheet.relative_to(ROOT)}: {len(resources)} local CSS resources verified")
    return resources


def check_css_entry(manifest, name):
    entry = manifest["entryPoints"][name]
    for key in ("js", "preload", "dynamic"):
        assert entry[key] == [], f"Unexpected {name} {key}: {entry}"
    assert len(entry["css"]) == 1, f"Expected a single {name} stylesheet: {entry}"

    stylesheet = (PUBLIC / entry["css"][0].lstrip("/")).resolve()
    assert stylesheet.is_relative_to(PUBLIC / "build"), f"Unexpected {name} stylesheet path: {stylesheet}"
    assert stylesheet.suffix == ".css", f"Unexpected {name} stylesheet extension: {stylesheet}"
    return check_stylesheet(stylesheet)


def check_vite_installer(manifest):
    resources = check_css_entry(manifest, "installer")
    expected_logo = (PUBLIC / "assets/images/runalyze.png").read_bytes()
    assert {resource.read_bytes() for resource in resources} == {expected_logo}, (
        "Vite installer stylesheet does not reference the original logo bytes"
    )
    print("Vite installer CSS-only entry and logo verified")


def resource_signatures(resources):
    signatures = {}
    for resource, fragments in resources.items():
        digest = sha256(resource.read_bytes()).hexdigest()
        for fragment in fragments:
            label = str(resource.relative_to(ROOT)) + ("#" + fragment if fragment else "")
            signatures.setdefault((digest, fragment), set()).add(label)
    return signatures


def check_vite_application(manifest, legacy_resources):
    legacy = resource_signatures(legacy_resources)
    vite = resource_signatures(check_css_entry(manifest, "application"))
    missing = sorted(label for signature in legacy.keys() - vite.keys() for label in legacy[signature])
    unexpected = sorted(label for signature in vite.keys() - legacy.keys() for label in vite[signature])
    assert not missing and not unexpected, (
        f"Application CSS resource bytes or fragments differ: missing={missing}, unexpected={unexpected}"
    )
    print("Vite application CSS-only entry references the same resource bytes and URL fragments as legacy CSS")


def main():
    retired = PUBLIC / "assets/css/runalyze-installer.css"
    assert not retired.exists() and not retired.is_symlink(), f"Retired installer stylesheet exists: {retired}"
    manifest = json.loads((PUBLIC / "build/entrypoints.json").read_text(encoding="utf-8"))
    assert manifest["isProd"] is True, "Expected production entrypoints"
    legacy_resources = check_stylesheet(LEGACY_APPLICATION_STYLESHEET)
    check_vite_installer(manifest)
    check_vite_application(manifest, legacy_resources)


if __name__ == "__main__":
    main()
