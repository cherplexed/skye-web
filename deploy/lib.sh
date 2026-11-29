#!/usr/bin/env bash
# Shared by the server scripts: reads deploy/server.env and finds WP-CLI.
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="$REPO/deploy/server.env"
[ -f "$ENV_FILE" ] || { echo "Missing $ENV_FILE: copy deploy/server.env.example and fill it in."; exit 1; }
set -a
# shellcheck disable=SC1090
. "$ENV_FILE"
set +a

for v in SITE_URL DOCROOT DB_NAME DB_USER DB_PASSWORD; do
  [ -n "${!v:-}" ] || { echo "$v is empty in deploy/server.env"; exit 1; }
done
SITE_URL="${SITE_URL%/}"

if command -v wp >/dev/null 2>&1; then
  WP=(wp --path="$DOCROOT")
elif [ -f "$REPO/deploy/wp-cli.phar" ]; then
  WP=(php "$REPO/deploy/wp-cli.phar" --path="$DOCROOT")
else
  echo "WP-CLI is not installed. Install it (https://wp-cli.org/#installing) or put wp-cli.phar in deploy/."
  exit 1
fi

# Our plugin and theme are copied from the repo into WordPress, so Apache needs no symlinks.
sync_code() {
  mkdir -p "$DOCROOT/wp-content/plugins" "$DOCROOT/wp-content/themes"
  local pair src dst
  for pair in plugins/skye-core themes/skye-child; do
    src="$REPO/wp-content/$pair"
    dst="$DOCROOT/wp-content/$pair"
    if command -v rsync >/dev/null 2>&1; then
      rsync -a --delete "$src/" "$dst/"
    else
      rm -rf "$dst"
      cp -a "$src" "$dst"
    fi
  done
}
