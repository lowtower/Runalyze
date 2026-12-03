#!/usr/bin/env bash
set -euo pipefail

output="${1:?Specify an output directory}"
mkdir -p "$output"
output="$(realpath "$output")"
temporary="$(mktemp -d)"
trap 'rm -rf "$temporary"' EXIT
cd "$temporary"
export TRIVY_CACHE_DIR="$temporary/cache"

trivy --version > "$output/trivy-version.txt"
trivy image --download-db-only
status=0
for target in app worker worker-poster worker-garmin; do
    image="runalyze-ci-$target:prod"
    if ! docker image inspect --format '{{.Id}}' "$image" > "$output/$target-image.txt"; then
        status=1
        continue
    fi
    if ! trivy image --image-src docker --skip-db-update --scanners vuln \
        --list-all-pkgs --format json --output "$output/$target-vulnerabilities.json" "$image"; then
        status=1
        continue
    fi
    if ! trivy convert --format cyclonedx --output "$output/$target-sbom.cdx.json" "$output/$target-vulnerabilities.json"; then
        status=1
    fi
done

(( status == 0 )) || exit "$status"
summary=()
if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    summary=(--summary "$GITHUB_STEP_SUMMARY")
fi
python3 "$OLDPWD/tests/shell/production-image-security-policy.py" "$output" "${summary[@]}"
