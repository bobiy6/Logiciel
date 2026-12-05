#!/usr/bin/env bash
# =============================================================================================
#  Atelier — installation automatique sur un serveur vierge (Debian / Ubuntu).
#
#  Interactif :          sudo ./install.sh        (déjà connecté en root : ./install.sh)
#  Sans question :       sudo ./install.sh --config install.conf
#  Depuis GitHub :       curl -fsSL <url-brute-de-install.sh> | sudo bash -s -- --config /chemin/install.conf
#
#  Relançable sans risque : les secrets existants (.env) sont conservés, les migrations et
#  les données de départ ne sont appliquées qu'une fois.
#  Voir install.conf.example pour toutes les options.
# =============================================================================================
set -Eeuo pipefail

# --- Valeurs par défaut -----------------------------------------------------------------------
INSTALL_DIR="${INSTALL_DIR:-/opt/atelier}"
REPO_URL="${REPO_URL:-https://github.com/bobiy6/Logiciel.git}"
REPO_BRANCH="${REPO_BRANCH:-main}"
CONFIG_FILE=""
NON_INTERACTIVE="${NON_INTERACTIVE:-0}"

# Clés acceptées dans le fichier de configuration (rien d'autre n'est lu).
CONFIG_KEYS=(INSTALL_DIR REPO_URL REPO_BRANCH APP_NAME COUNTRY ORG_NAME STORE_NAME STORE_CODE
    LEGAL_NAME LEGAL_FORM COMPANY_NUMBER VAT_NUMBER SIRET STORE_EMAIL STORE_PHONE STORE_STREET
    STORE_POSTAL_CODE STORE_CITY DOMAIN HTTP_PORT HTTPS_PORT MANAGER_NAME MANAGER_EMAIL MANAGER_PASSWORD
    SMTP_HOST SMTP_PORT SMTP_USERNAME SMTP_PASSWORD SMTP_ENCRYPTION MAIL_FROM_ADDRESS MAIL_FROM_NAME
    FEATURES DISABLE_FEATURES STOP_CONFLICTING_SERVICES)

# --- Affichage ------------------------------------------------------------------------------
if [ -t 1 ]; then B=$'\e[1m'; G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; N=$'\e[0m'; else B=""; G=""; Y=""; R=""; N=""; fi
step() { echo; echo "${B}==> $*${N}"; }
info() { echo "    $*"; }
ok()   { echo "    ${G}✔${N} $*"; }
warn() { echo "    ${Y}!${N} $*" >&2; }
die()  { echo "${R}✘ $*${N}" >&2; exit 1; }
trap 'die "Erreur ligne $LINENO (commande : $BASH_COMMAND). L installation peut être relancée."' ERR

usage() {
    sed -n '2,13p' "$0" | sed 's/^#  \{0,1\}//'
    exit 0
}

# --- Arguments ------------------------------------------------------------------------------
while [ $# -gt 0 ]; do
    case "$1" in
        --config) CONFIG_FILE="${2:?--config attend un fichier}"; NON_INTERACTIVE=1; shift 2 ;;
        --dir) INSTALL_DIR="${2:?}"; shift 2 ;;
        --non-interactive|-y) NON_INTERACTIVE=1; shift ;;
        -h|--help) usage ;;
        *) die "Option inconnue : $1 (voir --help)" ;;
    esac
done

