# A plain Ubuntu server for tests/shell/lamp-installation-test.sh with the packages from docs/lamp-installation.md.
FROM docker.io/library/ubuntu:26.04

RUN set -eux; \
    export DEBIAN_FRONTEND=noninteractive; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
      apache2 php8.5-fpm mariadb-server composer git unzip golang-go cron \
      php8.5-bcmath php8.5-cli php8.5-curl php8.5-intl php8.5-mbstring php8.5-mysql \
      php8.5-sqlite3 php8.5-xml php8.5-zip libsqlite3-mod-spatialite \
      ca-certificates curl openssl sudo; \
    rm -rf /var/lib/apt/lists/*
