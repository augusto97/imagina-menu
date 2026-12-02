<?php
/**
 * Lo mínimo de WordPress y WooCommerce para probar el listado en cada visita (Frontend\Listing):
 * la página que se ve se controla con $GLOBALS['imm_test'].
 */
declare(strict_types=1);

if ( ! class_exists( 'WP_Term' ) ) {
	final class WP_Term {
		public int $term_id = 0;
		public int $parent  = 0;
		public string $name = '';
		public function __construct( int $id, int $parent = 0 ) {
			$this->term_id = $id;
			$this->parent  = $parent;
		}
	}
}
if ( ! class_exists( 'WP_Query' ) ) {
	final class WP_Query {
		public int $found_posts = 0;
	}
}
if ( ! function_exists( 'is_product_category' ) ) {
	function is_product_category() { return null !== ( $GLOBALS['imm_test']['term'] ?? null ); }
	function is_shop() { return ! empty( $GLOBALS['imm_test']['shop'] ); }
	function get_queried_object() { return $GLOBALS['imm_test']['term'] ?? null; }
	function number_format_i18n( $n ) { return number_format( (float) $n, 0, ',', '.' ); }
	function apply_filters( $hook, $value ) { return $GLOBALS['imm_test']['filters'][ $hook ] ?? $value; }
	function get_option( $name, $default = false ) { return $default; }
	function wc_review_ratings_enabled() { return true; }
	function wp_unslash( $v ) { return $v; }
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) { return abs( (int) $v ); }
}
