#!/usr/bin/env bash
# =============================================================================
#  deploy.sh — one-command deployment for the Cox's Bazaar MC2 ERP (Laravel 13)
# =============================================================================
#
#  WHAT IT DOES (in order)
#    1.  Preflight      Checks git, PHP 8.3+, the remote and the target branch.
#    2.  Lock           Refuses to start if another deploy is already running.
#    3.  Self-update    Fetches the newest deploy.sh from the remote and
#                       re-runs itself, so the script always matches the code.
#    4.  Working tree   Stashes local edits (or discards them with --force).
#    5.  .env           Creates .env from .env.example on a first run and stops
#                       so you can fill in production values. Never overwrites.
#    6.  Maintenance    Puts the site in maintenance mode (HTTP 503).
#    7.  Code           Pulls the latest code (fast-forward only).
#    8.  Permissions    Creates and fixes storage/ and bootstrap/cache.
#    9.  Dependencies   Runs `composer install --no-dev` when composer files change.
#    10. Assets         Runs `npm ci` + `npm run build` (Vite + Tailwind) when needed.
#    11. Database       Runs migrations and links public/storage.
#    12. Caches         Rebuilds config, event, route and view caches.
#    13. Workers        Signals queue workers to restart on the new code.
#    14. Go live        Brings the site back online and runs a health check.
#
#  USAGE
#    bash deploy.sh                     Deploy the checked-out branch
#    bash deploy.sh --branch main       Deploy a specific branch
#    BRANCH=main bash deploy.sh         Same, using an environment variable
#    bash deploy.sh --force             Discard local edits instead of stashing
#
#  OPTIONS
#    --branch <name>     Branch to deploy (default: the checked-out branch)
#    --force             Hard-reset to the remote branch; DISCARDS local edits
#    --skip-assets       Skip `npm ci` and `npm run build`
#    --skip-migrations   Skip `php artisan migrate --force`
#    --no-maintenance    Keep the site online during the deploy
#    -h, --help          Show this help
#
#  ENVIRONMENT OVERRIDES
#    BRANCH  REMOTE  PHP_BIN  COMPOSER_BIN  NPM_BIN  FORCE  SKIP_ASSETS
#    SKIP_MIGRATIONS  NO_MAINTENANCE  POST_DEPLOY_CMD  NO_COLOR
#
#    Example (cPanel with a specific PHP binary):
#      PHP_BIN=/opt/cpanel/ea-php83/root/usr/bin/php bash deploy.sh
#
#  FIRST RUN ON A SERVER
#    1. Commit and push this file, clone the repository on the server.
#    2. From the project root run:  bash deploy.sh
#    3. The script creates .env from .env.example and stops. Edit .env
#       (APP_URL, DB_*, mail, secrets), then run  bash deploy.sh  again.
#    `bash deploy.sh` works regardless of file mode. To use `./deploy.sh`,
#    commit the executable bit once:  git add --chmod=+x deploy.sh
#
#  ROLLBACK
#    If a deploy fails, the script prints the previous commit. To go back:
#      git reset --hard <previous-commit> && bash deploy.sh --skip-migrations
#    Migrations are NOT rolled back automatically.
#
#  KEEPING THIS FILE UP TO DATE
#    When you add a migration step, queue worker, scheduled command, build
#    step or service, update the matching function below. The next deploy
#    picks up the newest version automatically.
#
#  NOTES
#    - Run the Pest suite in CI before deploying. This script does not
#      install dev dependencies for PHP or run tests on the server.
#    - Single-server deploy: it uses a short maintenance window rather than
#      atomic symlink releases.
# =============================================================================

set -Eeuo pipefail

# A deploy must be fully unattended: never wait for a password or prompt.
export GIT_TERMINAL_PROMPT=0
export COMPOSER_NO_INTERACTION=1


# =============================================================================
#  1. CONSOLE HELPERS
# =============================================================================

if [[ -t 1 && -z "${NO_COLOR:-}" ]]; then
    C_RESET=$'\033[0m'; C_STEP=$'\033[1;36m'; C_OK=$'\033[32m'
    C_WARN=$'\033[33m'; C_ERR=$'\033[31m';    C_DIM=$'\033[2m'
