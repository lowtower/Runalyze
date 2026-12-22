"""Validate image scan evidence and enforce the release severity threshold."""

import argparse
import json
import re
from collections import Counter
from pathlib import Path

BLOCKING_SEVERITIES = ("HIGH", "CRITICAL")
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


def collect_findings(target: str, report: dict) -> Counter:
    """Count HIGH and CRITICAL findings per package and available fix."""
    findings = Counter()
    for result in report["Results"]:
        for finding in result.get("Vulnerabilities") or []:
            if finding["Severity"] not in BLOCKING_SEVERITIES:
                continue
            source = "OS" if result.get("Class") == "os-pkgs" else result.get("Target", "unknown")
            findings[(
                target,
                finding.get("PkgName", "unknown"),
                finding.get("InstalledVersion", "unknown"),
                finding.get("FixedVersion", ""),
                finding.get("Status", "unknown"),
                finding.get("VulnerabilityID", "unknown"),
                finding["Severity"],
                source,
            )] += 1
    return findings


def group_findings(findings: Counter) -> list[tuple]:
    """Group identical packages across images, with fixable findings first."""
    groups = {}
    for (target, package, installed, fixed, status, vulnerability, severity, source), count in findings.items():
        group = groups.setdefault((package, installed, source), {
            "targets": set(), "fixed": set(), "status": set(), "ids": set(), "count": 0, "fixable": 0,
        })
        group["targets"].add(target)
        group["status"].add(status)
        group["ids"].add(f"{vulnerability} ({severity})" if severity == "CRITICAL" else vulnerability)
        group["count"] += count
        if fixed:
            group["fixed"].add(fixed)
            group["fixable"] += count
    rows = []
    for (package, installed, source), group in groups.items():
        rows.append((
            package, installed, source, ", ".join(target for target in TARGETS if target in group["targets"]),
            group["count"], group["fixable"], "; ".join(sorted(group["fixed"])) or "none",
            ", ".join(sorted(group["status"])), ", ".join(sorted(group["ids"])),
        ))
    return sorted(rows, key=lambda row: (-row[5], -row[4], row[0], row[1]))


def review(directory: Path, enforce: bool = False, summary: Path | None = None, *, datastores_only: bool = False) -> int:
    if enforce and datastores_only:
        raise ValueError("Publication enforcement requires all six production images")
    blocked = False
    rows = []
    findings = Counter()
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
        target_findings = collect_findings(target, report)
        fixable = sum(count for finding, count in target_findings.items() if finding[3])
        findings += target_findings
        rows.append(f"| `{target}` | {counts['HIGH']} | {counts['CRITICAL']} | {fixable} |")

    verdict = "Blocked by HIGH or CRITICAL findings." if blocked else "Severity threshold passed."
    heading = "Datastore candidate threshold (not release qualification)" if datastores_only else "GHCR vulnerability threshold"
    print(f"{heading}: {verdict}")
    packages = group_findings(findings)
    print("HIGH and CRITICAL findings: package | installed | source | images | findings | fixable | fixed in | status | IDs")
    for row in packages:
        print("  " + " | ".join(str(value) for value in row))
    if summary is not None:
        with summary.open("a", encoding="utf-8") as stream:
            stream.write(f"\n## {heading}\n\n")
            stream.write(f"**{verdict}**\n\n")
            stream.write("| Production image | High | Critical | With available fix |\n| --- | ---: | ---: | ---: |\n")
            stream.write("\n".join(rows) + "\n")
            if packages:
                stream.write("\n| Package | Installed | Source | Images | Findings | With available fix | Fixed in |\n")
                stream.write("| --- | --- | --- | --- | ---: | ---: | --- |\n")
                for row in packages:
                    stream.write("| " + " | ".join(str(value) for value in row[:7]) + " |\n")
    return int(enforce and blocked)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    parser.add_argument("--enforce", action="store_true")
    parser.add_argument("--summary", type=Path, help="Append the threshold result to a Markdown summary")
    parser.add_argument("--datastores-only", action="store_true", help="Review only datastore evidence; never authorize publication")
    args = parser.parse_args()
    raise SystemExit(review(args.directory, args.enforce, args.summary, datastores_only=args.datastores_only))
