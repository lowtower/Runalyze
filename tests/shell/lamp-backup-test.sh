#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/project/deploy/lamp" "$tmp/project/data/cache" "$tmp/project/data/sessions" "$tmp/bin"
cp "$project_dir/deploy/lamp/backup.sh" "$tmp/project/deploy/lamp/"
printf 'DATABASE_NAME=fixture\n' > "$tmp/project/.env.local"
printf 'keep\n' > "$tmp/project/data/marker"
touch "$tmp/project/data/cache/ignore" "$tmp/project/data/sessions/sess_ignore"
cat > "$tmp/bin/mariadb-dump" <<'MOCK'
#!/bin/sh
[ "$2" = fixture ] || exit 1
[ "${EMPTY_DUMP:-0}" != 1 ] || exit 0
printf 'fixture database dump\n'
[ "${PARTIAL_DUMP:-0}" != 1 ]
MOCK
git -C "$tmp/project" init -q
git -C "$tmp/project" add deploy
git -C "$tmp/project" -c user.name=CI -c user.email=ci@example.org commit -qm Installation
revision="$(git -C "$tmp/project" rev-parse HEAD)"
printf '# Uncommitted change\n' >> "$tmp/project/deploy/lamp/backup.sh"
printf '#!/bin/sh\necho 2026-01-01-000000\n' > "$tmp/bin/date"
chmod +x "$tmp/bin/"*
backup() {
    PATH="$tmp/bin:$PATH" "$tmp/project/deploy/lamp/backup.sh" "$@"
}

saved="$(backup "$tmp/backups")"
(cd "$saved" && sha256sum --check SHA256SUMS)
gzip -t "$saved/database.sql.gz"
[[ "$(cat "$saved/revision")" == "$revision" ]]
[[ ! -e "$saved/source.tar.gz" ]]
[[ "$(wc -l < "$saved/SHA256SUMS")" -eq 3 ]]

with_source="$(backup --include-source "$tmp/updates")"
(cd "$with_source" && sha256sum --check SHA256SUMS)
[[ "$(cat "$with_source/revision")" == "$revision" ]]
[[ "$(wc -l < "$with_source/SHA256SUMS")" -eq 4 ]]
mkdir "$tmp/restored"
tar -xzf "$with_source/source.tar.gz" -C "$tmp/restored"
cmp "$project_dir/deploy/lamp/backup.sh" "$tmp/restored/deploy/lamp/backup.sh"
[[ ! -e "$tmp/restored/.env.local" ]]
rm "$with_source/source.tar.gz"
if (cd "$with_source" && sha256sum --check SHA256SUMS >/dev/null 2>&1); then
    echo 'Expected a missing requested source archive to fail verification.' >&2
    exit 1
fi

reject_arguments() {
    if backup "$@" 2>"$tmp/error" || ! grep -q '^Usage:' "$tmp/error"; then
        echo "Expected a usage error for: $*" >&2
        exit 1
    fi
}
reject_arguments
reject_arguments --include-source
reject_arguments --unknown "$tmp/invalid"
reject_arguments "$tmp/invalid" --include-source
reject_arguments --include-source --include-source "$tmp/invalid"
[[ ! -e "$tmp/invalid" ]]

git -C "$tmp/project" config tar.tar.gz.command false
if backup --include-source "$tmp/failed-archive" 2>"$tmp/error"; then
    echo 'Expected an archive failure to stop publication.' >&2
    exit 1
fi
[[ ! -e "$tmp/failed-archive/2026-01-01-000000" ]]
backup "$tmp/without-archive" >/dev/null

tar -tzf "$saved/files.tar.gz" | grep -Fxq 'data/marker'
if tar -tzf "$saved/files.tar.gz" | grep -E 'cache/ignore|sessions/sess_ignore'; then
    echo 'Unexpected cached or session file in backup.' >&2
    exit 1
fi

mkdir -p "$tmp/project/data/terrain-tiles" "$tmp/project/tools/timezone"
touch "$tmp/project/data/terrain-tiles/N49E007.hgt" "$tmp/project/data/timezone.sqlite" "$tmp/project/data/places.sqlite"
saved_files() {
    tar -tzf "$(backup "$tmp/$1")/files.tar.gz"
}
expect_file() {
    if ! grep -Fxq "$2" <<< "$1"; then
        echo "Expected $2 in the backup." >&2
        exit 1
    fi
}
reject_file() {
    if grep -Fxq "$2" <<< "$1"; then
        echo "Unexpected $2 in the backup." >&2
        exit 1
    fi
}
files="$(saved_files timezone-from-git)"
expect_file "$files" data/timezone.sqlite
reject_file "$files" data/places.sqlite
reject_file "$files" data/terrain-tiles/N49E007.hgt
touch "$tmp/project/tools/timezone/build.py"
printf 'TERRAIN_TILES_DOWNLOAD=false\n' >> "$tmp/project/.env.local"
files="$(saved_files own-tiles)"
reject_file "$files" data/timezone.sqlite
expect_file "$files" data/terrain-tiles/N49E007.hgt
expect_file "$files" data/marker

if backup "$tmp/backups"; then
    echo 'Expected a same-timestamp backup to be refused.' >&2
    exit 1
fi
(cd "$saved" && sha256sum --check SHA256SUMS)

printf 'damage' >> "$saved/database.sql.gz"
if (cd "$saved" && sha256sum --check SHA256SUMS >/dev/null 2>&1); then
    echo 'Expected a damaged backup to be rejected by checksum verification.' >&2
    exit 1
fi

if EMPTY_DUMP=1 backup "$tmp/empty"; then
    echo 'Expected an empty dump to be rejected.' >&2
    exit 1
fi
[[ ! -e "$tmp/empty/2026-01-01-000000" ]]
if PARTIAL_DUMP=1 backup "$tmp/partial"; then
    echo 'Expected a failed dump with partial output to be rejected.' >&2
    exit 1
fi
[[ ! -e "$tmp/partial/2026-01-01-000000" ]]

# Run the guide's pause command with temporary paths instead of the host schedule.
pause_script="$(sed -n '/^ *active=\$1$/,/^ *test ! -e "\$active"/p' "$project_dir/docs/lamp-installation.md")"
pause_schedule() {
    sh -ec "$pause_script" sh "$tmp/active" "$tmp/paused"
}
(
    cd "$tmp"
    printf 'original\n' > active
    pause_schedule
    pause_schedule
    [[ ! -e active && "$(cat paused)" == original ]]
    printf 'other\n' > active
    if pause_schedule; then
        echo 'Expected conflicting schedules to stop recovery.' >&2
        exit 1
    fi
    [[ "$(cat paused)" == original && "$(cat active)" == other ]]
    rm active paused
    if pause_schedule; then
        echo 'Expected a missing schedule to stop recovery.' >&2
        exit 1
    fi
)
echo 'Backup and recovery checks passed.'
