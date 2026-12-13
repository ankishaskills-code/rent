#!/usr/bin/env bash
# RentMyGhar — first-time install on an Ubuntu 24.04 VPS that may already host other sites.
#
#   curl -fsSL https://raw.githubusercontent.com/ankishaskills-code/rent/<branch>/deploy/install.sh -o install.sh
#   sudo bash install.sh
#
# What it does (and does NOT do):
#   + installs missing packages (php8.3-fpm + extensions, redis, composer, certbot)
#   + creates a separate Linux user "rentmyghar", a separate database + DB user, a separate PHP-FPM pool
#   + adds two NEW nginx sites (rentmyghar-web, rentmyghar-api); backs up /etc/nginx first
#   + sets up the website (Next.js) and queue worker as systemd services, the scheduler and daily backups
#   - never edits other nginx sites, other databases, the firewall, or other apps' files
#   - never overwrites an existing .env (re-running the script is safe)
#
# Settings can be overridden: sudo DOMAIN=example.com BRANCH=main bash install.sh
set -Eeuo pipefail

DOMAIN="${DOMAIN:-rentmyghar.com}"
API_DOMAIN="${API_DOMAIN:-api.$DOMAIN}"
BRANCH="${BRANCH:-rename-rentmyghar}"
REPO="${REPO:-https://github.com/ankishaskills-code/rent.git}"
APP_USER="${APP_USER:-rentmyghar}"
BASE="${BASE:-/var/www/rentmyghar}"
APP="$BASE/app"
DB_NAME="${DB_NAME:-rentmyghar}"
DB_USER="${DB_USER:-rentmyghar}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/rentmyghar}"
SKIP_SSL="${SKIP_SSL:-0}"            # 1 = don't run certbot (e.g. DNS not ready yet)
PHPV=8.3

say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
ok()   { printf '    \033[32m✓\033[0m %s\n' "$*"; }
warn() { printf '    \033[33m! %s\033[0m\n' "$*"; }
die()  { printf '\n\033[1;31mSTOPPED: %s\033[0m\n' "$*" >&2; exit 1; }
trap 'die "a command failed on line $LINENO. Nothing else was changed after that point; fix it and run the script again."' ERR

# keeps proxy settings if this server uses an outbound proxy (no effect otherwise)
as_app() { sudo -u "$APP_USER" -H --preserve-env=HTTPS_PROXY,https_proxy,HTTP_PROXY,http_proxy,NO_PROXY,no_proxy,NODE_EXTRA_CA_CERTS,SSL_CERT_FILE "$@"; }
port_free() { ! ss -ltnH "( sport = :$1 )" | grep -q .; }
pick_port() { local p=$1; while ! port_free "$p"; do p=$((p+1)); done; echo "$p"; }

# ---------------------------------------------------------------------------
say "Checking the server"
[ "$(id -u)" = 0 ] || die "run as root: sudo bash install.sh"
. /etc/os-release
[ "${ID:-}" = ubuntu ] || die "this script is for Ubuntu (found: ${PRETTY_NAME:-unknown})"
ok "$PRETTY_NAME"
command -v nginx >/dev/null || die "nginx is not installed"
nginx -t >/dev/null 2>&1 || die "nginx config already has an error (run: nginx -t). Fix that first so we don't make it worse."
ok "nginx config is valid before we start"
for f in rentmyghar-web.conf rentmyghar-api.conf; do
  if [ -e "/etc/nginx/sites-enabled/$f" ] && ! grep -q "managed by rentmyghar install.sh" "/etc/nginx/sites-enabled/$f"; then
    die "/etc/nginx/sites-enabled/$f exists and was not made by this script"
  fi
done
if grep -RqsE "server_name[^;]*[[:space:]](www\.)?$DOMAIN[[:space:];]" /etc/nginx/sites-enabled/ --exclude='rentmyghar-*'; then
  die "another nginx site already uses $DOMAIN — remove it first"
fi
NODE_BIN="$(command -v node || true)"
[ -n "$NODE_BIN" ] || die "Node.js is not installed (need 20 or newer)"
NODE_MAJOR="$("$NODE_BIN" -p 'process.versions.node.split(".")[0]')"
[ "$NODE_MAJOR" -ge 20 ] || die "Node.js $NODE_MAJOR found, need 20 or newer"
ok "Node $("$NODE_BIN" -v)"
mysql -e 'SELECT 1' >/dev/null 2>&1 || die "can't log in to MySQL as root without a password. Create /root/.my.cnf with [client] user=root password=... (chmod 600) and run again."
ok "MySQL root access"

