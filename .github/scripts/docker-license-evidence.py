# Copyright (c) 2026 lowtower
# SPDX-License-Identifier: AGPL-3.0-only

"""Archive installed license and notice files without copying the image filesystem."""

import argparse
import hashlib
import json
import re
import sys
import zipfile
from pathlib import Path

DIRECTORIES = (
    "usr/share/doc",
    "usr/share/common-licenses",
    "usr/local/share/doc",
    "opt/venv",
    "var/www/html/vendor",
    "var/www/html/assets/icons/material-symbols-rounded",
    "var/www/html/assets/licenses",
    "var/www/html/public/vendor",
    "var/www/html/data",
    "var/www/html/tools",
    "var/www/html/LICENSES",
)
EXPLICIT_FILES = (
    "usr/local/share/doc/runalyze/ttbincnv/runtime-packages.txt",
    "var/www/html/data/email/disposable-domains.source.json",
    "var/www/html/assets/icons/material-symbols-rounded/source.json",
    "var/www/html/public/build/third-party-licenses.json",
    "var/www/html/public/build/third-party-notices.json",
)
REQUIRED_FILES = (
    "usr/share/doc/libc6/copyright",
    "usr/share/doc/libcurl4t64/copyright",
    "usr/share/doc/libprotobuf-c1/copyright",
    "usr/local/share/doc/runalyze/fit-decoder/LICENSE-muktihari-fit.txt",
    "usr/local/share/doc/runalyze/fit-decoder/LICENSE",
    "usr/local/share/doc/runalyze/fit-decoder/PATENTS",
    "usr/local/share/doc/runalyze/ttbincnv/LICENSE-ttwatch.txt",
    "var/www/html/LICENSES/AGPL-3.0-only.txt",
    "var/www/html/data/email/LICENSE-disposable-domains.txt",
    *EXPLICIT_FILES,
)
NOTICE = re.compile(r"^(licen[cs]es?|copying|copyright|notice|patents)(?:$|[._-])", re.I)


def is_notice(path):
    return (
        NOTICE.match(path.name)
        or any(part.lower() == "licenses" for part in path.parts[:-1])
        or path.is_relative_to(Path("usr/share/common-licenses"))
    )


def collect(root, output):
    root = root.resolve()
    directories = [root / directory for directory in DIRECTORIES]
    candidates = {root / path for path in EXPLICIT_FILES}
    for directory in directories:
        if directory.is_dir() and not directory.is_symlink():
            candidates.update(path for path in directory.rglob("*") if is_notice(path.relative_to(root)))

    # Debian packages may share a documentation directory through a symlink.
    doc = root / "usr/share/doc"
    if doc.is_dir():
        candidates.update(path / "copyright" for path in doc.iterdir() if path.is_dir())

    entries = []
    skipped = []
    with zipfile.ZipFile(output, "w", compression=zipfile.ZIP_DEFLATED) as archive:
        for path in sorted(candidates):
            relative = path.relative_to(root).as_posix()
            try:
                resolved = path.resolve(strict=True)
            except (FileNotFoundError, RuntimeError):
                if path.is_symlink():
                    skipped.append(relative)
                continue
            if not any(resolved.is_relative_to(directory) for directory in directories):
                if relative not in EXPLICIT_FILES or resolved != path:
                    skipped.append(relative)
                    continue
            if not resolved.is_file():
                continue
            contents = resolved.read_bytes()
            archive.writestr(relative, contents)
            entries.append({
                "path": relative,
                "sha256": hashlib.sha256(contents).hexdigest(),
                "size": len(contents),
            })

        present = {entry["path"] for entry in entries if entry["size"] > 0}
        missing = sorted(set(REQUIRED_FILES) - present)
        if missing:
            raise ValueError(f"Missing required image notices: {', '.join(missing)}")

        archive.writestr("index.json", json.dumps({
            "files": entries,
            "skipped": skipped,
        }, indent=2) + "\n")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=Path("/"))
    args = parser.parse_args()
    collect(args.root, sys.stdout.buffer)


if __name__ == "__main__":
    main()
