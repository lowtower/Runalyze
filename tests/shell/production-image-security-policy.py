"""Validate image scan evidence and enforce the release severity threshold."""

import argparse
import json
import re
from collections import Counter
from pathlib import Path

DATASTORES = {"db": "mariadb", "redis": "redis"}
TARGETS = ("app", "worker", "worker-poster", "worker-garmin", *DATASTORES)


def validate_datastore_reference(directory: Path, target: str, report: dict) -> None:
    reference = (directory / f"{target}-reference.txt").read_text().strip()
    repository = DATASTORES[target]
    match = re.fullmatch(
        rf"docker\.io/library/{repository}:[^\s@]+@(sha256:[0-9a-f]{{64}})",
        reference,
    )
    if not match:
        raise ValueError(f"{target}: invalid pinned datastore reference")
    digest = match.group(1)
    accepted = {f"{prefix}{repository}@{digest}" for prefix in ("docker.io/library/", "library/", "")}
    if not accepted.intersection(report["Metadata"].get("RepoDigests") or []):
        raise ValueError(f"{target}: scan repository digest mismatch")


def review(directory: Path, enforce: bool = False, summary: Path | None = None, *, datastores_only: bool = False) -> int:
    if enforce and datastores_only:
        raise ValueError("Publication enforcement requires all six production images")
    blocked = False
    rows = []
    for target in (DATASTORES if datastores_only else TARGETS):
        image_id = (directory / f"{target}-image.txt").read_text().strip()
        if not re.fullmatch(r"sha256:[0-9a-f]{64}", image_id):
            raise ValueError(f"{target}: invalid image identity")
        report = json.loads((directory / f"{target}-vulnerabilities.json").read_text())
        if report["Metadata"]["ImageID"] != image_id:
            raise ValueError(f"{target}: scan image identity mismatch")
        if target in DATASTORES:
            validate_datastore_reference(directory, target, report)
        if not report.get("Results"):
            raise ValueError(f"{target}: empty scan results")
        if not any(result.get("Class") == "os-pkgs" and result.get("Packages") for result in report["Results"]):
            raise ValueError(f"{target}: missing operating system package inventory")
        sbom = json.loads((directory / f"{target}-sbom.cdx.json").read_text())
        if sbom.get("bomFormat") != "CycloneDX" or not sbom.get("components"):
            raise ValueError(f"{target}: missing CycloneDX component inventory")
        counts = Counter(
            finding["Severity"]
            for result in report["Results"]
            for finding in result.get("Vulnerabilities") or []
        )
        print(f"{target}: {image_id}: {dict(sorted(counts.items()))}")
        blocked |= bool(counts["HIGH"] or counts["CRITICAL"])
        rows.append(f"| `{target}` | {counts['HIGH']} | {counts['CRITICAL']} |")

    verdict = "Blocked by HIGH or CRITICAL findings." if blocked else "Severity threshold passed."
    heading = "Datastore candidate threshold (not release qualification)" if datastores_only else "GHCR vulnerability threshold"
    print(f"{heading}: {verdict}")
    if summary is not None:
        with summary.open("a", encoding="utf-8") as stream:
            stream.write(f"\n## {heading}\n\n")
            stream.write(f"**{verdict}**\n\n")
            stream.write("| Production image | High | Critical |\n| --- | ---: | ---: |\n")
            stream.write("\n".join(rows) + "\n")
    return int(enforce and blocked)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    parser.add_argument("--enforce", action="store_true")
    parser.add_argument("--summary", type=Path, help="Append the threshold result to a Markdown summary")
    parser.add_argument("--datastores-only", action="store_true", help="Review only datastore evidence; never authorize publication")
    args = parser.parse_args()
    raise SystemExit(review(args.directory, args.enforce, args.summary, datastores_only=args.datastores_only))