if [ -z "${ADMIN_PHONE:-}" ] && [ ! -f "$APP/backend/.env" ]; then
  read -rp "    Your mobile number for the admin account (10 digits): " ADMIN_PHONE
fi
if [ "$SKIP_SSL" != 1 ] && [ -z "${CERT_EMAIL:-}" ] && [ ! -d /etc/letsencrypt/live/rentmyghar ]; then
  read -rp "    Email for SSL expiry notices (Let's Encrypt): " CERT_EMAIL
fi

# ---------------------------------------------------------------------------
say "Backing up nginx settings"
mkdir -p /root/rentmyghar-backups
NGX_BAK="/root/rentmyghar-backups/nginx-$(date +%Y%m%d-%H%M%S).tar.gz"
tar -czf "$NGX_BAK" -C /etc nginx
ok "$NGX_BAK"

# ---------------------------------------------------------------------------
say "Installing missing packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq --no-install-recommends \
  "php$PHPV-fpm" "php$PHPV-cli" "php$PHPV-mysql" "php$PHPV-gd" "php$PHPV-intl" "php$PHPV-zip" \
  "php$PHPV-redis" "php$PHPV-mbstring" "php$PHPV-xml" "php$PHPV-curl" "php$PHPV-bcmath" \
  redis-server git unzip curl ca-certificates certbot python3-certbot-nginx >/dev/null
command -v composer >/dev/null || apt-get install -y -qq composer >/dev/null
systemctl enable --now redis-server "php$PHPV-fpm" >/dev/null 2>&1
ok "php$PHPV-fpm, redis, composer, certbot ready"

# ---------------------------------------------------------------------------
say "App user and code"
if ! id "$APP_USER" >/dev/null 2>&1; then
  useradd --system --create-home --home-dir "$BASE" --shell /usr/sbin/nologin "$APP_USER"
fi
usermod -aG "$APP_USER" www-data            # nginx may read public files, nothing else
chmod 750 "$BASE"
if [ -d "$APP/.git" ]; then
  ok "code already present — use deploy/update.sh for updates (not pulling here)"
else
  as_app git clone --quiet --branch "$BRANCH" "$REPO" "$APP"
  ok "cloned $BRANCH into $APP"
fi

# ---------------------------------------------------------------------------
say "Database"
ENV_FILE="$APP/backend/.env"
if [ -f "$ENV_FILE" ]; then
  DB_PASS="$(grep -E '^DB_PASSWORD=' "$ENV_FILE" | cut -d= -f2-)"
  ok "keeping existing .env and its database password"
else
  DB_PASS="$(openssl rand -hex 24)"
fi
mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
ok "database $DB_NAME and user $DB_USER (access to this database only)"

# ---------------------------------------------------------------------------
say "Backend (Laravel API)"
WEB_PORT="$(grep -sE '^# web_port=' "$BASE/.ports" | cut -d= -f2 || true)"
API_PORT="$(grep -sE '^# api_port=' "$BASE/.ports" | cut -d= -f2 || true)"
[ -n "$WEB_PORT" ] || WEB_PORT="$(pick_port 3100)"
[ -n "$API_PORT" ] || API_PORT="$(pick_port 8180)"
printf '# web_port=%s\n# api_port=%s\n' "$WEB_PORT" "$API_PORT" > "$BASE/.ports"

FIRST_INSTALL=0
if [ ! -f "$ENV_FILE" ]; then
  FIRST_INSTALL=1
  cp "$APP/backend/.env.example" "$ENV_FILE"
  set_env() { # key value — replace or append
    if grep -qE "^$1=" "$ENV_FILE"; then sed -i "s|^$1=.*|$1=$2|" "$ENV_FILE"; else echo "$1=$2" >> "$ENV_FILE"; fi
  }
  set_env APP_ENV production
  set_env APP_DEBUG false
  set_env APP_URL "https://$API_DOMAIN"
  set_env LOG_STACK daily
  set_env LOG_LEVEL warning
  set_env LOG_DAILY_DAYS 14
  set_env DB_DATABASE "$DB_NAME"
  set_env DB_USERNAME "$DB_USER"
  set_env DB_PASSWORD "$DB_PASS"
  set_env REDIS_PREFIX rentmyghar_
  set_env MAIL_FROM_ADDRESS "\"no-reply@$DOMAIN\""
  set_env AUTH_PHONE_PROVIDER firebase
  set_env SMS_DRIVER log
  set_env SUPER_ADMIN_PHONE "${ADMIN_PHONE:-}"
  set_env TRUSTED_PROXIES "127.0.0.1,::1"
  ok "created .env (production, debug off)"
