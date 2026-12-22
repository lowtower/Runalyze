#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html
source docker/runalyze-entrypoint-common.sh
validate_image_environment
[[ "$APP_ENV" == prod ]] || { log 'ERROR: Secret initialization requires a production image.' >&2; exit 1; }
[[ "$(id -u)" == 0 ]] || { log 'ERROR: Secret initialization must run as root.' >&2; exit 1; }

secret_directory=/run/runalyze-secrets
database_directory=/mnt/runalyze-database
for directory in "$secret_directory" "$database_directory"; do
    mountpoint -q "$directory" || { log "ERROR: Missing volume at '$directory'." >&2; exit 1; }
done

umask 0077
missing=()
for name in app_secret database_password database_root_password; do
    file="$secret_directory/$name"
    if [[ -L "$file" || ( -e "$file" && ( ! -f "$file" || ! -s "$file" ) ) ]]; then
        log "ERROR: Invalid secret '$name'. Restore it from a backup." >&2
        exit 1
    fi
    [[ -e "$file" ]] || missing+=("$name")
done

if [[ "${#missing[@]}" == 0 ]]; then
    log 'Keeping the existing secrets.'
    exit 0
fi

# New secrets would lock the application out of an existing database.
if [[ -n "$(find "$database_directory" -mindepth 1 -maxdepth 1 -print -quit)" ]]; then
    log "ERROR: Missing secrets (${missing[*]}) for an existing database. Restore the secrets volume from a backup." >&2
    exit 1
fi

chmod 0755 "$secret_directory"
for name in "${missing[@]}"; do
    temporary="$(mktemp "$secret_directory/.$name.XXXXXXXX")"
    php -r 'echo bin2hex(random_bytes(32));' > "$temporary"
    if [[ "$name" != database_root_password ]]; then
        chown www-data:www-data "$temporary"
    fi
    chmod 0400 "$temporary"
    mv -T -- "$temporary" "$secret_directory/$name"
done

log 'Generated new secrets.'
