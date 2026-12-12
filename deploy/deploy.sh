#!/usr/bin/env bash
# =============================================================================
#  Déploiement NISI'S Transfert (Laravel) — test puis prod
#
#  ./deploy/deploy.sh test [branche|tag|commit]   déploie sur le test (défaut : develop)
#  ./deploy/deploy.sh prod                          promeut EXACTEMENT le commit validé en test
#  ./deploy/deploy.sh rollback test|prod            revient à la release précédente
#  ./deploy/deploy.sh status                        affiche ce qui tourne
#
#  Options (variables d'environnement) :
#    GIT_REMOTE=/home/deploy/MoneyTransfertApp-work   déployer depuis le dépôt local
#                                                      (par défaut : GitHub)
#    YES=1                                             pas de confirmation pour la prod
#
#  Les .env ne sont PAS dans git : ils sont stockés sur le serveur dans
#    /etc/nisistransfert/test.env  et  /etc/nisistransfert/prod.env
#  et copiés dans chaque release au moment du déploiement.
# =============================================================================
set -Eeuo pipefail
umask 002

# ----------------------------------------------------------------- configuration
GIT_REMOTE="${GIT_REMOTE:-git@github-nisis:DEV9clark/MoneyTransfertApp.git}"
DEFAULT_TEST_REF="${DEFAULT_TEST_REF:-develop}"
APP_SUBDIR="backend"                     # dossier Laravel dans le dépôt
ENV_STORE="/etc/nisistransfert"          # où vivent test.env / prod.env
DOMAIN="nisisbusiness.com"
PHP_BIN="${PHP_BIN:-php}"
PHP_FPM_SERVICE="php8.3-fpm"
KEEP_RELEASES=5
MIRROR="$HOME/.nisistransfert-repo.git"

env_base()  { case "$1" in prod) echo /var/www/nisistransfert ;; test) echo /var/www/nisistransfert-test ;; *) die "environnement inconnu : $1 (test|prod)";; esac; }
env_path()  { case "$1" in prod) echo /nisistransfert ;; test) echo /nisistransfert-test ;; esac; }

# ----------------------------------------------------------------- utilitaires
c_blue=$'\e[34m'; c_green=$'\e[32m'; c_red=$'\e[31m'; c_yellow=$'\e[33m'; c_off=$'\e[0m'
log()  { echo "${c_blue}==>${c_off} $*"; }
ok()   { echo "${c_green}✔${c_off} $*"; }
warn() { echo "${c_yellow}⚠${c_off} $*" >&2; }
die()  { echo "${c_red}✘ $*${c_off}" >&2; exit 1; }

# Lit une valeur dans un fichier .env (sans l'exécuter)
env_get() {
    local file="$1" key="$2" v
    v="$(grep -E "^${key}=" "$file" | tail -n1 | cut -d= -f2- || true)"
    v="${v%\"}"; v="${v#\"}"; v="${v%\'}"; v="${v#\'}"
    printf '%s' "$v"
}

artisan() { (cd "$RELEASE" && "$PHP_BIN" artisan "$@"); }

reload_php() {
    if sudo -n systemctl reload "$PHP_FPM_SERVICE" 2>/dev/null; then
        ok "PHP-FPM rechargé"
    else
        warn "Impossible de recharger PHP-FPM sans mot de passe (setup-server.sh pas encore lancé ?)."
        warn "Lance : sudo systemctl reload $PHP_FPM_SERVICE"
    fi
}

health_check() {
    local env="$1" url code
    url="http://127.0.0.1$(env_path "$env")/login"
    code="$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" --max-time 15 "$url" || echo 000)"
    if [[ "$code" =~ ^(2|3)[0-9][0-9]$ ]]; then
        ok "Health check $url -> HTTP $code"
        return 0
    fi
    warn "Health check $url -> HTTP $code"
    return 1
}

switch_current() {
    local base="$1" target="$2"
    ln -sfn "$target" "$base/current.tmp"
    mv -Tf "$base/current.tmp" "$base/current"     # bascule atomique
}

