#!/bin/sh
# Point d'entrée des conteneurs. Les migrations ne sont PAS lancées ici (pas de course entre
# conteneurs) : install.sh et scripts/manage.sh update les lancent explicitement.
set -e

cd /app

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY manquante : lancez install.sh" >&2
    exit 1
fi

php artisan storage:link --quiet 2>/dev/null || true
php artisan optimize --quiet

case "${CONTAINER_ROLE:-app}" in
    app)
        exec frankenphp run --config /etc/frankenphp/Caddyfile
        ;;
    worker)
        exec php artisan horizon
        ;;
    scheduler)
        exec php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac
