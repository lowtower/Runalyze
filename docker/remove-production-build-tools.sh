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

# Remove the build toolchain inherited from the official PHP images after
# compiling extensions. Keep runtime libraries; do not autoremove packages.
apt-get purge -y git git-man autoconf dpkg-dev gcc g++ make re2c pkg-config libc6-dev linux-libc-dev

# Refresh the installed compression library from the configured Debian
# repositories and require the fixed version identified in the image audit.
apt-get update
apt-get install -y --no-install-recommends --only-upgrade libzstd1
dpkg --compare-versions "$(dpkg-query -W -f='${Version}' libzstd1)" ge '1.5.7+dfsg-1+deb13u1'
rm -rf /var/lib/apt/lists/*

for tool in composer git install-php-extensions gcc g++ make autoconf dpkg-buildpackage re2c; do
    if command -v "$tool" >/dev/null; then
        echo "Unexpected production build tool: $tool" >&2
        exit 1
    fi
done
