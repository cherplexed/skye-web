#!/usr/bin/env bash
# Run on the server to bring the site up to date with main: code only, the content stays.
# Usage: bash deploy/update.sh [--seed]   (--seed reloads the pilot content in the three languages)
set -euo pipefail
. "$(dirname "$0")/lib.sh"

git -C "$REPO" fetch --depth=1 origin main
git -C "$REPO" reset --hard origin/main
sync_code
"${WP[@]}" skye terms
if [ -n "${SITE_TITLE:-}" ]; then "${WP[@]}" option update blogname "$SITE_TITLE" >/dev/null; fi
"${WP[@]}" skye templates import
if [ "${1:-}" = "--seed" ]; then
  "${WP[@]}" skye seed all
  for lang in es it; do "${WP[@]}" skye seed all --lang="$lang" || echo "   (no $lang in WPML: skipped)"; done
fi
"${WP[@]}" rewrite flush >/dev/null
"${WP[@]}" transient delete --all >/dev/null
"${WP[@]}" cache flush >/dev/null 2>&1 || true
echo "Updated to $(git -C "$REPO" rev-parse --short HEAD): $SITE_URL"