fi
chown "$APP_USER:$APP_USER" "$ENV_FILE"; chmod 600 "$ENV_FILE"

cd "$APP/backend"
as_app composer install --no-dev --optimize-autoloader --no-interaction --quiet
grep -qE '^APP_KEY=base64:' "$ENV_FILE" || as_app php artisan key:generate --force --no-interaction >/dev/null
as_app php artisan migrate --force --no-interaction
if [ "$FIRST_INSTALL" = 1 ]; then
  as_app php artisan db:seed --force --no-interaction   # roles, city + localities, categories, plans, settings, admin (no demo data)
fi
[ -L public/storage ] || as_app php artisan storage:link >/dev/null
as_app php artisan optimize >/dev/null
chmod -R u+rwX,g+rX,o-rwx "$APP/backend/storage" "$APP/backend/bootstrap/cache"
chmod 755 "$APP" "$APP/backend" "$APP/backend/public"
ok "database up to date, caches built"

cat > "/etc/php/$PHPV/fpm/pool.d/rentmyghar.conf" <<EOF
; managed by rentmyghar install.sh
[rentmyghar]
user = $APP_USER
group = $APP_USER
listen = /run/php/rentmyghar.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 12
pm.start_servers = 2
pm.min_spare_servers = 2
pm.max_spare_servers = 4
pm.max_requests = 1000
request_terminate_timeout = 60s
php_admin_value[expose_php] = Off
php_admin_value[upload_max_filesize] = 60M
php_admin_value[post_max_size] = 60M
php_admin_value[memory_limit] = 256M
php_admin_value[open_basedir] = $APP/backend:/tmp:/usr/share/php
php_admin_value[opcache.validate_timestamps] = 0
EOF
"php-fpm$PHPV" -t >/dev/null 2>&1 || { rm -f "/etc/php/$PHPV/fpm/pool.d/rentmyghar.conf"; die "PHP-FPM pool test failed (pool removed again)"; }
systemctl reload "php$PHPV-fpm"
ok "own PHP-FPM pool (user $APP_USER) — other sites' pools untouched"

# ---------------------------------------------------------------------------
say "Website (Next.js)"
cat > "$APP/web/.env.production.local" <<EOF
API_BASE_URL=http://127.0.0.1:$API_PORT
NEXT_PUBLIC_SITE_URL=https://$DOMAIN
NEXT_PUBLIC_MEDIA_ORIGIN=https://$API_DOMAIN
NEXT_PUBLIC_MAP_TILE_URL=https://tile.openstreetmap.org/{z}/{x}/{y}.png
NEXT_PUBLIC_MAP_ATTRIBUTION=&copy; OpenStreetMap contributors
NEXT_PUBLIC_RAZORPAY_CHECKOUT_URL=https://checkout.razorpay.com/v1/checkout.js
EOF
chown "$APP_USER:$APP_USER" "$APP/web/.env.production.local"
cd "$APP/web"
as_app npm ci --no-audit --no-fund --loglevel=error
NEXT_TELEMETRY_DISABLED=1 as_app npm run build --silent >/dev/null
ok "built"

cat > /etc/systemd/system/rentmyghar-web.service <<EOF
# managed by rentmyghar install.sh
[Unit]
Description=RentMyGhar website (Next.js)
After=network.target

[Service]
User=$APP_USER
WorkingDirectory=$APP/web
Environment=NODE_ENV=production NEXT_TELEMETRY_DISABLED=1
ExecStart=$NODE_BIN node_modules/next/dist/bin/next start -H 127.0.0.1 -p $WEB_PORT
Restart=always
RestartSec=3
NoNewPrivileges=true
ProtectSystem=full
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF
cat > /etc/systemd/system/rentmyghar-queue.service <<EOF
# managed by rentmyghar install.sh
[Unit]
Description=RentMyGhar queue worker (images, notifications)
After=network.target redis-server.service mysql.service

[Service]
User=$APP_USER
WorkingDirectory=$APP/backend
ExecStart=$(command -v php) artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=5
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable rentmyghar-web rentmyghar-queue >/dev/null 2>&1
systemctl restart rentmyghar-web rentmyghar-queue
ok "services rentmyghar-web (port $WEB_PORT, local only) and rentmyghar-queue"

