"""Exercise the installed poster runtime without requesting remote map tiles."""

from contextlib import chdir
import hashlib
import io
from importlib.metadata import PackageNotFoundError, distribution, version
import json
import os
import re
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch
from xml.etree import ElementTree

from PIL import Image
import staticmaps
from staticmaps.tile_downloader import TileDownloader


class PosterRuntimeTest(unittest.TestCase):
    def test_locked_versions_and_source(self) -> None:
        lock_dir = Path("deploy/docker/python")
        build_only = {"setuptools", "wheel", "packaging"}
        for lock in ("poster-bootstrap.lock", "poster.lock"):
            pins = re.findall(r"^([a-z0-9-]+)==([^\s]+)", (lock_dir / lock).read_text(), re.M)
            self.assertTrue(pins)
            for name, expected in pins:
                with self.subTest(package=name):
                    if name in build_only:
                        with self.assertRaises(PackageNotFoundError):
                            version(name)
                    else:
                        self.assertEqual(expected, version(name))

        source = (lock_dir / "poster-sources.lock").read_text()
        match = re.search(r"^py-staticmaps @ git\+https://github\.com/lowtower/py-staticmaps\.git@([0-9a-f]{40})$", source, re.M)
        self.assertIsNotNone(match)
        provenance = json.loads(distribution("py-staticmaps").read_text("direct_url.json"))
        self.assertEqual(match.group(1), provenance["vcs_info"]["commit_id"])
        self.assertEqual("https://github.com/lowtower/py-staticmaps.git", provenance["url"])

        poster_provenance = json.loads(distribution("gpxtrackposter").read_text("direct_url.json"))
        self.assertTrue(poster_provenance["url"].endswith("/vendor/runalyze/gpxtrackposter"))

    def test_timezone_lookup(self) -> None:
        from timezonefinder import TimezoneFinder

        self.assertEqual("Europe/Berlin", TimezoneFinder().timezone_at(lng=13.405, lat=52.52))

    def test_removed_dependencies(self) -> None:
        self.assertEqual("0.5.0+runalyze.1", version("py-staticmaps"))
        for package in ("slugify", "python-slugify", "text-unidecode"):
            with self.subTest(package=package), self.assertRaises(PackageNotFoundError):
                version(package)

    def test_cache_keys(self) -> None:
        names = ("", "..", "../tiles", "/tmp/tiles", "München", "a/b", "a b", "A B")
        for name in names:
            with self.subTest(name=name):
                self.assertEqual(hashlib.sha256(name.encode("utf-8")).hexdigest(), TileDownloader().sanitized_name(name))
        with tempfile.TemporaryDirectory() as directory, patch("staticmaps.tile_downloader.requests.get") as get:
            a = staticmaps.TileProvider("a/b", "https://example.test/$z/$x/$y")
            b = staticmaps.TileProvider("a b", "https://example.test/$z/$x/$y")
            get.side_effect = [Mock(status_code=200, content=b"a"), Mock(status_code=200, content=b"b")]
            self.assertEqual(b"a", TileDownloader().get(a, directory, 1, 0, 0))
            self.assertEqual(b"b", TileDownloader().get(b, directory, 1, 0, 0))
            self.assertEqual(b"a", TileDownloader().get(a, directory, 1, 0, 0))
            self.assertEqual(b"b", TileDownloader().get(b, directory, 1, 0, 0))
            self.assertEqual(2, get.call_count)

    def test_application_poster_types(self) -> None:
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for day, length, points in (
                (4, 5000, [(52.51, 13.40), (52.52, 13.42), (52.50, 13.43)]),
                (6, 8000, [(52.50, 13.41), (52.53, 13.44), (52.51, 13.46)]),
            ):
                track = {
                    "start": f"2026-04-{day:02d} 10:00:00",
                    "end": f"2026-04-{day:02d} 10:30:00",
                    "length": length,
                    "segments": [[{"lat": lat, "lng": lng} for lat, lng in points]],
                }
                (root / f"2026-04-{day:02d}-100000.json").write_text(json.dumps(track), encoding="utf-8")
            for poster_type in ("grid", "calendar", "circular", "heatmap"):
                with self.subTest(poster_type=poster_type):
                    output = root / f"{poster_type}.svg"
                    subprocess.run([
                        sys.executable, "-m", "gpxtrackposter.cli", "--json-dir", directory,
                        "--athlete", "Test", "--year", "2026", "--output", str(output),
                        "--type", poster_type, "--title", "Regression", "--background-color", "#ffffff",
                        "--track-color", "#ff0000", "--text-color", "#000000", "--special-color", "#0000ff",
                        "--stat-num", "2", "--stat-total", "13", "--stat-min", "5", "--stat-max", "8", "--workers", "1",
                    ], cwd=directory, check=True, timeout=60)
                    svg = ElementTree.parse(output).getroot()
                    self.assertEqual("{http://www.w3.org/2000/svg}svg", svg.tag)
                    self.assertIn("Regression", "".join(svg.itertext()))
                    self.assertIn("#ff0000", output.read_text(encoding="utf-8"))


    def test_heatmap_with_background(self) -> None:
        with tempfile.TemporaryDirectory() as directory, chdir(directory), patch.dict(os.environ, {"XDG_CACHE_HOME": directory}):
            from gpxtrackposter.cli import main

            root = Path(directory)
            (root / "2026-04-04-100000.json").write_text(json.dumps({
                "start": "2026-04-04 10:00:00", "end": "2026-04-04 10:30:00", "length": 5000,
                "segments": [[{"lat": 52.51, "lng": 13.40}, {"lat": 52.52, "lng": 13.42}, {"lat": 52.50, "lng": 13.43}]],
            }), encoding="utf-8")
            image = io.BytesIO()
            Image.new("RGB", (256, 256), "#eeeeee").save(image, format="PNG")
            output = root / "map.svg"
            args = ["create_poster", "--json-dir", directory, "--athlete", "Test", "--year", "2026",
                    "--type", "heatmap", "--title", "Regression", "--output", str(output), "--workers", "1",
                    "--heatmap-tile-provider", staticmaps.tile_provider_OSM.name(), "--heatmap-tile-renderer", "pillow",
                    "--heatmap-tile-max-size", "300"]
            with patch.object(sys, "argv", args), patch("staticmaps.tile_downloader.requests.get",
                    return_value=Mock(status_code=200, content=image.getvalue())) as get:
                main()
            self.assertTrue(get.called)
            self.assertIn("data:image/png;base64,", output.read_text(encoding="utf-8"))

if __name__ == "__main__":
    unittest.main()
