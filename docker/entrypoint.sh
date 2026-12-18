#!/usr/bin/env bash
set -euo pipefail

mkdir -p /var/www/html/storage
chown -R www-data:www-data /var/www/html/storage
chmod 0750 /var/www/html/storage

DRIVER="${DB_DRIVER:-sqlite}"
if [[ "$DRIVER" == "mysql" || "$DRIVER" == "pgsql" ]]; then
    echo "[ems] Waiting for ${DRIVER} database at ${DB_HOST:-127.0.0.1}:${DB_PORT:-default}..."
    for _ in $(seq 1 40); do
        if php -r '
            require "/var/www/html/vendor/autoload.php";
            try {
                VoxDroid\EMS\Database::connect(VoxDroid\EMS\Config::fromArray(getenv(), "/var/www/html"));
                exit(0);
            } catch (Throwable) {
                exit(1);
            }
        '; then
            break
        fi
        sleep 1
    done
fi

INIT_ARGS=(init)
if [[ "${EMS_SEED_DEMO:-0}" == "1" && "${APP_ENV:-production}" != "production" ]]; then
    INIT_ARGS+=(--seed-demo)
fi

su -s /bin/sh www-data -c "php /var/www/html/bin/ems ${INIT_ARGS[*]}"

exec "$@"
