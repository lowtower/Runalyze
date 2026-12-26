"""Offline regression tests for the browser advisory report."""
import importlib.util
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location("audit", Path(__file__).with_name("browser-library-audit.py"))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class AuditTest(unittest.TestCase):
    def test_findings_no_matches_and_unresolved_are_distinct(self):
        components = [
            {"name": "a", "npmPackage": "a", "version": "1.0.0"},
            {"name": "b", "npmPackage": "b", "version": "2.0.0"},
            {"name": "c", "npmPackage": None, "version": None},
        ]

        def query(queries):
            self.assertEqual([
                {"package": {"ecosystem": "npm", "name": "a"}, "version": "1.0.0"},
                {"package": {"ecosystem": "npm", "name": "b"}, "version": "2.0.0"},
            ], queries)
            return [{"vulns": [{"id": "GHSA-fixture"}]}, {}]

        report = module.audit(components, query)
        self.assertEqual(["findings", "no-matches", "unresolved"], [r["status"] for r in report])
        self.assertEqual("GHSA-fixture", report[0]["advisories"][0]["id"])

    def test_the_advisory_service_is_not_queried_without_a_package_identity(self):
        components = [{"name": "c", "npmPackage": None, "version": None}]

        report = module.audit(components, lambda _: self.fail("Unexpected query"))

        self.assertEqual(["unresolved"], [r["status"] for r in report])

    def test_malformed_responses_are_rejected(self):
        components = [{"name": "a", "npmPackage": "a", "version": "1.0.0"}]
        for result in ([], [{} , {}], [None], [{"error": "failed"}], [{"vulns": None}], [{"vulns": [{}]}]):
            with self.subTest(result=result), self.assertRaises(ValueError):
                module.audit(components, lambda _: result)


if __name__ == "__main__":
    unittest.main()
