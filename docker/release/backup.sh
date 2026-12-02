#!/usr/bin/env bash
set -euo pipefail
umask 077

root="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
if [[ -n "${RUNALYZE_BACKUP_RELEASE:-}" ]]; then
    root="$(realpath -e "$RUNALYZE_BACKUP_RELEASE")"
fi
[[ "$#" == 3 ]] || {
    echo 'Usage: backup.sh PRIVATE_ENV_FILE PROJECT_NAME BACKUP_DIRECTORY' >&2
    exit 2
}
environment="$(realpath -e "$1")"
project="$2"
destination="$(realpath -e "$3")"
[[ "$project" =~ ^[a-z0-9][a-z0-9_-]*$ ]] || { echo 'Invalid Compose project name.' >&2; exit 2; }
[[ -d "$destination" && -O "$destination" && "$(stat -c '%a' "$destination")" == 700 ]] || {
    echo 'Use an existing private backup directory owned by the operator (mode 0700).' >&2
    exit 2
}
[[ "$destination" != "$root" && "$destination" != "$root/"* ]] || {
    echo 'Keep backups outside the release directory.' >&2
    exit 2
}

engine="${RUNALYZE_CONTAINER_ENGINE:-docker}"
case "$engine" in
    docker|podman) ;;
    *) echo 'Select docker or podman.' >&2; exit 2 ;;
esac
compose=(bash "$root/compose.sh" "$environment" --project-name "$project" --profile garmin)

fail() {
    echo "Backup refused: $*" >&2
    exit 1
}

# Use the same private backup directory across releases. This is a cooperative
# host-local lock, not protection against independent container-engine actions.
if [[ "${RUNALYZE_MAINTENANCE_LOCK_FD:-}" == 9 ]]; then
    [[ /proc/self/fd/9 -ef "$destination" ]] || fail 'Inherited maintenance lock points to another directory.'
else
    exec 9<"$destination"
fi
flock -n 9 || fail 'Another maintenance operation holds the backup directory lock.'
"${compose[@]}" config --quiet

# Discover the exact existing volume attachments, rather than silently
# creating missing volumes or relying solely on Compose naming conventions.
container() {
    local id
    id="$("${compose[@]}" ps -a -q "$1")"
    [[ "$id" =~ ^[0-9a-f]{12,64}$ ]] || fail "Expected one existing $1 container."
    printf '%s\n' "$id"
}

app="$(container app)"
initializer="$(container volume-init)"
database="$(container db)"
redis="$(container redis)"

