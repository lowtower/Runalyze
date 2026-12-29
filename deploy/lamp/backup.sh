#!/usr/bin/env bash
# Run as root with the directory for all backups: backup.sh /var/backups/runalyze
set -euo pipefail

create_backup() (
    set -e
    umask 077
    mkdir -p -- "$1"
    target="$(cd "$1" && pwd)/$(date +%Y-%m-%d-%H%M%S)"
    if [[ -e "$target" || -e "$target.incomplete" ]]; then
        target="$target-$(date +%N)"
    fi
    cd "$(dirname "${BASH_SOURCE[0]}")/../.."
    database="$(sed -n 's/^DATABASE_NAME=//p' .env.local | tr -d "'\"")"

    # The final name only appears after all parts have been saved.
    mkdir "$target.incomplete"
    git rev-parse HEAD > "$target.incomplete/revision"
    mariadb-dump --single-transaction "${database:-runalyze}" > "$target.incomplete/database.sql"
    gzip "$target.incomplete/database.sql"
    tar --create --gzip --file="$target.incomplete/files.tar.gz" \
        --exclude='data/cache/*' --exclude='data/sessions/sess_*' data .env.local
    (cd "$target.incomplete" && sha256sum revision database.sql.gz files.tar.gz > SHA256SUMS)
    mv -T "$target.incomplete" "$target"
    echo "$target"
)

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    : "${1:?Name the directory for the backups.}"
    exec 9<"$(dirname "$0")/../.."
    flock -n -s 9 || { echo 'Maintenance is in progress.' >&2; exit 1; }
    create_backup "$1"
fi
