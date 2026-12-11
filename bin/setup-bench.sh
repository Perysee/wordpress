#!/usr/bin/env bash
# Installs WordPress, WooCommerce (cash on delivery) and a product in the test shop of compose.yaml.
# ADMIN_PASSWORD sets the password of the admin account (random otherwise).
# PERYSEE_URL and PERYSEE_SITE connect the plugin to an instance.
set -euo pipefail
wp() { php -d memory_limit=512M /usr/local/bin/wp "$@"; }
cd /var/www/html
# The database container may still be starting.
for _ in $(seq 30); do wp db query 'SELECT 1' >/dev/null 2>&1 && break; sleep 2; done
if ! wp core is-installed 2>/dev/null; then
    wp core install --url=http://localhost:8081 --title="Perysee test shop" --admin_user=admin --admin_password="${ADMIN_PASSWORD:-$(head -c 18 /dev/urandom | base64 | tr -d '/+=')}" --admin_email=admin@example.com --skip-email
fi
wp core update --quiet
wp core update-db --quiet
wp rewrite structure '/%postname%/' --hard
wp plugin install woocommerce --activate
wp plugin activate perysee
wp option update woocommerce_currency EUR
wp option update woocommerce_coming_soon no
wp wc --user=admin tool run install_pages >/dev/null
wp option update woocommerce_cod_settings '{"enabled":"yes","title":"Cash on delivery"}' --format=json
if [ "$(wp post list --post_type=product --format=count)" = "0" ]; then
    wp wc product create --user=admin --name="Formation SEO" --regular_price=290 --status=publish >/dev/null
    wp wc product create --user=admin --name="Mug" --regular_price=19.90 --status=publish >/dev/null
fi
if [ -n "${PERYSEE_URL:-}" ] && [ -n "${PERYSEE_SITE:-}" ]; then
    wp option update perysee_settings "{\"instance_url\":\"${PERYSEE_URL}\",\"site_id\":\"${PERYSEE_SITE}\",\"excluded_roles\":[\"administrator\"],\"sales\":true,\"add_to_cart\":true,\"begin_checkout\":true}" --format=json
    wp eval 'echo Perysee_Connection::refresh(), "\n";'
fi
