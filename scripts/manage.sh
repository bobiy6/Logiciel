#!/usr/bin/env bash
# =============================================================================================
#  Atelier — exploitation courante.
#
#    manage.sh update                 Sauvegarde, récupère la dernière version, migre, redémarre
#    manage.sh backup                 Sauvegarde complète (base + fichiers + .env) dans backups/
#    manage.sh restore <fichier> [-y] Restaure une sauvegarde (écrase les données actuelles)
#    manage.sh status                 État des services
#    manage.sh logs [service]         Journaux (app, horizon, scheduler, postgres, redis)
#    manage.sh artisan <commande>     Lance une commande Laravel (ex. audit:verify)
#
#  Variables : BACKUP_DIR (défaut <app>/backups), BACKUP_KEEP (défaut 14 sauvegardes).
# =============================================================================================
set -Eeuo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-$APP_DIR/backups}"
BACKUP_KEEP="${BACKUP_KEEP:-14}"

if [ -t 1 ]; then B=$'\e[1m'; G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; N=$'\e[0m'; else B=""; G=""; Y=""; R=""; N=""; fi
step() { echo "${B}==> $*${N}"; }
ok()   { echo "    ${G}✔${N} $*"; }
warn() { echo "    ${Y}!${N} $*" >&2; }
die()  { echo "${R}✘ $*${N}" >&2; exit 1; }

cd "$APP_DIR"
[ -f .env ] || die "Fichier .env absent : lancez d'abord install.sh."

compose() { docker compose --project-directory "$APP_DIR" -f "$APP_DIR/docker-compose.yml" "$@"; }
artisan() { compose run --rm --no-deps -T -e CONTAINER_ROLE=cli app php artisan "$@"; }
env_value() { grep -E "^$1=" .env | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }

DB_NAME="$(env_value DB_DATABASE)"
DB_USER="$(env_value DB_USERNAME)"

cmd_backup() {
    step "Sauvegarde"
    mkdir -p "$BACKUP_DIR"
    chmod 700 "$BACKUP_DIR"
    local stamp work archive
    stamp="$(date +%Y%m%d-%H%M%S)"
    work="$(mktemp -d)"
    archive="$BACKUP_DIR/atelier-$stamp.tar.gz"

    compose up -d --wait postgres >/dev/null
    compose exec -T postgres pg_dump -U "$DB_USER" -d "$DB_NAME" -Fc --no-owner > "$work/database.dump"
    ok "Base de données exportée"

    compose run --rm --no-deps -T -e CONTAINER_ROLE=cli app tar -C /app -czf - storage/app > "$work/storage.tar.gz"
    ok "Fichiers (photos, documents) exportés"

    # La clé APP_KEY est indispensable pour relire les données chiffrées.
    cp .env "$work/env"
    git rev-parse HEAD > "$work/version" 2>/dev/null || echo "inconnue" > "$work/version"

    tar -C "$work" -czf "$archive" .
    chmod 600 "$archive"
    rm -r -- "${work:?}"
    ok "Sauvegarde : $archive ($(du -h "$archive" | cut -f1))"

    # Rotation
    ls -1t "$BACKUP_DIR"/atelier-*.tar.gz 2>/dev/null | tail -n +"$((BACKUP_KEEP + 1))" | while read -r old; do
        rm -f -- "$old"
    done
    warn "Copiez régulièrement les sauvegardes hors de ce serveur (elles contiennent la clé de chiffrement)."
}

cmd_restore() {
    local file="${1:-}" yes="${2:-}"
    [ -n "$file" ] && [ -f "$file" ] || die "Usage : manage.sh restore <fichier.tar.gz> [-y]"
    if [ "$yes" != "-y" ]; then
        read -r -p "Les données actuelles seront REMPLACÉES par $file. Taper « RESTAURER » pour confirmer : " answer
        [ "$answer" = "RESTAURER" ] || die "Restauration annulée."
    fi

    step "Restauration de $file"
    local work; work="$(mktemp -d)"
    tar -C "$work" -xzf "$file"
    [ -f "$work/database.dump" ] || die "Archive invalide (database.dump manquant)."

    cp .env ".env.before-restore-$(date +%Y%m%d-%H%M%S)"
    cp "$work/env" .env
    chmod 600 .env
    ok ".env restauré (l'ancien est conservé en .env.before-restore-*)"

    compose stop app horizon scheduler >/dev/null 2>&1 || true
    compose up -d --wait postgres redis >/dev/null
    compose exec -T postgres psql -U "$DB_USER" -d postgres -v ON_ERROR_STOP=1 \
        -c "DROP DATABASE IF EXISTS \"$DB_NAME\" WITH (FORCE);" -c "CREATE DATABASE \"$DB_NAME\" OWNER \"$DB_USER\";" >/dev/null
    compose exec -T postgres pg_restore -U "$DB_USER" -d "$DB_NAME" --no-owner --exit-on-error < "$work/database.dump"
    ok "Base de données restaurée"

    compose run --rm --no-deps -T -e CONTAINER_ROLE=cli app sh -c 'rm -rf /app/storage/app/* && tar -C /app -xzf -' < "$work/storage.tar.gz"
    ok "Fichiers restaurés"
    rm -r -- "${work:?}"

    artisan migrate --force
    compose up -d
    artisan audit:verify || warn "Le journal d'audit restauré ne passe pas la vérification d'intégrité."
    ok "Restauration terminée"
}

cmd_update() {
    cmd_backup
    step "Mise à jour"
    if [ -d .git ]; then
        git pull --ff-only
        ok "Code à jour ($(git rev-parse --short HEAD))"
    else
        warn "Pas de dépôt Git : code local conservé."
    fi
    compose build --pull app
    compose up -d --wait postgres redis >/dev/null
    artisan down --retry=30 || true
    artisan migrate --force
    artisan permissions:sync
    compose up -d --remove-orphans
    artisan up || true
    artisan horizon:terminate >/dev/null 2>&1 || true
    ok "Mise à jour terminée"
}

case "${1:-}" in
    backup) cmd_backup ;;
    restore) shift; cmd_restore "$@" ;;
    update) cmd_update ;;
    status) compose ps ;;
    logs) shift; compose logs -f --tail=200 "$@" ;;
    artisan) shift; artisan "$@" ;;
    *) sed -n '2,13p' "$0" | sed 's/^#  \{0,1\}//'; exit 1 ;;
esac
