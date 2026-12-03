#!/usr/bin/env bash
set -euo pipefail
umask 077

root="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
[[ "$#" == 5 && "$5" == --confirm-upgrade ]] || {
    echo 'Usage: deploy.sh CURRENT_RELEASE PRIVATE_ENV_FILE PROJECT_NAME BACKUP_DIRECTORY --confirm-upgrade' >&2
    exit 2
}
current="$(realpath -e "$1")"
environment="$(realpath -e "$2")"
project="$3"
destination="$(realpath -e "$4")"
[[ "$project" =~ ^[a-z0-9][a-z0-9_-]*$ && "$current" != "$root" ]] || {
    echo 'Specify an existing project and a different installed release.' >&2
    exit 2
}
[[ -d "$destination" && -O "$destination" && "$(stat -c '%a' "$destination")" == 700 ]] || {
    echo 'Expected a private backup directory (mode 0700).' >&2
    exit 2
}
for directory in "$current" "$root"; do
    [[ "$destination" != "$directory" && "$destination" != "$directory/"* ]] || exit 2
done
engine="${RUNALYZE_CONTAINER_ENGINE:-docker}"
case "$engine" in docker|podman) ;; *) exit 2 ;; esac
export RUNALYZE_CONTAINER_ENGINE="$engine"

fail() {
    echo "Deployment refused: $*" >&2
    exit 1
}

exec 9<"$destination"
flock -n 9 || fail 'Another maintenance operation holds the backup directory lock.'
old=(bash "$current/compose.sh" "$environment" --project-name "$project" --profile garmin)
new=(bash "$root/compose.sh" "$environment" --project-name "$project" --profile garmin)
"${old[@]}" config --quiet
"${new[@]}" config --quiet
# This first upgrade implementation deliberately requires identical Compose
# topology. Changes to storage, credentials or infrastructure need a separate
# reviewed maintenance procedure.
cmp -s "$current/docker-compose.prod.yaml" "$root/docker-compose.prod.yaml" ||
    fail 'Compose topology changed; use a separately reviewed upgrade procedure.'

image_id() {
    local id
    id="$("$engine" image inspect --format '{{.Id}}' "$1")"
    id="${id#sha256:}"
    [[ "$id" =~ ^[0-9a-f]{64}$ ]] || fail 'Invalid local image identity.'
    printf '%s\n' "$id"
}

# Read only validated manifest fields; never source an environment file.
manifest_rows() {
    python3 - "$1/images.json" "$1/release.env" <<'PY'
import json
import re
import sys
from pathlib import Path

manifest = json.loads(Path(sys.argv[1]).read_text())
targets = {"app": ("app", "PROD_APP_IMAGE"), "worker": ("worker-backup", "PROD_BACKUP_IMAGE"),
           "worker-poster": ("worker-poster", "PROD_POSTER_IMAGE"),
           "worker-garmin": ("worker-garmin", "PROD_GARMIN_IMAGE")}
assert manifest["schema_version"] == 1 and manifest["platform"] == "linux/amd64"
assert set(manifest["images"]) == set(targets)
repository = manifest["repository"].lower()
assert re.fullmatch(r"[a-z0-9_.-]+/[a-z0-9_.-]+", repository)
assert re.fullmatch(r"[0-9a-f]{40}", manifest["commit"])
expected_env = {}
for target, (service, variable) in targets.items():
    image = manifest["images"][target]
    reference = image["reference"]
    assert re.fullmatch(re.escape(f"ghcr.io/{repository}-{target}@sha256:") + r"[0-9a-f]{64}", reference)
    assert re.fullmatch(r"sha256:[0-9a-f]{64}", image["image_id"])
    expected_env[variable] = reference
    print(service, reference, image["image_id"][7:])
assert Path(sys.argv[2]).read_text() == "".join(f"{key}={value}\n" for key, value in expected_env.items())
PY
}

old_rows="$(manifest_rows "$current")"
new_rows="$(manifest_rows "$root")"
[[ "$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["repository"].lower())' "$current/images.json")" == "$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["repository"].lower())' "$root/images.json")" ]] ||
    fail 'Release repositories differ.'

container_id() {
    local id
    id="$("${old[@]}" ps -a -q "$1")"
    [[ "$id" =~ ^[0-9a-f]{12,64}$ ]] || fail "Expected one existing $1 container."
    printf '%s\n' "$id"
}

