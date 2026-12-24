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
		public string $slug     = '';
		public string $taxonomy = '';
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
	function wp_get_inline_script_tag( $js ) { return '<script>' . $js . '</script>'; }
	function wc_attribute_taxonomy_name( $v ) { return 'pa_' . $v; }
	function taxonomy_exists( $tax ) { return true; }
	function sanitize_title( $v ) { return strtolower( (string) $v ); }
	function get_terms( $args ) {
		$GLOBALS['imm_test']['queries'] = 1 + ( $GLOBALS['imm_test']['queries'] ?? 0 );
		$out = array();
		foreach ( $GLOBALS['imm_test']['terms'][ $args['taxonomy'] ] ?? array() as $slug => $name ) {
			if ( in_array( $slug, (array) $args['slug'], true ) ) {
				$term       = new WP_Term( 1 );
				$term->name = $name;
				$term->slug = $slug;
				$out[]      = $term;
			}
		}
		return $out;
	}
	function wc_price( $v ) { return '<span>$' . number_format( (float) $v, 0, ',', '.' ) . '</span>'; }
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) { return abs( (int) $v ); }
}