else
    C_RESET=''; C_STEP=''; C_OK=''; C_WARN=''; C_ERR=''; C_DIM=''
fi

step() { printf '\n%s==>%s %s\n'     "$C_STEP" "$C_RESET" "$*"; }
pass() { printf '    %s[ ok ]%s %s\n' "$C_OK"   "$C_RESET" "$*"; }
warn() { printf '    %s[warn]%s %s\n' "$C_WARN" "$C_RESET" "$*"; }
die()  { printf '    %s[fail]%s %s\n' "$C_ERR"  "$C_RESET" "$*" >&2; exit 1; }

# Print a command (dimmed) and then run it.
run() {
    local shown
    shown="$(printf '%q ' "$@")"
    printf '    %s$ %s%s\n' "$C_DIM" "$shown" "$C_RESET"
    "$@"
}

require_cmd() {
    command -v "$1" >/dev/null 2>&1 || die "Required command not found: $1"
}

# Normalise yes/no style values (1, true, yes, on) to 1 or 0.
as_bool() {
    case "${1,,}" in
        1|true|yes|on) printf '1' ;;
        *)             printf '0' ;;
    esac
}


# =============================================================================
#  2. CONFIGURATION  (override with environment variables or CLI options)
# =============================================================================

REMOTE="${REMOTE:-origin}"
BRANCH="${BRANCH:-}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
NPM_BIN="${NPM_BIN:-npm}"
POST_DEPLOY_CMD="${POST_DEPLOY_CMD:-}"

FORCE="$(as_bool "${FORCE:-0}")"
SKIP_ASSETS="$(as_bool "${SKIP_ASSETS:-0}")"
SKIP_MIGRATIONS="$(as_bool "${SKIP_MIGRATIONS:-0}")"
NO_MAINTENANCE="$(as_bool "${NO_MAINTENANCE:-0}")"

# Internal state (do not edit).
STATE_DIR=".git/deploy-state"   # remembers which dependency/asset builds are current
LOCK_FILE=".git/deploy.lock"
MAINTENANCE_ACTIVE=0
OLD_HEAD=""
SCRIPT_ARGS=()

usage() {
    cat <<'EOF_USAGE'
Usage: bash deploy.sh [options]

Options:
  --branch <name>     Branch to deploy (default: the checked-out branch).
  --force             Hard-reset to the remote branch; discards local edits.
  --skip-assets       Skip npm ci / npm run build.
  --skip-migrations   Skip php artisan migrate --force.
  --no-maintenance    Keep the site online during the deploy.
  -h, --help          Show this help.

Environment overrides:
  BRANCH REMOTE PHP_BIN COMPOSER_BIN NPM_BIN FORCE SKIP_ASSETS
  SKIP_MIGRATIONS NO_MAINTENANCE POST_DEPLOY_CMD NO_COLOR
EOF_USAGE
}

parse_args() {
    while (( $# > 0 )); do
        case "$1" in
            --branch)          shift; BRANCH="${1:?--branch requires a value}" ;;
            --branch=*)        BRANCH="${1#*=}" ;;
            --force)           FORCE=1 ;;
            --skip-assets)     SKIP_ASSETS=1 ;;
            --skip-migrations) SKIP_MIGRATIONS=1 ;;
            --no-maintenance)  NO_MAINTENANCE=1 ;;
            -h|--help)         usage; exit 0 ;;
            *)                 die "Unknown option: $1 (try --help)" ;;
        esac
        shift
    done
}


# =============================================================================
#  3. SAFETY NET  (always leave the site online, print a rollback hint)
# =============================================================================

on_exit() {
    local status=$?
    trap - EXIT INT TERM

    if (( MAINTENANCE_ACTIVE )); then
        "$PHP_BIN" artisan up --no-interaction >/dev/null 2>&1 \
            || rm -f -- storage/framework/down \
            || true
    fi

    if (( status != 0 )); then
        printf '\n    %s[fail]%s Deployment aborted (exit %s). The site was restored where possible.\n' \
            "$C_ERR" "$C_RESET" "$status" >&2
        if [[ -n "$OLD_HEAD" && "$(git rev-parse HEAD 2>/dev/null || true)" != "$OLD_HEAD" ]]; then
            printf '    %s[info]%s Previous commit: %s\n' "$C_WARN" "$C_RESET" "$OLD_HEAD" >&2
            printf '           Roll back with: git reset --hard %s\n' "$OLD_HEAD" >&2
        fi
    fi
}

