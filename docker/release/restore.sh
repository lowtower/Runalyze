#!/usr/bin/env bash
set -euo pipefail
umask 077

root="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
[[ "$#" == 4 ]] || {
    echo 'Usage: restore.sh PRIVATE_ENV_FILE BACKUP_DIRECTORY RECOVERY_PROJECT --confirm-new-volumes' >&2
    exit 2
}
environment="$(realpath -e "$1")"
backup="$(realpath -e "$2")"
project="$3"
[[ "$4" == --confirm-new-volumes && "$project" =~ ^[a-z0-9][a-z0-9_-]*-recovery(-[a-z0-9]+)?$ ]] || {
    echo 'Specify a new recovery project ending in -recovery or -recovery-<identifier> and confirm new volumes.' >&2
    exit 2
}
engine="${RUNALYZE_CONTAINER_ENGINE:-docker}"
case "$engine" in
    docker|podman) ;;
    *) echo 'Select docker or podman.' >&2; exit 2 ;;
esac

fail() {
    echo "Restore refused: $*" >&2
    exit 1
}

keys=(app-data app-var backup-var poster-var garmin-var database-data redis-data)
[[ -d "$backup" && -O "$backup" && "$(stat -c '%a' "$backup")" == 700 ]] ||
    fail 'Expected a private backup directory owned by the operator (mode 0700).'
parent="$(dirname "$backup")"
exec 9<"$parent"
flock -n 9 || fail 'Another maintenance operation holds the backup directory lock.'

# Use the same verified release and operator configuration as the backup.
compose=(bash "$root/compose.sh" "$environment" --project-name "$project" --profile garmin)
"${compose[@]}" config --quiet
required=(metadata.txt images.json release.env docker-compose.prod.yaml SHA256SUMS)
for key in "${keys[@]}"; do
    required+=("$key.tar.gz")
done
for service in app db redis worker-backup worker-poster; do
    required+=("$service-repo-digests.json")
done
if [[ -e "$backup/worker-garmin-repo-digests.json" ]]; then
    required+=(worker-garmin-repo-digests.json)
fi
for file in "${required[@]}"; do
    [[ -f "$backup/$file" && ! -L "$backup/$file" ]] || fail "Missing or unsafe backup file: $file."
done
(
    cd "$backup"
    # Accept only the expected set of regular files and checksum entries.
    for file in * .[!.]* ..?*; do
        [[ -e "$file" || -L "$file" ]] || continue
        found=false
        for expected in "${required[@]}"; do
            if [[ "$file" == "$expected" ]]; then found=true; break; fi
        done
        [[ "$found" == true ]] || fail "Unexpected backup file: $file."
    done
    expected_sums=()
    for file in "${required[@]}"; do
        [[ "$file" == SHA256SUMS ]] || expected_sums+=("$file")
    done
    expected="$(printf '%s\n' "${expected_sums[@]}" | LC_ALL=C sort)"
    actual="$(sed -nE 's/^[0-9a-f]{64}  ([a-z0-9.-]+)$/\1/p' SHA256SUMS | LC_ALL=C sort)"
    [[ "$actual" == "$expected" && "$(wc -l < SHA256SUMS)" == "${#expected_sums[@]}" ]] ||
        fail 'Unexpected checksum entries.'
    sha256sum --strict --check SHA256SUMS >&2
)
for file in images.json release.env docker-compose.prod.yaml; do
    cmp -s "$root/$file" "$backup/$file" || fail "Backup release mismatch: $file."
done

metadata() {
    local value
    value="$(sed -n "s/^$1=//p" "$backup/metadata.txt")"
    [[ -n "$value" && "$value" != *$'\n'* ]] || fail "Invalid metadata field: $1."
    printf '%s\n' "$value"
}
[[ "$(metadata format)" == runalyze-cold-backup-v1 ]] || fail 'Unsupported backup format.'
source_project="$(metadata project)"
[[ "$source_project" =~ ^[a-z0-9][a-z0-9_-]*$ && "$project" != "$source_project" ]] ||
    fail 'Recovery project must differ from the original project.'
[[ "$(metadata engine)" == "$engine" ]] || fail 'Use the same container engine as the backup.'

# Reject reused volumes and existing project containers before any write.
assert_new_project() {
    local existing
    existing="$("$engine" ps -a -q --filter "label=com.docker.compose.project=$project")"
    [[ -z "$existing" ]] || fail 'Recovery project already has containers.'
    existing="$("$engine" ps -a -q --filter "label=io.podman.compose.project=$project")"
    [[ -z "$existing" ]] || fail 'Recovery project already has containers.'
    existing="$("$engine" volume ls --format '{{.Name}}')"
    for key in "${keys[@]}"; do
        if grep -Fxq "${project}_$key" <<< "$existing"; then
            fail "Recovery volume already exists: ${project}_$key."
        fi
    done
}
assert_new_project

