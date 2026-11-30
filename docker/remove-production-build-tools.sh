#!/usr/bin/env bash
set -euo pipefail

if [[ "${APP_ENV:-}" != prod ]]; then
    echo 'Build-tool cleanup is only supported for production images.' >&2
    exit 1
fi

cd "$(dirname "${BASH_SOURCE[0]}")/.."

# Source-installed packages do not need their repository history at runtime.
find vendor -name .git -prune -exec rm -rf -- {} +
rm -f /usr/bin/composer /usr/local/bin/install-php-extensions
rm -rf /tmp/composer-cache /root/.cache/composer /root/.composer/cache

# Keep runtime libraries and archive tools; do not autoremove dependencies.
apt-get purge -y git git-man
rm -rf /var/lib/apt/lists/*

for tool in composer git install-php-extensions; do
    if command -v "$tool" >/dev/null; then
        echo "Unexpected production build tool: $tool" >&2
        exit 1
    fi
done
