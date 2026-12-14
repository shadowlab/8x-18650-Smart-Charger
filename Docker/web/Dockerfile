# Battery Analyzer — Web Service
#
# This image provides the PHP/Apache front-end for the battery analyzer.
# Talks to the `db` service (MariaDB) defined in docker-compose.yml.

FROM php:8.3-apache

# Install PHP extensions used by the codebase. The original deployment
# relied on libapache2-mod-php which bundles many extensions; here we
# install the explicit set the code actually uses (mysqli for DB,
# gd for image handling on photo uploads).
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        libonig-dev \
        unzip \
        git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo pdo_mysql gd mbstring \
    && rm -rf /var/lib/apt/lists/*

# Composer (from the official image) to install PHP libraries at build time.
# mPDF (PDF cell reports) needs ext-mbstring + ext-gd, both installed above.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# The base php:8.3-apache image uses mod_php with the prefork MPM, which
# is what the SSE endpoint (ajax_php/events_module.php) needs for its
# long-running streaming connection. The endpoint disables gzip per-
# request via apache_setenv('no-gzip',...), so mod_deflate (if enabled)
# won't buffer the event stream. No extra Apache module config required;
# this comment documents the dependency for future maintainers.

# Copy application code. The codebase expects to live at /battery under
# the docroot (e.g. http://host/battery/module_view.php), matching the
# original LAMP deployment's structure.
COPY battery/ /var/www/html/battery/

# Install mPDF (used by generate_cell_report.php for PDF cell reports) into the
# app's vendor/ dir. Baked into the image so it SURVIVES container recreation --
# running `composer require` in a live container writes to the ephemeral container
# layer and is lost on the next `docker compose up -d --force-recreate`.
# generate_cell_report.php lives in battery/ajax_php/ and loads
# __DIR__ . '/../vendor/autoload.php', so vendor/ must sit at battery/vendor/.
RUN cd /var/www/html/battery \
    && composer require mpdf/mpdf:^8.2 --no-interaction --optimize-autoloader

RUN chown -R www-data:www-data /var/www/html/battery

# PHP settings. NOTE: PHP ini files do NOT expand environment variables, so
# date.timezone must be a literal value here (an earlier version mistakenly
# wrote a ${...} shell expression, which PHP treated as a bad timezone and
# caused the Apache SAPI to fail with empty responses). The actual per-user
# timezone is handled at runtime by date_default_timezone_set(); the container
# clock follows the TZ env var. This is just a safe fallback default.
RUN { \
        echo 'date.timezone = UTC'; \
        echo 'upload_max_filesize = 16M'; \
        echo 'post_max_size = 16M'; \
    } > /usr/local/etc/php/conf.d/zz-ascd.ini

# Custom entrypoint: runs the one-time single-user seed (bootstrap_user.php)
# on container start, then hands off to the normal Apache foreground startup.
# The seed no-ops if a user already exists, so it's safe on every start.
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["docker-entrypoint.sh"]