# Physical database and Redis archives require the exact original images.
# Verify local references; do not pull mutable tags or recreate services here.
verify_image() {
    local service="$1" reference="$2" expected actual
    expected="$(metadata "${service}_image")"
    [[ "${expected#sha256:}" =~ ^[0-9a-f]{64}$ ]] || fail "Invalid image ID for $service."
    actual="$("$engine" image inspect --format '{{.Id}}' "$reference")"
    [[ "${actual#sha256:}" == "${expected#sha256:}" ]] || fail "Image mismatch for $service."
}
release_reference() {
    sed -n "s/^$1=//p" "$root/release.env"
}
app_reference="$(release_reference PROD_APP_IMAGE)"
verify_image app "$app_reference"
verify_image worker-backup "$(release_reference PROD_BACKUP_IMAGE)"
verify_image worker-poster "$(release_reference PROD_POSTER_IMAGE)"
if [[ -f "$backup/worker-garmin-repo-digests.json" ]]; then
    verify_image worker-garmin "$(release_reference PROD_GARMIN_IMAGE)"
fi
# Resolve the actual service image names from the verified Compose file so
# future upstream tag changes cannot silently select a different image.
service_images="$("${compose[@]}" config --format json | python3 -c 'import json, sys; services=json.load(sys.stdin)["services"]; print(services["db"]["image"]); print(services["redis"]["image"])')"
mapfile -t service_references <<< "$service_images"
[[ "${#service_references[@]}" == 2 ]] || fail 'Expected database and Redis image references.'
verify_image db "${service_references[0]}"
verify_image redis "${service_references[1]}"
app_image="$("$engine" image inspect --format '{{.Id}}' "$app_reference")"

# Validate every archive before creating any volume. The host Python check
# rejects path traversal, device nodes and links escaping the archive root.
for key in "${keys[@]}"; do
    [[ "$(metadata "${key}_volume")" == "${source_project}_$key" ]] ||
        fail "Unexpected source volume metadata: $key."
    python3 - "$backup/$key.tar.gz" <<'PY'
import posixpath
import sys
import tarfile

with tarfile.open(sys.argv[1], "r:gz") as archive:
    seen = set()
    links = set()
    hardlinks = {}
    regular = set()
    members = []
    for member in archive:
        name = posixpath.normpath(member.name)
        if member.name.startswith("/") or name == ".." or name.startswith("../"):
            raise SystemExit("Unsafe archive member path")
        if name in seen:
            raise SystemExit("Duplicate archive member")
        seen.add(name)
        if not (member.isfile() or member.isdir() or member.issym() or member.islnk()):
            raise SystemExit("Unsupported archive member type")
        if member.issym() or member.islnk():
            base = posixpath.dirname(name) if member.issym() else ""
            target = posixpath.normpath(posixpath.join(base, member.linkname))
            if member.linkname.startswith("/") or target == ".." or target.startswith("../"):
                raise SystemExit("Unsafe archive link")
            links.add(name)
            if member.islnk():
                hardlinks[name] = target
        elif member.isfile():
            regular.add(name)
        members.append(name)
    if "." not in seen:
        raise SystemExit("Missing archive root")
    for target in hardlinks.values():
        if target not in regular:
            raise SystemExit("Hardlink target is not a regular archive member")
    for name in members:
        parent = posixpath.dirname(name)
        while parent not in ("", "."):
            if parent in links:
                raise SystemExit("Archive member beneath a link")
            parent = posixpath.dirname(parent)
PY
    tar -tzf "$backup/$key.tar.gz" >/dev/null
done
assert_new_project

# Deliberately leave any partially restored volumes for operator inspection.
# Never delete a volume automatically, including after a failed extraction.
trap 'status=$?; if [[ "$status" != 0 ]]; then echo "Restore incomplete; inspect the recovery volumes. Do not start the project." >&2; fi' EXIT
for key in "${keys[@]}"; do
    volume="${project}_$key"
    "$engine" volume create --label "com.docker.compose.project=$project" \
        --label "com.docker.compose.volume=$key" "$volume" >/dev/null
    "$engine" run --rm -i --pull never --network none --read-only --user 0:0 \
        --cap-drop ALL --cap-add DAC_OVERRIDE --cap-add CHOWN --cap-add FOWNER --cap-add FSETID \
        --security-opt no-new-privileges:true \
        --mount "type=volume,source=$volume,target=/restore,volume-nocopy" \
        --entrypoint bash "$app_image" -euc '
            [[ -z "$(find /restore -mindepth 1 -maxdepth 1 -print -quit)" ]] ||
                { echo "Recovery volume is not empty." >&2; exit 1; }
            exec tar --numeric-owner --same-owner --same-permissions --acls --xattrs \
                --keep-old-files -C /restore -xzf -
        ' < "$backup/$key.tar.gz"
    echo "Restored $key." >&2
done
trap - EXIT
printf 'Recovery volumes restored for %s. No services started. Verify recovery before switching traffic.\n' "$project"
