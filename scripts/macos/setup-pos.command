#!/bin/bash
# One-click local install and start for macOS (XAMPP or Homebrew MySQL).
# Double-click in Finder. Safe to run again: it only applies new migrations and never deletes data.
# To wipe everything and reload the demo restaurant, run reset-demo.command.
set -uo pipefail
export PATH="/opt/homebrew/bin:/usr/local/bin:$PATH"
cd "$(dirname "$0")/../.."
APP_DIR="$(pwd)"
XAMPP="/Applications/XAMPP/xamppfiles"
DB_NAME="pos"
echo "Restaurant POS — $APP_DIR"

# PHP 8.2+: XAMPP's own if new enough, otherwise Homebrew's (brew install php).
ok() { [ -x "$1" ] && "$1" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);'; }
PHP=""
for candidate in "$XAMPP/bin/php" "$(command -v php || true)"; do ok "$candidate" && { PHP="$candidate"; break; }; done
[ -n "$PHP" ] || { echo "✗ PHP 8.2 or newer is required. Install it with: brew install php"; exit 1; }
echo "✓ PHP $("$PHP" -r 'echo PHP_VERSION;') ($PHP)"

# MySQL on 3306 (XAMPP) or 3307 (a second local server).
MYSQL="$(command -v mysql || echo "$XAMPP/bin/mysql")"
PORT=""
for p in 3306 3307; do "$MYSQL" -h 127.0.0.1 -P $p -u root -e "SELECT 1" >/dev/null 2>&1 && { PORT=$p; break; }; done
[ -n "$PORT" ] || { echo "✗ MySQL is not running. Start it in the XAMPP manager and run this again."; exit 1; }
"$MYSQL" -h 127.0.0.1 -P $PORT -u root -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
echo "✓ Database '$DB_NAME' on port $PORT"

[ -f .env ] || { cp .env.example .env; echo "✓ Created .env"; }
sed -i '' "s#^DB_PORT=.*#DB_PORT=$PORT#" .env

if [ ! -f vendor/autoload.php ]; then
    command -v composer >/dev/null || { echo "✗ vendor/ is missing and Composer is not installed (brew install composer)."; exit 1; }
    "$PHP" "$(command -v composer)" install --no-dev --optimize-autoloader || exit 1
fi

chmod -R a+rwX storage
"$PHP" bin/console migrate || exit 1
if [ "$("$MYSQL" -h 127.0.0.1 -P $PORT -u root -N -e "SELECT COUNT(*) FROM \`$DB_NAME\`.restaurants")" = "0" ]; then
    read -r -p "Load the demo restaurant (two weeks of orders, PIN 2468)? [Y/n] " answer
    [[ "$answer" =~ ^[Nn]$ ]] || "$PHP" bin/console db:seed
fi

# XAMPP Apache can serve it at /pos only when its PHP is 8.2+; otherwise use PHP's own server.
if [ "$PHP" = "$XAMPP/bin/php" ] && curl -s -o /dev/null http://localhost/ ; then
    URL="http://localhost/$(basename "$APP_DIR")"
else
    URL="http://127.0.0.1:8090"
    OLD="$(lsof -tiTCP:8090 -sTCP:LISTEN 2>/dev/null)"; [ -n "$OLD" ] && kill $OLD && sleep 1
    nohup "$PHP" -S 127.0.0.1:8090 -t public > storage/logs/server.log 2>&1 &
    sleep 1
fi
sed -i '' "s#^APP_URL=.*#APP_URL=$URL#" .env
echo "✓ Ready — $URL"
open "$URL/login"
