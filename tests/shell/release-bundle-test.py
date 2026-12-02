#!/usr/bin/env python3
"""Exercise the actual release builder and standalone Compose wrapper without GHCR."""

import copy
import hashlib
import json
import os
import subprocess
import tarfile
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
BUILDER = ROOT / ".github/scripts/build-release-bundle.py"
REPOSITORY = "example/Runalyze"
COMMIT = "a" * 40
TARGETS = {"app": "APP", "worker": "BACKUP", "worker-poster": "POSTER", "worker-garmin": "GARMIN"}


class ReleaseBundleTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        self.manifest = self.root / "manifest"
        self.manifest.mkdir()
        self.output = self.root / "output"
        self.data = {
            "schema_version": 1,
            "repository": REPOSITORY,
            "commit": COMMIT,
            "run_id": "123",
            "run_attempt": "1",
            "platform": "linux/amd64",
            "images": {},
        }
        for index, target in enumerate(TARGETS, 1):
            prefix = f"ghcr.io/example/runalyze-{target}"
            self.data["images"][target] = {
                "tag": f"{prefix}:sha-{COMMIT}-run-123-1",
                "reference": f"{prefix}@sha256:{str(index) * 64}",
                "image_id": f"sha256:{str(index + 4) * 64}",
            }

    def write_manifest(self, data=None, raw=None):
        path = self.manifest / "images.json"
        path.write_text(raw if raw is not None else json.dumps(self.data if data is None else data))
        (self.manifest / "SHA256SUMS").write_text(f"{hashlib.sha256(path.read_bytes()).hexdigest()}  images.json\n")

    def build(self):
        return subprocess.run(
            ["python3", str(BUILDER), "--manifest", str(self.manifest), "--output", str(self.output),
             "--repository", REPOSITORY, "--commit", COMMIT, "--run-id", "123", "--attempt", "1"],
            capture_output=True, text=True,
        )

    def assert_rejected(self):
        result = self.build()
        self.assertNotEqual(result.returncode, 0, result.stdout)
        self.assertIn("Release bundle rejected:", result.stderr)
        self.assertFalse(list(self.output.glob("*.tar.gz")))

    def test_invalid_manifests(self):
        cases = [
            ("repository", "other/Runalyze"),
            ("commit", "b" * 40),
            ("run_id", "124"),
            ("run_attempt", "2"),
            ("schema_version", 2),
            ("platform", "linux/arm64"),
        ]
        for key, value in cases:
            with self.subTest(key=key):
                data = copy.deepcopy(self.data)
                data[key] = value
                self.write_manifest(data)
                self.assert_rejected()

    def test_invalid_image_set_and_identity(self):
        for operation in ("missing", "extra", "tag", "reference", "image_id", "foreign_repository"):
            with self.subTest(operation=operation):
                data = copy.deepcopy(self.data)
                images = data["images"]
                if operation == "missing":
                    del images["worker-garmin"]
                elif operation == "extra":
                    images["unexpected"] = images["app"]
                elif operation == "foreign_repository":
                    images["app"]["reference"] = images["app"]["reference"].replace("example/", "other/")
                else:
                    images["app"][operation] = "latest"
                self.write_manifest(data)
                self.assert_rejected()

    def test_checksum_and_duplicate_keys(self):
        self.write_manifest()
        with (self.manifest / "images.json").open("a") as stream:
            stream.write(" ")
        self.assert_rejected()
        self.write_manifest(raw=json.dumps(self.data).replace('"schema_version": 1', '"schema_version": 1, "schema_version": 1'))
        self.assert_rejected()

    def test_standalone_bundle(self):
        self.write_manifest()
        result = self.build()
        self.assertEqual(result.returncode, 0, result.stderr)
        archive = Path(result.stdout.strip())
        self.assertEqual(archive.name, f"runalyze-release-{COMMIT[:12]}-123-1.tar.gz")
        subprocess.run(["sha256sum", "--strict", "--check", archive.name + ".sha256"], cwd=self.output, check=True)
        extracted = self.root / "standalone"
        with tarfile.open(archive) as tar:
            tar.extractall(extracted, filter="data")
        release = next(extracted.iterdir())
        self.assertEqual({path.name for path in release.iterdir()}, {
            "docker-compose.prod.yaml", "images.json", "release.env", ".env.compose.prod.example",
            "README.md", "compose.sh", "backup.sh", "restore.sh", "deploy.sh", "SHA256SUMS",
        })
        subprocess.run(["sha256sum", "--strict", "--check", "SHA256SUMS"], cwd=release, check=True)
        self.assertTrue(os.access(release / "backup.sh", os.X_OK))
        self.assertTrue(os.access(release / "restore.sh", os.X_OK))
        self.assertTrue(os.access(release / "deploy.sh", os.X_OK))
        for target, name in TARGETS.items():
            self.assertIn(f"PROD_{name}_IMAGE={self.data['images'][target]['reference']}\n", (release / "release.env").read_text())
            self.assertNotIn(f"PROD_{name}_IMAGE=", (release / ".env.compose.prod.example").read_text())
        private = self.root / "private.env"
        private.write_text("PROD_APP_SECRET=fixture-only\nPROD_DATABASE_PASSWORD=fixture-only\n"
                           "PROD_DB_ROOT_PASSWORD=fixture-only\nPROD_PUBLIC_URL=https://example.invalid\n")
        environment = {key: value for key, value in os.environ.items() if not key.startswith(("PROD_", "COMPOSE_"))}
        environment["RUNALYZE_CONTAINER_ENGINE"] = os.environ.get("RELEASE_BUNDLE_TEST_ENGINE", "docker")
        self.assertIn(environment["RUNALYZE_CONTAINER_ENGINE"], ("docker", "podman"))

        def compose(*args, env=environment):
            return subprocess.run([str(release / "compose.sh"), str(private), *args],
                                  cwd=self.root, env=env, capture_output=True, text=True)

        configured = compose("--profile", "garmin", "config", "--format", "json")
        self.assertEqual(configured.returncode, 0, configured.stderr)
        services = json.loads(configured.stdout)["services"]
        for service, target in {"app": "app", "volume-init": "app", "database-check": "app",
                                "worker-backup": "worker", "worker-poster": "worker-poster",
                                "worker-garmin": "worker-garmin"}.items():
            self.assertEqual(services[service]["image"], self.data["images"][target]["reference"])
        self.assertEqual(services["app"]["environment"]["APP_SECRET"], "fixture-only")
        self.assertEqual(services["app"]["environment"]["DATABASE_PASSWORD"], "fixture-only")
        self.assertEqual(services["app"]["environment"]["MAIL_LOCALDOMAIN"], "https://example.invalid")
        self.assertTrue(all("build" not in service for service in services.values()))
        self.assertTrue(all(volume["type"] == "volume" for service in services.values() for volume in service.get("volumes", [])))
        for variable in TARGETS.values():
            with self.subTest(variable=variable):
                rejected = compose("config", env=dict(environment, **{f"PROD_{variable}_IMAGE": "wrong:tag"}))
                self.assertNotEqual(rejected.returncode, 0)
                self.assertIn(f"Unset inherited PROD_{variable}_IMAGE", rejected.stderr)
        self.assertNotEqual(compose("--env-file", "other.env", "config").returncode, 0)
        self.assertNotEqual(compose("-f", "other.yaml", "config").returncode, 0)
        self.assertNotEqual(compose("build").returncode, 0)
        with private.open("a") as stream:
            stream.write("PROD_APP_IMAGE=wrong:tag\n")
        rejected = compose("config")
        self.assertNotEqual(rejected.returncode, 0)
        self.assertIn("Private environment must not define release image references", rejected.stderr)
        private.write_text(private.read_text().replace("PROD_APP_IMAGE=wrong:tag\n", ""))
        with (release / "release.env").open("a") as stream:
            stream.write("# Tampered\n")
        rejected = compose("config")
        self.assertNotEqual(rejected.returncode, 0)
        self.assertIn("release.env: FAILED", rejected.stderr)


if __name__ == "__main__":
    unittest.main()
