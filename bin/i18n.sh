#!/usr/bin/env bash
# Regenerates the .pot, merges it into the .po files and compiles the .mo files.
# Needs WP-CLI: set WP_CLI to its command (default: wp).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WP="${WP_CLI:-wp}"
$WP i18n make-pot "$ROOT" "$ROOT/languages/rm-accessibility-toolkit.pot" --slug=rm-accessibility-toolkit --domain=rm-accessibility-toolkit \
	--exclude=vendor,node_modules,tests,bin,assets/dist,build,docs
$WP i18n update-po "$ROOT/languages/rm-accessibility-toolkit.pot" "$ROOT/languages/"
$WP i18n make-mo "$ROOT/languages/"
