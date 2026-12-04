ARG PHP_VERSION=8.5.13
ARG DEBIAN_FRONTEND=noninteractive

ARG APP_ENV=dev

###############################################################################
# Builder Images
###############################################################################
FROM docker.io/composer/composer:2 AS composer

FROM docker.io/mlocati/php-extension-installer:latest AS php_extension_installer

# Build frontend assets from the locked npm graph, not the committed outputs.
# Keep the existing Node major version used by development until digest qualification.
FROM docker.io/library/node:22 AS frontend-build
WORKDIR /frontend
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY vite.config.ts ./
COPY scripts/build-js.js scripts/build-styles.js ./scripts/
COPY assets/ ./assets/
COPY lib/ ./lib/
COPY public/ ./public/
RUN --network=none set -eux; \
    rm -f public/assets/js/scripts.min.js public/assets/js/scripts.min.js.map \
          public/assets/css/runalyze-style.css public/assets/css/runalyze-installer.css; \
    rm -rf public/build; \
    npm run build; \
    test -s public/assets/js/scripts.min.js; \
    test -s public/assets/js/scripts.min.js.map; \
    test -s public/assets/css/runalyze-style.css; \
    test -s public/assets/css/runalyze-installer.css; \
    test -s public/build/entrypoints.json; \
    test -s public/build/manifest.json

###############################################################################
# Application sources: production is an explicit allowlist, development
# retains the broad checkout copy. Both app and worker images use this tree.
###############################################################################
FROM scratch AS sources-dev
COPY --link . /sources/

FROM scratch AS sources-prod
COPY .env composer.json composer.lock symfony.lock dashboard.php /sources/
COPY inc/ /sources/inc/
COPY plugins/ /sources/plugins/
COPY src/ /sources/src/
COPY lib/ /sources/lib/
COPY call/ /sources/call/
COPY migrations/ /sources/migrations/
COPY templates/ /sources/templates/
COPY translations/ /sources/translations/
COPY --from=frontend-build /frontend/public/ /sources/public/
COPY config/bundles.php config/locales.php config/preload.php config/reference.php config/routes.php config/services.php /sources/config/
COPY config/packages/cache.php config/packages/csrf.php config/packages/doctrine.php config/packages/doctrine_migrations.php config/packages/framework.php config/packages/http_discovery.php config/packages/mailer.php config/packages/messenger.php config/packages/monolog.php config/packages/property_info.php config/packages/reprise.yaml config/packages/routing.php config/packages/security.php config/packages/snc_redis.php config/packages/translation.php config/packages/twig.php config/packages/validator.php /sources/config/packages/
COPY config/routes/framework.php config/routes/security.php /sources/config/routes/
COPY bin/console bin/download-data-common.sh bin/download-disposable-email-domains.sh bin/download-timezone-sqlite.sh /sources/bin/
COPY data/timezone.sqlite /sources/data/timezone.sqlite
COPY data/email/disposable-domains.txt /sources/data/email/disposable-domains.txt
COPY docker/initialize-production-volumes.sh docker/prepare-production-database.sh docker/prepare-production-permissions.sh docker/remove-production-build-tools.sh docker/runalyze-entrypoint-common.sh /sources/docker/

FROM sources-${APP_ENV} AS application-sources

###############################################################################
# Shared CLI Base (workers)
###############################################################################
FROM docker.io/php:$PHP_VERSION-cli AS base

ARG DEBIAN_FRONTEND
ARG APP_ENV

# Record the build environment outside the application checkout.
RUN set -eu; \
    case "$APP_ENV" in dev|prod) ;; *) echo "APP_ENV must be dev or prod." >&2; exit 1 ;; esac; \
    printf '%s\n' "$APP_ENV" > /usr/local/etc/runalyze-build-env

ENV APP_ENV=$APP_ENV \
    TZ=Europe/Berlin \
    LANG=C.UTF-8 \
    LANGUAGE=C.UTF-8 \
    LC_ALL=C.UTF-8 \
    COMPOSER_CACHE_DIR=/tmp/composer-cache

