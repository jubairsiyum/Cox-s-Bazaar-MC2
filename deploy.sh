#!/usr/bin/env bash
# =============================================================================
# deploy.sh — Cox's Bazaar MC2 ERP (Laravel 13), single-server deployment
#
# Usage:    bash deploy.sh [--force] [--skip-assets]
#           BRANCH=main PHP_BIN=/path/to/php bash deploy.sh
# Options:  --force         discard local edits (git reset --hard)
#           --skip-assets   skip npm ci / npm run build
#           --skip-backup   skip the MySQL backup before migrations
# Env:      BRANCH REMOTE PHP_BIN COMPOSER_BIN NPM_BIN POST_DEPLOY_CMD
#           HEALTH_URL   (default: APP_URL/up, use HEALTH_URL=none to skip)
#
# Flow:     checks -> lock -> maintenance -> pull -> composer -> assets
#           -> db backup -> migrate -> caches -> queue restart -> go live -> health check
# Failure:  code is rolled back to the previous commit and the site is brought
#           back online. Database migrations are NOT reverted.
# Notes:    Run tests in CI, not here. First run: create .env and set APP_KEY.
# =============================================================================
set -Eeuo pipefail
export GIT_TERMINAL_PROMPT=0 COMPOSER_NO_INTERACTION=1

REMOTE="${REMOTE:-origin}"
BRANCH="${BRANCH:-}"
PHP="${PHP_BIN:-php}"
COMPOSER="${COMPOSER_BIN:-composer}"
NPM="${NPM_BIN:-npm}"
FORCE=0 SKIP_ASSETS=0 SKIP_BACKUP=0 DOWN=0 CODE_UPDATED=0 OLD_HEAD=""

log()  { printf '[%s] %s\n' "$(date +%H:%M:%S)" "$*"; }
fail() { log "ERROR: $*" >&2; exit 1; }
env_val() { grep -m1 "^$1=" .env | cut -d= -f2- | tr -d '\r"' || true; }

# True if any file matching regex $3 changed between commits $1 and $2.
changed() { local files; files="$(git diff --name-only "$1" "$2")"; grep -qE "$3" <<< "$files"; }