cat > /etc/cron.d/rentmyghar <<EOF
# managed by rentmyghar install.sh
SHELL=/bin/bash
* * * * * $APP_USER cd $APP/backend && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * root mkdir -p $BACKUP_DIR && mysqldump --single-transaction --quick $DB_NAME | gzip > $BACKUP_DIR/db-\$(date +\%F).sql.gz && find $BACKUP_DIR -name 'db-*.sql.gz' -mtime +14 -delete
45 2 * * 0 root mkdir -p $BACKUP_DIR && tar -czf $BACKUP_DIR/media-\$(date +\%F).tar.gz -C $APP/backend/storage/app public && find $BACKUP_DIR -name 'media-*.tar.gz' -mtime +28 -delete
EOF
chmod 644 /etc/cron.d/rentmyghar
mkdir -p "$BACKUP_DIR"; chmod 700 "$BACKUP_DIR"
ok "scheduler every minute; database backup daily 2:30 AM (14 days kept), photos weekly"

# ---------------------------------------------------------------------------
say "nginx sites"
# A site that certbot already turned into HTTPS is left exactly as it is (re-runs must not drop SSL).
has_ssl() { grep -qs "managed by Certbot" "/etc/nginx/sites-available/rentmyghar-$1.conf"; }
site_out() { if has_ssl "$1"; then echo /dev/null; else echo "/etc/nginx/sites-available/rentmyghar-$1.conf"; fi; }
for s in api web; do if has_ssl "$s"; then warn "rentmyghar-$s already has SSL — keeping that file as it is"; fi; done
V6=""; [ -e /proc/net/if_inet6 ] && V6="listen [::]:80;"   # IPv6 only if the server has it
CF_REALIP=""
for r in 173.245.48.0/20 103.21.244.0/22 103.22.200.0/22 103.31.4.0/22 141.101.64.0/18 108.162.192.0/18 \
         190.93.240.0/20 188.114.96.0/20 197.234.240.0/22 198.41.128.0/17 162.158.0.0/15 104.16.0.0/13 \
         104.24.0.0/14 172.64.0.0/13 131.0.72.0/22 2400:cb00::/32 2606:4700::/32 2803:f800::/32 \
         2405:b500::/32 2405:8100::/32 2a06:98c0::/29 2c0f:f248::/32; do
  CF_REALIP+="    set_real_ip_from $r;"$'\n'
done

cat > "$(site_out api)" <<EOF
# managed by rentmyghar install.sh — RentMyGhar API (Laravel)
geo \$rmg_api_limited { default 1; 127.0.0.1 0; ::1 0; }
map \$rmg_api_limited \$rmg_api_key { 0 ""; 1 \$binary_remote_addr; }
limit_req_zone \$rmg_api_key zone=rmg_api:10m rate=20r/s;

