<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Accesos rápidos del listado («En oferta», «Disponibles»): parámetros de la URL que acotan la
 * consulta de WooCommerce con su tabla de búsqueda (indexada), sin consultas aparte.
 *
 * Solo hace algo si la URL trae uno de los dos parámetros.
 */
final class ListingQuery {

	public const SALE  = 'imm_sale';
	public const STOCK = 'imm_stock';

	public static function boot(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtro público de solo lectura.
		if ( ! isset( $_GET[ self::SALE ] ) && ! isset( $_GET[ self::STOCK ] ) ) {
			return;
		}
		add_action( 'woocommerce_product_query', array( self::class, 'query' ) );
		add_filter( 'woocommerce_widget_get_current_page_url', array( self::class, 'widget_url' ) );
		add_filter( 'wp_robots', array( self::class, 'robots' ) );
	}

	public static function query( \WP_Query $query ): void {
		$query->set( 'imm_quick', 1 );
		add_filter( 'posts_where', array( self::class, 'where' ), 20, 2 );
	}

	public static function where( string $where, \WP_Query $query ): string {
		if ( ! $query->get( 'imm_quick' ) ) {
			return $where;
		}
		global $wpdb;
		foreach ( self::active() as $param ) {
			// «En oferta» incluye los productos con alguna variación rebajada (WooCommerce solo marca la variación).
			$where .= self::SALE === $param
				? " AND {$wpdb->posts}.ID IN ( SELECT IF( imm_p.post_type = 'product_variation', imm_p.post_parent, imm_p.ID ) FROM {$wpdb->posts} imm_p INNER JOIN {$wpdb->prefix}wc_product_meta_lookup imm_l ON imm_l.product_id = imm_p.ID WHERE imm_l.onsale = 1 AND imm_p.post_status = 'publish' )"
				: " AND {$wpdb->posts}.ID NOT IN ( SELECT imm_l.product_id FROM {$wpdb->prefix}wc_product_meta_lookup imm_l WHERE imm_l.stock_status = 'outofstock' )";
		}
		return $where;
	}

	/**
	 * Los filtros de WooCommerce arman sus enlaces solo con sus propios parámetros: se añaden los nuestros.
	 *
	 * @param mixed $url
	 * @return mixed
	 */
	public static function widget_url( $url ) {
		return is_string( $url ) ? add_query_arg( array_fill_keys( self::active(), '1' ), $url ) : $url;
	}

	/**
	 * Una lista filtrada no es otra página para los buscadores.
	 *
	 * @param array<string, bool|string> $robots
	 * @return array<string, bool|string>
	 */
	public static function robots( array $robots ): array {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		return $robots;
	}

	/** @return list<string> */
	private static function active(): array {
		return array_values( array_filter( array( self::SALE, self::STOCK ), static fn( $p ) => isset( $_GET[ $p ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
