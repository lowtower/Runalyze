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
MOCK
printf '#!/bin/sh\necho fixture-revision\n' > "$tmp/bin/git"
printf '#!/bin/sh\necho 2026-01-01-000000\n' > "$tmp/bin/date"
chmod +x "$tmp/bin/"*
backup() {
    PATH="$tmp/bin:$PATH" "$tmp/project/deploy/lamp/backup.sh" "$1"
}

saved="$(backup "$tmp/backups")"
(cd "$saved" && sha256sum --check SHA256SUMS)
gzip -t "$saved/database.sql.gz"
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
echo 'Backup publication and checksum tests passed.'
