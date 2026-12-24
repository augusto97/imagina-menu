<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Búsqueda por código (SKU). WordPress solo busca en el título y el texto: quien escribe la
 * referencia de una etiqueta o de una factura no encuentra nada. Se amplía la consulta de la página
 * de resultados con la tabla de búsqueda de WooCommerce; una variación lleva a su producto.
 *
 * Con Imagina Search instalado no hace falta: su índice ya incluye los códigos y las páginas de
 * resultados son suyas.
 */
final class SkuSearch {

	/** Menos letras coincidirían con casi todo. */
	private const MIN = 3;

	public static function boot(): void {
		add_filter( 'posts_search', array( self::class, 'search' ), 20, 2 );
	}

	/**
	 * Solo la búsqueda principal del sitio, con WooCommerce y si algún perfil publicado la usa.
	 *
	 * @param mixed $search Condición de WordPress: « AND (…)».
	 * @return mixed
	 */
	public static function search( $search, \WP_Query $query ) {
		if ( ! is_string( $search ) || '' === $search || is_admin() || ! $query->is_main_query() || ! $query->is_search() || ! function_exists( 'wc_product_sku_enabled' ) || ! wc_product_sku_enabled() ) {
			return $search;
		}
		$type = $query->get( 'post_type' );
		if ( ! in_array( 'product', (array) $type, true ) && ! in_array( $type, array( '', 'any' ), true ) ) {
			return $search;
		}
		$config = Frontend::config();
		$code   = is_string( $query->get( 's' ) ) ? trim( $query->get( 's' ) ) : '';
		if ( empty( $config['settings']['sku'] ) || mb_strlen( $code ) < self::MIN || mb_strlen( $code ) > 60 ) {
			return $search;
		}
		global $wpdb;
		return " AND ( ( 1=1 {$search} ) OR ( {$wpdb->posts}.post_password = '' AND " . self::condition( $code ) . ' ) )';
	}

	/** Productos cuyo código, o el de una de sus variaciones, contiene el texto. */
	public static function condition( string $code ): string {
		global $wpdb;
		return $wpdb->prepare(
			"{$wpdb->posts}.ID IN ( SELECT IF( imm_p.post_type = 'product_variation', imm_p.post_parent, imm_p.ID ) FROM {$wpdb->prefix}wc_product_meta_lookup imm_s INNER JOIN {$wpdb->posts} imm_p ON imm_p.ID = imm_s.product_id WHERE imm_p.post_status = 'publish' AND imm_s.sku LIKE %s )",
			'%' . $wpdb->esc_like( $code ) . '%'
		);
	}
}
