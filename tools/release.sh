#!/usr/bin/env bash
# Builds the WordPress.org package: dist/<dev folder>.zip (e.g. dist/byebyebuilder.zip),
# with the plugin in a folder named after the WordPress.org slug inside it.
# Dev tooling only, never shipped.
#
#   tools/release.sh
#
# Steps: wizard build, .pot, copy without the .distignore entries, add the
# bundled Action Scheduler (the only runtime dependency), zip.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
SLUG="byebyebuilder-builder-to-blocks-migrator"
# The zip is named after the development folder, as the zip helper expects;
# the folder inside it is the slug, which is what WordPress installs.
ZIP="$(basename "$PLUGIN_DIR").zip"
DIST="$PLUGIN_DIR/dist"
STAGE="$DIST/$SLUG"

cd "$PLUGIN_DIR"

echo "== Build wizard"
npm run build --silent

echo "== Translation template"
mkdir -p languages
wp i18n make-pot . "languages/$SLUG.pot" \
	--slug="$SLUG" \
	--domain="$SLUG" \
	--exclude="build,node_modules,vendor,tests,tools,dist,.cache" \
	--skip-audit

echo "== Copy files"
rm -rf "$STAGE" "$DIST/$ZIP" "$DIST/$SLUG.zip"
mkdir -p "$STAGE"
rsync -a --exclude-from=.distignore ./ "$STAGE/"

echo "== Bundle Action Scheduler"
mkdir -p "$STAGE/vendor/woocommerce"
rsync -a --exclude=".git*" vendor/woocommerce/action-scheduler "$STAGE/vendor/woocommerce/"

echo "== Zip"
(cd "$DIST" && zip -rq "$ZIP" "$SLUG")
echo "Done: $DIST/$ZIP ($(du -h "$DIST/$ZIP" | cut -f1)), folder $SLUG/"