# Lecture sûre d'un fichier KEY=VALUE (pas de « source » : aucun code exécuté).
load_config() {
    local file="$1" line key value
    [ -f "$file" ] || die "Fichier de configuration introuvable : $file"
    while IFS= read -r line || [ -n "$line" ]; do
        line="${line%$'\r'}"
        [[ "$line" =~ ^[[:space:]]*(#|$) ]] && continue
        [[ "$line" =~ ^([A-Z_]+)=(.*)$ ]] || { warn "Ligne ignorée : $line"; continue; }
        key="${BASH_REMATCH[1]}"; value="${BASH_REMATCH[2]}"
        value="${value#\"}"; value="${value%\"}"; value="${value#\'}"; value="${value%\'}"
        if [[ " ${CONFIG_KEYS[*]} " == *" $key "* ]]; then
            printf -v "$key" '%s' "$value"
        else
            warn "Clé inconnue ignorée : $key"
        fi
    done < "$file"
}

# Question avec valeur par défaut. Ne pose rien si la variable est déjà définie ou en mode auto.
ask() {
    local var="$1" prompt="$2" default="${3:-}" secret="${4:-0}" answer
    if [ -n "${!var:-}" ]; then return; fi
    if [ "$NON_INTERACTIVE" = "1" ]; then printf -v "$var" '%s' "$default"; return; fi
    if [ "$secret" = "1" ]; then
        read -r -s -p "    $prompt${default:+ [$default]} : " answer < /dev/tty; echo
    else
        read -r -p "    $prompt${default:+ [$default]} : " answer < /dev/tty
    fi
    printf -v "$var" '%s' "${answer:-$default}"
}

random_secret() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "${1:-32}"; }

# Écrit KEY=VALUE dans .env (remplace ou ajoute). Les valeurs sont écrites entre apostrophes :
# littérales à la fois pour Laravel (phpdotenv) et pour Docker Compose (pas d'interpolation de $).
set_env() {
    local key="$1" value="$2" file="$APP_DIR/.env" line
    case "$value" in
        *"'"*)
            case "$value" in *'$'*) die "La valeur de $key ne peut pas contenir à la fois ' et \$." ;; esac
            line="$key=\"$(printf '%s' "$value" | sed -e 's/[\\"]/\\&/g')\"" ;;
        *) line="$key='$value'" ;;
    esac
    local tmp; tmp=$(mktemp)
    if grep -qE "^${key}=" "$file"; then
        LINE="$line" KEY="$key" awk 'index($0, ENVIRON["KEY"] "=") == 1 { print ENVIRON["LINE"]; next } { print }' "$file" > "$tmp"
    else
        cat "$file" > "$tmp"; printf '%s\n' "$line" >> "$tmp"
    fi
    cat "$tmp" > "$file"; rm -f "$tmp"
}
get_env() { grep -E "^$1=" "$APP_DIR/.env" 2>/dev/null | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }

compose() { docker compose --project-directory "$APP_DIR" -f "$APP_DIR/docker-compose.yml" "$@"; }
artisan() { compose run --rm --no-deps -T -e CONTAINER_ROLE=cli app php artisan "$@"; }

# =============================================================================================
step "1/7 Vérification du système"
[ "$(id -u)" -eq 0 ] || die "Lancez ce script en root (sudo)."
. /etc/os-release 2>/dev/null || true
case "${ID:-}" in
    debian|ubuntu) ok "Système : ${PRETTY_NAME}" ;;
    *) warn "Système non testé (${PRETTY_NAME:-inconnu}) : Debian 12+ ou Ubuntu 22.04+ recommandés." ;;
esac
mem_mb=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
[ "$mem_mb" -ge 1800 ] && ok "Mémoire : ${mem_mb} Mo" || warn "Mémoire faible (${mem_mb} Mo) : 2 Go minimum conseillés."
disk_gb=$(df -Pk / | awk 'NR==2 {print int($4/1024/1024)}')
[ "$disk_gb" -ge 10 ] && ok "Disque libre : ${disk_gb} Go" || warn "Peu d'espace disque (${disk_gb} Go) : 10 Go minimum conseillés."

