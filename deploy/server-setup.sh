#!/usr/bin/env bash
# Run ONCE on the server, from the clone of the repo, after filling in deploy/server.env.
# Installs WordPress in DOCROOT, imports the database and wp-content exported from a local stack,
# and rewrites the old address to the new one everywhere. Safe to stop and run again.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

php -r 'exit(version_compare(PHP_VERSION, "8.2", ">=") ? 0 : 1);' || { echo "PHP 8.2 or newer is needed; this is $(php -r 'echo PHP_VERSION;')."; exit 1; }
for f in skye.sql.gz wp-content.tar.gz old-url.txt; do
  [ -f "$IMPORT_DIR/$f" ] || { echo "Missing $IMPORT_DIR/$f (made by deploy/export-local.sh)."; exit 1; }
done
OLD_URL="$(tr -d '[:space:]' < "$IMPORT_DIR/old-url.txt")"

# Other sites live on this server. This script only ever writes in DOCROOT and in one database, and it
# refuses to touch either if something that it did not put there is already in them.
MARK="$DOCROOT/.skye-web"
if [ -d "$DOCROOT" ] && [ -n "$(ls -A "$DOCROOT" 2>/dev/null)" ] && [ ! -f "$MARK" ]; then
  echo "STOP: $DOCROOT is not empty and was not created by this script. It may be another site."
  echo "Choose an empty folder in deploy/server.env, or empty this one yourself if you are sure."
  exit 1
fi
mkdir -p "$DOCROOT"
[ -f "$MARK" ] || echo "created" > "$MARK"

if [ ! -f "$DOCROOT/wp-load.php" ]; then
  echo "→ Downloading WordPress"
  "${WP[@]}" core download --version=6.7 --skip-content
fi

echo "→ Writing wp-config.php"
"${WP[@]}" config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASSWORD" --dbhost="${DB_HOST:-localhost}" --force --skip-check --extra-php <<PHP
define( 'WP_ENVIRONMENT_TYPE', '${WP_ENV:-development}' );
define( 'WP_HOME', '${SITE_URL}' );
define( 'WP_SITEURL', '${SITE_URL}' );
define( 'DISALLOW_FILE_EDIT', true );
// Behind a proxy or a load balancer that ends HTTPS.
if ( isset( \$_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === \$_SERVER['HTTP_X_FORWARDED_PROTO'] ) { \$_SERVER['HTTPS'] = 'on'; }
define( 'SKYE_BOKUN_ACCESS_KEY', '${BOKUN_ACCESS_KEY:-}' );
define( 'SKYE_BOKUN_SECRET_KEY', '${BOKUN_SECRET_KEY:-}' );
define( 'SKYE_BOKUN_VENDOR_ID', '${BOKUN_VENDOR_ID:-}' );
define( 'SKYE_BOKUN_BASE_URL', '${BOKUN_BASE_URL:-}' );
define( 'SKYE_REVOLUT_ENV', '${REVOLUT_ENV:-sandbox}' );
define( 'SKYE_REVOLUT_PUBLIC_KEY', '${REVOLUT_PUBLIC_KEY:-}' );
define( 'SKYE_REVOLUT_SECRET_KEY', '${REVOLUT_SECRET_KEY:-}' );
define( 'SKYE_ANTHROPIC_API_KEY', '${ANTHROPIC_API_KEY:-}' );
define( 'SKYE_BOT_MODEL', '${BOT_MODEL:-}' );
define( 'SKYE_BOT_DAILY_LIMIT', '${BOT_DAILY_LIMIT:-}' );
if ( '${WPML_SITE_KEY:-}' ) { define( 'OTGS_INSTALLER_SITE_KEY_WPML', '${WPML_SITE_KEY:-}' ); }
PHP
chmod 640 "$DOCROOT/wp-config.php"

echo "→ Unpacking wp-content (plugins with licence, Bricks, uploads)"
tar -xzf "$IMPORT_DIR/wp-content.tar.gz" -C "$DOCROOT"
echo "→ Copying skye-core and skye-child from the repo"
sync_code

echo "→ Importing the database"
"${WP[@]}" db check >/dev/null 2>&1 || { echo "Cannot connect to MySQL with the data in deploy/server.env."; exit 1; }
tables="$("${WP[@]}" db query 'SHOW TABLES' --skip-column-names 2>/dev/null | grep -c . || true)"
if [ "${tables:-0}" -gt 0 ] && ! grep -q imported "$MARK"; then
  echo "STOP: the database $DB_NAME already has $tables tables and this script did not put them there."
  echo "It may belong to another site. Use an empty database in deploy/server.env."
  exit 1
fi
gunzip -c "$IMPORT_DIR/skye.sql.gz" | "${WP[@]}" db import -
echo "imported" >> "$MARK"

if [ "$OLD_URL" != "$SITE_URL" ]; then
  echo "→ Replacing $OLD_URL with $SITE_URL"
  "${WP[@]}" search-replace "$OLD_URL" "$SITE_URL" --all-tables --precise --skip-columns=guid --report-changed-only
  # The same address as it appears inside JSON (Bricks stores its templates that way).
  "${WP[@]}" search-replace "${OLD_URL//\//\\/}" "${SITE_URL//\//\\/}" --all-tables --precise --skip-columns=guid --report-changed-only
fi

if [ "${WP_ENV:-development}" != "production" ]; then
  "${WP[@]}" option update blog_public 0 >/dev/null
fi
# WP-CLI only writes .htaccess when it is told Apache has mod_rewrite, so it is written here.
if [ ! -f "$DOCROOT/.htaccess" ]; then
  cat > "$DOCROOT/.htaccess" <<'HT'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
HT
fi
"${WP[@]}" rewrite flush >/dev/null
"${WP[@]}" cache flush >/dev/null 2>&1 || true
"${WP[@]}" transient delete --all >/dev/null

echo
echo "Done: $SITE_URL"
echo "Still to do by hand, once: the Apache site and its certificate, and the owner of the files (see deploy/README.md)."
"${WP[@]}" skye bot doctor 2>/dev/null | head -3 || true
