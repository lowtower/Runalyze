#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

expected="$(mktemp)"
actual="$(mktemp)"
trap 'rm -f "$expected" "$actual"' EXIT

# Shared configuration is production configuration unless explicitly excluded.
git ls-files -- config/packages config/routes |
    awk '/^config\/(packages|routes)\/[^/]+\.(php|yaml|yml)$/ || /^config\/(packages|routes)\/prod\/[^/]+\.(php|yaml|yml)$/' |
    grep -vxF -e config/packages/debug.php -e config/packages/liip_test_fixtures.php \
        -e config/packages/web_profiler.php -e config/routes/web_profiler.php |
    LC_ALL=C sort > "$expected"

# Only inspect the production source stage, not the development COPY.
awk '
    /^FROM / { production = ($0 == "FROM scratch AS sources-prod") }
    production && /^COPY / {
        for (i = 2; i < NF; i++) {
            if ($i ~ /^config\/(packages|routes)\//) {
                print $i
            }
        }
    }
' Dockerfile | LC_ALL=C sort > "$actual"

if ! diff -u "$expected" "$actual"; then
    echo 'Production configuration COPY allowlist is inconsistent.' >&2
    exit 1
fi

echo 'Production configuration COPY allowlist is consistent.'