trap on_exit EXIT
trap 'warn "Interrupted by user."; exit 130' INT TERM


# =============================================================================
#  4. SMALL UTILITIES
# =============================================================================

# Read a value from .env without booting Laravel (safe on a fresh install).
get_env_value() {
    local line
    line="$(grep -m1 "^$1=" .env 2>/dev/null || true)"
    printf '%s' "${line#*=}" | tr -d '\r' | sed -e 's/^"//' -e 's/"$//'
}

# Build tracking: instead of guessing from "what changed in the last pull",
# we fingerprint the committed inputs (lockfiles, resources/ ...) and compare
# them with the fingerprint saved after the last SUCCESSFUL build. This also
# recovers correctly when a previous deploy failed halfway.
fingerprint() {
    local path
    for path in "$@"; do
        printf '%s %s\n' "$path" \
            "$(git rev-parse -q --verify "HEAD:$path" 2>/dev/null || printf 'absent')"
    done
}

is_up_to_date() {
    local name="$1"; shift
    [[ -f "$STATE_DIR/$name" ]] && [[ "$(fingerprint "$@")" == "$(<"$STATE_DIR/$name")" ]]
}

mark_done() {
    local name="$1"; shift
    mkdir -p -- "$STATE_DIR"
    fingerprint "$@" > "$STATE_DIR/$name"
}


# =============================================================================
#  5. DEPLOY STEPS
# =============================================================================

resolve_project_root() {
    # When the script re-executes itself from a temp copy, the project root is
    # passed in DEPLOY_PROJECT_ROOT instead of being derived from the script path.
    local self_dir
    self_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
    PROJECT_ROOT="${DEPLOY_PROJECT_ROOT:-$self_dir}"
    cd -- "$PROJECT_ROOT" || die "Cannot enter project root: $PROJECT_ROOT"
}

preflight() {
    step "Preflight checks"
    require_cmd git
    require_cmd "$PHP_BIN"
    [[ -d .git ]] || die "Run deploy.sh from the project root (no .git directory here)."
    git remote get-url "$REMOTE" >/dev/null 2>&1 || die "Git remote '$REMOTE' is not configured."

    local php_id
    php_id="$("$PHP_BIN" -r 'echo PHP_VERSION_ID;')"
    if (( php_id < 80300 )); then
        die "PHP 8.3 or newer is required (found $("$PHP_BIN" -r 'echo PHP_VERSION;'))."
    fi
    pass "PHP $("$PHP_BIN" -r 'echo PHP_VERSION;')"

    if [[ -z "$BRANCH" ]]; then
        BRANCH="$(git symbolic-ref --quiet --short HEAD || true)"
        [[ -n "$BRANCH" ]] || die "Detached HEAD: set BRANCH=<name> (e.g. BRANCH=main)."
    fi
    pass "Target: $REMOTE/$BRANCH"
}

# Only one deploy at a time. The lock is inherited across the self-update
# re-exec, so it is only taken on the first start.
acquire_lock() {
    if [[ "${DEPLOY_REEXEC:-0}" == "1" ]]; then
        return 0
    fi
    if ! command -v flock >/dev/null 2>&1; then
        warn "flock not available; concurrent-deploy protection is disabled."
        return 0
    fi
    exec 9>"$LOCK_FILE"
    flock -n 9 || die "Another deployment is already running (lock: $LOCK_FILE)."
}

