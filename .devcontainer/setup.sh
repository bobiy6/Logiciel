#!/usr/bin/env bash
# Préparation de l'environnement de démonstration (lancé une fois, à la création).
# Mot de passe de base « atelier » : environnement de démo uniquement, jamais en production.
set -euo pipefail
cd "$(dirname "$0")/.."

echo "==> Extensions PHP (PostgreSQL, intl)"
sudo apt-get update -qq
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq libpq-dev libicu-dev >/dev/null
sudo docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl >/dev/null

echo "==> Dépendances"
composer install --no-interaction --no-progress
npm ci --no-audit --no-fund
npm run build

echo "==> Configuration (.env de démonstration)"
if [ ! -f .env ]; then
    cp .env.example .env
    sed -i \
        -e "s/^APP_ENV=.*/APP_ENV=local/" \
        -e "s/^DB_HOST=.*/DB_HOST=postgres/" \
        -e "s/^DB_PASSWORD=.*/DB_PASSWORD=atelier/" \
        -e "s/^CACHE_STORE=.*/CACHE_STORE=database/" \
        -e "s/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=sync/" \
        -e "s/^MAIL_MAILER=.*/MAIL_MAILER=log/" \
        .env
    php artisan key:generate --no-interaction
fi

echo "==> Attente de PostgreSQL"
for _ in $(seq 1 30); do
    php -r 'try { new PDO("pgsql:host=postgres;dbname=atelier", "atelier", "atelier"); exit(0); } catch (Throwable $e) { exit(1); }' && break
    sleep 2
done

echo "==> Base de données et comptes de démonstration"
php artisan migrate --force --seed

echo
echo "Prêt. Le logiciel démarre sur le port 8000 (onglet « Ports »)."
echo "Connexion : manager@demo.test / password"
