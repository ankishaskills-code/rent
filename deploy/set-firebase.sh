#!/usr/bin/env bash
# RentMyGhar — enter the Firebase web keys without editing .env by hand.
#   sudo bash /var/www/rentmyghar/app/deploy/set-firebase.sh
# Asks for the 4 values from Firebase (Project settings → Your apps → Web app → firebaseConfig),
# cleans up spaces/quotes/commas, checks the format, backs up .env, saves, and reloads the API.
set -Eeuo pipefail
APP_USER="${APP_USER:-rentmyghar}"
APP="${APP:-/var/www/rentmyghar/app}"
ENV_FILE="$APP/backend/.env"
die() { printf '\n\033[1;31mSTOPPED: %s\033[0m\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || die "run as root: sudo bash set-firebase.sh"
[ -f "$ENV_FILE" ] || die "$ENV_FILE not found — run install.sh first"

# Accepts a bare value or a pasted line such as:  apiKey: "AIza...",
clean() { local v="$1"; v="${v#*:\ }"; v="${v//\"/}"; v="${v//\'/}"; v="${v//,/}"; v="${v//;/}"; v="$(echo "$v" | tr -d '[:space:]')"; echo "$v"; }
ask() { # label regex example
  local label=$1 re=$2 ex=$3 v
  while true; do
    read -rp "  $label (example: $ex): " v
    v="$(clean "$v")"
    if [[ "$v" =~ $re ]]; then echo "$v"; return; fi
    echo "    That doesn't look right. Please check and enter it again." >&2
  done
}

echo
echo "Enter the 4 values from Firebase → Project settings → General → Your apps → Web app."
echo "You can type or paste them. Quote marks and commas are removed automatically."
echo
PROJECT_ID="$(ask "projectId " '^[a-z0-9][a-z0-9-]{4,29}$' 'rentmyghar-1a2b3')"
API_KEY="$(ask "apiKey    " '^AIza[0-9A-Za-z_-]{35}$' 'AIzaSy...(39 characters)')"
AUTH_DOMAIN="$(ask "authDomain" '^[a-z0-9.-]+\.(firebaseapp\.com|web\.app)$|^rentmyghar\.com$' "$PROJECT_ID.firebaseapp.com")"
APP_ID="$(ask "appId     " '^1:[0-9]+:web:[0-9a-f]+$' '1:123456789012:web:abc123...')"

cp -p "$ENV_FILE" "$ENV_FILE.bak-$(date +%Y%m%d-%H%M%S)"
set_env() { if grep -qE "^$1=" "$ENV_FILE"; then sed -i "s|^$1=.*|$1=$2|" "$ENV_FILE"; else echo "$1=$2" >> "$ENV_FILE"; fi; }
set_env AUTH_PHONE_PROVIDER firebase
set_env FIREBASE_PROJECT_ID "$PROJECT_ID"
set_env FIREBASE_WEB_API_KEY "$API_KEY"
set_env FIREBASE_AUTH_DOMAIN "$AUTH_DOMAIN"
set_env FIREBASE_WEB_APP_ID "$APP_ID"
set_env FIREBASE_AUTH_EMULATOR_HOST ""
chown "$APP_USER:$APP_USER" "$ENV_FILE"; chmod 600 "$ENV_FILE"

cd "$APP/backend"
sudo -u "$APP_USER" -H php artisan config:cache >/dev/null
systemctl reload php8.3-fpm

P="$(grep -sE '^# api_port=' /var/www/rentmyghar/.ports | cut -d= -f2)"
MODE="$(curl -s "http://127.0.0.1:${P:-8180}/api/v1/config" | grep -o '"phone_provider":"[a-z]*"' || true)"
echo
echo "  Saved. Server reports: ${MODE:-could not read}"
echo "  Now open https://rentmyghar.com/login (wait 1 minute) and log in with your test number."
