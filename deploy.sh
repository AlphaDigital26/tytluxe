#!/bin/bash

# TYT Luxe Deployment Script
# Run on the live server to deploy updates:  bash deploy.sh
# First time on a server, also see the one-time steps at the bottom.

set -e # Exit immediately if a command exits with a non-zero status

APP_DIR=/var/www/tytluxe.in
BRANCH=master            # merge feature into master (pull request) before deploying
BACKUP_DIR=/var/backups/tytluxe

# If any step fails, say what state the site is in and how to recover,
# instead of stopping silently with the site still in maintenance mode.
on_error() {
    echo ""
    echo "ERROR: Deployment stopped at line $1."
    echo "   The site is still in maintenance mode (visitors see the 'back soon' page)."
    echo "   Fix the problem shown above and run 'bash deploy.sh' again,"
    echo "   or bring the old version back online with:  cd $APP_DIR && php artisan up"
    echo "   A database backup from before this deploy is in $BACKUP_DIR (made only when the deploy changes the database)."
}
trap 'on_error $LINENO' ERR

echo "Starting deployment process for TYT Luxe..."

# Navigate to the project directory
cd "$APP_DIR"

# Refuse to deploy with unsafe live settings (checked before the site goes down).
# APP_DEBUG=true shows code, file paths and secrets on any error page.
env_value() { grep -E "^$1=" .env | tail -1 | cut -d= -f2- | tr -d '"'"'"' \r'; }
UNSAFE=""
[ "$(env_value APP_ENV)" = "production" ] || UNSAFE="$UNSAFE\n   APP_ENV must be production"
[ "$(env_value APP_DEBUG)" = "false" ] || UNSAFE="$UNSAFE\n   APP_DEBUG must be false"
[ "$(env_value SESSION_SECURE_COOKIE)" = "true" ] || UNSAFE="$UNSAFE\n   SESSION_SECURE_COOKIE must be true (login cookie only over https)"
case "$(env_value APP_URL)" in https://*) ;; *) UNSAFE="$UNSAFE\n   APP_URL must start with https://";; esac
if [ -n "$UNSAFE" ]; then
    trap - ERR
    echo -e "ERROR: Not deploying. Fix these in $APP_DIR/.env first:$UNSAFE"
    exit 1
fi

# Put application into maintenance mode
echo "Putting application into maintenance mode..."
php artisan down || true

# Pull the latest changes from the git repository
echo "Pulling latest code from git ($BRANCH)..."
git pull origin "$BRANCH"

# Install/Update PHP dependencies
echo "Installing PHP dependencies..."
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

# Install/Update Node.js dependencies and build assets
echo "Building frontend assets..."
npm ci
npm run build
# A leftover "hot" file (from running 'npm run dev') makes every page load
# CSS/JS from a dev server that isn't running. Never wanted on the live site.
rm -f public/hot

# Back up the database only when this deploy changes it — i.e. there are
# migrations still to run (keeps the last 10 backups). If the check itself
# fails, back up anyway to be safe.
NEEDS_BACKUP=1
if MIGRATION_STATUS=$(php artisan migrate:status --no-ansi 2>&1); then
    if ! echo "$MIGRATION_STATUS" | grep -q "Pending"; then
        NEEDS_BACKUP=0
    fi
fi

