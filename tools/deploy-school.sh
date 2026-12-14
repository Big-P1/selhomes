#!/usr/bin/env bash
# SELHOMES — deploy / update on the Ashesi school server from GitHub.
# Run ON THE SERVER (after `ssh -C USERNAME@169.239.251.102 -p 422`):
#     bash ~/selhomes/tools/deploy-school.sh
# It pulls the latest code, links the private code, copies public/ into
# ~/public_html and fixes RewriteBase. Safe to run again after every push.
# AI assistance: drafted with Claude (Anthropic); see docs/AI-DECLARATION.md.

set -euo pipefail

USER_NAME="$(whoami)"
REPO="$HOME/selhomes"
WEB="$HOME/public_html"
SITE="http://169.239.251.102:442/~$USER_NAME"

say() { printf '\n==> %s\n' "$1"; }

[ -d "$REPO/.git" ] || { echo "No repo at $REPO. First run: git clone <your GitHub URL> ~/selhomes"; exit 1; }

say "1/5 Getting the latest code from GitHub"
git -C "$REPO" pull --ff-only

say "2/5 Linking the private code (~/app -> ~/selhomes/app)"
# public_html/*.php look for ../app/bootstrap.php; the link sends them to the repo,
# so app/, templates/, storage/ and config.local.php stay outside the web folder.
if [ -e "$HOME/app" ] && [ ! -L "$HOME/app" ]; then
    echo "~/app already exists as a real folder (old upload). Rename it first: mv ~/app ~/app-old"
    exit 1
fi
ln -sfn "$REPO/app" "$HOME/app"

say "3/5 Private folders and config"
mkdir -p "$REPO/storage"/{listing-images,private-uploads,sessions,logs,backups,tmp}
if [ ! -f "$REPO/config.local.php" ]; then
    cp "$REPO/config.example.php" "$REPO/config.local.php"
    chmod 600 "$REPO/config.local.php"
    echo "Created ~/selhomes/config.local.php. Edit it now:  nano ~/selhomes/config.local.php"
    echo "(APP_ENV staging, FORCE_HTTPS false, SITE_URL $SITE, DB details, new APP_SECRET, Paystack key)"
    echo "Then run this script again."
    exit 0
fi

say "4/5 Copying public/ into ~/public_html"
mkdir -p "$WEB"
cp -r "$REPO/public/." "$WEB/"
# The site lives at /~USERNAME/, not at the domain root.
sed -i "s#^\([[:space:]]*RewriteBase\)[[:space:]].*#\1 /~$USER_NAME/#" "$WEB/.htaccess"
chmod 755 "$HOME" "$WEB" 2>/dev/null || true
find "$WEB" -type d -exec chmod 755 {} +
find "$WEB" -type f -exec chmod 644 {} +

say "5/5 Permissions check"
# Keep the secret config private if the web server runs as you; otherwise it must be readable.
chmod 600 "$REPO/config.local.php"
chmod -R u+rwX "$REPO/storage"
code="$(curl -s -o /dev/null -w '%{http_code}' "$SITE/health.php" || true)"
if [ "$code" = "500" ] || [ "$code" = "403" ]; then
    echo "Web server could not read the files as private; opening read access (shared-server fallback)."
    chmod 755 "$REPO" "$REPO/app" "$REPO/templates"
    chmod 644 "$REPO/config.local.php"
    chmod -R a+rwX "$REPO/storage"
    code="$(curl -s -o /dev/null -w '%{http_code}' "$SITE/health.php" || true)"
fi
case "$code" in
    200) echo "Site is up: $SITE" ;;
    503) echo "Site runs but cannot reach the database: check DB settings in ~/selhomes/config.local.php and import database/schema.sql in phpMyAdmin." ;;
    *)   echo "health.php returned $code. Open $SITE in a browser and send a screenshot." ;;
esac
