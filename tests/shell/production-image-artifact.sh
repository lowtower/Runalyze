#!/usr/bin/env bash
set -euo pipefail

mode="${1:?Specify save or load}"
directory="${2:?Specify an artifact directory}"
group="${3:?Specify app or workers}"
case "$group" in
    app) targets=(app) ;;
    workers) targets=(worker worker-poster worker-garmin) ;;
    *) echo "Unsupported image group: $group" >&2; exit 2 ;;
esac
images=()
for target in "${targets[@]}"; do
    images+=("runalyze-ci-$target:prod")
done

case "$mode" in
    save)
        mkdir -p "$directory"
        cd "$directory"
        docker image inspect --format '{{.Id}}' "${images[@]}" > image-ids.txt
        docker save "${images[@]}" | gzip -1 > images.tar.gz
        sha256sum images.tar.gz image-ids.txt > SHA256SUMS
        ;;
    load)
        cd "$directory"
        sha256sum --strict --check SHA256SUMS
        docker load -i images.tar.gz
        actual="$(docker image inspect --format '{{.Id}}' "${images[@]}")"
        if [[ "$actual" != "$(cat image-ids.txt)" ]]; then
            echo "Loaded image IDs do not match the recorded build IDs." >&2
            exit 1
        fi
        ;;
    *)
        echo "Unsupported artifact operation: $mode" >&2
        exit 2
        ;;
esac
