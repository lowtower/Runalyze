"""Verify local resources referenced by the generated CSS."""

import hashlib
import json
import re
from pathlib import Path
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"
APPLICATION_IMAGES = (
    "public/assets/images/runalyze-logo-dark.svg",
    "public/assets/v2.x/img/wait.gif",
)
LEAFLET_CSS_IMAGES = ("layers.png", "layers-2x.png", "marker-icon.png")
LEAFLET_MARKER_IMAGES = ("marker-icon.png", "marker-icon-2x.png", "marker-shadow.png")
LEAFLET_IMAGES = ROOT / "node_modules/leaflet/dist/images"
FONT_AWESOME_FONTS = tuple(
    f"node_modules/@fortawesome/fontawesome-free/webfonts/{name}.woff2"
    for name in ("fa-brands-400", "fa-regular-400", "fa-solid-900", "fa-v4compatibility")
)
ARCHIVO_FONTS = ROOT / "node_modules/@fontsource-variable/archivo/files"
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
    fonts = {path.read_bytes() for path in ARCHIVO_FONTS.glob("archivo-*-wdth-normal.woff2")}
    assert fonts and {resource.read_bytes() for resource in resources} == {expected_logo} | fonts, (
        "Vite installer stylesheet does not reference the original logo and Archivo fonts"
    )
    template = (ROOT / "templates/system/base.html.twig").read_text(encoding="utf-8")
    assert "fonts.googleapis.com" not in template, "Installer must not request a remote font"
    print("Vite installer CSS-only entry, logo and Archivo fonts verified")


def expected_application_resources():
    resources = {path: {""} for path in APPLICATION_IMAGES + FONT_AWESOME_FONTS}
    return resources


def check_vite_application(entries, manifest):
    expected = {}
    for source, fragments in expected_application_resources().items():
        built = (PUBLIC / manifest["build/" + source].lstrip("/")).resolve()
        assert built.is_relative_to(PUBLIC / "build"), f"Unexpected application resource: {built}"
        assert built.read_bytes() == (ROOT / source).read_bytes(), f"Resource bytes changed: {source}"
        expected[built] = fragments

    actual = check_css_entry(entries, "application")
    icon_css = ROOT / "lib/less/runalyze-icon-masks.css"
    icon_sources = {
        (icon_css.parent / next(group for group in match.groups() if group is not None)).resolve()
        for match in CSS_URL.finditer(icon_css.read_text(encoding="utf-8"))
    }
    assert icon_sources, "Expected SVG icon sources"
    material = ROOT / "lib/material-symbols-rounded"
    source_metadata = json.loads((material / "source.json").read_text(encoding="utf-8"))
    material_sources = {source for source in icon_sources if source.is_relative_to(material)}
    assert material_sources == set(material.glob("*.svg")), "Only selected Material Symbols may be retained"
    assert material_sources == {material / name for name in source_metadata["sha256"] if name.endswith(".svg")}
    for name, checksum in source_metadata["sha256"].items():
        assert hashlib.sha256((material / name).read_bytes()).hexdigest() == checksum, f"Source bytes changed: {name}"
    for source in icon_sources:
        assert source.suffix == ".svg" and (
            source.is_relative_to(material)
            or source.is_relative_to(ROOT / "node_modules/@fortawesome/fontawesome-free/svgs/solid")
        ), f"Unexpected icon source: {source}"
        matches = [resource for resource in actual if resource.read_bytes() == source.read_bytes()]
        assert len(matches) == 1, f"Expected an unchanged built SVG for {source}: {matches}"
        expected[matches[0]] = {""}

    mapbox_logo = ROOT / "lib/leaflet/mapbox-attribution-logo.svg"
    assert hashlib.sha256(mapbox_logo.read_bytes()).hexdigest() == (
        "5264953cff7019fac1291eb3e2220f8b52f0551ab652a0803484c537ec6eb438"
    ), "Mapbox attribution logo changed"
    matches = [
        resource for resource in actual.keys() - expected.keys()
        if resource.read_bytes() == mapbox_logo.read_bytes()
    ]
    assert len(matches) == 1, "Expected one unchanged built Mapbox logo"
    expected[matches[0]] = {""}

    # npm resources may not have public-source manifest keys. Match the exact
    # installed package bytes against the generated stylesheet's local files.
    for name in LEAFLET_CSS_IMAGES:
        source = LEAFLET_IMAGES / name
        matches = [
            resource for resource in actual.keys() - expected.keys()
            if resource.is_relative_to(PUBLIC / "build") and resource.read_bytes() == source.read_bytes()
        ]
        assert len(matches) == 1, f"Expected one built CSS resource for Leaflet {name}: {matches}"
        expected[matches[0]] = {""}

    for name in LEAFLET_MARKER_IMAGES:
        built = PUBLIC / "build/leaflet/images" / name
        assert built.read_bytes() == (LEAFLET_IMAGES / name).read_bytes(), f"Leaflet marker bytes changed: {name}"

    assert actual == expected, (
        f"Application CSS resource paths or fragments differ: "
        f"missing={expected.keys() - actual.keys()}, unexpected={actual.keys() - expected.keys()}, "
        f"changed={sorted(str(path) for path in expected.keys() & actual.keys() if expected[path] != actual[path])}"
    )
    print("Vite application CSS-only entry references all expected original resource bytes and URL fragments")


def check_vite_ui(entries):
    resources = check_css_entry(entries, "ui")
    expected = {path.read_bytes() for path in ARCHIVO_FONTS.glob("archivo-*-wdth-normal.woff2")}
    assert expected and {resource.read_bytes() for resource in resources} == expected, (
        "Vite UI stylesheet does not reference the Archivo fonts"
    )
    print("Vite UI CSS-only entry and fonts verified")


def main():
    for name in ("runalyze-installer.css", "runalyze-style.css"):
        retired = PUBLIC / "assets/css" / name
        assert not retired.exists() and not retired.is_symlink(), f"Retired stylesheet exists: {retired}"
    for name in ("icons8", "iconvault-forecast"):
        assert not (PUBLIC / "assets/v2.x/vendor" / name).exists(), f"Retired icon font remains: {name}"
    assert not any(
        name in path.name for path in (PUBLIC / "build").iterdir()
        for name in ("Runalyze-sports", "iconvault_forecastfont")
    ), "Retired built icon font remains"
    entries = json.loads((PUBLIC / "build/entrypoints.json").read_text(encoding="utf-8"))
    manifest = json.loads((PUBLIC / "build/manifest.json").read_text(encoding="utf-8"))
    assert entries["isProd"] is True, "Expected production entrypoints"
    check_vite_installer(entries)
    check_vite_application(entries, manifest)
    check_vite_ui(entries)


if __name__ == "__main__":
    main()
