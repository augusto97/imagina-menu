<?php
/**
 * Regresiones de la auditoría de la 0.14.1 que necesitan un WordPress de verdad (base de datos, kses,
 * WP-Cron). Crea lo que usa y lo borra al terminar: no cambia el menú del sitio.
 *
 * Uso: wp eval-file tests/ci/security.php
 */

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Analytics\Stats;
use ImaginaMenu\Compiler\Compiler;
use ImaginaMenu\Compiler\Storage;
use ImaginaMenu\Core\ContentGuard;
use ImaginaMenu\Core\Invalidator;
use ImaginaMenu\Core\Lock;
use ImaginaMenu\Core\Plugin;
use ImaginaMenu\Integrations\CachePurge;
use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Repository\MenuRepository;
use ImaginaMenu\Repository\ProfileRepository;
use ImaginaMenu\Sources\SourceResolver;

$fail  = 0;
$check = static function ( bool $ok, string $what, mixed $got = null ) use ( &$fail ): void {
	WP_CLI::log( ( $ok ? '✔ ' : '✘ ' ) . $what . ( $ok || null === $got ? '' : ' → ' . wp_json_encode( $got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
	$fail += $ok ? 0 : 1;
};
$page  = static fn( string $title, string $status = 'publish', array $more = array() ): int => (int) wp_insert_post( array( 'post_type' => 'page', 'post_title' => $title, 'post_status' => $status ) + $more );
$trash = array();

// ── Lo que dejó de ser público no sale en el menú ───────────────────────────────────────────────

$public  = $page( 'Imm pública' );
$draft   = $page( 'Imm borrador' );
$locked  = $page( 'Imm con clave', 'publish', array( 'post_password' => 'x' ) );
$trash   = array( $public, $draft, $locked );
$address = (string) get_permalink( $draft );
wp_update_post( array( 'ID' => $draft, 'post_status' => 'draft' ) );
$link = static fn( string $id, string $label, int $post, string $url, array $children = array() ): array => array(
	'id'       => $id,
	'type'     => 'link',
	'label'    => $label,
	'url'      => $url,
	'object'   => array( 'kind' => 'post', 'type' => 'page', 'id' => $post ),
	'children' => $children,
);
$items = Normalizer::menu(
	array(
		'items' => array(
			$link( 'a', 'Pública', $public, 'https://otro.test/' ),
			$link( 'b', 'Borrador', $draft, $address ),
			$link( 'c', 'Borrada', 99999999, 'https://otro.test/vieja/' ),
			$link( 'd', 'Clave', $locked, '' ),
			$link( 'e', 'Con submenú', $draft, $address, array( $link( 'f', 'Dentro', $public, '' ) ) ),
		),
	)
)['items'];
$out   = ( new SourceResolver() )->resolve( $items );
$check( array( 'Pública', 'Clave', 'Con submenú' ) === array_column( $out, 'label' ), 'Un enlace a algo borrado o en borrador no se muestra', array_column( $out, 'label' ) );
$check( '' === ( $out[2]['url'] ?? null ) && 1 === count( $out[2]['children'] ?? array() ), 'Con submenú: queda sin enlace y con lo de adentro', $out[2] ?? null );

$menu = (int) wp_create_nav_menu( 'Imm seguridad ' . wp_generate_password( 6, false ) );
$add  = static fn( int $post, int $parent = 0 ): int => (int) wp_update_nav_menu_item( $menu, 0, array( 'menu-item-object-id' => $post, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-parent-id' => $parent ) );
$top  = $add( $draft );
$add( $public, $top );
$out = ( new SourceResolver() )->resolve( Normalizer::menu( array( 'items' => array( array( 'id' => 'm', 'type' => 'source', 'label' => 'WP', 'source' => array( 'kind' => 'wp_menu', 'menu_id' => $menu, 'depth' => 3 ) ) ) ) )['items'] );
$check( array( 'Imm pública' ) === array_column( $out, 'label' ), 'Menú de WordPress: la página en borrador no sale y lo de adentro sube un nivel', $out );
wp_delete_nav_menu( $menu );

if ( function_exists( 'wc_get_product_visibility_term_ids' ) ) {
	$product = new WC_Product_Simple();
	$product->set_name( 'Imm oculto' );
	$product->set_regular_price( '10' );
	$product->set_catalog_visibility( 'hidden' );
	$pid   = $product->save();
	$names = static fn(): array => array_column( ( new SourceResolver() )->resolve( Normalizer::menu( array( 'items' => array( array( 'id' => 'p', 'type' => 'source', 'label' => 'P', 'source' => array( 'kind' => 'posts', 'post_type' => 'product', 'limit' => 50, 'orderby' => 'date' ) ) ) ) )['items'] ), 'label' );
	$check( ! in_array( 'Imm oculto', $names(), true ), 'Un producto oculto del catálogo no sale en el menú', $names() );
	// Mostrarlo recompila; agotarse (que se guarda en el mismo sitio) no.
	$refs  = get_option( Compiler::REFS_OPTION, array() );
	$dirty = get_option( Compiler::DIRTY_OPTION );
	update_option( Compiler::REFS_OPTION, array( 'post_types' => array( 'product' ) ) + (array) $refs, false );
	$ids = wc_get_product_visibility_term_ids();
	delete_option( Compiler::DIRTY_OPTION );
	Invalidator::post_terms( $pid, array(), array( $ids['exclude-from-catalog'], $ids['outofstock'] ), 'product_visibility', false, array( $ids['exclude-from-catalog'] ) );
	$check( ! Compiler::is_dirty(), 'Agotarse no recompila el menú' );
	Invalidator::post_terms( $pid, array(), array(), 'product_visibility', false, array( $ids['exclude-from-catalog'] ) );
	$check( Compiler::is_dirty(), 'Volver al catálogo sí' );
	update_option( Compiler::REFS_OPTION, $refs, false );
	false === $dirty ? delete_option( Compiler::DIRTY_OPTION ) : update_option( Compiler::DIRTY_OPTION, $dirty );
	$product->delete( true );

	// Una dirección con cientos de valores de filtro.
	global $wpdb;
	$names = new ReflectionMethod( ImaginaMenu\Frontend\Listing::class, 'filter_names' );
	$names->setAccessible( true );
	$attributes = wc_get_attribute_taxonomies();
	$attribute  = $attributes ? (string) reset( $attributes )->attribute_name : 'color';
	$before     = $wpdb->num_queries;
	$names->invoke( null, $attribute, array_map( static fn( $i ) => 'x' . $i, range( 1, 12 ) ) );
	$check( $wpdb->num_queries - $before <= 3, 'Los nombres de los filtros activos salen de una consulta', $wpdb->num_queries - $before );
}

// ── Se compila como lo ve un visitante ──────────────────────────────────────────────────────────

$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
wp_set_current_user( $admin );
$seen = null;
$spy  = static function ( $config ) use ( &$seen ) {
	$seen = get_current_user_id();
	return $config;
};
add_filter( 'imm/compile/config', $spy );
$draft_config = Plugin::compiler()->build( true );
$check( 0 === $seen && get_current_user_id() === $admin, 'El menú se arma sin sesión y la sesión sigue igual después', array( $seen, get_current_user_id() ) );
remove_filter( 'imm/compile/config', $spy );
$bomb = static function () {
	throw new RuntimeException( 'fallo de otro plugin' );
};
add_filter( 'imm/compile/config', $bomb );
$before = get_option( Compiler::STATE_OPTION );
$file   = Storage::config_file();
$state  = Plugin::compiler()->publish();
$check( false === $state['ok'] && str_contains( (string) $state['error'], 'fallo de otro plugin' ) && $file === Storage::config_file() && is_file( $file ), 'Si otro plugin falla al compilar, el sitio sigue con el menú anterior', $state );
$check( get_current_user_id() === $admin, 'Y la sesión no se pierde' );
remove_filter( 'imm/compile/config', $bomb );
update_option( Compiler::STATE_OPTION, $before, false );

// ── Vaciar la caché: con tope si nadie pulsó «Publicar» ─────────────────────────────────────────

$log    = get_option( 'imm_purges' );
$purges = 0;
$count  = static function () use ( &$purges ) {
	++$purges;
};
add_action( 'imm/purge_all', $count );
delete_option( 'imm_purges' );
wp_clear_scheduled_hook( CachePurge::HOOK );
for ( $i = 0; $i < 9; $i++ ) {
	CachePurge::automatic();
}
$check( 4 === $purges && wp_next_scheduled( CachePurge::HOOK ) > time(), 'Nueve cambios seguidos: cuatro vaciados y uno en espera', $purges );
CachePurge::purge_all();
$check( 5 === $purges && ! wp_next_scheduled( CachePurge::HOOK ), '«Publicar» vacía siempre y quita el que esperaba' );
remove_action( 'imm/purge_all', $count );
false === $log ? delete_option( 'imm_purges' ) : update_option( 'imm_purges', $log, false );

// ── Analítica: los topes son del día ────────────────────────────────────────────────────────────

global $wpdb;
$days = get_option( Stats::DAY_OPTION );
$who  = array( 'visitor' => 'aaaaaaaaaaaa', 'ip' => 'bbbbbbbbbbbb' );
for ( $round = 0; $round < 4; $round++ ) {
	for ( $i = 0; $i < 30; $i++ ) {
		Stats::record( 999999, 'click', 't_' . $i . '-2', $who );
	}
	for ( $i = 0; $i < 30; $i++ ) {
		Stats::record( 999999, Stats::TERM, '1', array( 'visitor' => 'cccccccc' . $round, 'ip' => 'dddddddddddd' ), 'immprueba ' . $round . ' ' . $i );
	}
	Stats::flush();
}
$clicks = (int) $wpdb->get_var( 'SELECT SUM(count) FROM ' . Stats::table() . ' WHERE profile_id = 999999' );
$terms  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Stats::terms_table() . " WHERE term LIKE 'immprueba%'" );
$check( 60 === $clicks, 'Una persona cuenta 60 eventos al día, no 60 cada cinco minutos', $clicks );
$check( 60 === $terms, 'Desde una misma conexión, 60 búsquedas al día', $terms );
$wpdb->query( 'DELETE FROM ' . Stats::table() . ' WHERE profile_id = 999999' );
$wpdb->query( 'DELETE FROM ' . Stats::terms_table() . " WHERE term LIKE 'immprueba%'" );
false === $days ? delete_option( Stats::DAY_OPTION ) : update_option( Stats::DAY_OPTION, $days, false );

// ── El contenido de un autor no imita el menú ───────────────────────────────────────────────────

$author = (int) wp_insert_user( array( 'user_login' => 'imm-autor-' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
wp_set_current_user( $author );
$html = '<p>Ruta C:\datos y "comillas"</p><div id="imm-drawer" class="x" data-imm-cfg="{}" data-otro="1">x</div><p id="mi-parte" data-imm-open="c_12">Categorías</p>';
$post = (int) wp_insert_post( wp_slash( array( 'post_title' => 'Imm autor', 'post_content' => $html, 'post_status' => 'publish' ) ) );
$got  = (string) get_post_field( 'post_content', $post, 'raw' );
$check( ! str_contains( $got, 'imm-drawer' ) && ! str_contains( $got, 'data-imm-cfg' ), 'Los identificadores del menú se quitan del contenido de un autor', $got );
$check( str_contains( $got, 'C:\datos y "comillas"' ) && str_contains( $got, 'id="mi-parte"' ) && str_contains( $got, 'data-imm-open="c_12"' ) && str_contains( $got, 'data-otro="1"' ), 'Y lo demás queda como lo escribió', $got );
$as = (int) wp_insert_post( array( 'post_title' => 'Imm perfil', 'post_type' => ProfileRepository::POST_TYPE, 'post_status' => 'publish' ) );
wp_update_post( array( 'ID' => $post, 'post_type' => MenuRepository::POST_TYPE ) );
clean_post_cache( $post );
$check( 0 === $as && 'post' === get_post_type( $post ), 'Ni crea un perfil ni convierte su entrada en un menú', array( $as, get_post_type( $post ) ) );
wp_set_current_user( $admin );
$check( ! str_contains( ContentGuard::clean( '<i DATA-imm-Cfg="1">x</i>' ), 'mm-' ), 'También escritos con mayúsculas' );
$trash[] = $post;

// ── Texto libre con la limpieza real de WordPress ───────────────────────────────────────────────

$rich = Normalizer::rich( str_repeat( "<!--\n<a>-->", 300 ) . str_repeat( 'a', 1400 ) . "<a title='" . str_repeat( 'b', 900 ) . "'>x</a><script>alert(1)</script>" );
$open = new WP_HTML_Tag_Processor( $rich . '<p id="fin">' );
$last = '';
while ( $open->next_tag() ) {
	$last = (string) $open->get_attribute( 'id' );
}
$check( 'fin' === $last && ! str_contains( $rich, '<script' ), 'El texto libre no deja nada abierto que se trague lo que sigue', substr( $rich, -80 ) );
$check( Normalizer::rich( $rich ) === $rich, 'Y guardarlo otra vez no lo cambia' );

// ── Buscador: la foto es de una entrada, no de una categoría con el mismo número ────────────────

$fields = array_column( array( $GLOBALS['wp_rest_additional_fields']['search-result']['imm_img'] ?? array() ), 'get_callback' );
if ( ! $fields ) {
	$_GET['imm'] = '1';
	rest_get_server();
	ImaginaMenu\Rest\LiveSearch::register();
	$fields = array_column( array( $GLOBALS['wp_rest_additional_fields']['search-result']['imm_img'] ?? array() ), 'get_callback' );
	unset( $_GET['imm'] );
}
$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
$request->set_param( 'type', 'term' );
$check( isset( $fields[0] ) && '' === $fields[0]( array( 'id' => $public ), 'imm_img', $request ), 'Al buscar categorías no se busca la foto de una entrada' );

// ── Cerrojo: nadie suelta el de otro ────────────────────────────────────────────────────────────

Lock::acquire( 'imm_prueba_lock', 30, 0 );
$check( ! Lock::acquire( 'imm_prueba_lock', 30, 0 ), 'Un cerrojo a la vez' );
$wpdb->update( $wpdb->options, array( 'option_value' => time() . '.otro' ), array( 'option_name' => 'imm_prueba_lock' ) );
Lock::release( 'imm_prueba_lock' );
$check( null !== $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'imm_prueba_lock'" ), 'El que caducó no suelta el de quien llegó después' );
$wpdb->delete( $wpdb->options, array( 'option_name' => 'imm_prueba_lock' ) );

foreach ( $trash as $id ) {
	wp_delete_post( $id, true );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $author );
$fail ? WP_CLI::error( $fail . ' fallos' ) : WP_CLI::success( 'Todo en verde' );