services=(app worker-backup worker-poster)
garmin="$("${old[@]}" ps -a -q worker-garmin)"
if [[ -n "$garmin" ]]; then
    [[ "$garmin" =~ ^[0-9a-f]{12,64}$ ]] || fail 'Expected one Garmin container.'
    [[ "$("$engine" inspect --format '{{.State.Running}}' "$garmin")" == true ]] ||
        fail 'Remove or explicitly resolve the stopped Garmin container before upgrade.'
    services+=(worker-garmin)
fi
while read -r service reference expected; do
    [[ "$(image_id "$reference")" == "$expected" ]] || fail "Installed release image mismatch: $service."
    if [[ "$service" == worker-garmin && -z "$garmin" ]]; then continue; fi
    id="$(container_id "$service")"
    actual="$("$engine" inspect --format '{{.Image}}' "$id")"
    [[ "${actual#sha256:}" == "$expected" ]] || fail "Running container image mismatch: $service."
    [[ "$("$engine" inspect --format '{{.State.Running}}' "$id")" == true ]] ||
        fail "Expected running $service."
done <<< "$old_rows"

# Verify existing data stores against local tags; do not pull them.
declare -A datastore_ids
for service in db redis; do
    id="$(container_id "$service")"
    actual="$("$engine" inspect --format '{{.Image}}' "$id")"
    reference="$("$engine" inspect --format '{{.Config.Image}}' "$id")"
    [[ "$(image_id "$reference")" == "${actual#sha256:}" ]] || fail "Changed local datastore tag: $service."
    [[ "$("$engine" inspect --format '{{.State.Health.Status}}' "$id")" == healthy ]] ||
        fail "Expected healthy $service."
    datastore_ids["$service"]="$id"
done
service_refs="$("${new[@]}" config --format json | python3 -c 'import json,sys; s=json.load(sys.stdin)["services"]; print(s["db"]["image"]); print(s["redis"]["image"])')"
mapfile -t refs <<< "$service_refs"
[[ "${#refs[@]}" == 2 ]] || fail 'Invalid datastore configuration.'
for index in 0 1; do
    service=db
    [[ "$index" == 0 ]] || service=redis
    actual="$("$engine" inspect --format '{{.Image}}' "${datastore_ids[$service]}")"
    [[ "$(image_id "${refs[$index]}")" == "${actual#sha256:}" ]] || fail "Candidate changes $service image."
done
while read -r service reference expected; do
    "$engine" pull "$reference" >&2
    [[ "$(image_id "$reference")" == "$expected" ]] || fail "Downloaded image mismatch: $service."
done <<< "$new_rows"

# The same lock is held from preflight through the final health checks.
# A durable journal remains after failure and requires manual review.
journal="$destination/$project-deployment-$(date -u +%Y%m%dT%H%M%SZ)-$$.log"
printf 'current=%s\ncandidate=%s\nproject=%s\n' "$current" "$root" "$project" > "$journal"
stage=preflight
record() {
    stage="$1"
    printf '%s %s\n' "$(date -u +%FT%TZ)" "$stage" >> "$journal"
    echo "Deployment: $stage" >&2
}
refresh_dependency_gate() {
    local service="$1" status=0
    # Compose's attached event stream can stay open after a Podman container exits.
    timeout --kill-after=10s 120s bash -euc '
        engine="$1"
        service="$2"
        shift 2
        "$@" up --detach --no-deps --force-recreate --no-build --pull never "$service"
        id="$("$@" ps -a -q "$service")"
        if [[ ! "$id" =~ ^[0-9a-f]{12,64}$ ]]; then
            echo "Expected one dependency gate container for $service." >&2
            exit 1
        fi

        exit_code="$("$engine" wait "$id")"
        state="$("$engine" inspect --format "{{.State.Status}}" "$id")"
        if [[ "$state" != exited || "$exit_code" != 0 ]]; then
            echo "Dependency gate $service did not exit successfully (state $state, exit $exit_code)." >&2
            exit 1
        fi
    ' bash "$engine" "$service" "${new[@]}" || status=$?
    if (( status != 0 )); then
        echo "Dependency gate $service failed (status $status, timeout 120s)." >&2
        timeout --kill-after=5s 10s "${new[@]}" ps -a "$service" >&2 || true
        timeout --kill-after=5s 10s "${new[@]}" logs --no-color --tail 100 "$service" >&2 || true
        if ! timeout --kill-after=5s 20s "${new[@]}" stop -t 10 "$service" >&2; then
            echo "Verify $service is stopped before retrying deployment." >&2
        fi
    fi
    return "$status"
}
maintenance=false
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        printf 'failed_stage=%s\nexit_status=%s\n' "$stage" "$status" >> "$journal"
        if [[ "$maintenance" == true ]]; then
            # Stop only application writers. Never restart an old image or
            # delete data automatically, even if a migration has failed.
            "${new[@]}" stop -t 120 "${services[@]}" >&2 || true
        fi
        echo "Deployment failed at $stage. Inspect $journal before recovery." >&2
    fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
