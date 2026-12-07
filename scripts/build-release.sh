#!/usr/bin/env bash
# Builds dist/restaurant-pos-<version>.zip: the files to upload to shared hosting
# (Hostinger public_html), with production dependencies only. No .env inside.
#   scripts/build-release.sh            uses `composer` on PATH
#   COMPOSER_CMD="..." scripts/build-release.sh   to use another Composer invocation
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="$(git describe --tags --always --dirty 2>/dev/null || date +%Y%m%d)"
BUILD="dist/build"
ZIP="dist/restaurant-pos-${VERSION}.zip"
COMPOSER_CMD="${COMPOSER_CMD:-composer}"

rm -rf dist && mkdir -p "$BUILD"
git archive HEAD | tar -x -C "$BUILD"

# Development-only files stay out of the server.
rm -rf "$BUILD"/{tests,docs,.github,scripts} "$BUILD"/{phpunit.xml,phpstan.neon,.editorconfig}

(cd "$BUILD" && $COMPOSER_CMD install --no-dev --optimize-autoloader --no-interaction --no-progress)
rm -f "$BUILD"/composer.local.* 2>/dev/null || true

mkdir -p "$BUILD"/storage/{logs,sessions,cache,uploads/logos}

# For hosting without SSH: one file to import in phpMyAdmin. It creates every
# table and records the migrations as applied, so `migrate` stays correct later.
INSTALL_SQL="dist/install.sql"
{
    echo "-- Restaurant POS ${VERSION}: full schema for an EMPTY database (import once in phpMyAdmin)."
    echo "SET NAMES utf8mb4;"
    for f in database/migrations/*.sql; do echo; echo "-- $(basename "$f")"; cat "$f"; done
    echo
    echo "CREATE TABLE IF NOT EXISTS migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(191) NOT NULL UNIQUE, ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"
    for f in database/migrations/*.sql; do echo "INSERT INTO migrations (migration) VALUES ('$(basename "$f" .sql)');"; done
} > "$INSTALL_SQL"
(cd "$BUILD" && zip -qr "../$(basename "$ZIP")" . -x '*.DS_Store')

echo "Built $ZIP ($(du -h "$ZIP" | cut -f1)) and $INSTALL_SQL"
