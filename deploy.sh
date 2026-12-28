#!/bin/bash
# ─────────────────────────────────────────────────────────────────────
# InfraHub deployment — run on the VPS, from the site being deployed.
#
#   1. Test first:  bash /var/www/test.infrahub.click/deploy.sh   (branch staging)
#   2. Then live:   bash /var/www/infrahub.click/deploy.sh        (branch main)
#
# Live refuses any commit that is not the one last deployed to test.
# In an emergency only: ALLOW_UNTESTED=1 bash deploy.sh
#
#   ./deploy.sh rollback   revert to the previously deployed commit
#
# Safety:
#  • Pre-deploy database dump into storage/backups/pre-deploy-*
#  • Health check after deploy; automatic rollback on failure
#  • Manual `rollback` restores the last known-good code state
# ─────────────────────────────────────────────────────────────────────
set -euo pipefail

LIVE_DIR="/var/www/infrahub.click"
TEST_DIR="/var/www/test.infrahub.click"

# The site is the folder this script sits in, unless APP_DIR says otherwise.
APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)}"
case "$APP_DIR" in
    "$LIVE_DIR") SITE=live; BRANCH=main;                 APP_HOST=infrahub.click ;;
    "$TEST_DIR") SITE=test; BRANCH="${BRANCH:-staging}"; APP_HOST=test.infrahub.click ;;
    *) echo "❌ $APP_DIR is not an InfraHub site this script knows." >&2; exit 1 ;;
esac

LOG_FILE="$APP_DIR/storage/logs/deploy.log"
BACKUP_DIR="$APP_DIR/storage/backups"
STATE_FILE="$APP_DIR/.last-deployed-commit"

log()  { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $1" >> "$LOG_FILE"; }
fail() { log "❌ $1"; echo "❌ $1" >&2; exit 1; }

hr()   { log "────────────────────────────────────────────"; }

rollback_code() {
    local target="${1:-$(cat "$STATE_FILE" 2>/dev/null)}"
    [ -z "$target" ] && fail "No previous commit recorded — cannot roll back code."
    log "↩️  Rolling code back to $target"
    cd "$APP_DIR"
    git reset --hard "$target"
    php artisan optimize:clear >> "$LOG_FILE" 2>&1 || true
    php artisan filament:optimize-clear >> "$LOG_FILE" 2>&1 || true
    php artisan optimize        >> "$LOG_FILE" 2>&1 || true
    php artisan filament:optimize >> "$LOG_FILE" 2>&1 || true
    systemctl restart php8.3-fpm 2>/dev/null || systemctl restart php8.2-fpm 2>/dev/null || true
    log "↩️  Code rollback to $target complete (DB NOT rolled back — migrations are additive-only by policy)."
}

# This server hosts several sites: a bare 127.0.0.1 request reaches the
# default vhost (another app), so ask for InfraHub by name, over HTTPS,
# resolved to this machine (APP_HOST, set above).
health_check() {
    for i in 1 2 3 4 5; do
        if curl -fsSk -m 10 --resolve "$APP_HOST:443:127.0.0.1" "https://$APP_HOST/health" | grep -q '"status":"ok"'; then
            log "✅ Health check OK (attempt $i)"
            return 0
        fi
        log "⏳ Health check attempt $i failed — retrying..."
        sleep 5
    done
    return 1
}

case "${1:-deploy}" in
rollback)
    mkdir -p "$(dirname "$LOG_FILE")"
    rollback_code
    exit 0
    ;;
esac

# One deploy at a time (CI and a manual run can overlap).
exec 9>/var/lock/infrahub-deploy.lock
flock -n 9 || fail "Another deploy is already running."

mkdir -p "$(dirname "$LOG_FILE")" "$BACKUP_DIR"

hr
log "🚀 Deployment to $SITE started (branch $BRANCH)"
hr

cd "$APP_DIR"

# ── 0. Remember the code state we are leaving ─────────────────────────
PREV_HEAD=$(git rev-parse HEAD)

# Fetch first: live only takes the exact commit that test is known to run.
git fetch origin "$BRANCH" >> "$LOG_FILE" 2>&1 || fail "Could not fetch $BRANCH."
TARGET=$(git rev-parse FETCH_HEAD)
if [ "$SITE" = live ] && [ "${ALLOW_UNTESTED:-0}" != 1 ]; then
    TESTED=$(cat "$TEST_DIR/.last-deployed-commit" 2>/dev/null || true)
    [ "$TARGET" = "$TESTED" ] || fail "Not deployed: $TARGET has not been deployed to test (test has ${TESTED:-nothing}). Deploy it to test first."
