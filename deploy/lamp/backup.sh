#!/bin/sh
# Run as root. See docs/lamp-installation.md#back-up.
set -eu
umask 077

include_source=no
if [ "${1:-}" = --include-source ]; then
    include_source=yes
    shift
fi
if [ "$#" -ne 1 ] || [ -z "$1" ] || [ "${1#-}" != "$1" ]; then
    echo "Usage: $0 [--include-source] DIRECTORY" >&2
    exit 2
fi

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

# Keep the checksum list in the positional parameters.
set -- revision database.sql.gz files.tar.gz
if [ "$include_source" = yes ]; then
    git archive --format=tar.gz --output="$target.incomplete/source.tar.gz" "$revision"
    set -- "$@" source.tar.gz
fi

mariadb-dump --single-transaction "${database:-runalyze}" > "$target.incomplete/database.sql"
if [ ! -s "$target.incomplete/database.sql" ]; then
    echo 'The database dump is empty.' >&2
    exit 1
fi
gzip "$target.incomplete/database.sql"
tar --create --gzip --file="$target.incomplete/files.tar.gz" \
    --exclude='data/cache/*' --exclude='data/sessions/sess_*' data .env.local
(cd "$target.incomplete" && sha256sum "$@" > SHA256SUMS)
mv -T "$target.incomplete" "$target"
echo "$target"
