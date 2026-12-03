#!/usr/bin/env bash
# =============================================================================
#  Préparation du serveur (À LANCER UNE SEULE FOIS, en root) :
#     sudo bash deploy/setup-server.sh
#
#  Ce script est idempotent : le relancer ne casse rien et n'écrase pas les .env.
#   - crée /var/www/nisistransfert (prod) et /var/www/nisistransfert-test (test)
#   - crée le coffre des .env : /etc/nisistransfert/{prod,test}.env
#   - crée la base de test PostgreSQL
#   - installe la config nginx (sous-dossiers /nisistransfert et /nisistransfert-test)
#   - autorise deploy à recharger PHP-FPM sans mot de passe
#   - installe le cron du scheduler Laravel pour test et prod
# =============================================================================
set -Eeuo pipefail

DEPLOY_USER="deploy"
WEB_GROUP="www-data"
DOMAIN="nisisbusiness.com"
ENV_STORE="/etc/nisistransfert"
CURRENT_ENV="/home/deploy/MoneyTransfertApp-work/backend/.env"       # .env actuel, sert de modèle
CURRENT_STORAGE="/home/deploy/MoneyTransfertApp-work/backend/storage"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PHP_FPM_SERVICE="php8.3-fpm"
TEST_DB="nisis_transfert_test"

