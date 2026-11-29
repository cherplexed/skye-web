#!/usr/bin/env bash
# Run on your own computer, from the root of the repo, with the local stack up.
# Packs what the server needs and git does not carry: the database and the parts of wp-content that
# are not ours (licensed plugins, Bricks, uploads, translations). Output: deploy/out/.
set -euo pipefail

cd "$(dirname "$0")/.."
OUT=deploy/out
DC=(docker compose --env-file .env -f docker/docker-compose.yml)
mkdir -p "$OUT"

echo "→ Exporting the database"
"${DC[@]}" run --rm -T wpcli wp db export - --single-transaction --add-drop-table | gzip > "$OUT/skye.sql.gz"

echo "→ Packing wp-content (without skye-core and skye-child, which come from git)"
tar -czf "$OUT/wp-content.tar.gz" -C docker/data/wp \
  --exclude='wp-content/plugins/skye-core' \
  --exclude='wp-content/themes/skye-child' \
  --exclude='wp-content/cache' \
  --exclude='wp-content/upgrade' \
  wp-content

grep -E '^WP_HOME=' .env | cut -d= -f2- > "$OUT/old-url.txt"

ls -lh "$OUT"
echo
echo "Done. The address this copy was made from: $(cat "$OUT/old-url.txt")"
echo "Copy the three files to the server, for example:"
echo "  scp $OUT/skye.sql.gz $OUT/wp-content.tar.gz $OUT/old-url.txt USER@SERVER:~/skye-import/"
