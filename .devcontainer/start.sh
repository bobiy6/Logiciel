#!/usr/bin/env bash
# Démarre le logiciel en arrière-plan à chaque ouverture du Codespace.
cd "$(dirname "$0")/.."
pkill -f "artisan serve" 2>/dev/null || true
nohup php artisan serve --host=0.0.0.0 --port=8000 > storage/logs/serve.log 2>&1 &
echo "Atelier démarré sur le port 8000."
