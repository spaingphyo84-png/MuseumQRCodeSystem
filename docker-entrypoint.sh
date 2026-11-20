#!/bin/sh
# Ensure upload dirs exist and are writable by Apache before starting.
# Named volumes keep whatever ownership they were first created with
# (e.g. a host uid), so re-assert www-data ownership on every boot.
set -e

UPLOADS=/var/www/html/public/uploads

mkdir -p "$UPLOADS/qr"
chown -R www-data:www-data "$UPLOADS"
chmod -R u+rwX,go+rX "$UPLOADS"

exec docker-php-entrypoint "$@"
