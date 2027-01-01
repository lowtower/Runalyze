# Copyright (c) 2026 lowtower
# SPDX-License-Identifier: AGPL-3.0-only

import hashlib
import importlib.util
import io
import json
import tempfile
import unittest
import zipfile
from pathlib import Path

SCRIPTS = Path(__file__).resolve().parents[2] / ".github/scripts"


def load_script(name):
    spec = importlib.util.spec_from_file_location(name, SCRIPTS / f"{name}.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


evidence = load_script("docker-license-evidence")
sbom_review = load_script("docker-sbom-review")


class EvidenceTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        for path in evidence.REQUIRED_FILES:
            self.write(path, "license evidence")

    def write(self, path, text):
        target = self.root / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(text)
        return target

    def test_notice_archive_preserves_system_and_native_wheel_evidence(self):
        self.write("usr/share/common-licenses/Apache-2.0", "apache")
        shared = self.root / "usr/share/doc/libshared"
        shared.symlink_to("libc6", target_is_directory=True)
        python_license = "opt/venv/lib/python3.13/site-packages/numpy.dist-info/licenses/vendor/OpenBLAS.txt"
        self.write(python_license, "native license")
        self.write("var/www/html/vendor/a/b/LICENCE.md", "composer license")
        self.write("var/www/html/assets/licenses/fontawesome-free.txt", "font license")
        self.write("var/www/html/assets/icons/material-symbols-rounded/LICENSE", "icon evidence")
        self.write("var/www/html/assets/icons/material-symbols-rounded/source.json", "icon evidence")
        self.write("var/www/html/LICENSES/AGPL-3.0-only.txt", "fork license")
        self.write("usr/share/doc/libc6/random.txt", "not a notice")
        outside = self.write("etc/secret", "private data")
        (shared.parent / "libc6" / "LICENSE-unsafe").symlink_to(outside)

        output = io.BytesIO()
        evidence.collect(self.root, output)
        with zipfile.ZipFile(output) as archive:
            index = json.loads(archive.read("index.json"))
            paths = {entry["path"] for entry in index["files"]}
            self.assertIn("usr/share/common-licenses/Apache-2.0", paths)
            self.assertIn("usr/share/doc/libshared/copyright", paths)
            self.assertIn(python_license, paths)
            self.assertIn("var/www/html/vendor/a/b/LICENCE.md", paths)
            self.assertIn("var/www/html/assets/licenses/fontawesome-free.txt", paths)
            self.assertIn("var/www/html/assets/icons/material-symbols-rounded/LICENSE", paths)
            self.assertIn("var/www/html/assets/icons/material-symbols-rounded/source.json", paths)
            self.assertIn("var/www/html/LICENSES/AGPL-3.0-only.txt", paths)
            self.assertNotIn("usr/share/doc/libc6/random.txt", paths)
            self.assertNotIn("etc/secret", paths)
            self.assertIn("usr/share/doc/libc6/LICENSE-unsafe", index["skipped"])
            self.assertEqual(len(paths), len(index["files"]))
            for entry in index["files"]:
                contents = archive.read(entry["path"])
                self.assertEqual(entry["size"], len(contents))
                self.assertEqual(entry["sha256"], hashlib.sha256(contents).hexdigest())
            self.assertEqual(paths | {"index.json"}, set(archive.namelist()))

    def test_missing_required_notice_is_an_error(self):
        (self.root / evidence.REQUIRED_FILES[0]).unlink()
        with self.assertRaisesRegex(ValueError, "Missing required image notices"):
            evidence.collect(self.root, io.BytesIO())


class SbomReviewTest(unittest.TestCase):
    def setUp(self):
        self.image_id = "sha256:" + "a" * 64
        self.sbom = {
            "source": {"type": "image", "metadata": {"imageID": self.image_id}},
            "artifacts": [
                {"type": kind, "name": name, "version": "1", "licenses": [{"value": "MIT"}]}
                for kind, name in sbom_review.REQUIRED_PACKAGES
            ],
        }
        self.spdx = {"spdxVersion": "SPDX-2.3", "packages": [{"name": "example"}]}

    def test_review_reports_missing_metadata_without_claiming_unlicensed(self):
        self.sbom["artifacts"][0]["licenses"] = [{"value": "NOASSERTION"}]
        self.sbom["artifacts"][1]["licenses"] = []
        report = sbom_review.review(self.sbom, self.spdx, self.image_id)
        self.assertEqual(5, report["package_count"])
        self.assertEqual(
            ["libc6", "symfony/framework-bundle"],
            [package["name"] for package in report["packages_without_detected_license"]],
        )

    def test_wrong_image_or_source_is_rejected(self):
        with self.assertRaisesRegex(ValueError, "built Docker image"):
            sbom_review.review(self.sbom, self.spdx, "sha256:" + "b" * 64)
        self.sbom["source"]["type"] = "directory"
        with self.assertRaisesRegex(ValueError, "built Docker image"):
            sbom_review.review(self.sbom, self.spdx, self.image_id)

    def test_missing_catalog_or_invalid_spdx_is_rejected(self):
        with self.assertRaisesRegex(ValueError, "SPDX document"):
            sbom_review.review(self.sbom, {}, self.image_id)
        self.sbom["artifacts"].pop()
        with self.assertRaisesRegex(ValueError, "Missing installed package catalog"):
            sbom_review.review(self.sbom, self.spdx, self.image_id)


if __name__ == "__main__":
    unittest.main()