log()  { echo -e "\e[34m==>\e[0m $*"; }
ok()   { echo -e "\e[32m✔\e[0m $*"; }
warn() { echo -e "\e[33m⚠\e[0m $*" >&2; }
die()  { echo -e "\e[31m✘ $*\e[0m" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "À lancer avec sudo : sudo bash $0"

# Remplace ou ajoute KEY=VALUE dans un .env
set_env() {
    local file="$1" key="$2" value="$3" tmp
    tmp="$(mktemp)"
    awk -v k="$key" -v v="$value" '
        BEGIN { done = 0 }
        $0 ~ "^" k "=" { print k "=" v; done = 1; next }
        { print }
        END { if (!done) print k "=" v }
    ' "$file" > "$tmp"
    cat "$tmp" > "$file"; rm -f "$tmp"
}
env_get() { grep -E "^$2=" "$1" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

# ------------------------------------------------------------------ 1. groupe
log "Ajout de $DEPLOY_USER au groupe $WEB_GROUP"
usermod -aG "$WEB_GROUP" "$DEPLOY_USER"

# ------------------------------------------------------------------ 2. dossiers
for base in /var/www/nisistransfert /var/www/nisistransfert-test; do
    log "Préparation de $base"
    mkdir -p "$base"/releases "$base"/backups \
             "$base"/shared/storage/{app/public,logs} \
             "$base"/shared/storage/framework/{cache/data,sessions,views,testing}
    chown -R "$DEPLOY_USER:$WEB_GROUP" "$base"
    chmod 2750 "$base" "$base/releases"           # setgid : tout hérite du groupe www-data
    chmod 700  "$base/backups"
    # storage : écrit à la fois par PHP-FPM (www-data) et par artisan/cron (deploy)
    find "$base/shared/storage" -type d -exec chmod 2770 {} +
    find "$base/shared/storage" -type f -exec chmod 660 {} +
    setfacl -R    -m "u:$DEPLOY_USER:rwX,u:$WEB_GROUP:rwX,g:$WEB_GROUP:rwX" "$base/shared/storage"
    setfacl -R -d -m "u:$DEPLOY_USER:rwX,u:$WEB_GROUP:rwX,g:$WEB_GROUP:rwX" "$base/shared/storage"
done

# Reprise des fichiers uploadés existants pour la prod (sans rien écraser)
if [[ -d "$CURRENT_STORAGE/app/public" ]]; then
    cp -an "$CURRENT_STORAGE/app/public/." /var/www/nisistransfert/shared/storage/app/public/ || true
    chown -R "$DEPLOY_USER:$WEB_GROUP" /var/www/nisistransfert/shared/storage/app/public
fi
ok "Dossiers prêts"

# ------------------------------------------------------------------ 3. coffre .env
log "Coffre des .env : $ENV_STORE"
install -d -o root -g "$DEPLOY_USER" -m 750 "$ENV_STORE"

PROD_ENV="$ENV_STORE/prod.env"
TEST_ENV="$ENV_STORE/test.env"

if [[ ! -f "$PROD_ENV" ]]; then
    [[ -f "$CURRENT_ENV" ]] || die "$CURRENT_ENV introuvable : crée $PROD_ENV à la main."
    cp "$CURRENT_ENV" "$PROD_ENV"
    set_env "$PROD_ENV" APP_ENV         production
    set_env "$PROD_ENV" APP_DEBUG       false
    set_env "$PROD_ENV" APP_URL         "https://$DOMAIN/nisistransfert"
    set_env "$PROD_ENV" SESSION_COOKIE  nisistransfert_session
    set_env "$PROD_ENV" SESSION_PATH    /nisistransfert
    ok "$PROD_ENV créé à partir du .env actuel"
else
    ok "$PROD_ENV existe déjà : non modifié"
fi

if [[ ! -f "$TEST_ENV" ]]; then
    cp "$PROD_ENV" "$TEST_ENV"
    set_env "$TEST_ENV" APP_NAME        "\"NisisTransfert TEST\""
    set_env "$TEST_ENV" APP_ENV         staging
    set_env "$TEST_ENV" APP_DEBUG       false
    set_env "$TEST_ENV" APP_KEY         "base64:$(head -c 32 /dev/urandom | base64)"
    set_env "$TEST_ENV" APP_URL         "https://$DOMAIN/nisistransfert-test"
    set_env "$TEST_ENV" LOG_LEVEL       debug
    set_env "$TEST_ENV" DB_DATABASE     "$TEST_DB"
    set_env "$TEST_ENV" SESSION_COOKIE  nisistransfert_test_session
    set_env "$TEST_ENV" SESSION_PATH    /nisistransfert-test
    set_env "$TEST_ENV" PAYMENTS_AUTO_PAYOUT false
    # Les clés de paiement/SMS de PROD ne doivent pas être utilisées en test :
    for k in BICTORYS_API_KEY BICTORYS_PRIVATE_KEY BICTORYS_MERCHANT_SECRET_CODE BICTORYS_WEBHOOK_SECRET \
             FEEXPAY_API_KEY FEEXPAY_SHOP_ID FEEXPAY_WEBHOOK_SECRET \
             DEXCHANGE_API_KEY DEXCHANGE_SIGNATURE DEXNOTIFY_API_KEY; do
        set_env "$TEST_ENV" "$k" ""
    done
    ok "$TEST_ENV créé (base $TEST_DB, clés de paiement VIDÉES : mets les clés SANDBOX)"
else
    ok "$TEST_ENV existe déjà : non modifié"
fi
chown root:"$DEPLOY_USER" "$PROD_ENV" "$TEST_ENV"
chmod 640 "$PROD_ENV" "$TEST_ENV"

# ------------------------------------------------------------------ 4. base de test
DB_OWNER="$(env_get "$TEST_ENV" DB_USERNAME)"
if [[ "$(env_get "$TEST_ENV" DB_CONNECTION)" == "pgsql" ]]; then
    if sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='$TEST_DB'" | grep -q 1; then
        ok "Base $TEST_DB existe déjà"
    else
        sudo -u postgres createdb -O "$DB_OWNER" "$TEST_DB"
        ok "Base $TEST_DB créée (propriétaire $DB_OWNER)"
    fi
fi

# ------------------------------------------------------------------ 5. sudoers (reload PHP-FPM)
SUDOERS=/etc/sudoers.d/nisistransfert-deploy
echo "$DEPLOY_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload $PHP_FPM_SERVICE" > "$SUDOERS.tmp"
chmod 440 "$SUDOERS.tmp"
visudo -cf "$SUDOERS.tmp" >/dev/null && mv "$SUDOERS.tmp" "$SUDOERS" || { rm -f "$SUDOERS.tmp"; die "sudoers invalide"; }
ok "deploy peut recharger $PHP_FPM_SERVICE"

# ------------------------------------------------------------------ 6. nginx
log "Configuration nginx"
NGX_AVAIL=/etc/nginx/sites-available/$DOMAIN
NGX_OLD=/etc/nginx/sites-enabled/moneytransfertapp
install -m 644 "$SCRIPT_DIR/nginx/$DOMAIN.conf" "$NGX_AVAIL"
ln -sfn "$NGX_AVAIL" /etc/nginx/sites-enabled/$DOMAIN
old_was_enabled=0
if [[ -e "$NGX_OLD" ]]; then old_was_enabled=1; mv "$NGX_OLD" /root/moneytransfertapp.nginx.disabled; fi

if nginx -t 2>&1; then
    systemctl reload nginx
    ok "nginx rechargé (ancien site moneytransfertapp désactivé, copie dans /root/)"
else
    rm -f /etc/nginx/sites-enabled/$DOMAIN
    [[ $old_was_enabled -eq 1 ]] && mv /root/moneytransfertapp.nginx.disabled "$NGX_OLD"
    die "nginx -t a échoué : configuration précédente restaurée."
fi

# ------------------------------------------------------------------ 7. cron scheduler
log "Cron du scheduler Laravel"
CRON_TAG="# nisistransfert-scheduler"
( crontab -u "$DEPLOY_USER" -l 2>/dev/null | grep -v "$CRON_TAG" || true
  echo "* * * * * cd /var/www/nisistransfert/current && php artisan schedule:run >> /dev/null 2>&1 $CRON_TAG"
  echo "* * * * * cd /var/www/nisistransfert-test/current && php artisan schedule:run >> /dev/null 2>&1 $CRON_TAG"
) | crontab -u "$DEPLOY_USER" -
ok "Cron installé pour $DEPLOY_USER"

# ------------------------------------------------------------------ fin
cat <<EOF

$(ok "Serveur prêt.")

À faire maintenant :
  1. Reconnecte-toi en SSH (pour que deploy soit bien dans le groupe $WEB_GROUP).
  2. Vérifie les .env :   sudo nano $TEST_ENV   (clés SANDBOX)   /   sudo nano $PROD_ENV
  3. Premier déploiement : ./deploy/deploy.sh test develop
  4. Après validation :   ./deploy/deploy.sh prod
  5. Quand le DNS pointe vers ce serveur : sudo apt install certbot python3-certbot-nginx
                                           sudo certbot --nginx -d $DOMAIN -d www.$DOMAIN
EOF
