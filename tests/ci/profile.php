<?php
/**
 * Perfil de las pruebas en CI: un sitio con casi todo encendido, para medir el caso pesado.
 * Uso: wp eval-file tests/ci/profile.php (después de tests/e2e/seed-demo.php).
 *
 * @package ImaginaMenu
 */

use ImaginaMenu\Core\Plugin;
use ImaginaMenu\Integrations\CatalogPage;
use ImaginaMenu\Integrations\Environment;
use ImaginaMenu\Repository\ProfileRepository;

defined( 'ABSPATH' ) || exit;

$repo    = new ProfileRepository();
$profile = $repo->all()[0];
$theme   = Environment::info()['theme'];
$on      = static function ( string $part, array $more = array() ) use ( &$profile ): void {
	$profile[ $part ] = array_merge( $profile[ $part ], array( 'enabled' => true ), $more );
};

$profile['trigger']['mode']     = 'theme_selector';
$profile['trigger']['selector'] = implode( ', ', $theme['selectors'] );
$on( 'app_bar', array( 'hide_header' => implode( ', ', $theme['header'] ) ) );
$moda  = get_term_by( 'name', 'Moda', 'product_cat' );
$items = array_slice( $profile['bottom_bar']['items'], 0, 5 );
if ( $moda ) {
	$items[] = array( 'action' => 'submenu', 'label' => 'Moda', 'icon' => 'shirt', 'target' => 't_' . $moda->term_id );
}
$on( 'bottom_bar', array( 'items' => $items ) );
$profile['cart']['mini'] = true;
$on( 'product' );
$on( 'listing' );
$on( 'catalog', array( 'search' => true ) );
$on( 'desktop', array( 'layout' => 'cascade', 'floating' => true, 'bar' => array_merge( $profile['desktop']['bar'], array( 'enabled' => true, 'style' => 'header' ) ) ) );
$on( 'announce', array( 'items' => array( array( 'id' => 'ci1', 'text' => 'Envío gratis desde $150.000' ) ) ) );

CatalogPage::ensure(); // La página /categorias/.

$repo->save_draft( (int) $profile['id'], $profile );
$repo->publish( (int) $profile['id'] );
$state = Plugin::compiler()->publish();
foreach ( $state['warnings'] ?? array() as $warning ) {
	echo 'Aviso: ' . ( is_string( $warning ) ? $warning : wp_json_encode( $warning ) ) . "\n";
}
if ( empty( $state['ok'] ) ) {
	echo "No se pudo publicar.\n";
	exit( 1 );
}
