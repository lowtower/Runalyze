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
        self.digest = "sha256:" + "c" * 64
        for target, repository in policy.DATASTORES.items():
            (self.directory / f"{target}-reference.txt").write_text(
                f"docker.io/library/{repository}:fixture@{self.digest}"
            )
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
        if target in policy.DATASTORES:
            report["Metadata"]["RepoDigests"] = [
                f"{policy.DATASTORES[target]}@{self.digest}"
            ]
        (self.directory / f"{target}-vulnerabilities.json").write_text(json.dumps(report))

    def test_clean_reports_pass(self):
        summary = self.directory / "summary.md"
        summary.write_text("Existing job summary\n")
        self.assertEqual(0, policy.review(self.directory, True, summary))
        self.assertTrue(summary.read_text().startswith("Existing job summary\n"))
        self.assertIn("Severity threshold passed.", summary.read_text())

    def test_high_and_critical_findings_block_publication_only(self):
        for severity in ("HIGH", "CRITICAL"):
            with self.subTest(severity=severity):
                self.write_report("worker-poster", severity)
                self.assertEqual(0, policy.review(self.directory))
                self.assertEqual(1, policy.review(self.directory, True))

    def test_medium_findings_are_reported_but_do_not_block(self):
        self.write_report("app", "MEDIUM")
        self.assertEqual(0, policy.review(self.directory, True))

    def test_report_only_summary_shows_blocked_threshold(self):
        self.write_report("worker-poster", "HIGH")
        self.write_report("worker-garmin", "CRITICAL")
        summary = self.directory / "summary.md"
        self.assertEqual(0, policy.review(self.directory, summary=summary))
        markdown = summary.read_text()
        self.assertIn("Blocked by HIGH or CRITICAL findings.", markdown)
        self.assertIn("| `worker-poster` | 1 | 0 | 0 |", markdown)
        self.assertIn("| `worker-garmin` | 0 | 1 | 0 |", markdown)

    def test_datastore_findings_block_publication(self):
        for target in policy.DATASTORES:
            with self.subTest(target=target):
                self.write_report(target, "HIGH")
                summary = self.directory / "summary.md"
                self.assertEqual(0, policy.review(self.directory, summary=summary))
                self.assertEqual(1, policy.review(self.directory, True))
                self.assertIn(f"| `{target}` | 1 | 0 | 0 |", summary.read_text())
                self.write_report(target)

    def test_unpinned_datastore_reference_is_rejected(self):
        (self.directory / "db-reference.txt").write_text("docker.io/library/mariadb:latest")
        with self.assertRaisesRegex(ValueError, "invalid pinned datastore reference"):
            policy.review(self.directory)

    def test_wrong_datastore_digest_is_rejected(self):
        (self.directory / "redis-reference.txt").write_text(
            "docker.io/library/redis:fixture@sha256:" + "d" * 64
        )
        with self.assertRaisesRegex(ValueError, "scan repository digest mismatch"):
            policy.review(self.directory)

    def test_missing_datastore_report_is_rejected(self):
        (self.directory / "db-vulnerabilities.json").unlink()
        with self.assertRaises(FileNotFoundError):
            policy.review(self.directory)

    def test_datastore_only_review_does_not_require_application_reports(self):
        for target in set(policy.TARGETS) - set(policy.DATASTORES):
            (self.directory / f"{target}-vulnerabilities.json").unlink()
        summary = self.directory / "summary.md"
        self.assertEqual(0, policy.review(self.directory, summary=summary, datastores_only=True))
        self.assertIn("not release qualification", summary.read_text())
        self.assertNotIn("| `app` |", summary.read_text())
        with self.assertRaises(FileNotFoundError):
            policy.review(self.directory, True)

    def test_datastore_only_review_cannot_enforce_publication(self):
        with self.assertRaisesRegex(ValueError, "requires all six"):
            policy.review(self.directory, True, datastores_only=True)

    def test_datastore_only_review_reports_blocked_candidate(self):
        self.write_report("redis", "CRITICAL")
        summary = self.directory / "summary.md"
        self.assertEqual(0, policy.review(self.directory, summary=summary, datastores_only=True))
        self.assertIn("Blocked by HIGH or CRITICAL findings.", summary.read_text())
        self.assertIn("| `redis` | 0 | 1 | 0 |", summary.read_text())

    def test_wrong_image_identity_is_rejected(self):
        self.write_report("app", image_id="sha256:" + "b" * 64)
        with self.assertRaises(ValueError):
            policy.review(self.directory)

    def test_missing_sbom_is_rejected(self):
        (self.directory / "worker-garmin-sbom.cdx.json").unlink()
        summary = self.directory / "summary.md"
        with self.assertRaises(FileNotFoundError):
            policy.review(self.directory, summary=summary)
        self.assertFalse(summary.exists())

    def test_findings_are_grouped_by_package_with_available_fixes_first(self):
        def finding(package, vulnerability, severity="HIGH", fixed=None):
            entry = {"PkgName": package, "InstalledVersion": "1.0", "VulnerabilityID": vulnerability,
                     "Severity": severity, "Status": "fixed" if fixed else "affected"}
            return entry | ({"FixedVersion": fixed} if fixed else {})

        for target in ("app", "worker"):
            path = self.directory / f"{target}-vulnerabilities.json"
            report = json.loads(path.read_text())
            report["Results"][0]["Vulnerabilities"] = [
                finding("libunfixed", "CVE-1"), finding("libunfixed", "CVE-2"), finding("libunfixed", "CVE-3"),
                finding("libfixed", "CVE-4", "CRITICAL", "1.1"), finding("libmedium", "CVE-5", "MEDIUM", "1.1"),
            ]
            path.write_text(json.dumps(report))
        summary = self.directory / "summary.md"

        self.assertEqual(1, policy.review(self.directory, True, summary))

        markdown = summary.read_text()
        fixed = "| libfixed | 1.0 | OS | app, worker | 2 | 2 | 1.1 |"
        unfixed = "| libunfixed | 1.0 | OS | app, worker | 6 | 0 | none |"
        self.assertLess(markdown.index(fixed), markdown.index(unfixed))
        self.assertIn("| `app` | 3 | 1 | 1 |", markdown)
        self.assertNotIn("libmedium", markdown)


if __name__ == "__main__":
    unittest.main()