# ----------------------------------------------------------------- étapes
validate_env_file() {
    local env="$1" file="$2"
    [[ -r "$file" ]] || die "Fichier $file introuvable ou illisible. Lance d'abord deploy/setup-server.sh."

    local app_env app_url app_key db debug
    app_env="$(env_get "$file" APP_ENV)"; app_url="$(env_get "$file" APP_URL)"
    app_key="$(env_get "$file" APP_KEY)"; db="$(env_get "$file" DB_DATABASE)"
    debug="$(env_get "$file" APP_DEBUG)"

    [[ -n "$app_key" ]] || die "$file : APP_KEY est vide."
    [[ "$app_url" == "https://$DOMAIN$(env_path "$env")" || "$app_url" == "http://$DOMAIN$(env_path "$env")" ]] \
        || die "$file : APP_URL=$app_url, attendu https://$DOMAIN$(env_path "$env")"

    if [[ "$env" == "prod" ]]; then
        [[ "$app_env" == "production" ]] || die "$file : APP_ENV doit être 'production'."
        [[ "$debug" == "false" ]]        || die "$file : APP_DEBUG doit être 'false' en prod."
    else
        # Garde-fou : le test ne doit JAMAIS utiliser la base de prod
        local prod_db
        prod_db="$(env_get "$ENV_STORE/prod.env" DB_DATABASE 2>/dev/null || true)"
        [[ -n "$prod_db" && "$db" == "$prod_db" ]] && die "$file : le test utilise la base de PROD ($db) !"
        local prod_user test_user
        prod_user="$(env_get "$ENV_STORE/prod.env" DB_USERNAME 2>/dev/null || true)"
        test_user="$(env_get "$file" DB_USERNAME)"
        [[ -n "$prod_user" && "$test_user" == "$prod_user" ]] \
            && die "$file : le test utilise l'utilisateur DB de PROD ($test_user). Mets DB_USERNAME=nisis_transfert_test_user."
        [[ "$app_env" != "production" ]] || die "$file : APP_ENV ne doit pas être 'production' en test."
    fi
    ok "$file validé (APP_ENV=$app_env, DB=$db)"
}

fetch_code() {
    if [[ ! -d "$MIRROR" ]]; then
        log "Clonage du dépôt ($GIT_REMOTE)"
        git clone --quiet --mirror "$GIT_REMOTE" "$MIRROR"
    fi
    git -C "$MIRROR" remote set-url origin "$GIT_REMOTE"
    log "Récupération du code ($GIT_REMOTE)"
    git -C "$MIRROR" fetch --quiet --prune origin '+refs/heads/*:refs/heads/*' '+refs/tags/*:refs/tags/*' \
        || die "git fetch a échoué. Clé GitHub non autorisée ? Essaie GIT_REMOTE=/home/deploy/MoneyTransfertApp-work"
}

do_deploy() {
    local env="$1" ref="$2"
    local base; base="$(env_base "$env")"
    local env_file="$ENV_STORE/$env.env"

    [[ -d "$base/shared/storage" ]] || die "$base n'est pas initialisé. Lance d'abord : sudo bash deploy/setup-server.sh"

    exec 9>"$base/.deploy.lock"
    flock -n 9 || die "Un déploiement $env est déjà en cours."

    validate_env_file "$env" "$env_file"
    fetch_code

    local sha; sha="$(git -C "$MIRROR" rev-parse --verify "${ref}^{commit}" 2>/dev/null)" \
        || die "Référence git introuvable : $ref"
    local short="${sha:0:8}"

    RELEASE="$base/releases/$(date +%Y%m%d%H%M%S)-$short"
    log "Release $env : $RELEASE  ($ref -> $short)"
    mkdir -p "$RELEASE"
    # (garde BASH_SUBSHELL : sinon le trap se déclenche aussi dans les sous-shells)
    trap '[[ $BASH_SUBSHELL -eq 0 ]] && { warn "Échec : la release $RELEASE n est PAS activée (current inchangé)."; rm -rf "$RELEASE"; }' ERR

    # 1. Code
    git -C "$MIRROR" archive "$sha" "$APP_SUBDIR" | tar -x --strip-components=1 -C "$RELEASE"
    echo "$sha" > "$RELEASE/REVISION"
    echo "${REF_LABEL:-$ref}" > "$RELEASE/REF"

    # 2. .env récupéré depuis le serveur
    install -m 640 "$env_file" "$RELEASE/.env"
    ok ".env copié depuis $env_file"

    # 3. Storage partagé entre releases (logs, uploads, sessions)
    rm -rf "$RELEASE/storage"
    ln -s "$base/shared/storage" "$RELEASE/storage"

    # 4. Dépendances
    log "composer install"
    (cd "$RELEASE" && composer install --no-dev --prefer-dist --optimize-autoloader \
        --no-interaction --no-progress --quiet)

    # 5. Sauvegarde de la base avant migration (prod)
    if [[ "$env" == "prod" ]]; then
        backup_db "$env_file" "$base/backups" "$short"
    fi

    # 6. Migrations
    log "Migrations"
    artisan migrate --force

    # 7. Caches
    artisan storage:link >/dev/null 2>&1 || true
    artisan config:cache
    artisan view:cache
    artisan event:cache >/dev/null 2>&1 || true
    artisan route:cache                       # plus de closures depuis le lot 11 : bloquant
    artisan lighthouse:clear-cache >/dev/null # schéma GraphQL de la nouvelle release

    trap - ERR

    # 8. Bascule
    local previous=""; [[ -L "$base/current" ]] && previous="$(readlink -f "$base/current")"
    switch_current "$base" "$RELEASE"
    reload_php
    ok "$env pointe maintenant sur $short"
    # Les workers de file d'attente rechargent le nouveau code à la fin de leur tâche
    artisan queue:restart >/dev/null 2>&1 || true

    # 9. Vérification + rollback automatique
    if ! health_check "$env"; then
        if [[ -n "$previous" ]]; then
            warn "Retour automatique à $(basename "$previous")"
            switch_current "$base" "$previous"; reload_php
            warn "ATTENTION : les migrations éventuelles de $short ne sont pas annulées."
        fi
        die "Déploiement $env échoué (voir $base/shared/storage/logs/)."
    fi

    cleanup_releases "$base"
    ok "Déploiement $env terminé : https://$DOMAIN$(env_path "$env")/"
}

