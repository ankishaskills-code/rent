#!/usr/bin/env bash
# RentMyGhar — install the latest code (or apply new .env settings) on the VPS.
#   sudo bash /var/www/rentmyghar/app/deploy/update.sh
# Takes a database backup first, then: pull, composer, migrate, cache, build website, restart.
set -Eeuo pipefail
APP_USER="${APP_USER:-rentmyghar}"
APP="${APP:-/var/www/rentmyghar/app}"
DB_NAME="${DB_NAME:-rentmyghar}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/rentmyghar}"
PHPV=8.3
say() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
die() { printf '\n\033[1;31mSTOPPED: %s\033[0m\n' "$*" >&2; exit 1; }
# keeps proxy settings if this server uses an outbound proxy (no effect otherwise)
as_app() { sudo -u "$APP_USER" -H --preserve-env=GIT_TERMINAL_PROMPT,HTTPS_PROXY,https_proxy,HTTP_PROXY,http_proxy,NO_PROXY,no_proxy,NODE_EXTRA_CA_CERTS,SSL_CERT_FILE "$@"; }
on_err() {
  local line=$1
  (cd "$APP/backend" && as_app php artisan up >/dev/null 2>&1) || true   # never leave the site in maintenance mode
  die "a command failed on line $line. The database backup above is safe; fix the error and run update.sh again."
}
trap 'on_err $LINENO' ERR

[ "$(id -u)" = 0 ] || die "run as root: sudo bash update.sh"
[ -d "$APP/.git" ] || die "$APP not found — run install.sh first"

say "Backing up the database"
mkdir -p "$BACKUP_DIR"; chmod 700 "$BACKUP_DIR"
mysqldump --single-transaction --quick "$DB_NAME" | gzip > "$BACKUP_DIR/db-before-update-$(date +%Y%m%d-%H%M%S).sql.gz"

say "Getting the latest code"
cd "$APP"
OLD="$(as_app git rev-parse --short HEAD)"
export GIT_TERMINAL_PROMPT=0   # a private repo without the deploy key fails with a clear message instead of asking for a username
as_app git pull --ff-only --quiet \
  || die "could not get the latest code from GitHub. If the repository is private, set up the server's deploy key: see deploy/DEPLOY-KEY.md"
NEW="$(as_app git rev-parse --short HEAD)"
echo "    $OLD → $NEW"

say "Backend"
cd "$APP/backend"
as_app php artisan down --retry=15 >/dev/null || true
as_app composer install --no-dev --optimize-autoloader --no-interaction --quiet
as_app php artisan migrate --force --no-interaction
as_app php artisan optimize:clear >/dev/null
as_app php artisan optimize >/dev/null
as_app php artisan up >/dev/null
systemctl reload "php$PHPV-fpm"
systemctl restart rentmyghar-queue

say "Website"
cd "$APP/web"
as_app npm ci --no-audit --no-fund --loglevel=error
NEXT_TELEMETRY_DISABLED=1 as_app npm run build --silent >/dev/null
systemctl restart rentmyghar-web

say "Android app"
bash "$APP/deploy/publish-app.sh" --auto || true

say "Done — running $NEW"
