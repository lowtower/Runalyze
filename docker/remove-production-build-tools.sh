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

# Remove packages that only the build toolchain and Git needed, plus tools that
# containers never call. Simulate each removal first and keep a package if
# removing it would take anything else with it, for example Perl in the Apache image.
for package in libdpkg-perl liberror-perl perl libperl5.40 perl-modules-5.40 \
    libc-dev-bin libcurl3t64-gnutls libexpat1 mount "$@"; do
    dpkg-query -W -f='${db:Status-Status}' "$package" 2>/dev/null | grep -qx installed || continue
    removals="$(apt-get --simulate purge "$package" | awk '$1 == "Purg" { print $2 }')"
    if [[ "$removals" == "$package" ]]; then
        apt-get purge -y "$package"
    else
        echo "Keeping $package, still required by: $(grep -vx "$package" <<< "$removals" | tr '\n' ' ')"
    fi
done

# Every PHP binary and extension must still find its shared libraries.
extension_directory="$(php -r 'echo ini_get("extension_dir");')"
if ldd "$(command -v php)" "$extension_directory"/*.so | grep 'not found'; then
    echo 'A removed package provides a library that PHP needs.' >&2
    exit 1
fi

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
