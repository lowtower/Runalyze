#!/usr/bin/env bash
set -euo pipefail

output="${1:?Specify an output directory}"
mkdir -p "$output"
output="$(realpath "$output")"
temporary="$(mktemp -d)"
trap 'rm -rf "$temporary"' EXIT

# Keep the audit tool separate from the application and its production images.
python3 -m venv "$temporary/audit"
"$temporary/audit/bin/python" -m pip install --disable-pip-version-check 'pip-audit==2.10.1'
auditor="$temporary/audit/bin/pip-audit"
"$auditor" --version

status=0
for target in worker-poster worker-garmin; do
    image="runalyze-ci-$target:prod"
    docker image inspect --format '{{.Id}}' "$image" > "$output/$target-image.txt"

    # Audit all installed distributions, including transitive dependencies, without pip.
    # No installation or resolution takes place inside the production image.
    docker run --rm -i --network none --read-only --cap-drop ALL \
        --security-opt no-new-privileges:true --user www-data \
        --entrypoint /opt/venv/bin/python "$image" -I - \
        < "$(dirname "${BASH_SOURCE[0]}")/production-python-inventory.py" \
        > "$output/$target-inventory.txt"
    test -s "$output/$target-inventory.txt"

    # The poster fork is installed from the local Composer source checkout,
    # not PyPI. Preserve its direct URL in the inventory and report the gap.
    # Only this exact local project is excluded from the PyPI lookup.
    python3 - "$target" "$output" <<'PY'
from pathlib import Path
import re
import sys

target, directory = sys.argv[1:]
directory = Path(directory)
lines = (directory / f"{target}-inventory.txt").read_text().splitlines()
requirements = []
excluded = []
for line in lines:
    if target == "worker-poster" and re.fullmatch(
        r"gpxtrackposter @ file:///var/www/html/vendor/runalyze/gpxtrackposter/?", line,
        re.IGNORECASE,
    ):
        excluded.append(line)
    else:
        if not re.fullmatch(r"[A-Za-z0-9_.-]+==\S+", line):
            raise SystemExit(f"Unexpected non-pinned Python dependency: {line}")
        requirements.append(line)

if not requirements:
    raise SystemExit("Empty Python dependency inventory")
if target == "worker-poster" and len(excluded) != 1:
    raise SystemExit("Expected exactly one local GpxTrackPoster dependency")

(directory / f"{target}-requirements.txt").write_text("\n".join(requirements) + "\n")
(directory / f"{target}-not-audited.txt").write_text(
    "\n".join(f"{line}: local fork, requires source review" for line in excluded) + "\n"
)
for line in excluded:
    print(f"Not covered by PyPI advisory audit: {line}")
PY

    # Compare the complete installed runtime inventory with the committed lock.
    lock="$(dirname "${BASH_SOURCE[0]}")/../../docker/python/${target#worker-}.lock"
    if ! diff -u <(grep -vE '^[[:space:]]*(#|$)' "$lock" | LC_ALL=C sort) \
        <(LC_ALL=C sort "$output/$target-requirements.txt"); then
        echo "Installed Python runtime differs from $lock." >&2
        status=1
    fi

    if ! "$auditor" --strict --no-deps --disable-pip --progress-spinner off \
        --requirement "$output/$target-requirements.txt" --format json \
        --output "$output/$target-audit.json"; then
        status=1
    fi
    if [[ -s "$output/$target-audit.json" ]]; then
        cat "$output/$target-audit.json"
        printf '\n'
    else
        echo "Missing audit report for $target." >&2
        status=1
    fi
done

exit "$status"
