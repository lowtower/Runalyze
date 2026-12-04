"""Check that the committed browser inventory covers its declared scope."""
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def main():
    inventory = json.loads((ROOT / "docs/security/browser-library-inventory.json").read_text())
    components = inventory["components"]
    paths = [entry["path"] for entry in components]
    if len(paths) != len(set(paths)):
        raise SystemExit("Duplicate browser inventory path")
    expected = {
        str(path.relative_to(ROOT))
        for path in (ROOT / "public/vendor").iterdir()
        if path.is_dir()
    }
    expected.update(
        str(path.relative_to(ROOT))
        for path in (ROOT / "lib").glob("*.js")
        if not path.name.startswith("runalyze.lib")
    )
    expected.update(
        str(path.relative_to(ROOT))
        for path in (ROOT / "lib").glob("flot-*")
        if path.is_dir()
    )
    if set(paths) != expected:
        raise SystemExit(f"Browser inventory mismatch: missing={expected - set(paths)}, extra={set(paths) - expected}")
    for entry in components:
        evidence = ROOT / entry["evidence"]
        if not evidence.is_file():
            raise SystemExit(f"Missing version evidence: {evidence}")
        if entry["version"] is None and entry["versionEvidence"] != "unresolved":
            raise SystemExit(f"Unresolved version must be explicit: {entry['name']}")
    print(f"Browser inventory covers {len(components)} components; advisory status is not a security verdict.")


if __name__ == "__main__":
    main()
