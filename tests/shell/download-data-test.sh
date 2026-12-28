#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/project/bin" "$tmp/project/data/email" "$tmp/bin"
cp "$project_dir/bin/"download-{data-common,timezone-sqlite,disposable-email-domains,tif-testfiles}.sh "$tmp/project/bin/"

sqlite3 "$tmp/valid.sqlite" \
    'CREATE TABLE tz_world (tzid TEXT, geometry BLOB); INSERT INTO tz_world VALUES ("Europe/Berlin", X'"'"'01'"'"');'
sqlite3 "$tmp/wrong-schema.sqlite" 'CREATE TABLE wrong (value TEXT);'
printf 'example.org\nmail.example.net\n' > "$tmp/domains.txt"
printf '<html>error</html>\n' > "$tmp/html.txt"

cat > "$tmp/bin/curl" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
while [[ "$1" != --output ]]; do shift; done
cp "$DOWNLOAD_FIXTURE" "$2"
printf 'curl\n' >> "$CALL_LOG"
exit "${DOWNLOAD_EXIT:-0}"
MOCK
printf '#!/usr/bin/env bash\nexit 0\n' > "$tmp/bin/sleep"
chmod +x "$tmp/bin/curl" "$tmp/bin/sleep"

run_download() {
    PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" DOWNLOAD_FIXTURE="$2" DOWNLOAD_EXIT="${3:-0}" \
        bash "$tmp/project/bin/$1" > "$tmp/output" 2>&1
}

cd "$tmp/project"
: > "$tmp/calls"
run_download download-timezone-sqlite.sh "$tmp/valid.sqlite"
cmp "$tmp/valid.sqlite" data/timezone.sqlite
[[ "$(wc -l < "$tmp/calls")" -eq 1 ]]

: > "$tmp/calls"
run_download download-timezone-sqlite.sh "$tmp/html.txt" 1
[[ ! -s "$tmp/calls" ]]

rm data/timezone.sqlite
if run_download download-timezone-sqlite.sh "$tmp/wrong-schema.sqlite"; then
    echo 'Expected invalid database schema to be rejected.' >&2
    exit 1
fi
[[ ! -e data/timezone.sqlite ]]
[[ "$(wc -l < "$tmp/calls")" -eq 3 ]]

run_download download-timezone-sqlite.sh "$tmp/valid.sqlite"
cmp "$tmp/valid.sqlite" data/timezone.sqlite

run_download download-disposable-email-domains.sh "$tmp/domains.txt"
cmp "$tmp/domains.txt" data/email/disposable-domains.txt

for fixture in "$tmp/html.txt" "$tmp/domains.txt"; do
    : > "$tmp/calls"
    status=0
    if [[ "$fixture" == "$tmp/domains.txt" ]]; then status=1; fi
    if run_download download-disposable-email-domains.sh "$fixture" "$status"; then
        echo 'Expected invalid or failed download to be rejected.' >&2
        exit 1
    fi
    [[ "$(wc -l < "$tmp/calls")" -eq 3 ]]
    cmp "$tmp/domains.txt" data/email/disposable-domains.txt
done

tiles=(srtm_22_04 srtm_36_02 srtm_38_03 srtm_40_17 srtm_67_19)
for tile in "${tiles[@]}"; do printf '%s' "$tile" > "$tmp/$tile.tif"; done
(cd "$tmp" && zip -q tiles.zip srtm_*.tif)

if run_download download-tif-testfiles.sh "$tmp/html.txt"; then
    echo 'Expected invalid SRTM archives to be rejected.' >&2
    exit 1
fi
[[ ! -e data/srtm ]]

: > "$tmp/calls"
run_download download-tif-testfiles.sh "$tmp/tiles.zip"
[[ "$(wc -l < "$tmp/calls")" -eq "${#tiles[@]}" ]]
for tile in "${tiles[@]}"; do cmp "$tmp/$tile.tif" "data/srtm/$tile.tif"; done

rm data/srtm/srtm_38_03.tif
: > "$tmp/calls"
run_download download-tif-testfiles.sh "$tmp/tiles.zip"
[[ "$(wc -l < "$tmp/calls")" -eq 1 ]]
[[ "$(find data/srtm -type f | wc -l)" -eq "${#tiles[@]}" ]]

if find data -name '*.download.*' -print -quit | grep -q .; then
    echo 'Temporary download files were not cleaned up.' >&2
    exit 1
fi

echo 'Atomic data download tests passed.'