record stopping-writers
maintenance=true
"${old[@]}" stop -t 120 "${services[@]}"
# A successful Compose stop does not prove that the processes exited
# gracefully: the engine may have escalated to SIGKILL after its timeout.
for service in "${services[@]}"; do
    id="$(container_id "$service")"
    state="$("$engine" inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$id")"
    printf 'shutdown_%s=%s\n' "$service" "$state" >> "$journal"
    [[ "$state" == 'exited 0' ]] || fail "Unclean shutdown for $service: $state. Inspect outstanding work before retrying."
done
record stopping-datastores
"${old[@]}" stop -t 120 db redis
record backup
# Run the candidate's compatible backup helper against the installed bundle
# via a separate script path. Older installed releases cannot reuse the lock.
backup_path="$(RUNALYZE_MAINTENANCE_LOCK_FD=9 RUNALYZE_BACKUP_RELEASE="$current" bash "$root/backup.sh" "$environment" "$project" "$destination")"
[[ -d "$backup_path" && "$backup_path" == "$destination/"* ]] || fail 'Backup did not produce a completed directory.'
(cd "$backup_path"; sha256sum --strict --check SHA256SUMS >&2)
printf 'backup=%s\n' "$backup_path" >> "$journal"
record starting-datastores
"${new[@]}" start db redis
for service in db redis; do
    ready=false
    for ((attempt=0; attempt<90; attempt++)); do
        if [[ "$("$engine" inspect --format '{{.State.Health.Status}}' "${datastore_ids[$service]}")" == healthy ]]; then
            ready=true
            break
        fi
        sleep 2
    done
    [[ "$ready" == true ]] || fail "Datastore not healthy: $service."
done
record initializing-volumes
"${new[@]}" run --rm --no-deps --pull never volume-init
record migrating
"${new[@]}" run --rm --no-deps --pull never database-check bash docker/prepare-production-database.sh migrate
record checking-schema
"${new[@]}" run --rm --no-deps --pull never database-check bash docker/prepare-production-database.sh check
record refreshing-dependency-gates
refresh_dependency_gate volume-init
refresh_dependency_gate database-check
record starting-application
"${new[@]}" up -d --no-deps --force-recreate --no-build --pull never --wait --wait-timeout 180 "${services[@]}"
record verifying-application
# Compose --wait must include healthy workers, not merely running ones.
for service in "${services[@]}"; do
    id="$("${new[@]}" ps -q "$service")"
    [[ "$id" =~ ^[0-9a-f]{12,64}$ ]] || fail "Expected one running $service container."
    # Some Compose/engine combinations return before the first health probe.
    # Only a genuinely healthy container may pass; a terminal failure is fatal.
    for ((attempt=0; attempt<90; attempt++)); do
        health="$("$engine" inspect --format '{{.State.Health.Status}}' "$id")"
        case "$health" in
            healthy) break ;;
            starting)
                [[ "$("$engine" inspect --format '{{.State.Running}}' "$id")" == true ]] || break
                sleep 2
                ;;
            *) break ;;
        esac
    done
    printf 'health_%s=%s\n' "$service" "$health" >> "$journal"
    [[ "$health" == healthy ]] || fail "Application service not healthy: $service."
done
"${new[@]}" exec -T --user www-data app php bin/console --env=prod --no-interaction about >/dev/null
# Verify the same datastore containers remain in use.
for service in db redis; do
    [[ "$("${new[@]}" ps -q "$service")" == "${datastore_ids[$service]}" ]] || fail "Datastore replaced: $service."
done
record complete
maintenance=false
trap - EXIT INT TERM
printf 'Deployment complete. Backup: %s\nJournal: %s\n' "$backup_path" "$journal"
