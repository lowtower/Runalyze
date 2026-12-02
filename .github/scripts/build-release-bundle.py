#!/usr/bin/env python3
"""Build a standalone release bundle from a verified production image manifest."""

import argparse
import hashlib
import json
import re
import shutil
import sys
import tarfile
import tempfile
from pathlib import Path

TARGETS = {
    "app": "PROD_APP_IMAGE",
    "worker": "PROD_BACKUP_IMAGE",
    "worker-poster": "PROD_POSTER_IMAGE",
    "worker-garmin": "PROD_GARMIN_IMAGE",
}
DIGEST = r"sha256:[0-9a-f]{64}"
ROOT = Path(__file__).resolve().parents[2]


def require(condition, message):
    if not condition:
        raise ValueError(message)


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, f"Duplicate manifest key: {key}")
        result[key] = value
    return result


def checksum(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def validate_manifest(directory, repository, commit, run_id, attempt):
    require(re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+", repository), "Invalid repository")
    require(re.fullmatch(r"[0-9a-f]{40}", commit), "Invalid commit")
    require(re.fullmatch(r"[1-9][0-9]*", run_id), "Invalid run ID")
    require(re.fullmatch(r"[1-9][0-9]*", attempt), "Invalid attempt")
    manifest = directory / "images.json"
    expected_checksum = f"{checksum(manifest)}  images.json\n"
    require((directory / "SHA256SUMS").read_text() == expected_checksum, "Manifest checksum mismatch")
    data = json.loads(manifest.read_text(), object_pairs_hook=unique_object)
    require(isinstance(data, dict), "Expected manifest object")
    require(set(data) == {"schema_version", "repository", "commit", "run_id", "run_attempt", "platform", "images"}, "Unexpected manifest fields")
    require(type(data["schema_version"]) is int and data["schema_version"] == 1, "Unsupported manifest schema")
    require(data["repository"] == repository, "Repository mismatch")
    require(data["commit"] == commit, "Commit mismatch")
    require(data["run_id"] == run_id and data["run_attempt"] == attempt, "Run identity mismatch")
    require(data["platform"] == "linux/amd64", "Unsupported platform")
    images = data["images"]
    require(isinstance(images, dict) and set(images) == set(TARGETS), "Expected exactly four production images")
    references = {}
    for target, variable in TARGETS.items():
        image = images[target]
        require(isinstance(image, dict) and set(image) == {"tag", "reference", "image_id"}, f"Invalid fields: {target}")
        prefix = f"ghcr.io/{repository.lower()}-{target}"
        tag = f"{prefix}:sha-{commit}-run-{run_id}-{attempt}"
        require(image["tag"] == tag, f"Unexpected image tag: {target}")
        reference = image["reference"]
        require(isinstance(reference, str) and re.fullmatch(re.escape(prefix) + "@" + DIGEST, reference), f"Invalid digest reference: {target}")
        require(isinstance(image["image_id"], str) and re.fullmatch(DIGEST, image["image_id"]), f"Invalid image ID: {target}")
        references[variable] = reference
    return references


def build(args):
    references = validate_manifest(args.manifest, args.repository, args.commit, args.run_id, args.attempt)
    name = f"runalyze-release-{args.commit[:12]}-{args.run_id}-{args.attempt}"
    args.output.mkdir(parents=True, exist_ok=True)
    archive = args.output / f"{name}.tar.gz"
    sidecar = args.output / f"{name}.tar.gz.sha256"
    require(not archive.exists() and not sidecar.exists(), "Release bundle already exists")
    with tempfile.TemporaryDirectory(dir=args.output) as temporary:
        root = Path(temporary) / name
        root.mkdir()
        shutil.copyfile(ROOT / "docker-compose.prod.yaml", root / "docker-compose.prod.yaml")
        shutil.copyfile(args.manifest / "images.json", root / "images.json")
        shutil.copyfile(ROOT / "docker/release/README.md", root / "README.md")
        shutil.copyfile(ROOT / "docker/release/compose.sh", root / "compose.sh")
        shutil.copyfile(ROOT / "docker/release/backup.sh", root / "backup.sh")
        shutil.copyfile(ROOT / "docker/release/restore.sh", root / "restore.sh")
        shutil.copyfile(ROOT / "docker/release/deploy.sh", root / "deploy.sh")
        for script in ("compose.sh", "backup.sh", "restore.sh", "deploy.sh"):
            (root / script).chmod(0o755)
        # Keep release identity separate from operator-owned configuration.
        example = (ROOT / ".env.compose.prod.example").read_text().splitlines()
        example = [line for line in example if not any(line.startswith(variable + "=") for variable in TARGETS.values())]
        example = [line for line in example if line != "# Copy exact digest references from the verified release manifest."]
        (root / ".env.compose.prod.example").write_text("\n".join(example) + "\n")
        (root / "release.env").write_text("".join(f"{key}={value}\n" for key, value in references.items()))
        files = sorted(root.iterdir(), key=lambda path: path.name)
        (root / "SHA256SUMS").write_text("".join(f"{checksum(path)}  {path.name}\n" for path in files))
        temporary_archive = Path(temporary) / archive.name
        with tarfile.open(temporary_archive, "w:gz") as tar:
            tar.add(root, arcname=name)
        temporary_sidecar = Path(temporary) / sidecar.name
        temporary_sidecar.write_text(f"{checksum(temporary_archive)}  {archive.name}\n")
        temporary_archive.rename(archive)
        temporary_sidecar.rename(sidecar)
    print(archive)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--manifest", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument("--repository", required=True)
    parser.add_argument("--commit", required=True)
    parser.add_argument("--run-id", required=True)
    parser.add_argument("--attempt", required=True)
    args = parser.parse_args()
    try:
        build(args)
    except (ValueError, OSError, TypeError, KeyError) as error:
        print(f"Release bundle rejected: {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
