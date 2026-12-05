#!/bin/bash
# One-click local install for XAMPP on macOS.
# Double-click in Finder (or run from Terminal). Start Apache + MySQL in XAMPP first.
set -euo pipefail

cd "$(dirname "$0")/../.."
APP_DIR="$(pwd)"
XAMPP="/Applications/XAMPP/xamppfiles"
PHP="$XAMPP/bin/php"
MYSQL="$XAMPP/bin/mysql"
DB_NAME="pos"

echo "Restaurant POS — local setup in $APP_DIR"

if [ ! -x "$PHP" ]; then
    echo "✗ XAMPP PHP not found at $PHP"; exit 1
fi
if ! "$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);'; then
    echo "✗ PHP 8.2 or newer is required (found $("$PHP" -r 'echo PHP_VERSION;'))."; exit 1
fi
if ! "$MYSQL" -u root -e "SELECT 1" >/dev/null 2>&1; then
    echo "✗ Cannot reach MySQL as root. Start MySQL in the XAMPP manager and try again."; exit 1
fi

"$MYSQL" -u root -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
echo "✓ Database '$DB_NAME' ready"

if [ ! -f .env ]; then
    cp .env.example .env
    echo "✓ Created .env"
fi

if [ ! -f vendor/autoload.php ]; then
    if command -v composer >/dev/null 2>&1; then
        "$PHP" "$(command -v composer)" install --no-dev --optimize-autoloader
    else
        echo "✗ vendor/ is missing and Composer is not installed (https://getcomposer.org)."; exit 1
    fi
fi

chmod -R a+rwX storage
"$PHP" bin/console migrate

read -r -p "Load the demo restaurant with two weeks of orders? [y/N] " answer
if [[ "$answer" =~ ^[Yy]$ ]]; then
    "$PHP" bin/console db:seed
fi

echo "✓ Done — opening http://localhost/pos"
open "http://localhost/pos"