# Always run the newest deploy.sh: switch to the remote copy before touching
# anything else, so the pull can safely replace the file on disk afterwards.
fetch_and_self_update() {
    step "Fetching $REMOTE"
    run git fetch --prune --quiet "$REMOTE"
    git rev-parse --verify --quiet "$REMOTE/$BRANCH" >/dev/null \
        || die "Branch $REMOTE/$BRANCH does not exist on $REMOTE."

    local self_changes
    self_changes="$(git status --porcelain -- deploy.sh)"
    if [[ -n "$self_changes" ]]; then
        warn "deploy.sh has local changes; self-update skipped. Commit and push it to keep it in sync."
    fi

    if [[ "${DEPLOY_REEXEC:-0}" != "1" && -z "$self_changes" ]] \
        && git merge-base --is-ancestor HEAD "$REMOTE/$BRANCH" \
        && git cat-file -e "$REMOTE/$BRANCH:deploy.sh" 2>/dev/null \
        && ! git diff --quiet HEAD "$REMOTE/$BRANCH" -- deploy.sh; then

        local updated_copy
        updated_copy="$(mktemp "${TMPDIR:-/tmp}/deploy-sh.XXXXXX")"
        if ! git show "$REMOTE/$BRANCH:deploy.sh" > "$updated_copy"; then
            rm -f -- "$updated_copy"
            die "Could not read deploy.sh from $REMOTE/$BRANCH."
        fi
        pass "deploy.sh was updated in $REMOTE/$BRANCH — restarting with the newest version."
        export DEPLOY_REEXEC=1
        export DEPLOY_PROJECT_ROOT="$PROJECT_ROOT"
        export DEPLOY_UPDATED_COPY="$updated_copy"
        exec bash "$updated_copy" ${SCRIPT_ARGS[@]+"${SCRIPT_ARGS[@]}"}
    fi

    # The re-executed copy is a temp file: unlink it (the open fd keeps it alive).
    if [[ -n "${DEPLOY_UPDATED_COPY:-}" ]]; then
        rm -f -- "$DEPLOY_UPDATED_COPY"
        unset DEPLOY_UPDATED_COPY
    fi

    OLD_HEAD="$(git rev-parse HEAD)"
}

prepare_working_tree() {
    step "Checking working tree"
    local local_changes
    local_changes="$(git status --porcelain --untracked-files=no)"

    if [[ -z "$local_changes" ]]; then
        pass "Working tree is clean."
    elif (( FORCE )); then
        warn "Local tracked changes will be discarded (--force)."
    else
        local label="deploy.sh auto-stash $(date +%Y%m%d-%H%M%S)"
        run git stash push -m "$label"
        warn "Local changes were stashed as '$label'. Recover with: git stash pop"
    fi
}

check_env_file() {
    step "Environment file"
    if [[ ! -f .env ]]; then
        [[ -f .env.example ]] || die ".env is missing and .env.example was not found."
        run cp .env.example .env
        die ".env was created from .env.example. Fill in APP_URL, DB_* and secrets, then run deploy.sh again."
    fi

    local app_env app_debug
    app_env="$(get_env_value APP_ENV)"
    app_debug="$(get_env_value APP_DEBUG)"
    [[ "$app_debug" != "true" ]]       || warn "APP_DEBUG=true — disable it in production."
    [[ "$app_env" == "production" ]]   || warn "APP_ENV is '$app_env' — expected 'production'."
    pass ".env is present (never overwritten by this script)."
}

enable_maintenance() {
    step "Maintenance mode"
    if (( NO_MAINTENANCE )); then
        warn "Site stays online (--no-maintenance); requests may hit mixed code during the deploy."
    elif [[ ! -f vendor/autoload.php ]]; then
        pass "Fresh install (no vendor/ yet) — nothing to take offline."
    else
        if run "$PHP_BIN" artisan down --retry=60 --refresh=15 --no-interaction; then
            MAINTENANCE_ACTIVE=1
            pass "Site is in maintenance mode (HTTP 503 with Retry-After)."
        else
            warn "Could not enable maintenance mode; continuing anyway."
        fi
    fi
}

update_code() {
    step "Updating code"
    if (( FORCE )); then
        run git reset --hard "$REMOTE/$BRANCH"
    else
        run git pull --ff-only "$REMOTE" "$BRANCH" \
            || die "Fast-forward pull failed. Push your work, or re-run with --force to match $REMOTE/$BRANCH exactly."
    fi

    local new_head
    new_head="$(git rev-parse HEAD)"
    if [[ "$OLD_HEAD" == "$new_head" ]]; then
        pass "Already up to date at $(git rev-parse --short HEAD)."
    else
        pass "Updated $(git rev-parse --short "$OLD_HEAD") → $(git rev-parse --short "$new_head")."
        git --no-pager log --oneline --max-count=10 "$OLD_HEAD..$new_head" | sed 's/^/           /'
    fi
}

