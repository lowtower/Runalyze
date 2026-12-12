"""Enforce the Symfony framework minor selected by the Composer manifest."""

import argparse
import json
import re
import sys
from pathlib import Path


INDEPENDENT_PACKAGES = {
    "symfony/flex",
    "symfony/monolog-bundle",
    "symfony/reprise",
}
PHPUNIT_BRIDGE = "symfony/phpunit-bridge"


def is_framework_package(name: str) -> bool:
    return (
        name.startswith("symfony/")
        and name not in INDEPENDENT_PACKAGES
        and name != PHPUNIT_BRIDGE
        and not name.startswith("symfony/polyfill-")
        and not name.endswith("-contracts")
    )


def violations(manifest: dict, lock: dict) -> list[str]:
    constraint = manifest["extra"]["symfony"]["require"]
    match = re.fullmatch(r"(\d+\.\d+)\.\*", constraint)
    if not match:
        raise ValueError("extra.symfony.require must select one minor (for example 8.1.*)")

    version_pattern = re.compile(r"v?" + re.escape(match.group(1)) + r"\.\d+")
    errors = []

    for section in ("require", "require-dev"):
        for name, requirement in manifest.get(section, {}).items():
            if name == PHPUNIT_BRIDGE and section == "require":
                errors.append(f"{section}: {name} must remain development-only")
            elif is_framework_package(name) and requirement != constraint:
                errors.append(f"{section}: {name} requires {requirement}, expected {constraint}")

    framework_packages = 0
    for section in ("packages", "packages-dev"):
        for package in lock[section]:
            name = package["name"]
            if name == PHPUNIT_BRIDGE and section == "packages":
                errors.append(f"{section}: {name} must remain development-only")
            elif is_framework_package(name):
                framework_packages += 1
                version = package["version"]
                if not version_pattern.fullmatch(version):
                    errors.append(f"{section}: {name} is {version}, expected {constraint}")

    if framework_packages == 0:
        errors.append("No Symfony framework packages found in composer.lock")

    return errors


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=Path("."))
    args = parser.parse_args()
    try:
        manifest = json.loads((args.root / "composer.json").read_text(encoding="utf-8"))
        lock = json.loads((args.root / "composer.lock").read_text(encoding="utf-8"))
        errors = violations(manifest, lock)
    except (OSError, ValueError, KeyError, TypeError) as error:
        print(f"Invalid Symfony version policy input: {error}", file=sys.stderr)
        return 1

    if errors:
        print("\n".join(errors), file=sys.stderr)
        return 1

    print(f"Symfony framework version policy passed ({manifest['extra']['symfony']['require']}).")
    return 0


if __name__ == "__main__":
    sys.exit(main())
