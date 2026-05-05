#!/bin/sh
set -e

# Ensure Laravel-managed directories are writable by the runtime user.
# storage/ and bootstrap/cache/ are bind-mounted from the host, where ownership
# does not survive cleanly, so we chmod them on every start.
if [ -d /var/www/html/storage ]; then
    mkdir -p /var/www/html/storage/framework/cache/data \
             /var/www/html/storage/framework/sessions \
             /var/www/html/storage/framework/views \
             /var/www/html/storage/logs
    chmod -R 0777 /var/www/html/storage
fi

if [ -d /var/www/html/bootstrap/cache ]; then
    chmod -R 0777 /var/www/html/bootstrap/cache
fi

exec "$@"
