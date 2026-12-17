#!/usr/bin/env bash
# Builds dist/concession-menu-board.zip (folder concession-menu-board/ inside),
# containing only what WordPress needs. Usage: bin/build-zip.sh
set -euo pipefail
cd "$(dirname "$0")/.."
SLUG=concession-menu-board
rm -rf dist && mkdir -p "dist/$SLUG"
cp -r "$SLUG.php" readme.txt assets includes "dist/$SLUG/"
(cd dist && zip -qr "$SLUG.zip" "$SLUG")
rm -rf "dist/$SLUG"
echo "Built dist/$SLUG.zip ($(grep -m1 -E '^ \* Version:' $SLUG.php | awk '{print $3}'))"
