"""Inventory installed Python distributions without importing application packages."""

import importlib.metadata
import json
import re
import sys
from pathlib import Path


def inventory(distributions):
    records = {}
    for distribution in distributions:
        name = distribution.metadata["Name"]
        version = distribution.version
        if not name or not re.fullmatch(r"[A-Za-z0-9_.-]+", name):
            raise ValueError(f"Invalid distribution name: {name!r}")
        if not version or not re.fullmatch(r"[^\s]+", version):
            raise ValueError(f"Invalid distribution version: {version!r}")
        canonical = re.sub(r"[-_.]+", "-", name).lower()
        if canonical in records:
            raise ValueError(f"Duplicate distribution: {name}")
        direct = distribution.read_text("direct_url.json")
        if direct is not None:
            source = json.loads(direct)
            if source.get("dir_info", {}).get("editable") or "dir_info" not in source:
                raise ValueError(f"Unexpected direct source for {name}: {source}")
            url = source["url"]
            if not isinstance(url, str) or not re.fullmatch(r"\S+", url):
                raise ValueError(f"Invalid source URL for {name}")
            records[canonical] = f"{canonical} @ {url}"
        else:
            records[canonical] = f"{canonical}=={version}"
    if not records:
        raise ValueError("Empty Python distribution inventory")
    if "pip" in records:
        raise ValueError("Unexpected pip distribution in production")
    return [records[name] for name in sorted(records)]


if __name__ == "__main__":
    if sys.prefix == sys.base_prefix or Path(sys.prefix) != Path("/opt/venv"):
        raise SystemExit("Expected the production Python virtual environment")
    print("\n".join(inventory(importlib.metadata.distributions())))
