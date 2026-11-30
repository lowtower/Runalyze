#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
source bin/download-data-common.sh

if ! command -v sqlite3 >/dev/null; then
    echo 'The sqlite3 CLI is required to validate the timezone database.' >&2
    exit 1
fi

target=data/timezone.sqlite
if validate_timezone_database "$target"; then
    echo "Using existing validated $target"
    exit 0
fi

download_atomically "$target" 'https://cdn.runalyze.com/update/timezone.sqlite' validate_timezone_database
