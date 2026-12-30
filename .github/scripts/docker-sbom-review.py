# Copyright (c) 2026 lowtower
# SPDX-License-Identifier: AGPL-3.0-only

"""Validate the image SBOM and list packages that need license review."""

import argparse
import json
from pathlib import Path

REQUIRED_PACKAGES = (
    ("deb", "libc6"),
    ("php-composer", "symfony/framework-bundle"),
    ("python", "numpy"),
    ("python", "pillow"),
    ("go-module", "github.com/muktihari/fit"),
)


def review(sbom, spdx, image_id):
    source = sbom.get("source", {})
    if source.get("type") != "image" or source.get("metadata", {}).get("imageID") != image_id:
        raise ValueError("The SBOM does not describe the built Docker image")

    if not spdx.get("spdxVersion", "").startswith("SPDX-") or not spdx.get("packages"):
        raise ValueError("The SPDX document has no packages")

    packages = sbom["artifacts"]
    found = {(package["type"], package["name"].lower()) for package in packages}
    missing = sorted(set(REQUIRED_PACKAGES) - found)
    if missing:
        raise ValueError(f"Missing installed package catalog entries: {missing}")

    no_license = [
        {"name": package["name"], "version": package["version"], "type": package["type"]}
        for package in packages
        if not any(
            license.get("value", "").strip().upper() not in ("", "NOASSERTION", "NONE", "UNKNOWN")
            for license in package.get("licenses") or []
        )
    ]
    return {
        "image_id": image_id,
        "package_count": len(packages),
        "packages_without_detected_license": sorted(
            no_license, key=lambda package: (package["type"], package["name"], package["version"]),
        ),
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    parser.add_argument("image_id")
    args = parser.parse_args()
    sbom = json.loads((args.directory / "sbom.syft.json").read_text())
    spdx = json.loads((args.directory / "sbom.spdx.json").read_text())
    report = review(sbom, spdx, args.image_id)
    (args.directory / "license-review.json").write_text(json.dumps(report, indent=2) + "\n")
    print(f"Cataloged {report['package_count']} installed package entries.")
    print(f"License review entries: {len(report['packages_without_detected_license'])}.")


if __name__ == "__main__":
    main()
