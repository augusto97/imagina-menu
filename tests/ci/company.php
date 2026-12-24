<?php
/**
 * Sitio de empresa sin WooCommerce para las pruebas en CI: servicios con hijos y foto, proyectos por
 * sector, sedes, páginas y blog, con el menú configurado como lo haría la empresa.
 * Uso: wp eval-file tests/ci/company.php, con company-types.php en mu-plugins.
 *
 * @package ImaginaMenu
 */

use ImaginaMenu\Core\Plugin;
use ImaginaMenu\Integrations\Environment;
use ImaginaMenu\Repository\MenuRepository;
use ImaginaMenu\Repository\ProfileRepository;

defined( 'ABSPATH' ) || exit;
require_once ABSPATH . 'wp-admin/includes/image.php';

$photo = static function ( string $title, int $hue ): int {
	$im = imagecreatetruecolor( 1200, 800 );
	imagefill( $im, 0, 0, (int) imagecolorallocate( $im, ( 40 + 45 * $hue ) % 220, 90, max( 60, 200 - 25 * $hue ) ) );
	imagefilledellipse( $im, 600, 400, 700, 500, (int) imagecolorallocatealpha( $im, 255, 255, 255, 80 ) );
	$file = wp_upload_dir()['path'] . '/' . sanitize_title( $title ) . '.jpg';
	imagejpeg( $im, $file, 82 );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => $title ), $file );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	return $id;
};
$n   = 0;
$add = static function ( string $type, string $title, int $parent = 0, bool $image = false ) use ( $photo, &$n ): int {
	$text = "<!-- wp:paragraph --><p>Contenido de $title para probar el menú en una página larga, con texto suficiente para desplazarse.</p><!-- /wp:paragraph -->";
	$id   = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_parent' => $parent, 'menu_order' => $n++, 'post_content' => str_repeat( $text, 14 ) ) );
	if ( $image ) {
		set_post_thumbnail( $id, $photo( $title, $n ) );
	}
	return $id;
};

$home = $add( 'page', 'Inicio' );
$blog = $add( 'page', 'Blog' );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $home );
update_option( 'page_for_posts', $blog );
$about   = $add( 'page', 'Nosotros' );
$team    = $add( 'page', 'Equipo', $about );
$jobs    = $add( 'page', 'Trabaja con nosotros', $about );
$contact = $add( 'page', 'Contacto' );
foreach ( array( 'Consultoría' => array( 'Estrategia', 'Finanzas', 'Procesos' ), 'Tecnología' => array( 'Desarrollo web', 'Nube', 'Ciberseguridad' ), 'Legal' => array( 'Contratos', 'Laboral' ), 'Marketing' => array(), 'Capacitación' => array() ) as $title => $children ) {
	$parent = $add( 'servicio', $title, 0, true );
	foreach ( $children as $child ) {
		$add( 'servicio', $child, $parent, true );
	}
}
foreach ( array( 'Edificio Central', 'Clínica del Norte', 'Portal Rural', 'Museo Digital' ) as $i => $title ) {
	wp_set_object_terms( $add( 'proyecto', $title, 0, true ), $i % 2 ? 'Salud' : 'Construcción', 'sector' );
}
foreach ( array( 'Manizales', 'Bogotá', 'Medellín' ) as $title ) {
	$add( 'sede', $title );
}
$categories = array( wp_create_category( 'Noticias' ), wp_create_category( 'Guías' ) );
for ( $i = 1; $i <= 6; $i++ ) {
	wp_set_post_categories( $add( 'post', "Artículo $i", 0, true ), array( $categories[ $i % 2 ] ) );
}

$menus    = new MenuRepository();
$profiles = new ProfileRepository();
$profile  = $profiles->all()[0];
$menu     = $menus->get( (int) $profile['drawer']['menu_id'] );
$link     = static fn( string $id, string $label, string $icon, string $url, array $children = array() ): array => array( 'id' => $id, 'type' => 'link', 'label' => $label, 'icon' => $icon, 'url' => $url, 'children' => $children );
$source   = static fn( string $id, array $source ): array => array( array( 'id' => $id, 'type' => 'source', 'source' => $source + array( 'limit' => 20 ) ) );

