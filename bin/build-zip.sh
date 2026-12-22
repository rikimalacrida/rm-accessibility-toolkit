#!/usr/bin/env bash
# Builds the release zip: production dependencies, minified visitor assets, files not in .distignore.
# Usage: bin/build-zip.sh [output-dir]   (default: build/)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/build}"
SLUG="rm-accessibility-toolkit"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

mkdir -p "$OUT" "$STAGE/$SLUG"
OUT="$(cd "$OUT" && pwd)" # Absolute: zip runs from the staging folder.

# Copy every file except those in .distignore (and the dev vendor folder, rebuilt below).
EXCLUDES=(--exclude=vendor)
while IFS= read -r line; do
	[[ -z "$line" || "$line" == \#* ]] && continue
	EXCLUDES+=("--exclude=$line")
done < "$ROOT/.distignore"
tar -C "$ROOT" "${EXCLUDES[@]}" -cf - . | tar -C "$STAGE/$SLUG" -xf -

# Production dependencies only.
cp "$ROOT/composer.json" "$ROOT/composer.lock" "$STAGE/$SLUG/"
composer install --working-dir="$STAGE/$SLUG" --no-dev --optimize-autoloader --no-plugins --no-interaction --quiet
rm -f "$STAGE/$SLUG/composer.json" "$STAGE/$SLUG/composer.lock"

# Minified visitor assets (the plugin loads assets/dist/ when present).
mkdir -p "$STAGE/$SLUG/assets/dist"
for f in js/a11y.js js/fixes.js css/a11y.css; do
	"$ROOT/node_modules/.bin/esbuild" "$ROOT/assets/$f" --minify --outfile="$STAGE/$SLUG/assets/dist/$(basename "$f")" --log-level=warning
done

rm -f "$OUT/$SLUG.zip"
(cd "$STAGE" && zip -qr -X "$OUT/$SLUG.zip" "$SLUG")
echo "$OUT/$SLUG.zip"
