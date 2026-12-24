<?php
declare(strict_types=1);

namespace ImaginaMenu\Rest;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Integrations\Languages;

/**
 * Resultados mientras se escribe en el buscador propio (frontend/src/live.ts).
 *
 * No hay endpoint propio: el navegador pregunta a las API públicas que ya trae el sitio, la Store API de
 * WooCommerce (productos) o /wp/v2/search (páginas y entradas). Aquí se arma esa dirección al compilar y
 * se afinan solo esas peticiones, que llevan imm=1:
 *
 * - WooCommerce busca la frase exacta en el nombre: «samsung negro» no encontraba «Samsung Galaxy Negro».
 *   Se busca cada palabra, sin el plural, y van primero los que las tienen todas.
 * - WordPress no dice la imagen del resultado: se añade la destacada.
 *
 * Nada de lo que devuelven deja de ser público: respetan la visibilidad del catálogo y los contenidos
 * privados igual que sin este plugin.
 */
final class LiveSearch {

	/** @var array<string, string> Argumento de idioma de las consultas (Polylang). */
	private static array $lang = array();

	private const PER_PAGE  = 8;
	private const MAX_WORDS = 5;

	/** Palabras que no dicen nada del producto («mesa de noche», «audífonos con micrófono»). */
	private const STOP = array( 'de', 'del', 'la', 'las', 'el', 'los', 'con', 'sin', 'para', 'por', 'en', 'un', 'una', 'y', 'e', 'o', 'u', 'a', 'al', 'the', 'for', 'of', 'and' );

	/**
	 * Dirección de la petición y nombres de los tipos de contenido, para el HTML compilado.
	 *
	 * @param string $post_type Dónde busca el perfil: product | post | '' (todo el sitio).
	 * @return array{live_url: string, live_types: array<string, string>}
	 */
	public static function site( string $post_type, string $lang ): array {
		$args  = array(
			'imm'      => 1,
			'per_page' => self::PER_PAGE,
		);
		$types = array();
		if ( 'product' === $post_type ) {
			if ( ! class_exists( \Automattic\WooCommerce\StoreApi\StoreApi::class ) ) {
				return array(
					'live_url'   => '',
					'live_types' => array(),
				);
			}
			$route = 'wc/store/v1/products';
			$args += array(
				'catalog_visibility' => 'search',
				'orderby'            => 'popularity',
				'_fields'            => 'name,permalink,price_html,images,is_in_stock',
			);
		} else {
			$route = 'wp/v2/search';
			foreach ( get_post_types( array( 'exclude_from_search' => false, 'public' => true, 'show_in_rest' => true ), 'objects' ) as $type ) {
				if ( 'attachment' !== $type->name && ( '' === $post_type || $post_type === $type->name ) ) {
					$types[ $type->name ] = wp_strip_all_tags( (string) $type->labels->singular_name );
				}
			}
			$args += array(
				'subtype' => implode( ',', array_keys( $types ) ),
				'_fields' => 'id,title,url,subtype,imm_img',
			);
		}
		if ( '' !== $lang ) {
			$args['lang'] = $lang;
		}
		return array(
			'live_url'   => add_query_arg( $args, rest_url( $route ) ),
			'live_types' => $types,
		);
	}

