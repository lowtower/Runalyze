# Development only. Production installations are described in docs/lamp-installation.md.
ARG PHP_VERSION=8.5.14

FROM docker.io/composer/composer:2 AS composer

FROM docker.io/mlocati/php-extension-installer:latest AS php_extension_installer

FROM docker.io/library/golang:1.27-alpine AS fit-decoder
WORKDIR /src
COPY tools/fit-decoder/ ./
RUN CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o /fit-decoder .

# The same base as the runtime, so that the libraries match.
FROM docker.io/php:$PHP_VERSION-apache AS ttbincnv
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
      git \
      libcurl4-openssl-dev \
      libprotobuf-c-dev \
      libusb-1.0-0-dev \
    ; \
    rm -rf /var/lib/apt/lists/*
COPY tools/ttbincnv/build.sh tools/ttbincnv/LICENSE-ttwatch.txt /tmp/
RUN bash /tmp/build.sh /ttbincnv

###############################################################################
# PHP runtime without application sources. CI runs PHPUnit in it.
###############################################################################
FROM docker.io/php:$PHP_VERSION-apache AS app-runtime

ARG DEBIAN_FRONTEND=noninteractive

ENV APP_ENV=dev \
    TZ=Europe/Berlin \
    LANG=C.UTF-8 \
    LANGUAGE=C.UTF-8 \
    LC_ALL=C.UTF-8 \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    APACHE_DOCUMENT_ROOT=/var/www/html/public

# Install packages. Lean notes:
# - no *-dev headers: install-php-extensions manages its own build
#   dependencies and keeps only the runtime libraries
# - no inkscape: SVG-to-PNG conversion always uses rsvg-convert
#   (PosterGenerationMessageHandler::getConverter())
# - no openssh-client and no wget: composer clones via https, downloads use curl
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
      locales \
      git \
      unzip \
      zip \
      tzdata \
      util-linux \
      ca-certificates \
      curl \
      mariadb-client \
      sqlite3 \
      python3 \
      librsvg2-bin \
      libprotobuf-c1 \
      acl \
      nano \
      vim-tiny \
    ; \
    a2enmod rewrite headers expires; \
    rm -rf /var/lib/apt/lists/*

# Timezone
RUN ln -snf /usr/share/zoneinfo/Europe/Berlin /etc/localtime; \
    echo "Europe/Berlin" > /etc/timezone; \
    dpkg-reconfigure --frontend=noninteractive tzdata

# Set locale
RUN printf '%s\n' 'en_US.UTF-8 UTF-8' 'de_DE.UTF-8 UTF-8' > /etc/locale.gen; \
    locale-gen; \
    dpkg-reconfigure --frontend=noninteractive locales; \
    update-locale LANG=en_US.UTF-8

# Interactive shell
RUN echo 'umask 0002' >> /etc/bash.bashrc; \
    echo 'alias ll="ls -lrt --color"' >> /etc/bash.bashrc; \
    printf '%s\n' "PS1='\n\[\e[1;33m\]\t\[\e[0m\] -\[\e[1;32m\] \h\[\e[0m\] - \[\e[1;36m\]\u\[\e[0m\] - \[\e[1;37m\]\w \n\s - \!: '" >> /etc/bash.bashrc

# Install PHP Extensions
COPY --from=php_extension_installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    bcmath \
    intl \
    pdo_mysql \
    zip
# xdebug for debugging and coverage, ast for static analysis, pcntl for the worker
RUN set -eux; \
    install-php-extensions xdebug ast pcntl; \
    echo "zend_extension=$(find /usr/local/lib/php/extensions/ -name xdebug.so)" > /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini; \
    echo "xdebug.mode=develop,coverage"  >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini; \
    echo "xdebug.start_with_request=yes" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini; \
    echo "xdebug.cli_color=1"            >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini

WORKDIR /var/www/html

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=fit-decoder /fit-decoder /usr/local/bin/fit-decoder
COPY --from=fit-decoder /src/LICENSE-muktihari-fit.txt /usr/local/share/doc/runalyze/fit-decoder/
COPY --from=fit-decoder /usr/local/go/LICENSE /usr/local/go/PATENTS /usr/local/share/doc/runalyze/fit-decoder/
COPY --from=ttbincnv /ttbincnv /usr/local/bin/ttbincnv
COPY --from=ttbincnv /tmp/LICENSE-ttwatch.txt /usr/local/share/doc/runalyze/ttbincnv/
RUN set -eux; \
    dpkg-query -W libc6 libcurl4t64 libprotobuf-c1 > /usr/local/share/doc/runalyze/ttbincnv/runtime-packages.txt; \
    test -s /usr/share/doc/libc6/copyright; \
    test -s /usr/share/doc/libcurl4t64/copyright; \
    test -s /usr/share/doc/libprotobuf-c1/copyright

COPY deploy/docker/php/runalyze.ini /usr/local/etc/php/conf.d/98-runalyze.ini

###############################################################################
# Development image for the web server and the worker. ENTRYPOINT_ROLE and the
# command select the role.
###############################################################################
FROM app-runtime AS full

# The dependencies come before the sources, so that a change of the sources
# keeps their layers cached.
COPY composer.json composer.lock ./
RUN set -eux; \
    mkdir -p inc; \
    composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

# Poster tools
COPY deploy/docker/python/*.lock /tmp/runalyze-poster/
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends python3-venv; \
    rm -rf /var/lib/apt/lists/*; \
    python3 -m venv /opt/venv; \
    /opt/venv/bin/python3 -m pip install --no-cache-dir --no-deps --require-hashes --only-binary=:all: --force-reinstall -r /tmp/runalyze-poster/poster-bootstrap.lock; \
    /opt/venv/bin/python3 -m pip install --no-cache-dir --no-deps --require-hashes --prefer-binary --no-build-isolation --check-build-dependencies -r /tmp/runalyze-poster/poster.lock; \
    /opt/venv/bin/python3 -m pip install --no-cache-dir --no-deps --no-index --no-build-isolation --check-build-dependencies -r /tmp/runalyze-poster/poster-sources.lock vendor/runalyze/gpxtrackposter/.; \
    /opt/venv/bin/python3 -m pip uninstall -y setuptools wheel packaging; \
    /opt/venv/bin/python3 -m pip check; \
    /opt/venv/bin/python3 -c "import gpxtrackposter.cli"
ENV PATH="/opt/venv/bin:$PATH"

COPY deploy/docker/apache/runalyze.conf /etc/apache2/sites-available/000-default.conf
COPY --chmod=755 deploy/docker/runalyze-entrypoint.sh /usr/local/bin/

# The class map of the autoloader needs the sources.
COPY . ./
RUN composer dump-autoload --no-interaction

ENTRYPOINT ["/usr/local/bin/runalyze-entrypoint.sh"]
CMD ["apache2-foreground"]