# ── Reusable steps (also used by rollback) ───────────────────────────────────
install_deps() {
    rm -f bootstrap/cache/*.php   # stale caches can reference removed packages
    "$COMPOSER" install --no-dev --prefer-dist --optimize-autoloader --no-progress
}

build_assets() {   # build_assets <from-commit> <to-commit>
    if (( SKIP_ASSETS )); then log "Assets skipped"; return 0; fi
    if [[ -f public/build/manifest.json ]] \
        && ! changed "$1" "$2" '^(package(-lock)?\.json|vite\.config\.|tailwind\.config|postcss\.config|resources/)'; then
        log "Assets unchanged"; return 0
    fi
    "$NPM" ci --include=dev --no-audit --no-fund   # Vite/Tailwind are devDependencies
    "$NPM" run build
}

backup_db() {   # MySQL/MariaDB dump into storage/backups (last 5 kept)
    if (( SKIP_BACKUP )); then log "DB backup skipped"; return 0; fi
    case "$(env_val DB_CONNECTION)" in mysql|mariadb) ;; *) log "DB backup skipped (not MySQL)"; return 0 ;; esac
    command -v mysqldump >/dev/null || fail "mysqldump not found (install it or use --skip-backup)."
    local dir=storage/backups host port file
    host="$(env_val DB_HOST)"; port="$(env_val DB_PORT)"
    mkdir -p "$dir"
    chmod 700 "$dir"
    file="$dir/$(env_val DB_DATABASE)-$(date +%Y%m%d-%H%M%S).sql.gz"
    (
        umask 077
        MYSQL_PWD="$(env_val DB_PASSWORD)" mysqldump --single-transaction --routines --no-tablespaces \
            -h "${host:-127.0.0.1}" -P "${port:-3306}" -u "$(env_val DB_USERNAME)" "$(env_val DB_DATABASE)" \
            | gzip > "$file"
    ) || { rm -f "$file"; fail "Database backup failed."; }
    chmod 600 "$file"
    ls -1t "$dir"/*.sql.gz | tail -n +6 | xargs -r rm -f --
    log "Database backed up: $file"
}

optimize() {
    "$PHP" artisan optimize:clear   # clears config, route, view and app cache
    "$PHP" artisan optimize         # rebuilds config, event, route and view caches
}

health_check() {
    local url="${HEALTH_URL:-}" base i
    if [[ -z "$url" ]]; then base="$(env_val APP_URL)"; url="${base%/}/up"; fi
    if [[ "$url" == "none" ]] || ! command -v curl >/dev/null; then log "Health check skipped"; return 0; fi
    for i in {1..10}; do
        if curl -fs -o /dev/null --max-time 5 "$url"; then log "Health check passed: $url"; return 0; fi
        sleep 3
    done
    fail "Health check failed: $url"
}

rollback() {
    local bad; bad="$(git rev-parse HEAD)"
    log "Rolling back ${bad:0:7} -> ${OLD_HEAD:0:7}"
    git reset --hard "$OLD_HEAD"
    install_deps
    build_assets "$bad" "$OLD_HEAD"
    optimize
    "$PHP" artisan queue:restart
}

# Runs on every exit: roll back on failure, always leave the site online.
finish() {
    local status=$1
    trap - EXIT; set +e
    if (( status != 0 )); then
        log "DEPLOY FAILED (exit $status)"
        if (( CODE_UPDATED )); then rollback || log "Rollback incomplete - check the server manually"; fi
    fi
    if (( DOWN )); then "$PHP" artisan up || rm -f storage/framework/down; fi
    exit "$status"
}

# ── Main ─────────────────────────────────────────────────────────────────────
main() {
    for arg in "$@"; do
        case "$arg" in
            --force) FORCE=1 ;;
            --skip-assets) SKIP_ASSETS=1 ;;
            --skip-backup) SKIP_BACKUP=1 ;;
            -h|--help) sed -n '2,/^[^#]/p' "$0" | sed '$d'; exit 0 ;;
            *) fail "Unknown option: $arg" ;;
        esac
    done

    cd -- "$(dirname -- "$(readlink -f -- "${BASH_SOURCE[0]}")")"
    mkdir -p storage/logs
    exec > >(tee -a storage/logs/deploy.log) 2>&1
    trap 'finish $?' EXIT
    trap 'exit 130' INT TERM

    # Checks (nothing is changed until these pass)
    [[ -d .git ]]  || fail "Run from the project root (no .git here)."
    [[ -f .env ]]  || fail ".env missing: copy .env.example and fill in production values."
    command -v git >/dev/null || fail "git not found."
    "$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || fail "PHP 8.3+ is required."
    [[ -n "$(env_val APP_KEY)" ]] || fail "APP_KEY is empty: run 'php artisan key:generate'."
    [[ -n "$(env_val APP_URL)" ]] || fail "APP_URL is empty in .env."
    if [[ "$(env_val APP_ENV)" == "production" && "$(env_val APP_DEBUG)" == "true" ]]; then
        fail "APP_DEBUG=true is not allowed in production."
    fi

    # One deploy at a time
    if command -v flock >/dev/null; then
        exec 9>.git/deploy.lock
        flock -n 9 || fail "Another deploy is already running."
    fi

    BRANCH="${BRANCH:-$(git symbolic-ref --quiet --short HEAD || true)}"
    [[ -n "$BRANCH" ]] || fail "Detached HEAD: set BRANCH=<name>."
    log "Deploying $REMOTE/$BRANCH"
    git fetch --prune --quiet "$REMOTE"
    git rev-parse --verify -q "$REMOTE/$BRANCH" >/dev/null || fail "$REMOTE/$BRANCH not found."
    if (( ! FORCE )) && [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
        fail "Local changes found: commit or stash them, or re-run with --force."
    fi
    OLD_HEAD="$(git rev-parse HEAD)"

    # Go offline, update code
    if [[ -f vendor/autoload.php ]]; then
        "$PHP" artisan down --retry=60 --no-interaction && DOWN=1 \
            || log "WARNING: could not enable maintenance mode"
    fi
    CODE_UPDATED=1
    if (( FORCE )); then git reset --hard "$REMOTE/$BRANCH"
    else git pull --ff-only --quiet "$REMOTE" "$BRANCH"; fi
    log "Code: ${OLD_HEAD:0:7} -> $(git rev-parse --short HEAD)"

    mkdir -p storage/framework/{cache,sessions,views} bootstrap/cache
    chmod -R ug+rwX storage bootstrap/cache || log "WARNING: chmod failed, check permissions"
    [[ ! -d storage/backups ]] || chmod -R go-rwx storage/backups || true

    # Build, migrate, cache
    log "Installing PHP dependencies";  install_deps
    log "Building assets";              build_assets "$OLD_HEAD" HEAD
    [[ -e public/storage ]] || "$PHP" artisan storage:link || log "WARNING: storage:link failed"
    log "Backing up database";          backup_db
    log "Running migrations";           "$PHP" artisan migrate --force --no-interaction
    log "Rebuilding caches";            optimize
    "$PHP" artisan queue:restart
    [[ -z "${POST_DEPLOY_CMD:-}" ]] || bash -c "$POST_DEPLOY_CMD"

    # Go live and verify
    if (( DOWN )); then "$PHP" artisan up --no-interaction; DOWN=0; fi
    health_check
    log "Deployment complete: $(git rev-parse --short HEAD) in ${SECONDS}s"
}

main "$@"
exit 0