for id in "$database" "$redis"; do
    [[ "$("$engine" inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$id")" == 'exited 0' ]] ||
        fail 'Database and Redis must have completed a clean shutdown.'
done

release_image() {
    local variable="$1" reference id
    reference="$(sed -n "s/^$variable=//p" "$root/release.env")"
    [[ "$reference" =~ ^ghcr\.io/[a-z0-9_.-]+/[a-z0-9_.-]+@sha256:[0-9a-f]{64}$ ]] ||
        fail "Expected an immutable reference for $variable."
    id="$("$engine" image inspect --format '{{.Id}}' "$reference")"
    [[ "${id#sha256:}" =~ ^[0-9a-f]{64}$ ]] || fail "Invalid image ID for $variable."
    printf '%s\n' "$id"
}

app_image="$(release_image PROD_APP_IMAGE)"
actual_image="$("$engine" inspect --format '{{.Image}}' "$app")"
[[ "${app_image#sha256:}" == "${actual_image#sha256:}" ]] ||
    fail 'The selected release does not match the existing app container.'

declare -A volumes
record_volume() {
    local key="$1" id="$2" path="$3" mount
    mount="$("$engine" inspect --format "{{range .Mounts}}{{if eq .Destination \"$path\"}}{{.Type}} {{.Name}}{{end}}{{end}}" "$id")"
    [[ "$mount" == "volume ${project}_$key" ]] ||
        fail "Unexpected or missing named volume for $key."
    volumes["$key"]="${project}_$key"
    "$engine" volume inspect "${volumes[$key]}" >/dev/null
}

record_volume app-data "$initializer" /mnt/runalyze-volumes/data
for key in app-var backup-var poster-var garmin-var; do
    record_volume "$key" "$initializer" "/mnt/runalyze-volumes/$key"
done
record_volume database-data "$database" /var/lib/mysql
record_volume redis-data "$redis" /data

keys=(app-data app-var backup-var poster-var garmin-var database-data redis-data)
assert_offline() {
    local key users running
    running="$("${compose[@]}" ps -q)"
    [[ -z "$running" ]] || fail 'Stop all project services before backup.'
    for key in "${keys[@]}"; do
        users="$("$engine" ps -q --filter "volume=${volumes[$key]}")"
        [[ -z "$users" ]] || fail "Volume $key is in use by a running container."
    done
}
assert_offline

temporary="$(mktemp -d "$destination/.partial.XXXXXXXX")"
trap 'rm -rf -- "$temporary"' EXIT
timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
final="$destination/$project-$timestamp-${temporary##*.}"
printf 'format=runalyze-cold-backup-v1\nproject=%s\nengine=%s\ncreated_utc=%s\n' "$project" "$engine" "$timestamp" > "$temporary/metadata.txt"
for service in app db redis worker-backup worker-poster worker-garmin; do
    id="$("${compose[@]}" ps -a -q "$service")"
    if [[ -z "$id" && "$service" == worker-garmin ]]; then
        continue
    fi
    [[ "$id" =~ ^[0-9a-f]{12,64}$ ]] || fail "Expected one existing $service container."
    state="$("$engine" inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$id")"
    [[ "$state" == 'exited 0' ]] || fail "Unclean shutdown for $service: $state."
    image="$("$engine" inspect --format '{{.Image}}' "$id")"
    case "$service" in
        app) expected="$app_image" ;;
        worker-backup) expected="$(release_image PROD_BACKUP_IMAGE)" ;;
        worker-poster) expected="$(release_image PROD_POSTER_IMAGE)" ;;
        worker-garmin) expected="$(release_image PROD_GARMIN_IMAGE)" ;;
        db|redis) expected="$image" ;;
    esac
    [[ "${expected#sha256:}" == "${image#sha256:}" ]] || fail "Release image mismatch for $service."
    printf '%s_image=%s\n' "$service" "$image" >> "$temporary/metadata.txt"
    "$engine" image inspect --format "{{json .RepoDigests}}" "$image" > "$temporary/$service-repo-digests.json"
done
cp -- "$root/images.json" "$root/release.env" "$root/docker-compose.prod.yaml" "$temporary/"

for key in "${keys[@]}"; do
    assert_offline
    echo "Archiving $key..." >&2
    # The helper uses only a read-only mount of an existing named volume.
    # It runs without a network or access to host paths or deployment secrets.
    "$engine" run --rm --pull never --network none --read-only --user 0:0 \
        --cap-drop ALL --cap-add DAC_OVERRIDE --security-opt no-new-privileges:true \
        --mount "type=volume,source=${volumes[$key]},target=/backup,readonly,volume-nocopy" \
        --entrypoint tar "$app_image" --numeric-owner --acls --xattrs --one-file-system \
        -C /backup -czf - . > "$temporary/$key.tar.gz"
    tar -tzf "$temporary/$key.tar.gz" >/dev/null
    printf '%s_volume=%s\n' "$key" "${volumes[$key]}" >> "$temporary/metadata.txt"
done
assert_offline
(
    cd "$temporary"
    sha256sum -- *.tar.gz *-repo-digests.json metadata.txt images.json release.env docker-compose.prod.yaml > SHA256SUMS
    sha256sum --strict --check SHA256SUMS >&2
)
[[ ! -e "$final" ]] || fail 'Backup destination already exists.'
mv -T -- "$temporary" "$final"
trap - EXIT
printf '%s\n' "$final"