fi

# ── 1. Pre-deploy database backup (mandatory) ──────────────────────────
DB_NAME=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2-  | tr -d ' \t\r\n')
DB_USER=$(grep -E '^DB_USERNAME=' .env | cut -d= -f2- | tr -d ' \t\r\n')
DB_PASS=$(grep -E '^DB_PASSWORD=' .env | cut -d= -f2- | tr -d '\r\n' | tr -d '"')
BACKUP_FILE="$BACKUP_DIR/pre-deploy-$(date '+%Y%m%d-%H%M%S').sql.gz"
log "💾 Dumping database to $BACKUP_FILE"
if command -v mysqldump >/dev/null; then
    mysqldump --single-transaction --no-tablespaces --routines --triggers -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" | gzip > "$BACKUP_FILE"
    log "💾 Backup OK ($(du -h "$BACKUP_FILE" | cut -f1))"
else
    log "⚠️  mysqldump not found — proceeding WITHOUT a pre-deploy DB backup"
fi
# Keep the last 10 pre-deploy dumps; prune older ones.
ls -1t "$BACKUP_DIR"/pre-deploy-*.sql.gz 2>/dev/null | tail -n +11 | xargs -r rm --

# ── 2. Pull latest code ───────────────────────────────────────────────
log "📥 Pulling latest code..."
if [ "$SITE" = live ]; then
    git merge --ff-only "$TARGET" >> "$LOG_FILE" 2>&1 || fail "Live has commits that are not on main."
else
    # Test follows its branch exactly, even when that branch was rewritten.
    git checkout --force -B "$BRANCH" "$TARGET" >> "$LOG_FILE" 2>&1 || fail "Could not check out $BRANCH."
fi
NEW_HEAD=$(git rev-parse HEAD)

# ── 3. Deploy with rollback on failure ──────────────────────────────────
deploy_failed() {
    log "💥 Deploy failed ($1) — rolling back code"
    rollback_code "$PREV_HEAD"
    exit 1
}

log "📦 Installing dependencies..."
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader >> "$LOG_FILE" 2>&1 || deploy_failed "composer install"

log "🗄️  Running migrations..."
php artisan migrate --force >> "$LOG_FILE" 2>&1 || deploy_failed "migrate"

log "⚡ Optimizing..."
php artisan optimize:clear >> "$LOG_FILE" 2>&1 || true
php artisan filament:optimize-clear >> "$LOG_FILE" 2>&1 || true
php artisan optimize      >> "$LOG_FILE" 2>&1 || deploy_failed "artisan optimize"
# Filament component discovery + Blade icons (includes icons:cache).
php artisan filament:optimize >> "$LOG_FILE" 2>&1 || true

log "🔒 Setting permissions..."
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# ── 4. Frontend assets — ALWAYS keep compiled CSS/JS in sync ───────────
if command -v npm >/dev/null; then
    log "🎨 Building frontend assets..."
    (npm ci --no-audit --no-fund >> "$LOG_FILE" 2>&1 || npm install --no-audit --no-fund >> "$LOG_FILE" 2>&1) || deploy_failed "npm install"
    npm run build >> "$LOG_FILE" 2>&1 || deploy_failed "npm run build"
    chown -R www-data:www-data public/build 2>/dev/null || true
else
    log "⚠️  npm not found — asset build skipped (layout/CSS changes will NOT be applied!)"
fi

# ── 5. Services ────────────────────────────────────────────────────────
log "🔁 Restarting services..."
php artisan queue:restart >> "$LOG_FILE" 2>&1 || true
systemctl restart php8.3-fpm 2>&1 >> "$LOG_FILE" || \
    systemctl restart php8.2-fpm 2>&1 >> "$LOG_FILE" || true
systemctl reload apache2 2>&1 >> "$LOG_FILE" || true

# ── 6. Health check (automatic rollback when the app is down) ───────────
if ! health_check; then
    deploy_failed "health check failed after deploy"
fi

# ── 7. Record the known-good deploy ─────────────────────────────────────
echo "$NEW_HEAD" > "$STATE_FILE"
log "✅ Deployment complete at $NEW_HEAD"
hr
