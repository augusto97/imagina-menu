#!/usr/bin/env bash
# Instala un WordPress de prueba con WooCommerce, el plugin (enlazado), los datos de demostración y
# casi todos los módulos encendidos. Uso: IMM_WP=/ruta/wp IMM_URL=http://localhost:8890 bash tests/ci/setup.sh
# La carpeta ya tiene WordPress, wp-config.php y WooCommerce; la base de datos existe y está vacía.
set -euo pipefail
repo="$(cd "$(dirname "$0")/../.." && pwd)"
wp() { command wp --path="$IMM_WP" --allow-root "$@"; }

wp core install --url="$IMM_URL" --title='Tienda Demo' --admin_user=admin --admin_password=admin --admin_email=pruebas@example.com --skip-email
wp rewrite structure '/%postname%/' --quiet
wp plugin activate woocommerce --quiet
wp option update woocommerce_coming_soon no --quiet
wp eval 'WC_Install::create_pages();'
ln -sfn "$repo" "$IMM_WP/wp-content/plugins/imagina-menu"
# Una de las primeras peticiones tras instalar WooCommerce termina sin hacer lo pedido: se insiste.
for _ in 1 2 3; do
	wp plugin activate imagina-menu || true
	wp plugin is-active imagina-menu && break
done
wp plugin is-active imagina-menu
mkdir -p "$IMM_WP/wp-content/mu-plugins"
cp "$repo/tests/ci/off.php" "$IMM_WP/wp-content/mu-plugins/imm-sin-menu.php"
wp eval-file "$repo/tests/e2e/seed-demo.php"
wp eval-file "$repo/tests/ci/profile.php"
wp rewrite flush --quiet