$menu['items'] = array(
	$link( 'servicios', 'Servicios', 'briefcase', '', $source( 'fserv', array( 'kind' => 'posts', 'post_type' => 'servicio', 'depth' => 2 ) ) ),
	$link( 'proyectos', 'Proyectos', 'building-2', '/proyectos/', $source( 'fproy', array( 'kind' => 'taxonomy', 'taxonomy' => 'sector', 'depth' => 1 ) ) ),
	$link( 'sedes', 'Sedes', 'map-pin', '', $source( 'fsede', array( 'kind' => 'posts', 'post_type' => 'sede', 'depth' => 1 ) ) ),
	$link( 'nosotros', 'Nosotros', 'users', (string) get_permalink( $about ), array( $link( 'equipo', 'Equipo', '', (string) get_permalink( $team ) ), $link( 'vacantes', 'Trabaja con nosotros', '', (string) get_permalink( $jobs ) ) ) ),
	$link( 'blog', 'Blog', 'newspaper', (string) get_permalink( $blog ) ),
	$link( 'contacto', 'Contacto', 'mail', (string) get_permalink( $contact ) ),
);
$menus->save_draft( (int) $menu['id'], $menu );
$menus->publish( (int) $menu['id'] );

$phone   = '+576011234567';
$mobile  = '+573001112233';
$on      = array( 'enabled' => true );
$replace = array(
	'drawer'     => array(
		'submenu_mode' => 'grid',
		'whatsapp'     => $on + array( 'number' => $mobile ),
		'call'         => $on + array( 'number' => $phone ),
		'cta'          => $on + array( 'label' => 'Agenda una cita', 'url' => '/contacto/' ),
	),
	'app_bar'    => $on + array(
		'hide_header' => implode( ', ', Environment::info()['theme']['header'] ),
		'actions'     => array( array( 'id' => 'a1', 'action' => 'link', 'style' => 'button', 'label' => 'Cotizar', 'url' => '/contacto/' ) ),
	),
	'bottom_bar' => $on + array(
		'items' => array(
			array( 'id' => 'b1', 'action' => 'link', 'label' => 'Inicio', 'icon' => 'house', 'url' => '/' ),
			array( 'id' => 'b2', 'action' => 'submenu', 'label' => 'Servicios', 'icon' => 'briefcase', 'target' => 'servicios' ),
			array( 'id' => 'b3', 'action' => 'phone', 'label' => 'Llamar', 'icon' => 'phone', 'url' => $phone ),
			array( 'id' => 'b4', 'action' => 'whatsapp', 'label' => 'WhatsApp', 'icon' => 'si-whatsapp', 'url' => $mobile ),
			array( 'id' => 'b5', 'action' => 'drawer', 'label' => 'Menú', 'icon' => 'menu' ),
		),
	),
	'desktop'    => $on + array( 'bar' => $on + array( 'style' => 'header', 'label' => 'Menú' ) ),
);
foreach ( $replace as $part => $values ) {
	foreach ( $values as $key => $value ) {
		$profile[ $part ][ $key ] = is_array( $value ) && ! array_is_list( $value ) ? array_merge( $profile[ $part ][ $key ], $value ) : $value;
	}
}
$profiles->save_draft( (int) $profile['id'], $profile );
$profiles->publish( (int) $profile['id'] );
$state = Plugin::compiler()->publish();
foreach ( $state['warnings'] ?? array() as $warning ) {
	echo 'Aviso: ' . ( is_string( $warning ) ? $warning : wp_json_encode( $warning ) ) . "\n";
}
if ( empty( $state['ok'] ) ) {
	echo "No se pudo publicar.\n";
	exit( 1 );
}