step "2/7 Installation des prérequis"
missing=()
for bin in curl git openssl awk ss; do command -v "$bin" >/dev/null || missing+=("$bin"); done
if [ ${#missing[@]} -gt 0 ]; then
    command -v apt-get >/dev/null || die "Installez manuellement : ${missing[*]}"
    info "Installation de : ${missing[*]}"
    apt-get update -qq && DEBIAN_FRONTEND=noninteractive apt-get install -y -qq curl git openssl ca-certificates gawk iproute2 >/dev/null
fi
ok "Outils de base présents"

if ! command -v docker >/dev/null; then
    info "Installation de Docker (script officiel get.docker.com)…"
    curl -fsSL https://get.docker.com | sh >/dev/null
fi
systemctl enable --now docker >/dev/null 2>&1 || service docker start >/dev/null 2>&1 || true
if ! docker info >/dev/null 2>&1; then
    if [ -f /proc/1/environ ] && grep -qa 'container=lxc' /proc/1/environ; then
        die "Docker ne démarre pas dans ce conteneur LXC. Sur Proxmox : conteneur › Options › Features › cocher « Nesting » et « keyctl », redémarrer le conteneur, puis relancer ce script."
    fi
    die "Docker est installé mais ne répond pas (systemctl status docker)."
fi
docker compose version >/dev/null 2>&1 || die "Le plugin « docker compose » est absent. Installez docker-compose-plugin."
ok "Docker $(docker version --format '{{.Server.Version}}' 2>/dev/null) et $(docker compose version --short)"

step "3/7 Récupération du code"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" 2>/dev/null && pwd || echo "")"
if [ -n "$CONFIG_FILE" ]; then load_config "$CONFIG_FILE"; fi
if [ -n "$SCRIPT_DIR" ] && [ -f "$SCRIPT_DIR/docker-compose.yml" ] && [ -f "$SCRIPT_DIR/artisan" ]; then
    APP_DIR="$SCRIPT_DIR"
    ok "Code présent dans $APP_DIR"
elif [ -d "$INSTALL_DIR/.git" ]; then
    APP_DIR="$INSTALL_DIR"
    git -C "$APP_DIR" pull --ff-only --quiet && ok "Code mis à jour dans $APP_DIR"
else
    APP_DIR="$INSTALL_DIR"
    git clone --quiet --branch "$REPO_BRANCH" "$REPO_URL" "$APP_DIR" \
        || die "Clonage impossible. Dépôt privé ? Utilisez une URL avec jeton ou une clé de déploiement."
    ok "Code récupéré dans $APP_DIR"
fi
cd "$APP_DIR"

# Configuration d'une installation précédente (relance) puis fichier fourni (prioritaire).
[ -f "$APP_DIR/install.conf" ] && [ "$APP_DIR/install.conf" != "$CONFIG_FILE" ] && load_config "$APP_DIR/install.conf"
[ -n "$CONFIG_FILE" ] && load_config "$CONFIG_FILE"

step "4/7 Configuration"
[ "$NON_INTERACTIVE" = "1" ] || info "Appuyez sur Entrée pour accepter la valeur proposée entre crochets."
ask COUNTRY "Pays du magasin (BE ou FR)" "BE"
COUNTRY=$(echo "$COUNTRY" | tr '[:lower:]' '[:upper:]')
[[ "$COUNTRY" =~ ^(BE|FR)$ ]] || die "Pays non pris en charge : $COUNTRY"
ask ORG_NAME "Nom de la société" "Mon atelier"
ask STORE_NAME "Nom du magasin" "$ORG_NAME"
ask STORE_CODE "Code court du magasin (ex. BXL)" "MAG1"
ask LEGAL_FORM "Forme juridique (SRL, SA, SAS, EURL, EI…)" ""
if [ "$COUNTRY" = "BE" ]; then
    ask COMPANY_NUMBER "Numéro d'entreprise BCE (0123.456.789)" ""
else
    ask COMPANY_NUMBER "SIREN (9 chiffres)" ""
    ask SIRET "SIRET de l'établissement (14 chiffres)" ""
fi
ask STORE_STREET "Adresse (rue et numéro)" ""
ask STORE_POSTAL_CODE "Code postal" ""
ask STORE_CITY "Ville" ""
ask STORE_PHONE "Téléphone du magasin" ""
ask STORE_EMAIL "E-mail du magasin" ""
ask DOMAIN "Nom de domaine du logiciel (ex. atelier.mondomaine.be, ou localhost)" "localhost"
ask MANAGER_NAME "Nom du manager" "Manager"
ask MANAGER_EMAIL "E-mail du manager (identifiant de connexion)" "${STORE_EMAIL:-admin@example.com}"
ask MANAGER_PASSWORD "Mot de passe du manager (vide = généré)" "" 1
ask SMTP_HOST "Serveur SMTP (vide = e-mails écrits dans les journaux)" ""
if [ -n "$SMTP_HOST" ]; then
    ask SMTP_PORT "Port SMTP" "587"
    ask SMTP_USERNAME "Utilisateur SMTP" ""
    ask SMTP_PASSWORD "Mot de passe SMTP" "" 1
    ask MAIL_FROM_ADDRESS "Adresse d'expédition" "${STORE_EMAIL:-no-reply@$DOMAIN}"
fi
ask FEATURES "Options à activer en plus (points,contracts,sms) — vide = aucune" ""
APP_NAME="${APP_NAME:-Atelier}"
MAIL_FROM_NAME="${MAIL_FROM_NAME:-$STORE_NAME}"
HTTP_PORT="${HTTP_PORT:-80}"
HTTPS_PORT="${HTTPS_PORT:-443}"
STOP_CONFLICTING_SERVICES="${STOP_CONFLICTING_SERVICES:-no}"

# --- Ports HTTP/HTTPS : un autre serveur web (Apache, Nginx…) les occupe souvent déjà ----------
# Programme qui écoute sur un port TCP (vide si le port est libre).
port_owner() {
    local line
    line=$(ss -Hltnp "sport = :$1" 2>/dev/null | head -1 || true)
    [ -n "$line" ] || return 0
    printf '%s' "$line" | grep -o 'users:(("[^"]*"' | head -1 | sed -e 's/users:(("//' -e 's/"$//' || true
    printf '%s' "$line" | grep -q 'users:' || echo "inconnu"
}
first_free_port() {
    local p="$1"
    while [ -n "$(port_owner "$p")" ]; do p=$((p + 1)); done
    echo "$p"
}
service_for() {
    local unit
    case "$1" in
        apache2|httpd) unit=apache2 ;;
        nginx) unit=nginx ;;
        lighttpd) unit=lighttpd ;;
        caddy) unit=caddy ;;
        *) return 0 ;;
    esac
    if systemctl cat "$unit.service" >/dev/null 2>&1; then echo "$unit"; fi
    return 0
}
# Libère le port demandé (arrêt du serveur web en place) ou en choisit un autre.
resolve_port() {
    local var="$1" label="$2" fallback="$3" port owner unit answer alt
    port="${!var}"
    owner=$(port_owner "$port")
    [ -n "$owner" ] || return 0
    # Relance : le port est déjà tenu par Atelier lui-même.
    if [ "$owner" = "docker-proxy" ] && [ -n "$(compose ps --status running -q app 2>/dev/null)" ]; then return 0; fi
    warn "Le port $port ($label) est déjà utilisé par « $owner »."
    unit=$(service_for "$owner")
    if [ -n "$unit" ]; then
        answer=""
        if [ "$NON_INTERACTIVE" = "1" ]; then
            [ "$STOP_CONFLICTING_SERVICES" = "yes" ] && answer="o"
        else
            read -r -p "    Arrêter et désactiver « $unit » pour libérer le port $port ? (o = oui, n = utiliser un autre port) [o] : " answer < /dev/tty
            answer="${answer:-o}"
        fi
        if [[ "$answer" =~ ^[oOyY] ]]; then
            systemctl disable --now "$unit" >/dev/null 2>&1 || true
            sleep 1
            if [ -z "$(port_owner "$port")" ]; then ok "« $unit » arrêté et désactivé : port $port libéré"; return 0; fi
            warn "Le port $port est toujours occupé."
        fi
    fi
    alt=$(first_free_port "$fallback")
    if [ "$NON_INTERACTIVE" = "1" ]; then
        answer="$alt"
    else
        read -r -p "    Port à utiliser pour $label [$alt] : " answer < /dev/tty
        answer="${answer:-$alt}"
    fi
    [[ "$answer" =~ ^[0-9]+$ ]] && [ "$answer" -ge 1 ] && [ "$answer" -le 65535 ] || die "Port invalide : $answer"
    [ -z "$(port_owner "$answer")" ] || die "Le port $answer est lui aussi occupé."
    printf -v "$var" '%s' "$answer"
    ok "$label : port $answer"
}
resolve_port HTTP_PORT "HTTP" 8080
resolve_port HTTPS_PORT "HTTPS" 8443
[ "$HTTP_PORT" = "$HTTPS_PORT" ] && die "Les ports HTTP et HTTPS doivent être différents."
if [ "$HTTP_PORT" != "80" ] || [ "$HTTPS_PORT" != "443" ]; then
    warn "Ports non standard ($HTTP_PORT / $HTTPS_PORT) : le certificat Let's Encrypt automatique ne peut pas être obtenu."
    warn "Pour un vrai certificat, libérez les ports 80 et 443 (ou passez par votre serveur web en proxy) puis relancez avec HTTP_PORT=\"80\" et HTTPS_PORT=\"443\" dans install.conf."
