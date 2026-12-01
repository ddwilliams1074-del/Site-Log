#!/usr/bin/env bash
# Builds the _Upload folder Devin uploads to Hostinger with File Manager:
#   _Upload/sitelog-upload.zip   upload this one file and extract it
#   _Upload/sitelog/             the same files, unzipped (for checking or uploading by hand)
#   _Upload/HOW TO UPLOAD.txt    step-by-step directions
# Only website files go in. Never includes data/ contents or config.php, so extracting over
# an existing install keeps the database, photos and settings.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/_Upload}"
STAGE="$OUT/sitelog"
rm -rf "$STAGE" "$OUT/sitelog-upload.zip"
mkdir -p "$STAGE/data"
cp "$ROOT/.htaccess" "$ROOT/config.sample.php" "$STAGE/"
cp "$ROOT/data/.htaccess" "$STAGE/data/"
cp -R "$ROOT/app" "$ROOT/public" "$ROOT/task-lists" "$STAGE/"
(cd "$STAGE" && zip -qrX "../sitelog-upload.zip" . -x '.DS_Store')
VERSION="$(sed -n "s/^const SITELOG_VERSION = '\(.*\)';/\1/p" "$ROOT/app/bootstrap.php")"
COMMIT="$(git -C "$ROOT" rev-parse --short HEAD 2>/dev/null || echo unknown)"
sed -e "s/{{VERSION}}/$VERSION/" -e "s/{{COMMIT}}/$COMMIT/" -e "s/{{DATE}}/$(date +%Y-%m-%d)/" "$ROOT/tools/HOW-TO-UPLOAD.txt" > "$OUT/HOW TO UPLOAD.txt"
echo "Built $OUT (version $VERSION, $COMMIT): $(cd "$STAGE" && find . -type f | wc -l) files"
