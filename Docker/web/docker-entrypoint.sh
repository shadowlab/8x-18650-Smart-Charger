#!/bin/sh
# docker-entrypoint.sh
#
# Wraps the stock php:8.3-apache entrypoint. On every container start it runs
# the one-time single-user seed (bootstrap_user.php), which no-ops if a user
# already exists, then hands off to the normal Apache foreground startup.
#
# The seed is idempotent and cheap, so running it each start is harmless and
# means the user is created the first time the DB is reachable — no manual
# register.php step.

set -e

echo "[entrypoint] Running first-run user bootstrap..."
# Don't let a bootstrap hiccup stop the web server from coming up.
php /var/www/html/battery/bootstrap_user.php || \
    echo "[entrypoint] bootstrap_user.php returned non-zero; continuing to start Apache."

echo "[entrypoint] Starting Apache..."
# Hand off to the image's normal entrypoint + command (apache2-foreground).
exec docker-php-entrypoint apache2-foreground
