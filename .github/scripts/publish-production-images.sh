#!/usr/bin/env bash
set -euo pipefail

output="${1:?Specify a manifest output directory}"
: "${GITHUB_REPOSITORY:?}" "${GITHUB_SHA:?}" "${GITHUB_RUN_ID:?}" "${GITHUB_RUN_ATTEMPT:?}"
[[ "${GITHUB_REF:-}" == refs/heads/main && "${GITHUB_EVENT_NAME:-}" == push ]]
[[ "$GITHUB_SHA" =~ ^[0-9a-f]{40}$ ]]
[[ "$GITHUB_RUN_ID" =~ ^[0-9]+$ && "$GITHUB_RUN_ATTEMPT" =~ ^[0-9]+$ ]]

mkdir -p "$output"
output="$(realpath "$output")"
temporary="$(mktemp -d)"
trap 'rm -rf "$temporary"' EXIT
registry="ghcr.io/${GITHUB_REPOSITORY,,}"
tag="sha-$GITHUB_SHA-run-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"

for target in app worker worker-poster worker-garmin; do
    local_image="runalyze-ci-$target:prod"
    repository="$registry-$target"
    remote_image="$repository:$tag"
    expected="$(docker image inspect --format '{{.Id}}' "$local_image")"
    docker tag "$local_image" "$remote_image"
    docker push "$remote_image" | tee "$temporary/push.log"
    digest="$(sed -nE 's/.*digest: (sha256:[0-9a-f]{64}).*/\1/p' "$temporary/push.log")"
    [[ "$digest" =~ ^sha256:[0-9a-f]{64}$ ]]
    reference="$repository@$digest"

    # Resolve the pushed manifest by digest and verify that it refers to the
    # exact configuration and uncompressed filesystem layers tested in CI.
    docker pull "$reference"
    actual="$(docker image inspect --format '{{.Id}}' "$reference")"
    [[ "$actual" == "$expected" ]] || { echo "Published image mismatch: $target" >&2; exit 1; }
    printf '%s\t%s\t%s\t%s\n' "$target" "$remote_image" "$reference" "$expected" >> "$temporary/images.tsv"
done

python3 - "$temporary/images.tsv" "$output/images.json" <<'PY'
import json
import os
import sys
from pathlib import Path

source, destination = map(Path, sys.argv[1:])
images = {}
for line in source.read_text().splitlines():
    target, tag, reference, image_id = line.split("\t")
    images[target] = {"tag": tag, "reference": reference, "image_id": image_id}
assert set(images) == {"app", "worker", "worker-poster", "worker-garmin"}
manifest = {
    "schema_version": 1,
    "repository": os.environ["GITHUB_REPOSITORY"],
    "commit": os.environ["GITHUB_SHA"],
    "run_id": os.environ["GITHUB_RUN_ID"],
    "run_attempt": os.environ["GITHUB_RUN_ATTEMPT"],
    "platform": "linux/amd64",
    "images": images,
}
destination.write_text(json.dumps(manifest, indent=2) + "\n")
PY

(
    cd "$output"
    sha256sum images.json > SHA256SUMS
)
cat "$output/images.json"