fi

# Sauvegarde des réponses pour une relance sans question (mots de passe exclus).
{
    echo "# Généré par install.sh le $(date -Iseconds). Les mots de passe ne sont pas conservés ici."
    for k in "${CONFIG_KEYS[@]}"; do
        case "$k" in MANAGER_PASSWORD|SMTP_PASSWORD) continue ;; esac
        printf '%s="%s"\n' "$k" "${!k:-}"
    done
} > "$APP_DIR/install.conf"
chmod 600 "$APP_DIR/install.conf"
ok "Réponses enregistrées dans install.conf"

# --- .env : les secrets existants sont conservés --------------------------------------------
[ -f "$APP_DIR/.env" ] || cp "$APP_DIR/.env.example" "$APP_DIR/.env"
chmod 600 "$APP_DIR/.env"
[ -n "$(get_env APP_KEY)" ] || set_env APP_KEY "base64:$(openssl rand -base64 32)"
db_pass=$(get_env DB_PASSWORD); [ -n "$db_pass" ] || set_env DB_PASSWORD "$(random_secret 32)"
redis_pass=$(get_env REDIS_PASSWORD); { [ -n "$redis_pass" ] && [ "$redis_pass" != "null" ]; } || set_env REDIS_PASSWORD "$(random_secret 32)"
if [ "$COUNTRY" = "FR" ]; then tz="Europe/Paris"; else tz="Europe/Brussels"; fi
url="https://$DOMAIN"
[ "$HTTPS_PORT" != "443" ] && url="https://$DOMAIN:$HTTPS_PORT"

