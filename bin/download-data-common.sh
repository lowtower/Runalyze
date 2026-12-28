#!/usr/bin/env bash

download_atomically() (
    local target="$1"
    local url="$2"
    local validator="$3"
    local tmp attempt

    mkdir -p "$(dirname "$target")"
    tmp="$(mktemp "${target}.download.XXXXXX")"
    trap 'rm -f -- "$tmp"' EXIT
    trap 'exit 130' INT
    trap 'exit 143' TERM

    for attempt in 1 2 3; do
        if curl --fail --silent --show-error --location \
            --proto '=https' --proto-redir '=https' \
            --connect-timeout 15 --max-time 300 \
            --output "$tmp" "$url" && "$validator" "$tmp"; then
            chmod 0644 "$tmp"
            mv -fT -- "$tmp" "$target"
            echo "Updated $target"
            return 0
        fi

        echo "Download or validation failed for $target (attempt $attempt/3)." >&2
        if [[ "$attempt" -lt 3 ]]; then
            sleep 5
        fi
    done

    echo "Could not update $target; any existing file was left unchanged." >&2
    return 1
)

validate_timezone_database() {
    local file="$1"
    [[ -s "$file" ]] || return 1
    [[ "$(sqlite3 -batch -bail -readonly "$file" 'PRAGMA quick_check;')" == ok ]] || return 1
    [[ "$(sqlite3 -batch -bail -readonly "$file" \
        'SELECT EXISTS(SELECT 1 FROM tz_world WHERE tzid IS NOT NULL AND geometry IS NOT NULL);')" == 1 ]]
}

validate_domain_list() {
    [[ -s "$1" ]] || return 1
    LC_ALL=C awk '
        { sub(/\r$/, "") }
        /[<>]/ { invalid = 1 }
        /^[[:alnum:]_-]+(\.[[:alnum:]_-]+)+$/ { found = 1 }
        END { exit !(found && !invalid) }
    ' "$1"
}

validate_zip_archive() {
    unzip -tqq "$1"
}