prepare_runtime_dirs() {
    step "Runtime directories and permissions"
    local dir
    for dir in \
        storage/app/public \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache; do
        mkdir -p -- "$dir"
    done

    if chmod -R ug+rwX -- storage bootstrap/cache 2>/dev/null; then
        pass "storage/ and bootstrap/cache are writable."
    else
        warn "Could not adjust permissions on storage/ and bootstrap/cache; check them manually."
    fi
}

clear_stale_caches() {
    # Done on raw files, before Composer boots the application.
    step "Clearing stale caches"
    rm -f -- \
        bootstrap/cache/config.php \
        bootstrap/cache/routes.php \
        bootstrap/cache/events.php \
        bootstrap/cache/services.php \
        bootstrap/cache/packages.php
    # Compiled Blade views are plain *.php files; keep dotfiles (.gitignore).
    find storage/framework/views -type f ! -name '.*' -delete 2>/dev/null || true
    pass "Cached config, routes, events, packages and compiled views removed."
}

install_php_dependencies() {
    step "Backend dependencies (Composer)"
    if [[ -f vendor/autoload.php ]] && is_up_to_date composer composer.json composer.lock; then
        pass "composer.lock unchanged — vendor/ is already up to date."
        return 0
    fi

    require_cmd "$COMPOSER_BIN"
    run "$COMPOSER_BIN" install \
        --no-dev \
        --prefer-dist \
        --optimize-autoloader \
        --no-interaction \
        --no-progress
    mark_done composer composer.json composer.lock
    pass "Production dependencies installed and autoloader optimized."
}

ensure_app_key() {
    step "Application key"
    if grep -qE '^APP_KEY=base64:' .env; then
        pass "APP_KEY already set."
    else
        run "$PHP_BIN" artisan key:generate --force --no-interaction
    fi
}

build_assets() {
    step "Frontend assets (Vite + Tailwind)"
    if (( SKIP_ASSETS )); then
        warn "Skipped (--skip-assets)."
        return 0
    fi

    local deps_inputs=(package.json package-lock.json)
    local build_inputs=(package.json package-lock.json vite.config.js vite.config.ts
                        tailwind.config.js postcss.config.js resources)

    if [[ -f public/build/manifest.json ]] && is_up_to_date assets "${build_inputs[@]}"; then
        pass "No frontend changes — existing public/build is current."
        return 0
    fi

    require_cmd "$NPM_BIN"
    require_cmd node

    # Vite 8 needs Node 20.19+ or 22.12+.
    local node_ok
    node_ok="$(node -p 'const [a,b]=process.versions.node.split(".").map(Number); (a>22||(a===22&&b>=12)||(a===20&&b>=19))?1:0' 2>/dev/null || printf '0')"
    if [[ "$node_ok" != "1" ]]; then
        warn "Vite 8 needs Node 20.19+ / 22.12+ (found $(node -v 2>/dev/null || printf 'unknown'))."
    fi

    # The build needs devDependencies (Vite, Tailwind), so include them here.
    if [[ ! -x node_modules/.bin/vite ]] || ! is_up_to_date npm "${deps_inputs[@]}"; then
        run "$NPM_BIN" ci --include=dev --prefer-offline --no-audit --no-fund
        mark_done npm "${deps_inputs[@]}"
    fi

    run "$NPM_BIN" run build
    [[ -f public/build/manifest.json ]] || die "Vite build did not produce public/build/manifest.json."
    mark_done assets "${build_inputs[@]}"
    pass "Assets built into public/build."
}

link_storage() {
    step "Storage symlink"
    if [[ -e public/storage || -L public/storage ]]; then
        pass "public/storage already exists."
    elif run "$PHP_BIN" artisan storage:link --no-interaction; then
        pass "public/storage linked to storage/app/public."
    else
        warn "storage:link failed (symlinks may be disabled); AppServiceProvider retries on the next request."
    fi
}

run_migrations() {
    step "Database migrations"
    if (( SKIP_MIGRATIONS )); then
        warn "Skipped (--skip-migrations)."
    else
        run "$PHP_BIN" artisan migrate --force --no-interaction
        pass "Database schema is up to date."
    fi
}

