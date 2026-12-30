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
    PATH="$tmp/bin:$PATH" "$tmp/project/deploy/lamp/backup.sh" "$1"
}

saved="$(backup "$tmp/backups")"
(cd "$saved" && sha256sum --check SHA256SUMS)
gzip -t "$saved/database.sql.gz"
[[ "$(cat "$saved/revision")" == "$revision" ]]
mkdir "$tmp/restored"
tar -xzf "$saved/source.tar.gz" -C "$tmp/restored"
cmp "$project_dir/deploy/lamp/backup.sh" "$tmp/restored/deploy/lamp/backup.sh"
[[ ! -e "$tmp/restored/.env.local" ]]
grep -q '  source.tar.gz$' "$saved/SHA256SUMS"
tar -tzf "$saved/files.tar.gz" | grep -Fxq 'data/marker'
if tar -tzf "$saved/files.tar.gz" | grep -E 'cache/ignore|sessions/sess_ignore'; then
    echo 'Unexpected cached or session file in backup.' >&2
    exit 1
fi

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
