"""Offline regression tests for production image scan validation."""

import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location(
    "policy", Path(__file__).with_name("production-image-security-policy.py")
)
policy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(policy)


class PolicyTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.directory = Path(self.temporary.name)
        self.image_id = "sha256:" + "a" * 64
        for target in policy.TARGETS:
            (self.directory / f"{target}-image.txt").write_text(self.image_id)
            self.write_report(target)
            (self.directory / f"{target}-sbom.cdx.json").write_text(json.dumps({
                "bomFormat": "CycloneDX", "components": [{"name": "fixture"}]
            }))

    def write_report(self, target, severity=None, image_id=None):
        findings = [{"Severity": severity}] if severity else []
        report = {
            "Metadata": {"ImageID": image_id or self.image_id},
            "Results": [{"Class": "os-pkgs", "Packages": [{"Name": "fixture"}],
                         "Vulnerabilities": findings}],
        }
        (self.directory / f"{target}-vulnerabilities.json").write_text(json.dumps(report))

    def test_clean_reports_pass(self):
        self.assertEqual(0, policy.review(self.directory, True))

    def test_high_and_critical_findings_block_publication_only(self):
        for severity in ("HIGH", "CRITICAL"):
            with self.subTest(severity=severity):
                self.write_report("worker-poster", severity)
                self.assertEqual(0, policy.review(self.directory))
                self.assertEqual(1, policy.review(self.directory, True))

    def test_medium_findings_are_reported_but_do_not_block(self):
        self.write_report("app", "MEDIUM")
        self.assertEqual(0, policy.review(self.directory, True))

    def test_wrong_image_identity_is_rejected(self):
        self.write_report("app", image_id="sha256:" + "b" * 64)
        with self.assertRaises(ValueError):
            policy.review(self.directory)

    def test_missing_sbom_is_rejected(self):
        (self.directory / "worker-sbom.cdx.json").unlink()
        with self.assertRaises(FileNotFoundError):
            policy.review(self.directory)


if __name__ == "__main__":
    unittest.main()
