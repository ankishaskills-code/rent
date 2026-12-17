#!/usr/bin/env bash
# RentMyGhar — put the Android app on the website (rentmyghar.com/app).
#
#   sudo bash /var/www/rentmyghar/app/deploy/publish-app.sh
#       Downloads the latest app from the repository's "app-releases" branch.
#   sudo bash /var/www/rentmyghar/app/deploy/publish-app.sh /root/RentMyGhar-1.0.1.apk
#       Publishes an APK file you copied to the server yourself (version taken from the file name).
#   --auto   (used by update.sh) only publishes when the repository has a newer version; never fails.
#
# The app is kept in /var/www/rentmyghar/downloads (outside the code folder) with an app.json next to it.
# The website reads that folder on every request, so no restart is needed.
set -Eeuo pipefail
BASE="${BASE:-/var/www/rentmyghar}"
APP="$BASE/app"
DIR="${APP_DOWNLOAD_DIR:-$BASE/downloads}"
BRANCH="${APP_RELEASE_BRANCH:-app-releases}"
APP_USER="${APP_USER:-rentmyghar}"
# A small copy of just the latest app-releases commit, fetched with the server's deploy key (works for a private repo).
REL="${APP_RELEASE_DIR:-$BASE/app-releases}"
export GIT_TERMINAL_PROMPT=0   # never stop and ask for a GitHub username
as_app() { sudo -u "$APP_USER" -H --preserve-env=GIT_TERMINAL_PROMPT,HTTPS_PROXY,https_proxy,HTTP_PROXY,http_proxy,NO_PROXY,no_proxy "$@"; }
say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
ok()   { printf '    \033[32m✓\033[0m %s\n' "$*"; }
die()  { printf '\n\033[1;31mSTOPPED: %s\033[0m\n' "$*" >&2; exit 1; }

AUTO=0
if [ "${1:-}" = "--auto" ]; then AUTO=1; shift; fi
if [ "$AUTO" = 1 ]; then
  # Never let the app download break a code update.
  trap 'printf "    (app download skipped: %s)\n" "something went wrong on line $LINENO"; exit 0' ERR
  die() { printf '    (app download skipped: %s)\n' "$*"; exit 0; }
fi

[ "$(id -u)" = 0 ] || die "run as root: sudo bash publish-app.sh"
command -v python3 >/dev/null || die "python3 is missing"
json() { python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get(sys.argv[2],""))' "$1" "$2"; }

TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
mkdir -p "$DIR"; chmod 755 "$DIR"
CURRENT=""; [ -f "$DIR/app.json" ] && CURRENT="$(json "$DIR/app.json" version || true)"

