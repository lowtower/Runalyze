"""Qualify the missing D3 annotation input against npm releases without running package scripts."""
import difflib
import hashlib
import json
import re
import subprocess
import sys
import tarfile
import tempfile
from pathlib import Path

PACKAGE = "d3-svg-annotation"
REGISTRY = "https://registry.npmjs.org/"
START = "// ---- assets/js/vendor/d3-annotation.js ----\n"
END = "\n;\n// ---- public/vendor/fontIconPicker/jquery.fonticonpicker.js ----"


def npm(*args):
    return json.loads(subprocess.check_output(
        ["npm", *args, "--registry", REGISTRY, "--fetch-retries=1", "--fetch-timeout=30000", "--json"],
        text=True,
    ))


def original_source():
    source_map = json.loads(Path("public/assets/js/scripts.min.js.map").read_text())
    sources = source_map["sourcesContent"]
    if len(sources) != 1 or sources[0].count(START) != 1:
        raise ValueError("Expected one annotation section in the legacy source map")
    tail = sources[0].split(START, 1)[1]
    if END not in tail:
        raise ValueError("Missing end marker for annotation section")
    return tail.split(END, 1)[0].encode("utf-8")


def sha256(data):
    return hashlib.sha256(data).hexdigest()


def read_distributions(archive):
    with tarfile.open(archive, "r:gz") as package:
        for member in package.getmembers():
            if not member.isfile() or not member.name.startswith("package/"):
                continue
            if not member.name.endswith((".js", ".mjs", ".cjs")):
                continue
            if member.size > 1024 * 1024:
                continue
            with package.extractfile(member) as stream:
                yield member.name, stream.read()


def normalized(data):
    return data.replace(b"\r\n", b"\n").rstrip(b"\n")


def main():
    output = Path(sys.argv[1]).resolve()
    output.mkdir(parents=True, exist_ok=True)
    original = original_source()
    (output / "original.js").write_bytes(original)
    versions = npm("view", PACKAGE, "versions")
    if not isinstance(versions, list) or not versions or any(
        not isinstance(v, str) or not re.fullmatch(r"\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?", v)
        for v in versions
    ):
        raise ValueError("Unexpected npm version list")
    report = {"original": {"size": len(original), "sha256": sha256(original)}, "candidates": []}
    report_file = output / "annotation-qualification.json"
    print(f"Original annotation: {len(original)} bytes, SHA-256 {sha256(original)}", flush=True)
    with tempfile.TemporaryDirectory() as temporary:
        for version in versions:
            result = npm("pack", f"{PACKAGE}@{version}", "--ignore-scripts", "--pack-destination", temporary)
            filename = result[0]["filename"]
            if Path(filename).name != filename:
                raise ValueError("Unexpected npm archive filename")
            archive = Path(temporary) / filename
            for member, data in read_distributions(archive):
                entry = {"version": version, "path": member, "size": len(data),
                         "sha256": sha256(data), "exactMatch": data == original,
                         "lineEndingMatch": normalized(data) == normalized(original)}
                if b"exports.annotation" in data and b"annotationXYThreshold" in data:
                    entry["lineSimilarity"] = round(difflib.SequenceMatcher(
                        None, normalized(original).splitlines(),
                        normalized(data).splitlines(), autojunk=True).ratio(), 6)
                    candidate = output / "distributions" / version / member.removeprefix("package/").replace("/", "__")
                    candidate.parent.mkdir(parents=True, exist_ok=True)
                    candidate.write_bytes(data)
                report["candidates"].append(entry)
                print(json.dumps(entry), flush=True)
            report_file.write_text(json.dumps(report, indent=2) + "\n")
            archive.unlink()
    ranked = sorted((e for e in report["candidates"] if "lineSimilarity" in e),
                    key=lambda e: e["lineSimilarity"], reverse=True)
    (output / "ranked-distributions.json").write_text(json.dumps(ranked, indent=2) + "\n")
    matches = sorted({e["version"] for e in report["candidates"]
                      if e.get("exactMatch") and e["path"] == "package/d3-annotation.js"})
    if len(matches) != 1:
        raise SystemExit(f"Expected a unique exact match; found {matches}. Review the report before selecting a release.")
    (output / "matched-version.txt").write_text(matches[0] + "\n")
    print(f"Exact npm release: {matches[0]}", flush=True)


if __name__ == "__main__":
    main()
