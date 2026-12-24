<?php
/**
 * Lo mínimo de WordPress para lo que depende de la página en un sitio sin tienda (Trail, Sections,
 * ActionBar): lo que se ve se controla con $GLOBALS['imm_test'].
 */
declare(strict_types=1);

require_once __DIR__ . '/listing-wp.php';

if ( ! class_exists( 'WP_Post' ) ) {
	final class WP_Post {
		public function __construct( public int $ID = 0, public string $post_type = 'post', public int $post_parent = 0 ) {}
	}
}
if ( ! function_exists( 'is_singular' ) ) {
	function imm_on( string $what ): bool { return in_array( $what, $GLOBALS['imm_test']['is'] ?? array(), true ); }
	function is_singular( $type = '' ) {
		$post = $GLOBALS['imm_test']['term'] ?? null;
		return $post instanceof WP_Post && ( '' === $type || $type === $post->post_type );
	}
	function is_front_page() { return imm_on( 'front' ); }
	function is_home() { return imm_on( 'home' ); }
	function is_404() { return imm_on( '404' ); }
	function is_search() { return imm_on( 'search' ); }
	function is_category() { return imm_on( 'category' ); }
	function is_tag() { return imm_on( 'tag' ); }
	function is_tax( $tax = '' ) { return imm_on( 'tax:' . $tax ) || ( '' === $tax && imm_on( 'tax' ) ); }
	function is_date() { return imm_on( 'date' ); }
	function is_author() { return imm_on( 'author' ); }
	function is_post_type_archive( $type = '' ) { return imm_on( 'archive:' . $type ); }
	function is_post_type_hierarchical( $type ) { return in_array( $type, array( 'page', 'servicio' ), true ); }
	function post_password_required( $post = null ) { return imm_on( 'password' ); }
	function get_queried_object_id() {
		$o = $GLOBALS['imm_test']['term'] ?? null;
		return $o instanceof WP_Post ? $o->ID : ( $o instanceof WP_Term ? $o->term_id : 0 );
	}
	function get_the_terms( $id, $tax ) { return $GLOBALS['imm_test']['of'][ $tax ] ?? false; }
	function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['imm_test']['meta'][ $key ] ?? ''; }
	function is_protected_meta( $key, $type = '' ) { return str_starts_with( $key, '_' ); }
	function get_the_title( $id = 0 ) { return $GLOBALS['imm_test']['title'] ?? 'Ortodoncia &#8211; Brackets'; }
	function get_permalink( $id = 0 ) { return 'https://tienda.test/servicio/ortodoncia/brackets/'; }
	function wp_make_link_relative( $url ) { return (string) preg_replace( '#^https?://[^/]+#', '', $url ); }
}
if ( ! function_exists( 'remove_accents' ) ) {
	function remove_accents( $text ) { return strtr( (string) $text, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n' ) ); }
}