if [ $# -ge 1 ]; then
  SRC="$1"
  [ -f "$SRC" ] || die "file not found: $SRC"
  VER="${2:-$(basename "$SRC" | sed -nE 's/^RentMyGhar-([0-9]+\.[0-9]+\.[0-9]+)\.apk$/\1/p')}"
  [ -n "$VER" ] || die "can't tell the version from the file name. Run: sudo bash publish-app.sh $SRC 1.0.1"
  cp "$SRC" "$TMP/app.apk"
  WANT_SHA=""
  MIN_SUPPORTED=""
else
  say "Checking the latest app in the repository"
  # The code folder belongs to the app user; tell git that root may read it (git's "dubious ownership" check).
  URL="$(git -c safe.directory="$APP" -C "$APP" remote get-url origin 2>/dev/null || true)"
  # Accepts https://github.com/owner/repo(.git)(/), with or without a login in the URL, and git@github.com:owner/repo.git
  REPO="${APP_REPO:-$(printf '%s' "$URL" | sed -nE 's#/$##; s#\.git$##; s#^(https://([^@/]+@)?|git@)github\.com[:/]([^/]+/[^/]+)$#\3#p')}"
  [[ "$REPO" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || die "can't read the GitHub repository from $APP (remote: ${URL:-none}). Run again with: sudo APP_REPO=owner/repo bash publish-app.sh"
  RAW="https://raw.githubusercontent.com/$REPO/$BRANCH"
  # 1) git with the deploy key (private or public repo); 2) the public download link (public repo only).
  FROM_GIT=0
  if [ -n "$URL" ]; then
    if [ -d "$REL/.git" ]; then
      as_app git -C "$REL" remote set-url origin "$URL" \
        && as_app git -C "$REL" fetch -q --depth 1 origin "$BRANCH" \
        && as_app git -C "$REL" reset -q --hard FETCH_HEAD && FROM_GIT=1
      as_app git -C "$REL" reflog expire --expire=now --all >/dev/null 2>&1 || true
      as_app git -C "$REL" gc -q --prune=now >/dev/null 2>&1 || true   # keep only the newest app on disk
    else
      rm -rf "$REL"; mkdir -p "$REL"; chown "$APP_USER": "$REL"
      as_app git clone -q --depth 1 --single-branch --branch "$BRANCH" "$URL" "$REL" && FROM_GIT=1 || rm -rf "$REL"
    fi
  fi
  if [ "$FROM_GIT" = 1 ] && [ -f "$REL/app.json" ]; then
    cp "$REL/app.json" "$TMP/app.json"
  else
    FROM_GIT=0
    curl -fsSL --retry 3 "$RAW/app.json" -o "$TMP/app.json" \
      || die "could not get the app from GitHub. If the repository is private, set up the server's deploy key (deploy/DEPLOY-KEY.md)"
  fi
  VER="$(json "$TMP/app.json" version)"
  WANT_SHA="$(json "$TMP/app.json" sha256)"
  # Optional: app versions older than this must update before they can be used.
  MIN_SUPPORTED="$(json "$TMP/app.json" min_supported)"
  [[ "$VER" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "the repository's app.json has no valid version"
  if [ "$AUTO" = 1 ] && [ "$VER" = "$CURRENT" ]; then
    echo "    Android app $VER is already on the website"
    exit 0
  fi
  echo "    downloading version $VER …"
  if [ "$FROM_GIT" = 1 ]; then cp "$REL/RentMyGhar.apk" "$TMP/app.apk"
  else curl -fL --retry 3 --progress-bar "$RAW/RentMyGhar.apk" -o "$TMP/app.apk" || die "download failed"; fi
fi

[[ "$VER" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "version must look like 1.0.1"
[ "$(head -c 2 "$TMP/app.apk")" = "PK" ] || die "that file is not an Android app (APK)"
SIZE="$(stat -c %s "$TMP/app.apk")"
[ "$SIZE" -gt 1000000 ] || die "the APK is too small ($SIZE bytes) — the download is probably broken"
SHA="$(sha256sum "$TMP/app.apk" | cut -d' ' -f1)"
if [ -n "$WANT_SHA" ] && [ "$SHA" != "$WANT_SHA" ]; then die "the downloaded file doesn't match its checksum — try again"; fi

[[ "$MIN_SUPPORTED" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || MIN_SUPPORTED=""
say "Publishing Android app $VER"
FILE="RentMyGhar-$VER.apk"
install -m 644 -o root -g root "$TMP/app.apk" "$DIR/$FILE"
cat > "$TMP/app.json.new" <<EOF
{"version": "$VER", "file": "$FILE", "sha256": "$SHA", "min_android": "7.0", "min_supported": "$MIN_SUPPORTED", "updated": "$(date -u +%Y-%m-%dT%H:%M:%SZ)"}
EOF
install -m 644 -o root -g root "$TMP/app.json.new" "$DIR/app.json.tmp"
mv -f "$DIR/app.json.tmp" "$DIR/app.json"
# Keep the current file and the one before it; remove older ones.
ls -1t "$DIR"/RentMyGhar-*.apk 2>/dev/null | tail -n +3 | xargs -r rm -f
ok "$FILE ($((SIZE / 1000000)) MB) saved in $DIR"

WEB_PORT="$(grep -sE '^# web_port=' "$BASE/.ports" | cut -d= -f2 || true)"
if [ -n "$WEB_PORT" ]; then
  CODE="$(curl -s -o /dev/null -w '%{http_code}' -r 0-1 "http://127.0.0.1:$WEB_PORT/app/download" || true)"
  case "$CODE" in
    200|206) ok "download link works: https://<your domain>/app" ;;
    404) echo "    The website doesn't know the app page yet: run update.sh once, then it will show." ;;
    *) echo "    Website answered $CODE for /app/download — check: journalctl -u rentmyghar-web -n 50" ;;
  esac
fi