backup_db() {
    local env_file="$1" dir="$2" tag="$3"
    local conn host port db user pass
    conn="$(env_get "$env_file" DB_CONNECTION)"
    [[ "$conn" == "pgsql" ]] || { warn "Sauvegarde automatique seulement pour pgsql (DB_CONNECTION=$conn)"; return 0; }
    host="$(env_get "$env_file" DB_HOST)"; port="$(env_get "$env_file" DB_PORT)"
    db="$(env_get "$env_file" DB_DATABASE)"; user="$(env_get "$env_file" DB_USERNAME)"
    pass="$(env_get "$env_file" DB_PASSWORD)"
    mkdir -p "$dir"
    local out="$dir/$(date +%Y%m%d%H%M%S)-$tag-$db.dump"
    log "Sauvegarde de la base $db -> $out"
    PGPASSWORD="$pass" pg_dump -Fc -h "${host:-127.0.0.1}" -p "${port:-5432}" -U "$user" -f "$out" "$db"
    chmod 600 "$out"
    # garde les 15 dernières sauvegardes
    ls -1t "$dir"/*.dump 2>/dev/null | tail -n +16 | xargs -r rm -f
    ok "Sauvegarde OK ($(du -h "$out" | cut -f1))"
}

cleanup_releases() {
    local base="$1" active; active="$(readlink -f "$base/current")"
    ls -1dt "$base"/releases/*/ 2>/dev/null | sed 's#/$##' | tail -n +$((KEEP_RELEASES + 1)) | while read -r r; do
        [[ "$r" == "$active" ]] || rm -rf "$r"
    done
}

do_rollback() {
    local env="$1" base current previous
    base="$(env_base "$env")"
    current="$(readlink -f "$base/current" 2>/dev/null)" || die "Aucune release active pour $env."
    previous="$(ls -1dt "$base"/releases/*/ | sed 's#/$##' | grep -vxF "$current" | head -n1 || true)"
    [[ -n "$previous" ]] || die "Aucune release précédente pour $env."
    log "Rollback $env : $(basename "$current") -> $(basename "$previous")"
    switch_current "$base" "$previous"
    (cd "$previous" && "$PHP_BIN" artisan config:cache >/dev/null)
    reload_php
    warn "Les migrations ne sont pas annulées. Si besoin : sauvegardes dans $base/backups/"
    health_check "$env" || true
}

do_status() {
    for env in test prod; do
        local base; base="$(env_base "$env")"
        if [[ -L "$base/current" ]]; then
            local r; r="$(readlink -f "$base/current")"
            printf '%-5s %s  commit %s  (%s)\n' "$env" "$(basename "$r")" \
                "$(cut -c1-8 "$r/REVISION" 2>/dev/null)" "$(cat "$r/REF" 2>/dev/null)"
        else
            printf '%-5s (rien de déployé)\n' "$env"
        fi
    done
}

# ----------------------------------------------------------------- main
cmd="${1:-}"
case "$cmd" in
    test)
        do_deploy test "${2:-$DEFAULT_TEST_REF}"
        ;;
    prod)
        [[ -z "${2:-}" ]] || die "La prod ne prend pas de branche : elle reçoit le commit validé en test."
        test_current="$(env_base test)/current"
        [[ -f "$test_current/REVISION" ]] || die "Rien n'est déployé en test. Commence par : $0 test <branche>"
        sha="$(cat "$test_current/REVISION")"
        log "Commit actuellement en test : ${sha:0:8} ($(cat "$test_current/REF" 2>/dev/null))"
        if [[ "${YES:-0}" != "1" ]]; then
            read -r -p "Déployer ce commit en PRODUCTION ? Tape 'prod' pour confirmer : " answer
            [[ "$answer" == "prod" ]] || die "Annulé."
        fi
        REF_LABEL="$(cat "$test_current/REF" 2>/dev/null) (promu depuis test)" do_deploy prod "$sha"
        ;;
    rollback)
        do_rollback "${2:?Précise test ou prod}"
        ;;
    status)
        do_status
        ;;
    *)
        sed -n '3,18p' "$0" | sed 's/^#  \{0,1\}//'
        exit 1
        ;;
esac
