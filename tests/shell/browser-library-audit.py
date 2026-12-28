"""Report known OSV advisories for explicit browser package identities."""
import json
import sys
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = "https://api.osv.dev/v1/querybatch"


def audit(components, query):
    selected = [entry for entry in components if entry["npmPackage"] and entry["version"]]
    queries = [{"package": {"ecosystem": "npm", "name": e["npmPackage"]},
                "version": e["version"]} for e in selected]
    results = query(queries) if queries else []
    if not isinstance(results, list) or len(results) != len(selected):
        raise ValueError("Unexpected OSV result count")
    report = []
    for entry, result in zip(selected, results, strict=True):
        if not isinstance(result, dict) or set(result) - {"vulns"}:
            raise ValueError("Unexpected OSV result structure")
        vulns = result.get("vulns", [])
        if not isinstance(vulns, list) or any(
            not isinstance(v, dict) or not isinstance(v.get("id"), str) or not v["id"]
            for v in vulns
        ):
            raise ValueError("Invalid OSV vulnerability result")
        report.append({**entry, "status": "findings" if vulns else "no-matches",
                       "advisories": vulns})
    report.extend({**entry, "status": "unresolved", "advisories": []}
                  for entry in components if not entry["npmPackage"] or not entry["version"])
    return report


def query_osv(queries):
    request = urllib.request.Request(
        URL, data=json.dumps({"queries": queries}).encode(),
        headers={"Content-Type": "application/json"}, method="POST",
    )
    with urllib.request.urlopen(request, timeout=60) as response:
        return json.load(response)["results"]


def main():
    destination = Path(sys.argv[1])
    destination.parent.mkdir(parents=True, exist_ok=True)
    inventory = json.loads((ROOT / "docs/security/browser-library-inventory.json").read_text())
    report = audit(inventory["components"], query_osv)
    destination.write_text(json.dumps({"policy": "report-only", "source": URL,
                                       "components": report}, indent=2) + "\n")
    for entry in report:
        ids = ", ".join(v["id"] for v in entry["advisories"])
        print(f"{entry['name']} {entry['version']}: {entry['status']} {ids}")
    print("Report-only: no matches does not establish safety or package identity.")


if __name__ == "__main__":
    main()