if [ "$NEEDS_BACKUP" = "0" ]; then
echo "No database changes in this deploy — skipping the database backup."
else
echo "This deploy changes the database — backing it up first..."
mkdir -p "$BACKUP_DIR"
DB_DATABASE=$(php artisan tinker --execute="echo config('database.connections.mysql.database');" 2>/dev/null)
DB_USERNAME=$(php artisan tinker --execute="echo config('database.connections.mysql.username');" 2>/dev/null)
DB_PASSWORD=$(php artisan tinker --execute="echo config('database.connections.mysql.password');" 2>/dev/null)
DB_HOST=$(php artisan tinker --execute="echo config('database.connections.mysql.host');" 2>/dev/null)
# --no-tablespaces: the site's database user has no PROCESS privilege, which
# mysqldump otherwise needs (tablespaces aren't needed to restore the data).
# pipefail: a failed dump must stop the deploy, not leave an empty .gz behind.
BACKUP_FILE="$BACKUP_DIR/tytluxe-$(date +%Y%m%d-%H%M%S).sql.gz"
# Up to 3 tries: a background job (e.g. the TripJack hotel sync) changing a
# table mid-dump makes mysqldump stop with "Error 1412: Table definition has
# changed" — a few seconds later it goes through.
BACKUP_OK=0
for TRY in 1 2 3; do
    if ( set -o pipefail; MYSQL_PWD="$DB_PASSWORD" mysqldump --single-transaction --quick --no-tablespaces -h "$DB_HOST" -u "$DB_USERNAME" "$DB_DATABASE" | gzip > "$BACKUP_FILE" ); then
        BACKUP_OK=1
        break
    fi
    rm -f "$BACKUP_FILE"
    if [ "$TRY" -lt 3 ]; then
        echo "Backup attempt $TRY failed — trying again in 10 seconds..."
        sleep 10
    fi
done
if [ "$BACKUP_OK" -ne 1 ]; then
    rm -f "$BACKUP_FILE"
    echo "ERROR: The database backup failed (see the message above), so the database was not changed."
    false # stops here through the error handler above (maintenance-mode instructions)
fi
echo "Backup saved: $BACKUP_FILE"
ls -1t "$BACKUP_DIR"/tytluxe-*.sql.gz | tail -n +11 | xargs -r rm --
fi

# Run database migrations
echo "Running database migrations..."
php artisan migrate --force

# Public link for uploaded photos (packages, blog, hotels). Safe to repeat.
php artisan storage:link 2>/dev/null || true

# Clear and optimize Laravel & Filament caches
echo "Optimizing Laravel and Filament caches..."
php artisan config:clear
php artisan cache:clear   # saved hotel search results, so visitors see fresh TripJack prices
php artisan optimize:clear
php artisan optimize
php artisan view:cache
php artisan event:cache
php artisan filament:optimize

# Restart the queue worker so it picks up code changes
echo "Restarting queue workers..."
php artisan queue:restart

# Fix permissions to the correct directory
echo "Setting correct permissions..."
sudo chown -R www-data:www-data "$APP_DIR"
sudo chmod -R 775 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

# Bring application out of maintenance mode
echo "Bringing application out of maintenance mode..."
php artisan up

# Fill the hotel search box's saved counts now, once, instead of making the
# first guests' searches all work them out at the same time (that took 30+ s).
echo "Warming the hotel search box..."
curl -s -o /dev/null -m 120 "$(env_value APP_URL)/hotels/search-suggestions?q=goa" || true

# The cache clear above removed the saved sitemap; rebuild it in the
# background so search bots never set off their own builds.
echo "Rebuilding the sitemap in the background..."
nohup php artisan sitemap:build > /dev/null 2>&1 &

echo "Deployment completed successfully!"

# ---------------------------------------------------------------------------
# One-time steps (run by hand, not on every deploy):
#
#   Tidy the hotel amenity list once after the October 2026 release
#   (shows what it will change first; add --delete to apply):
#       php artisan app:clean-amenities
#       php artisan app:clean-amenities --delete
#
#   Scheduler — must be in the server's crontab (crontab -e -u www-data):
#       * * * * * cd /var/www/tytluxe.in && php artisan schedule:run >> /dev/null 2>&1
#
#   Queue worker — must be kept running (supervisor), e.g.:
#       php artisan queue:work --queue=default,hotel-sync --sleep=3 --tries=3 --max-time=3600
#   (the scheduler also runs a one-minute worker for both queues, so syncs go on without it)
# ---------------------------------------------------------------------------
