#!/usr/bin/env bash
# Instala un sitio de prueba con el plugin (enlazado) y el menú configurado:
#   tienda   WooCommerce, los datos de demostración y casi todos los módulos encendidos
#   empresa  sin WooCommerce: servicios, proyectos, sedes y blog
# Uso: IMM_WP=/ruta/wp IMM_URL=http://localhost:8890 bash tests/ci/setup.sh [tienda|empresa]
# La carpeta ya tiene WordPress y wp-config.php (y WooCommerce en «tienda»); la base de datos existe y está vacía.
set -euo pipefail
repo="$(cd "$(dirname "$0")/../.." && pwd)"
site="${1:-tienda}"
wp() { command wp --path="$IMM_WP" --allow-root "$@"; }

mkdir -p "$IMM_WP/wp-content/mu-plugins"
cp "$repo/tests/ci/off.php" "$IMM_WP/wp-content/mu-plugins/imm-sin-menu.php"
[ "$site" = empresa ] && cp "$repo/tests/ci/company-types.php" "$IMM_WP/wp-content/mu-plugins/imm-empresa.php"
ln -sfn "$repo" "$IMM_WP/wp-content/plugins/imagina-menu"

wp core install --url="$IMM_URL" --title='Sitio de prueba' --admin_user=admin --admin_password=admin --admin_email=pruebas@example.com --skip-email
wp rewrite structure '/%postname%/' --quiet
if [ "$site" = tienda ]; then
	wp plugin activate woocommerce --quiet
	wp option update woocommerce_coming_soon no --quiet
	wp eval 'WC_Install::create_pages();'
fi
# Una de las primeras peticiones tras instalar WooCommerce termina sin hacer lo pedido: se insiste.
for _ in 1 2 3; do
	wp plugin activate imagina-menu || true
	wp plugin is-active imagina-menu && break
done
wp plugin is-active imagina-menu
if [ "$site" = tienda ]; then
	wp eval-file "$repo/tests/e2e/seed-demo.php"
	wp eval-file "$repo/tests/ci/profile.php"
else
	wp eval-file "$repo/tests/ci/company.php"
fi
wp rewrite flush --quiet