flush_app_cache() {
    # CACHE_STORE=database, so this must run AFTER migrations (the cache table
    # does not exist on a fresh install). It also clears stale dashboard metrics.
    step "Flushing application cache"
    if ! run "$PHP_BIN" artisan cache:clear --no-interaction; then
        warn "cache:clear failed (cache table may be missing); continuing."
    fi
}

optimize_laravel() {
    step "Optimizing Laravel"
    run "$PHP_BIN" artisan config:cache --no-interaction

    if ! run "$PHP_BIN" artisan event:cache --no-interaction; then
        warn "event:cache failed — clearing event cache instead."
        run "$PHP_BIN" artisan event:clear --no-interaction
    fi

    if run "$PHP_BIN" artisan route:cache --no-interaction; then
        pass "Routes cached."
    else
        warn "route:cache failed (closure-based routes?) — clearing route cache instead."
        run "$PHP_BIN" artisan route:clear --no-interaction
    fi

    run "$PHP_BIN" artisan view:cache --no-interaction
    pass "Config, events, routes and Blade views are cached."
}

restart_queue_workers() {
    # QUEUE_CONNECTION=database: running workers must reload the new code.
    step "Queue workers"
    if run "$PHP_BIN" artisan queue:restart --no-interaction; then
        pass "Workers signalled to restart after their current job."
    else
        warn "queue:restart failed; restart Supervisor/workers manually if you use them."
    fi
}

run_post_deploy_hook() {
    # Optional, server-specific. Example for OPcache setups:
    #   POST_DEPLOY_CMD="sudo systemctl reload php8.4-fpm" bash deploy.sh
    [[ -n "$POST_DEPLOY_CMD" ]] || return 0
    step "Post-deploy hook"
    run bash -c "$POST_DEPLOY_CMD"
    pass "POST_DEPLOY_CMD completed."
}

go_online() {
    step "Bringing the site back online"
    if (( MAINTENANCE_ACTIVE )); then
        run "$PHP_BIN" artisan up --no-interaction || rm -f -- storage/framework/down
        MAINTENANCE_ACTIVE=0
        pass "Maintenance mode disabled."
    else
        pass "Site was never taken offline."
    fi
}

verify_deployment() {
    step "Verification"
    if [[ -f public/build/manifest.json ]]; then
        pass "Vite manifest present."
    else
        warn "public/build/manifest.json is missing — frontend assets will not load."
    fi
    run "$PHP_BIN" artisan --version

    local app_url http_code
    app_url="$(get_env_value APP_URL)"
    if [[ -n "$app_url" ]] && command -v curl >/dev/null 2>&1; then
        http_code="$(curl -fsS -o /dev/null -w '%{http_code}' --max-time 10 \
            "${app_url%/}/up" 2>/dev/null || true)"
        if [[ "$http_code" == "200" ]]; then
            pass "Health check /up returned 200."
        else
            warn "Health check /up returned '${http_code:-no response}' (a proxy or auth layer may be in front of it)."
        fi
    fi
}


# =============================================================================
#  6. MAIN
# =============================================================================
# Everything runs inside main() so bash reads the whole script before executing
# it. That keeps a running deploy safe even if `git pull` replaces this file.
#
# NB: this script never chmods itself. Doing so would dirty the git working
# tree on every run (and cause an endless auto-stash loop). Invoke it with
# `bash deploy.sh`, or commit the exec bit once: git add --chmod=+x deploy.sh

main() {
    SCRIPT_ARGS=("$@")
    parse_args "$@"
    resolve_project_root

    preflight
    acquire_lock
    fetch_and_self_update
    prepare_working_tree
    check_env_file

    enable_maintenance
    update_code
    prepare_runtime_dirs
    clear_stale_caches
    install_php_dependencies
    ensure_app_key
    build_assets
    link_storage
    run_migrations
    flush_app_cache
    optimize_laravel
    restart_queue_workers
    run_post_deploy_hook
    go_online
    verify_deployment

    step "Deployment complete"
    pass "Deployed $(git rev-parse --short HEAD) from $REMOTE/$BRANCH in ${SECONDS}s."
}

main "$@"
exit 0
