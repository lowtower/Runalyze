"""Offline regression tests for the Symfony framework version policy."""

import importlib.util
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location(
    "policy", Path(__file__).with_name("symfony-version-policy.py")
)
policy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(policy)


class SymfonyVersionPolicyTest(unittest.TestCase):
    def setUp(self):
        self.manifest = {
            "extra": {"symfony": {"require": "8.1.*"}},
            "require": {"symfony/framework-bundle": "8.1.*"},
            "require-dev": {"symfony/browser-kit": "8.1.*"},
        }
        self.lock = {
            "packages": [
                {"name": "symfony/framework-bundle", "version": "v8.1.14"},
                {"name": "symfony/var-exporter", "version": "v8.1.10"},
            ],
            "packages-dev": [
                {"name": "symfony/browser-kit", "version": "v8.1.14"},
                {"name": "symfony/dom-crawler", "version": "v8.1.14"},
            ],
        }

    def test_patch_updates_are_allowed(self):
        self.lock["packages"][0]["version"] = "v8.1.15"
        self.assertEqual([], policy.violations(self.manifest, self.lock))

    def test_direct_constraints_must_match_the_flex_minor(self):
        for section, name in (
            ("require", "symfony/framework-bundle"),
            ("require-dev", "symfony/browser-kit"),
        ):
            with self.subTest(section=section):
                self.manifest[section][name] = "^8.1"
                self.assertIn(name, policy.violations(self.manifest, self.lock)[0])
                self.manifest[section][name] = "8.1.*"

    def test_transitive_minor_upgrades_are_rejected_in_both_lock_sections(self):
        for section in ("packages", "packages-dev"):
            with self.subTest(section=section):
                package = self.lock[section][1]
                package["version"] = "v8.2.0"
                self.assertIn(package["name"], policy.violations(self.manifest, self.lock)[0])
                package["version"] = "v8.1.14"

    def test_older_minor_and_development_versions_are_rejected(self):
        for version in ("v8.0.14", "v7.4.0", "8.1.x-dev", "v8.1.15-RC1"):
            with self.subTest(version=version):
                self.lock["packages"][0]["version"] = version
                self.assertIn(version, policy.violations(self.manifest, self.lock)[0])

    def test_independently_versioned_packages_are_allowed(self):
        packages = {
            "symfony/flex": "2.12.0",
            "symfony/monolog-bundle": "4.1.0",
            "symfony/reprise": "1.5.1",
            "symfony/ux-twig-component": "3.9.1",
            "symfony/service-contracts": "3.8.1",
            "symfony/polyfill-php86": "1.44.1",
            "doctrine/orm": "3.8.0",
        }
        for name, version in packages.items():
            self.manifest["require"][name] = "^" + version
            self.lock["packages"].append({"name": name, "version": version})
        self.assertEqual([], policy.violations(self.manifest, self.lock))

    def test_phpunit_bridge_must_match_the_framework_minor_in_development(self):
        self.manifest["require-dev"][policy.PHPUNIT_BRIDGE] = "8.1.*"
        package = {"name": policy.PHPUNIT_BRIDGE, "version": "v8.1.14"}
        self.lock["packages-dev"].append(package)
        self.assertEqual([], policy.violations(self.manifest, self.lock))

        self.manifest["require-dev"][policy.PHPUNIT_BRIDGE] = "^8.2"
        self.assertEqual(1, len(policy.violations(self.manifest, self.lock)))
        self.manifest["require-dev"][policy.PHPUNIT_BRIDGE] = "8.1.*"
        package["version"] = "v8.2.1"
        self.assertEqual(1, len(policy.violations(self.manifest, self.lock)))

    def test_phpunit_bridge_is_rejected_in_production(self):
        self.manifest["require"][policy.PHPUNIT_BRIDGE] = "^8.2"
        self.lock["packages"].append({"name": policy.PHPUNIT_BRIDGE, "version": "v8.2.1"})
        self.assertEqual(2, len(policy.violations(self.manifest, self.lock)))

    def test_coordinated_framework_upgrade_uses_the_new_minor(self):
        self.manifest["extra"]["symfony"]["require"] = "8.2.*"
        self.manifest["require"]["symfony/framework-bundle"] = "8.2.*"
        self.manifest["require-dev"]["symfony/browser-kit"] = "8.2.*"
        for section in ("packages", "packages-dev"):
            for package in self.lock[section]:
                package["version"] = "v8.2.1"
        self.assertEqual([], policy.violations(self.manifest, self.lock))

    def test_invalid_flex_constraint_is_rejected(self):
        self.manifest["extra"]["symfony"]["require"] = "^8.1"
        with self.assertRaises(ValueError):
            policy.violations(self.manifest, self.lock)

    def test_empty_framework_inventory_is_rejected(self):
        self.lock = {"packages": [], "packages-dev": []}
        self.assertIn("No Symfony framework packages", policy.violations(self.manifest, self.lock)[0])


if __name__ == "__main__":
    unittest.main()