server {
    listen 80;
    $V6
    server_name $API_DOMAIN;

    root $APP/backend/public;
    index index.php;
    client_max_body_size 60m;
    server_tokens off;

    # Real visitor IP behind Cloudflare (used for rate limits and logs)
$CF_REALIP    real_ip_header CF-Connecting-IP;

    access_log /var/log/nginx/rentmyghar-api.access.log;
    error_log  /var/log/nginx/rentmyghar-api.error.log warn;

    location /storage/ {
        expires 30d;
        add_header Cache-Control "public, max-age=2592000, immutable";
        add_header X-Content-Type-Options nosniff;
        location ~ \.php\$ { return 404; }
        try_files \$uri =404;
    }
    location / {
        limit_req zone=rmg_api burst=60 nodelay;
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_pass unix:/run/php/rentmyghar.sock;
        fastcgi_read_timeout 60s;
    }
    location ~ \.php\$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
EOF

cat > "$(site_out web)" <<EOF
# managed by rentmyghar install.sh — RentMyGhar website (Next.js on 127.0.0.1:$WEB_PORT)
server {
    listen 80;
    $V6
    server_name $DOMAIN www.$DOMAIN;
    server_tokens off;
    client_max_body_size 60m;

$CF_REALIP    real_ip_header CF-Connecting-IP;

    access_log /var/log/nginx/rentmyghar-web.access.log;
    error_log  /var/log/nginx/rentmyghar-web.error.log warn;

    if (\$host = www.$DOMAIN) { return 301 https://$DOMAIN\$request_uri; }

    location /_next/static/ {
        proxy_pass http://127.0.0.1:$WEB_PORT;
        add_header Cache-Control "public, max-age=31536000, immutable";
    }
    location / {
        proxy_pass http://127.0.0.1:$WEB_PORT;
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$remote_addr;
        proxy_set_header X-Forwarded-Proto https;
        proxy_read_timeout 60s;
    }
}
EOF
# Certbot may already have added HTTPS blocks on a previous run: keep those files then.
for s in api web; do
  ln -sf "/etc/nginx/sites-available/rentmyghar-$s.conf" "/etc/nginx/sites-enabled/rentmyghar-$s.conf"
done
# Local-only door for the website server (skips Cloudflare). Kept in its own file so certbot never edits it.
cat > /etc/nginx/sites-available/rentmyghar-internal.conf <<EOF
# managed by rentmyghar install.sh — API on 127.0.0.1:$API_PORT for the website server only
server {
    listen 127.0.0.1:$API_PORT;
    server_name _;
    root $APP/backend/public;
    index index.php;
    client_max_body_size 60m;
    server_tokens off;
    access_log off;
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_param HTTPS on;
        fastcgi_pass unix:/run/php/rentmyghar.sock;
        fastcgi_read_timeout 60s;
    }
    location ~ \.php\$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
EOF
# Older installs had this listener inside the API site, where certbot could move it: remove it there.
sed -i "/listen 127\.0\.0\.1:$API_PORT;/d; /local-only door for the website server/d" \
  /etc/nginx/sites-available/rentmyghar-api.conf "$(readlink -f /etc/nginx/sites-enabled/rentmyghar-api.conf 2>/dev/null || echo /dev/null)" 2>/dev/null || true
ln -sf /etc/nginx/sites-available/rentmyghar-internal.conf /etc/nginx/sites-enabled/rentmyghar-internal.conf
if ! nginx -t >/dev/null 2>&1; then
  nginx -t || true
  rm -f /etc/nginx/sites-enabled/rentmyghar-*.conf
  die "new nginx config failed the test, so it was removed again. Your other sites were not affected."
fi
systemctl reload nginx
ok "added rentmyghar-web and rentmyghar-api; nginx test passed; other sites unchanged"

# ---------------------------------------------------------------------------
say "Quick self-test"
sleep 4
curl -fsS "http://127.0.0.1:$API_PORT/api/v1/config" >/dev/null && ok "API answers" || warn "API did not answer — check: journalctl -u php$PHPV-fpm, $APP/backend/storage/logs"
curl -fsS -o /dev/null "http://127.0.0.1:$WEB_PORT/" && ok "website answers" || warn "website did not answer yet — check: journalctl -u rentmyghar-web -n 50"

# ---------------------------------------------------------------------------
if [ "$SKIP_SSL" = 1 ]; then
  warn "SSL skipped (SKIP_SSL=1)."
else
  say "SSL certificate (Let's Encrypt)"
  if has_ssl api && has_ssl web && [ -d /etc/letsencrypt/live/rentmyghar ]; then
    ok "SSL already set up (auto-renews)"
  else
    MYIPS=" $(hostname -I) "
    ready=1
    for h in "$DOMAIN" "www.$DOMAIN" "$API_DOMAIN"; do
      ip="$(getent ahostsv4 "$h" 2>/dev/null | awk 'NR==1{print $1}' || true)"
      if [ -n "$ip" ] && [[ "$MYIPS" == *" $ip "* ]]; then ok "$h → $ip (this server)"
      else warn "$h → ${ip:-not found} (should be this server; set the Cloudflare record to 'DNS only' grey cloud for now)"; ready=0; fi
    done
    if [ "$ready" = 1 ]; then
      certbot --nginx --non-interactive --agree-tos -m "$CERT_EMAIL" --redirect \
        -d "$DOMAIN" -d "www.$DOMAIN" -d "$API_DOMAIN" --cert-name rentmyghar
      nginx -t >/dev/null 2>&1 && systemctl reload nginx
      ok "HTTPS on; auto-renews"
    else
      warn "DNS not pointing here yet. Fix DNS, then run:  sudo bash install.sh   (safe to re-run)"
    fi
  fi
fi

say "Done"
cat <<EOF
    Website : https://$DOMAIN
    API     : https://$API_DOMAIN   (Android app uses this)
    Code    : $APP   (branch $BRANCH)
    Settings: $ENV_FILE   (secrets go here — never in git)
    Logs    : $APP/backend/storage/logs, journalctl -u rentmyghar-web
    Backups : $BACKUP_DIR
    nginx backup from before this run: $NGX_BAK

    Still to do (see docs/deploy-vps.md):
      1. Put Firebase + Razorpay keys in $ENV_FILE, then: sudo bash $APP/deploy/update.sh
      2. Cloudflare: orange cloud on, SSL "Full (strict)".
EOF
