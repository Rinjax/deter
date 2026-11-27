# One PHP image for every PHP process in Deter: the web UI, the MQTT listener,
# the scheduler and (later) Horizon. compose.yaml builds it once and every PHP
# service uses it, so they always run exactly the same PHP build.
#
# Base: FrankenPHP, a web server (Caddy) with PHP built in. The same image also
# has the normal `php` command line, which the non-web services use.
# PHP 8.5.13 at the time of writing, the same version as Herd on this machine.
FROM dunglas/frankenphp:1-php8.5

# The base image already has what composer.lock requires (mbstring, xml, ...).
# Added here:
#   pcntl      signal handling: mqtt:listen stops cleanly on SIGTERM; Horizon needs it too
#   pdo_mysql  MySQL
#   redis      phpredis, because .env sets REDIS_CLIENT=phpredis
#   intl       Laravel's Number helpers and translations
#   zip        lets Composer unpack packages
RUN install-php-extensions pcntl pdo_mysql redis intl zip

# Composer, copied from its official image, so composer runs with this same PHP.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PHP's recommended development settings: errors are displayed, assertions are on.
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# The project is mounted here by compose.yaml, not copied in, so code changes
# show up immediately without rebuilding the image.
WORKDIR /app