set_env APP_NAME "$APP_NAME"
set_env APP_ENV production
set_env APP_DEBUG false
set_env APP_URL "$url"
set_env APP_TIMEZONE "$tz"
set_env SERVER_NAME "$DOMAIN"
set_env HTTP_PORT "$HTTP_PORT"
set_env HTTPS_PORT "$HTTPS_PORT"
set_env DB_CONNECTION pgsql
set_env DB_HOST postgres
set_env DB_PORT 5432
set_env DB_DATABASE atelier
set_env DB_USERNAME atelier
set_env REDIS_HOST redis
set_env CACHE_STORE redis
set_env QUEUE_CONNECTION redis
set_env SESSION_DRIVER database
set_env SESSION_SECURE_COOKIE true
set_env LOG_STACK daily
set_env LOG_LEVEL warning
if [ -n "$SMTP_HOST" ]; then
    set_env MAIL_MAILER smtp
    set_env MAIL_HOST "$SMTP_HOST"
    set_env MAIL_PORT "${SMTP_PORT:-587}"
    set_env MAIL_USERNAME "${SMTP_USERNAME:-}"
    [ -n "${SMTP_PASSWORD:-}" ] && set_env MAIL_PASSWORD "$SMTP_PASSWORD"
    set_env MAIL_SCHEME "$([ "${SMTP_PORT:-587}" = "465" ] && echo smtps || echo smtp)"
    set_env MAIL_FROM_ADDRESS "${MAIL_FROM_ADDRESS}"