	public static function register(): void {
		if ( ! isset( $_GET['imm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- búsqueda pública de solo lectura.
			return;
		}
		// Solo resultados del idioma de la página. WPML obedece al cambio de idioma; Polylang gratis no filtra
		// las API, así que el idioma va en cada consulta.
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $lang && in_array( $lang, Languages::compiled(), true ) ) {
			Languages::switch_to( $lang );
			self::$lang = Languages::terms_args( $lang );
		}
		add_filter( 'rest_request_before_callbacks', array( self::class, 'products' ), 10, 3 );
		add_filter( 'rest_post_search_query', array( self::class, 'posts' ) );
		register_rest_field(
			'search-result',
			'imm_img',
			array(
				// Al buscar categorías el número es de un término: no se usa como si fuera de una entrada.
				'get_callback' => static function ( $item, $field = '', $request = null ): string {
					$id = (int) ( $item['id'] ?? 0 );
					return 'post' === ( $request['type'] ?? '' ) && is_post_publicly_viewable( $id ) ? (string) get_the_post_thumbnail_url( $id, 'thumbnail' ) : '';
				},
				'schema'       => array(
					'type'     => 'string',
					'context'  => array( 'view', 'embed' ),
					'readonly' => true,
				),
			)
		);
	}

	/**
	 * Palabras de la búsqueda sin el plural: el singular, que es el comienzo, encuentra los dos.
	 *
	 * @return list<string>
	 */
	public static function words( string $search ): array {
		$words = array();
		$all   = preg_split( '/\s+/u', mb_substr( trim( $search ), 0, 80 ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		$said  = array_filter( $all, static fn( string $word ): bool => ! in_array( mb_strtolower( $word ), self::STOP, true ) );
		foreach ( $said ? $said : $all as $word ) {
			$length = mb_strlen( $word );
			if ( $length > 5 ) {
				$word = (string) preg_replace( '/e?s$/iu', '', $word );
			} elseif ( $length > 4 ) {
				$word = (string) preg_replace( '/s$/iu', '', $word );
			}
			$words[] = $word;
		}
		return array_slice( array_values( array_unique( $words ) ), 0, self::MAX_WORDS );
	}

	/**
	 * /wp/v2/search: la búsqueda de WordPress ya exige todas las palabras y ordena por relevancia.
	 *
	 * @param array<string, mixed> $args Argumentos de WP_Query.
	 * @return array<string, mixed>
	 */
	public static function posts( array $args ): array {
		if ( ! empty( $args['s'] ) ) {
			$args['s'] = implode( ' ', self::words( (string) $args['s'] ) );
		}
		return $args + self::$lang;
	}

	/**
	 * Store API: WooCommerce busca la palabra más larga (en el nombre o la referencia); aquí se aceptan
	 * también las demás y van primero los productos que tienen más de ellas.
	 *
	 * @param mixed                                  $response Respuesta previa (sin tocar).
	 * @param mixed                                  $handler  Sin uso.
	 * @param \WP_REST_Request<array<string, mixed>> $request  Petición.
	 * @return mixed
	 */
	public static function products( $response, $handler, \WP_REST_Request $request ) {
		$words = '/wc/store/v1/products' === $request->get_route() ? self::words( (string) $request->get_param( 'search' ) ) : array();
		if ( ! $words ) {
			return $response;
		}
		$main = array_reduce( $words, static fn( string $a, string $b ): string => mb_strlen( $b ) > mb_strlen( $a ) ? $b : $a, '' );
		$request->set_param( 'search', $main );
		if ( self::$lang ) {
			add_action(
				'pre_get_posts',
				static function ( \WP_Query $query ) use ( $main ): void {
					if ( $query->get( 'search' ) === $main && pll_is_translated_post_type( 'product' ) ) {
						$query->set( 'lang', self::$lang['lang'] );
					}
				}
			);
		}
		add_filter(
			'posts_clauses',
			static function ( array $clauses, \WP_Query $query ) use ( $words, $main ): array {
				if ( $query->get( 'search' ) !== $main ) {
					return $clauses;
				}
				global $wpdb;
				$has = static fn( string $like ): string => $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", $like );
				$any = array();
				foreach ( $words as $word ) {
					$any[ $word ] = $has( '%' . $wpdb->esc_like( $word ) . '%' );
				}
				// Se amplía la condición de WooCommerce; si cambiara de forma, queda la suya (solo la palabra más larga).
				// El código de una variación (la talla M de la camisa) lleva a su producto.
				$sku              = function_exists( 'wc_product_sku_enabled' ) && wc_product_sku_enabled() && mb_strlen( $main ) > 2 ? ' OR ' . \ImaginaMenu\Frontend\SkuSearch::condition( $main ) : '';
				$clauses['where'] = str_replace( $any[ $main ], '( ' . implode( ' OR ', $any ) . $sku . ' )', (string) $clauses['where'] );

				$first = $wpdb->esc_like( $words[0] );
				$order = array(
					'( (' . implode( ') + (', $any ) . ') ) DESC',
					'(' . $has( $first . '%' ) . ') DESC',
					'(' . $has( '% ' . $first . '%' ) . ') DESC',
				);
				$clauses['orderby'] = implode( ', ', array_merge( $order, array_filter( array( trim( (string) $clauses['orderby'] ) ) ) ) );
				return $clauses;
			},
			20,
			2
		);
		return $response;
	}
}
