#!/usr/bin/env bash
set -euo pipefail

output="${1:?Specify an output directory}"
mkdir -p "$output"
output="$(realpath "$output")"
repository="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
temporary="$(mktemp -d)"
trap 'rm -rf "$temporary"' EXIT
cd "$temporary"
export TRIVY_CACHE_DIR="$temporary/cache"

# Resolve the exact pinned datastore references from the shipped Compose file.
# Do not read operator credentials or allow inherited deployment overrides.
for variable in ${!PROD_@}; do
    unset "$variable"
done
cat > "$temporary/prod.env" <<'ENV'
PROD_APP_SECRET=fixture-secret-not-for-real-use
PROD_DATABASE_PASSWORD=fixture-database-password
PROD_DB_ROOT_PASSWORD=fixture-database-root-password
PROD_PUBLIC_URL=https://runalyze.example.invalid
PROD_APP_IMAGE=runalyze-ci-app:prod
PROD_BACKUP_IMAGE=runalyze-ci-worker:prod
PROD_POSTER_IMAGE=runalyze-ci-worker-poster:prod
PROD_GARMIN_IMAGE=runalyze-ci-worker-garmin:prod
ENV
docker compose --env-file "$temporary/prod.env" -f "$repository/docker-compose.prod.yaml" \
    config --format json > "$temporary/compose.json"
declare -A datastore_images
for target in db redis; do
    image="$(python3 -c 'import json, sys; print(json.load(open(sys.argv[1]))["services"][sys.argv[2]]["image"])' "$temporary/compose.json" "$target")"
    if [[ ! "$image" =~ ^docker\.io/library/[^[:space:]@]+@sha256:[0-9a-f]{64}$ ]]; then
        echo "$target: expected a digest-pinned upstream image" >&2
        exit 1
    fi
    docker pull --platform linux/amd64 "$image"
    datastore_images[$target]="$image"
    printf '%s\n' "$image" > "$output/$target-reference.txt"
done

trivy --version > "$output/trivy-version.txt"
trivy image --download-db-only
status=0
for target in app worker worker-poster worker-garmin db redis; do
    image="${datastore_images[$target]:-runalyze-ci-$target:prod}"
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
python3 "$repository/tests/shell/production-image-security-policy.py" "$output" "${summary[@]}"