else
    set_env MAIL_MAILER log
    set_env MAIL_FROM_ADDRESS "${MAIL_FROM_ADDRESS:-no-reply@$DOMAIN}"
fi
set_env MAIL_FROM_NAME "$MAIL_FROM_NAME"
ok "Fichier .env prêt (secrets générés une seule fois, droits 600)"

step "5/7 Construction et démarrage de la base"
compose build --pull app
compose up -d --wait postgres redis
ok "PostgreSQL et Redis démarrés"
artisan migrate --force
ok "Base de données à jour"

step "6/7 Données de départ"
install_args=(atelier:install --country="$COUNTRY" --org-name="$ORG_NAME" --store-name="$STORE_NAME"
    --store-code="$STORE_CODE" --legal-name="${LEGAL_NAME:-$ORG_NAME}" --manager-name="$MANAGER_NAME"
    --manager-email="$MANAGER_EMAIL")
[ -n "${LEGAL_FORM:-}" ] && install_args+=(--legal-form="$LEGAL_FORM")
[ -n "${COMPANY_NUMBER:-}" ] && install_args+=(--company-number="$COMPANY_NUMBER")
[ -n "${VAT_NUMBER:-}" ] && install_args+=(--vat-number="$VAT_NUMBER")
[ -n "${SIRET:-}" ] && install_args+=(--siret="$SIRET")
[ -n "${STORE_EMAIL:-}" ] && install_args+=(--store-email="$STORE_EMAIL")
[ -n "${STORE_PHONE:-}" ] && install_args+=(--store-phone="$STORE_PHONE")
[ -n "${STORE_STREET:-}" ] && install_args+=(--street="$STORE_STREET")
[ -n "${STORE_POSTAL_CODE:-}" ] && install_args+=(--postal-code="$STORE_POSTAL_CODE")
[ -n "${STORE_CITY:-}" ] && install_args+=(--city="$STORE_CITY")
[ -n "${MANAGER_PASSWORD:-}" ] && install_args+=(--manager-password="$MANAGER_PASSWORD")
[ -n "${FEATURES:-}" ] && install_args+=(--features="$FEATURES")
[ -n "${DISABLE_FEATURES:-}" ] && install_args+=(--disable-features="$DISABLE_FEATURES")
install_output=$(artisan "${install_args[@]}")
echo "$install_output" | grep -v '^MANAGER_PASSWORD=' | sed 's/^/    /'
generated_password=$(echo "$install_output" | sed -n 's/^MANAGER_PASSWORD=//p' | tr -d '\r')

step "7/7 Démarrage des services"
compose up -d --remove-orphans
ok "Application, worker (Horizon) et planificateur démarrés"
if [ -n "$SMTP_HOST" ]; then
    if artisan atelier:mail-test "$MANAGER_EMAIL" >/dev/null 2>&1; then
        ok "E-mail de test envoyé à $MANAGER_EMAIL"
    else
        warn "L'e-mail de test a échoué : vérifiez les paramètres SMTP dans $APP_DIR/.env puis relancez ce script."
    fi
fi

echo
echo "${G}${B}Installation terminée.${N}"
echo
echo "  Adresse du logiciel : ${B}${url}${N}"
echo "  Identifiant manager : ${B}${MANAGER_EMAIL}${N}"
if [ -n "$generated_password" ]; then
    echo "  Mot de passe        : ${B}${generated_password}${N}   (à changer après la première connexion)"
else
    echo "  Mot de passe        : inchangé (installation existante) — « Mot de passe oublié » si besoin."
fi
[ "$DOMAIN" = "localhost" ] && echo "  ${Y}Domaine localhost : certificat HTTPS interne (avertissement du navigateur normal).${N}"
echo
echo "  Mise à jour  : sudo $APP_DIR/scripts/manage.sh update"
echo "  Sauvegarde   : sudo $APP_DIR/scripts/manage.sh backup"
echo "  Restauration : sudo $APP_DIR/scripts/manage.sh restore <fichier>"
echo