# Git is needed for Composer's source installs (runalyze/*); production
# removes it after generating the autoloader. Python stays out of the
# backup worker and is added only by the specialized worker targets.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
      ca-certificates \
      curl \
      git \
      unzip \
      hostname \
      tzdata \
      util-linux \
    ; \
    rm -rf /var/lib/apt/lists/*

RUN ln -snf /usr/share/zoneinfo/Europe/Berlin /etc/localtime; \
    echo "Europe/Berlin" > /etc/timezone

# Install only the PHP extensions the message handlers need.
COPY --from=php_extension_installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    bcmath \
    gettext \
    intl \
    pdo_mysql \
    pcntl \
    opcache

WORKDIR /var/www/html

# Composer: dependencies are installed before the sources are copied, so the
# expensive vendor layer stays cached when only the sources change. Autoload
# generation is skipped until the sources for the inc/ classmap have been
# copied (see the dump-autoload step below).
COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN set -eux; \
    mkdir -p inc; \
    if [ "$APP_ENV" = "dev" ]; then \
      composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader; \
    else \
      composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader; \
    fi; \
    composer --version

# Copy the selected source tree without linked COPY layers in production.
COPY --from=application-sources /sources/ ./

# Production builds require explicitly provisioned runtime data in the build context.
RUN if [ "$APP_ENV" = "prod" ]; then \
      test -s data/timezone.sqlite && test -s data/email/disposable-domains.txt; \
    fi

# Generate the autoloader with the application's source files in place.
RUN set -eux; \
    if [ "$APP_ENV" = "prod" ]; then \
      composer dump-autoload --no-dev --no-interaction; \
      bash docker/remove-production-build-tools.sh; \
    else \
      composer dump-autoload --no-interaction; \
    fi

# Prepare production runtime paths once, without modifying development bind mounts.
RUN if [ "$APP_ENV" = "prod" ]; then \
      bash docker/prepare-production-permissions.sh; \
    fi

# Install the shared settings and only the selected environment override.
COPY docker/php/runalyze*.ini /tmp/runalyze-php/
RUN set -eux; \
    cp /tmp/runalyze-php/runalyze.ini /usr/local/etc/php/conf.d/98-runalyze-common.ini; \
    if [ "$APP_ENV" = "dev" ]; then \
      cp /tmp/runalyze-php/runalyze-dev.ini /usr/local/etc/php/conf.d/99-runalyze-environment.ini; \
    else \
      cp /tmp/runalyze-php/runalyze-prod.ini /usr/local/etc/php/conf.d/99-runalyze-environment.ini; \
    fi; \
    rm -rf /tmp/runalyze-php

# Entrypoint
COPY docker/runalyze-entrypoint*.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/runalyze-entrypoint.sh

###############################################################################
# Workers (CLI only, one queue per target)
###############################################################################
FROM base AS worker

ENV ENTRYPOINT_ROLE=worker

COPY docker/worker-healthcheck.php /usr/local/bin/runalyze-worker-healthcheck.php
HEALTHCHECK --interval=5s --timeout=3s --start-period=60s --retries=3 CMD ["php", "/usr/local/bin/runalyze-worker-healthcheck.php"]

ENTRYPOINT ["/usr/local/bin/runalyze-entrypoint.sh"]

CMD ["php", "bin/console", "messenger:consume", "backup", "--time-limit=3600", "--memory-limit=256M", "--no-interaction"]

###############################################################################
# Python base for all workers that shell out to Python tools
###############################################################################
FROM worker AS worker-python

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
      python3 \
      python3-venv \
    ; \
    rm -rf /var/lib/apt/lists/*

# Python virtual environment shared by the poster and Garmin workers
RUN python3 -m venv /opt/venv \
    && /opt/venv/bin/python3 -m pip install --no-cache-dir --upgrade "pip==26.3" \
    && if [ "$APP_ENV" = "prod" ]; then \
      apt-get purge -y python3-venv python3.13-venv python3-pip-whl python3-setuptools-whl; \
      /opt/venv/bin/python3 -m pip --version; \
    fi
ENV PATH="/opt/venv/bin:$PATH"

###############################################################################
# Poster worker (Python gpxtrackposter + librsvg)
###############################################################################
FROM worker-python AS worker-poster

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends librsvg2-bin; \
    rm -rf /var/lib/apt/lists/*

COPY docker/python/poster.lock /tmp/runalyze-poster.lock
RUN pip install --no-cache-dir --no-deps -r /tmp/runalyze-poster.lock vendor/runalyze/gpxtrackposter/. \
    && pip check \
    && if [ "$APP_ENV" = "prod" ]; then \
      python -m pip uninstall -y pip; \
    fi

CMD ["php", "bin/console", "messenger:consume", "poster", "--time-limit=3600", "--memory-limit=256M", "--no-interaction"]

###############################################################################
# Garmin worker (Python garminconnect, prepared for future sync handlers)
###############################################################################
FROM worker-python AS worker-garmin

COPY docker/python/garmin.lock /tmp/runalyze-garmin.lock
RUN pip install --no-cache-dir --no-deps -r /tmp/runalyze-garmin.lock \
    && pip check \
    && if [ "$APP_ENV" = "prod" ]; then \
      python -m pip uninstall -y pip; \
    fi

CMD ["php", "bin/console", "messenger:consume", "garmin", "--time-limit=3600", "--memory-limit=256M", "--no-interaction"]

###############################################################################
# Web Server
###############################################################################
FROM docker.io/php:$PHP_VERSION-apache AS app-runtime

ARG DEBIAN_FRONTEND
ARG APP_ENV

# Record the build environment outside the application checkout.
RUN set -eu; \
    case "$APP_ENV" in dev|prod) ;; *) echo "APP_ENV must be dev or prod." >&2; exit 1 ;; esac; \
    printf '%s\n' "$APP_ENV" > /usr/local/etc/runalyze-build-env

ENV APP_ENV=$APP_ENV \
    TZ=Europe/Berlin \
    LANG=C.UTF-8 \
    LANGUAGE=C.UTF-8 \
    LC_ALL=C.UTF-8 \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    APACHE_DOCUMENT_ROOT=/var/www/html/public

# Install packages. Lean notes:
# - no *-dev headers: install-php-extensions manages its own build
#   dependencies and keeps only the runtime libraries
# - no python3-venv/-pip and no gpxtrackposter: poster rendering happens in
#   worker-poster; python3 and rsvg-convert stay only for the poster tool's
#   availability check (Component\Tool\Poster\Availability)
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
      libsqlite3-mod-spatialite \
      spatialite-bin \
      python3 \
      librsvg2-bin \
    ; \
    if [ "$APP_ENV" = "dev" ]; then \
      apt-get install -y --no-install-recommends acl nano vim-tiny; \
    fi; \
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

# Interactive shell customizations are development-only.
RUN if [ "$APP_ENV" = "dev" ]; then \
      echo 'umask 0002' >> /etc/bash.bashrc; \
      echo 'alias ll="ls -lrt --color"' >> /etc/bash.bashrc; \
      printf '%s\n' "PS1='\n\[\e[1;33m\]\t\[\e[0m\] -\[\e[1;32m\] \h\[\e[0m\] - \[\e[1;36m\]\u\[\e[0m\] - \[\e[1;37m\]\w \n\s - \!: '" >> /etc/bash.bashrc; \
    fi

# Install PHP Extensions
COPY --from=php_extension_installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    bcmath \
    gettext \
    intl \
    pdo_mysql \
    xsl \
    zip \
    mysqli \
    gd
# Dev only: xdebug for debugging, ast for static analysis
RUN if [ "$APP_ENV" = "dev" ]; then \
      install-php-extensions xdebug ast pcntl; \
      echo "zend_extension=$(find /usr/local/lib/php/extensions/ -name xdebug.so)" > /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini; \
      echo "xdebug.mode=develop,coverage"  >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini; \
      echo "xdebug.start_with_request=yes" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini; \
      echo "xdebug.cli_color=1"            >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini; \
    fi
# Prod only
RUN if [ "$APP_ENV" = "prod" ]; then \
      install-php-extensions opcache apcu; \
    fi

WORKDIR /var/www/html

COPY --from=composer /usr/bin/composer /usr/bin/composer

# Install the shared settings and only the selected environment override.
COPY docker/php/runalyze*.ini /tmp/runalyze-php/
RUN set -eux; \
    cp /tmp/runalyze-php/runalyze.ini /usr/local/etc/php/conf.d/98-runalyze-common.ini; \
    if [ "$APP_ENV" = "dev" ]; then \
      cp /tmp/runalyze-php/runalyze-dev.ini /usr/local/etc/php/conf.d/99-runalyze-environment.ini; \
    else \
      cp /tmp/runalyze-php/runalyze-prod.ini /usr/local/etc/php/conf.d/99-runalyze-environment.ini; \
    fi; \
    rm -rf /tmp/runalyze-php

###############################################################################
# Application image: locked dependencies and application sources
###############################################################################
FROM app-runtime AS app

ARG APP_ENV

# Composer: dependencies before the sources (layer caching), --no-dev for
# prod, and no swallowed failures (set -eux). Autoload generation is
# skipped until the sources for the inc/ classmap have been copied
# (see the dump-autoload step below).
COPY composer.json composer.lock ./
RUN set -eux; \
    mkdir -p inc; \
    if [ "$APP_ENV" = "dev" ]; then \
      composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader; \
    else \
      composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader; \
    fi; \
    composer --version

# Copy the selected source tree without linked COPY layers in production.
COPY --from=application-sources /sources/ ./

# Production builds require explicitly provisioned runtime data in the build context.
RUN if [ "$APP_ENV" = "prod" ]; then \
      test -s data/timezone.sqlite && test -s data/email/disposable-domains.txt; \
    fi

# Generate the autoloader with the application's source files in place.
RUN set -eux; \
    if [ "$APP_ENV" = "prod" ]; then \
      composer dump-autoload --no-dev --no-interaction; \
      bash docker/remove-production-build-tools.sh; \
    else \
      composer dump-autoload --no-interaction; \
    fi

# Apache
# Prepare production runtime paths once, without modifying development bind mounts.
RUN if [ "$APP_ENV" = "prod" ]; then \
      bash docker/prepare-production-permissions.sh; \
    fi

COPY docker/apache/runalyze.conf /etc/apache2/sites-available/000-default.conf

# Entrypoint
COPY docker/runalyze-entrypoint*.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/runalyze-entrypoint.sh
ENTRYPOINT ["/usr/local/bin/runalyze-entrypoint.sh"]

CMD ["apache2-foreground"]

###############################################################################
# Full image (dev): app + Python stack in one artifact, so a single image
# can serve every role (web, backup, poster, garmin) via ENTRYPOINT_ROLE and
# compose command overrides. Production keeps the lean split targets.
###############################################################################
FROM app AS full

RUN test "$APP_ENV" = dev || { echo 'The full image target is development-only.' >&2; exit 1; }

# Reuse the populated poster environment and add the Garmin dependencies.
COPY --from=worker-poster /opt/venv /opt/venv
ENV PATH="/opt/venv/bin:$PATH"

COPY docker/python/garmin.lock /tmp/runalyze-garmin.lock
RUN python3 -m pip install --no-cache-dir --no-deps -r /tmp/runalyze-garmin.lock \
    && python3 -m pip check \
    && python3 -c "import gpxtrackposter.cli; import garminconnect"
