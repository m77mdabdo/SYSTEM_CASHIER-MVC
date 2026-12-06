#!/bin/bash
# Deletes ALL data in the local database and reloads the demo restaurant.
export PATH="/opt/homebrew/bin:/usr/local/bin:$PATH"
cd "$(dirname "$0")/../.."
read -r -p "This deletes every order, user and setting in the local database. Type RESET to continue: " answer
[ "$answer" = "RESET" ] || { echo "Cancelled."; exit 0; }
PHP="$(command -v php || echo /Applications/XAMPP/xamppfiles/bin/php)"
"$PHP" bin/console migrate:fresh --seed && echo "✓ Demo restaurant reloaded: owner@demo.test / Demo@12345, PIN 2468."
