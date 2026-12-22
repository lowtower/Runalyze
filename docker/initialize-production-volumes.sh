#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html
source docker/runalyze-entrypoint-common.sh
validate_image_environment
[[ "$APP_ENV" == prod ]] || { log 'ERROR: Volume initialization requires a production image.' >&2; exit 1; }

volume_root=/mnt/runalyze-volumes
read -r -a volume_names <<< "${RUNTIME_VOLUMES:-data app-var backup-var poster-var garmin-var}"
for name in "${volume_names[@]}"; do
    case "$name" in
        data|app-var|backup-var|poster-var|garmin-var) ;;
        *) echo "ERROR: Unknown runtime volume '$name'." >&2; exit 1 ;;
    esac
done
[[ " ${volume_names[*]} " == *' data '* ]] || { echo 'ERROR: RUNTIME_VOLUMES must contain data.' >&2; exit 1; }
refresh="${REFRESH_PACKAGED_DATA:-false}"
case "$refresh" in
    true|false) ;;
    *) log 'ERROR: REFRESH_PACKAGED_DATA must be true or false.' >&2; exit 1 ;;
esac
umask 0027

for name in "${volume_names[@]}"; do
    if ! mountpoint -q "$volume_root/$name"; then
        log "ERROR: Missing initialization volume '$name'." >&2
        exit 1
    fi
done

if [[ "$(id -u)" == 0 ]]; then
    # Only new, empty volumes need initial ownership. Never recursively
    # change existing files or repair an imported volume automatically.
    for name in "${volume_names[@]}"; do
        directory="$volume_root/$name"
        if [[ -z "$(find "$directory" -mindepth 1 -maxdepth 1 -print -quit)" ]]; then
            chown www-data:www-data "$directory"
            chmod 0750 "$directory"
        fi
    done
    exec setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs -- bash "$0"
fi
[[ "$(id -u)" == "$(id -u www-data)" ]] || { log 'ERROR: Volume seeding requires www-data.' >&2; exit 1; }

for name in "${volume_names[@]}"; do
    directory="$volume_root/$name"
    if [[ ! -w "$directory" || ! -x "$directory" ]]; then
        log "ERROR: Existing volume '$name' must be writable and accessible to www-data. Inspect its ownership before retrying." >&2
        exit 1
    fi
done

copy_file_atomically() (
    local source="$1" destination="$2" temporary
    temporary="$(mktemp "$(dirname "$destination")/.volume-init.XXXXXXXX")"
    trap 'rm -f -- "$temporary"' EXIT
    cat -- "$source" > "$temporary"
    chmod 0640 "$temporary"
    mv -fT -- "$temporary" "$destination"
)

seed_missing_tree() {
    local source="$1" destination="$2" entry relative target
    # A parent directory is visited before its children. Refuse symlinks
    # and unexpected file types rather than following them into another tree.
    local manifest
    manifest="$(mktemp)"
    if ! find "$source" -mindepth 1 -print0 > "$manifest"; then
        rm -f -- "$manifest"
        return 1
    fi
    while IFS= read -r -d '' entry; do
        relative="${entry#"$source"/}"
        target="$destination/$relative"
        if [[ -L "$entry" || -L "$target" ]]; then
            log "ERROR: Unexpected symlink while provisioning '$target'." >&2
            exit 1
        elif [[ -d "$entry" ]]; then
            mkdir -p -- "$target"
            [[ -w "$target" && -x "$target" ]] || { log "ERROR: Unwritable runtime directory '$target'." >&2; exit 1; }
        elif [[ -f "$entry" ]]; then
            if [[ ! -e "$target" ]]; then
                copy_file_atomically "$entry" "$target"
            elif [[ ! -f "$target" ]]; then
                log "ERROR: Unexpected file type at '$target'." >&2
                exit 1
            fi
        else
            log "ERROR: Unsupported packaged file '$entry'." >&2
            exit 1
        fi
    done < "$manifest"
    rm -f -- "$manifest"
}

seed_missing_tree data "$volume_root/data"
for name in "${volume_names[@]}"; do
    [[ "$name" != data ]] || continue
    seed_missing_tree var "$volume_root/$name"
done

# These two files are managed snapshots, not athlete data. Existing copies
# are kept unless the operator explicitly requests a snapshot refresh.
for relative in timezone.sqlite email/disposable-domains.txt; do
    source="data/$relative"
    target="$volume_root/data/$relative"
    [[ -s "$source" ]] || { log "ERROR: Missing packaged data '$source'." >&2; exit 1; }
    if [[ "$refresh" == true ]] && ! cmp -s "$source" "$target"; then
        copy_file_atomically "$source" "$target"
        log "Updated packaged data '$relative'."
    fi
    [[ -f "$target" && ! -L "$target" && -s "$target" && -r "$target" ]] || {
        log "ERROR: Invalid packaged data '$relative'. Use an explicit snapshot refresh to replace it." >&2
        exit 1
    }
    if ! cmp -s "$source" "$target"; then
        log "WARNING: Keeping existing '$relative'; set PROD_REFRESH_PACKAGED_DATA=true for a controlled refresh."
    fi
done

log 'Production volumes are ready.'
