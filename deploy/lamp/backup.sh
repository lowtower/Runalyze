#!/bin/sh
# Saves the database, runtime files and the committed source for docs/lamp-installation.md#back-up.
# Run it as root with the directory for all backups: backup.sh /var/backups/runalyze
set -eu
umask 077

: "${1:?Name the directory for the backups.}"
mkdir -p "$1"
target="$(cd "$1" && pwd)/$(date +%Y-%m-%d-%H%M%S)"
cd "$(dirname "$0")/../.."
database="$(sed -n 's/^DATABASE_NAME=//p' .env.local | tr -d "'\"")"

# The final name only appears after all parts have been saved.
if [ -e "$target" ] || [ -L "$target" ]; then
    echo 'A backup with this name already exists. Retry in a new second.' >&2
    exit 1
fi
mkdir "$target.incomplete"
revision="$(git rev-parse HEAD)"
printf '%s\n' "$revision" > "$target.incomplete/revision"
git archive --format=tar.gz --output="$target.incomplete/source.tar.gz" "$revision"
mariadb-dump --single-transaction "${database:-runalyze}" > "$target.incomplete/database.sql"
if [ ! -s "$target.incomplete/database.sql" ]; then
    echo 'The database dump is empty.' >&2
    exit 1
fi
gzip "$target.incomplete/database.sql"
tar --create --gzip --file="$target.incomplete/files.tar.gz" \
    --exclude='data/cache/*' --exclude='data/sessions/sess_*' data .env.local
(cd "$target.incomplete" && sha256sum revision source.tar.gz database.sql.gz files.tar.gz > SHA256SUMS)
mv -T "$target.incomplete" "$target"
echo "$target"
