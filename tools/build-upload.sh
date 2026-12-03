#!/usr/bin/env bash
# Builds the _Upload folder Devin uploads to Hostinger with File Manager.
# _Upload holds exactly the files that go into public_html/sitelog (no zip, no extra files):
#   .htaccess  app/  config.sample.php  data/.htaccess  public/  task-lists/
# The step-by-step guide is written NEXT TO _Upload as "HOW TO UPLOAD.txt", so it is not uploaded.
# Never includes data/ contents or config.php, so uploading over an existing install keeps the
# database, photos and settings. _Upload is emptied first, so it is always a fresh copy.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/_Upload}"
mkdir -p "$OUT"
find "$OUT" -mindepth 1 -delete
mkdir -p "$OUT/data"
cp "$ROOT/.htaccess" "$ROOT/config.sample.php" "$OUT/"
cp "$ROOT/data/.htaccess" "$OUT/data/"
cp -R "$ROOT/app" "$ROOT/public" "$ROOT/task-lists" "$OUT/"
find "$OUT" -name '.DS_Store' -delete
VERSION="$(sed -n "s/^const SITELOG_VERSION = '\(.*\)';/\1/p" "$ROOT/app/bootstrap.php")"
COMMIT="$(git -C "$ROOT" rev-parse --short HEAD 2>/dev/null || echo unknown)"
sed -i "s#js/api.js?v=[^\"]*#js/api.js?v=$VERSION#" "$OUT/public/index.html"
sed -e "s/{{VERSION}}/$VERSION/" -e "s/{{COMMIT}}/$COMMIT/" -e "s/{{DATE}}/$(date +%Y-%m-%d)/" "$ROOT/tools/HOW-TO-UPLOAD.txt" > "$(dirname "$OUT")/HOW TO UPLOAD.txt"
echo "Built $OUT (version $VERSION, $COMMIT): $(find "$OUT" -type f | wc -l) files"
