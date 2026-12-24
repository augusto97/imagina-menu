<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Integrations\Languages;

/**
 * Listado de una categoría (y la tienda) en cada visita: subcategorías, enlaces de «Ordenar»,
 * número de resultados y filtros activos. Las categorías salen del mapa compilado (ya escapadas,
 * sin consultas) y el resto de la URL pedida: la página en caché ya es por URL.
 *
 * Solo se carga si el perfil usa el módulo y la página es un listado.
 */
final class Listing {

	private static bool $done = false;

	/** Parámetros de la URL que no se conservan al cambiar el orden. */
	private const DROP = array( 'orderby', 'paged', 'product-page', 'add-to-cart', 'imm_off', 'customer-logout', 'wc-ajax', 'remove_item', 'removed_item', 'undo_item' );

	/**
	 * Tampoco los de campañas ni los de un solo uso: muchas cachés guardan la misma página con y sin ellos,
	 * y el clic de un anuncio de una persona quedaría en los enlaces que ven las demás.
	 */
	private const TRACKING = '/^(utm_|gad_|hsa_|pk_|mtm_|matomo_|_hs|_gac)|^(gclid|gclsrc|dclid|gbraid|wbraid|fbclid|msclkid|ttclid|twclid|yclid|ysclid|li_fat_id|igshid|igsh|srsltid|epik|mc_cid|mc_eid|_ga|_gl|_kx|ref)$|nonce/i';

	/** Valores de filtro que se muestran como máximo. */
	private const MAX_CHIPS = 12;

	/** @param array<string, mixed> $l Opciones compiladas del listado. */
	public static function applies( array $l ): bool {
		if ( ! function_exists( 'is_product_category' ) ) {
			return false;
		}
		return is_product_category() || ( ! empty( $l['shop'] ) && is_shop() );
	}

	/** @param array<string, mixed> $l */
	public static function hooks( array $l ): void {
		if ( 'auto' !== ( $l['placement'] ?? 'auto' ) ) {
			return;
		}
		// Antes de los productos, después de los avisos (temas clásicos y de bloques: WooCommerce
		// dispara estas acciones también alrededor de sus bloques).
		add_action( 'woocommerce_before_shop_loop', array( self::class, 'output' ), 15 );
		add_action( 'woocommerce_no_products_found', array( self::class, 'output' ), 5 );
	}

	public static function output(): void {
		echo Frontend::listing(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML compilado; los datos de la página se escapan en render().
	}

	/**
	 * El bloque del listado, una vez por página.
	 *
	 * @param array<string, mixed> $profile Perfil compilado (con parts['listing'], listing y listing_css).
	 * @param array<string, mixed> $map     Mapa de categorías compilado.
	 */
	public static function render( array $profile, array $map ): string {
		$html = (string) ( $profile['parts']['listing'] ?? '' );
		$l    = (array) ( $profile['listing'] ?? array() );
		if ( self::$done || '' === $html || ! $l ) {
			return '';
		}
		self::$done = true;
		global $wp_query;
		$found = $wp_query instanceof \WP_Query ? (int) $wp_query->found_posts : 0;
		$lang  = Languages::current();
		$roots = (array) ( $map['roots'][ $lang ] ?? reset( $map['roots'] ) ?: array() );
		$shop  = (string) ( $map['shop'][ $lang ] ?? reset( $map['shop'] ) ?: '' );
		$term  = is_product_category() ? get_queried_object() : null;
		$term  = $term instanceof \WP_Term ? $term : null;
		$here  = $term ? (string) ( $map['cats'][ $term->term_id ]['u'] ?? '' ) : $shop;

		// Subcategorías: las hijas de la que se ve; sin hijas, las de su mismo nivel con la actual marcada.
		if ( ! empty( $l['subcats'] ) ) {
			$ids     = $term ? (array) ( $map['kids'][ $term->term_id ] ?? array() ) : $roots;
			$current = 0;
			$all     = $here;
			if ( ! $ids && $term && ! empty( $l['siblings'] ) ) {
				$ids     = $term->parent > 0 ? (array) ( $map['kids'][ $term->parent ] ?? array() ) : $roots;
				$current = $term->term_id;
				$all     = $term->parent > 0 ? (string) ( $map['cats'][ $term->parent ]['u'] ?? '' ) : $shop;
			}
			$items = self::items( $ids, $current, (array) $map['cats'], $l );
			if ( '' === $items ) {
				$html = self::cut( $html, Renderer::L_NAV_ON, Renderer::L_NAV_OFF );
			} else {
				$html = str_replace( Renderer::L_SUBS, $items, $html );
				$html = '' === $all ? self::cut( $html, Renderer::L_ALL_ON, Renderer::L_ALL_OFF ) : str_replace( array( Renderer::L_ALL_URL, Renderer::L_ALL_CUR ), array( $all, 0 === $current ? ' aria-current="page"' : '' ), $html );
			}
		}

		// Accesos rápidos y filtros activos: también sin productos, para poder quitar el filtro que lo dejó vacío.
		$texts = self::inner( $html, Renderer::L_QT_ON, Renderer::L_QT_OFF );
		$chips = '' !== $here ? self::chips( html_entity_decode( $here, ENT_QUOTES, 'UTF-8' ), explode( "\n", $texts ), $l ) : '';
		if ( '' === $chips || ( $found < 1 && ! str_contains( $chips, 'aria-current' ) ) ) {
			$html = self::cut( $html, Renderer::L_QUICK_ON, Renderer::L_QUICK_OFF );
		} else {
			$html = str_replace( Renderer::L_QUICK, $chips, self::cut( $html, Renderer::L_QT_ON, Renderer::L_QT_OFF ) );
		}

		// Barra: sin productos no hay nada que ordenar ni filtrar.
		if ( $found < 1 || '' === $here ) {
			$html = self::cut( $html, Renderer::L_BAR_ON, Renderer::L_BAR_OFF );
		} else {
			$one  = self::inner( $html, Renderer::L_ONE_ON, Renderer::L_ONE_OFF );
			$many = self::inner( $html, Renderer::L_MANY_ON, Renderer::L_MANY_OFF );
			$html = self::cut( $html, Renderer::L_ONE_ON, Renderer::L_ONE_OFF );
			$text = 1 === $found ? $one : str_replace( '%s', number_format_i18n( $found ), $many );
			$html = str_replace( Renderer::L_MANY_ON . $many . Renderer::L_MANY_OFF, $text, $html );
			$check = self::inner( $html, Renderer::L_CHECK_ON, Renderer::L_CHECK_OFF );
			$html  = self::cut( $html, Renderer::L_CHECK_ON, Renderer::L_CHECK_OFF );
			$html  = str_replace( Renderer::L_SORT, self::sort_links( html_entity_decode( $here, ENT_QUOTES, 'UTF-8' ), $check ), $html );
			$count = self::active_filters();
			$html  = str_replace( Renderer::L_FCOUNT, $count > 0 ? '<span class="imm-lbar-c">' . $count . '</span>' : '', $html );
		}
		$html = str_replace( array( Renderer::L_NAV_ON, Renderer::L_NAV_OFF, Renderer::L_ALL_ON, Renderer::L_ALL_OFF, Renderer::L_BAR_ON, Renderer::L_BAR_OFF, Renderer::L_QUICK_ON, Renderer::L_QUICK_OFF ), '', $html );
		// El CSS va dentro del bloque (primer hijo): viaja con él en la vista previa en vivo.
		$at = (int) strpos( $html, '>' ) + 1;
		// Una o dos columnas, si el visitante ya eligió: antes de que se pinten los productos (sin saltos).
		$cols = ! empty( $l['columns'] ) && str_contains( $html, 'data-imm-cols' ) ? wp_get_inline_script_tag( 'try{(c=>{if(c==1||c==2){const r=document.documentElement;r.style.setProperty("--imm-pcols",c);r.classList.add("imm-cols")}})(localStorage.immCols)}catch(e){}' ) : '';
		return substr( $html, 0, $at ) . '<style id="imm-listing-css">' . $profile['listing_css'] . '</style>' . $cols . substr( $html, $at );
	}

	/**
	 * Enlaces de las subcategorías (datos ya escapados al compilar).
	 *
	 * @param list<int>                         $ids
	 * @param array<int, array<string, mixed>>  $cats
	 * @param array<string, mixed>              $l
	 */
	public static function items( array $ids, int $current, array $cats, array $l ): string {
		$style  = (string) ( $l['style'] ?? 'circles' );
		$images = 'chips' !== $style;
		$size   = match ( $style ) {
			'chips_img' => 28,
			'tiles'     => 160,
			'cards'     => 96,
			default     => 80,
		};
		$html = '';
		$n    = 0;
		foreach ( $ids as $id ) {
			$c = $cats[ $id ] ?? null;
			if ( ! $c || '' === $c['u'] || ( ! empty( $l['hide_empty'] ) && $c['c'] < 1 && $id !== $current ) ) {
				continue;
			}
			$img = '';
			if ( $images ) {
				if ( '' !== $c['i'] ) {
					// Ancho y alto fijos por CSS (sin saltos); las primeras sin espera, las demás al verse.
					$set = '' !== $c['I'] ? ' srcset="' . $c['i'] . ' 150w, ' . $c['I'] . ' 300w" sizes="' . $size . 'px"' : '';
					$img = '<span class="imm-sub-img"><img src="' . $c['i'] . '"' . $set . ' alt="" width="150" height="150" decoding="async"' . ( $n >= 5 ? ' loading="lazy"' : '' ) . '></span>';
				} else {
					$img = '<span class="imm-sub-img" aria-hidden="true">' . $c['a'] . '</span>';
				}
			}
			$count = ! empty( $l['count'] ) ? ' <small>(' . (int) $c['c'] . ')</small>' : '';
			$html .= '<a class="imm-sub-i" href="' . $c['u'] . '"' . ( $id === $current ? ' aria-current="page"' : '' ) . '>' . $img . '<span class="imm-sub-t">' . $c['n'] . $count . '</span></a>';
			++$n;
		}
		return $html;
	}

	/**
	 * Opciones de orden de WooCommerce (con sus textos y filtros) como enlaces reales: funcionan sin
	 * JS y conservan los filtros de la URL. El orden por defecto va sin parámetro.
	 */
	private static function sort_links( string $base, string $check ): string {
		$default = (string) apply_filters( 'woocommerce_default_catalog_orderby', get_option( 'woocommerce_default_catalog_orderby', 'menu_order' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filtro de WooCommerce.
		$options = (array) apply_filters( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filtro de WooCommerce.
			'woocommerce_catalog_orderby',
			array(
				'menu_order' => __( 'Default sorting', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- los textos de WooCommerce, traducidos por WooCommerce.
				'popularity' => __( 'Sort by popularity', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
				'rating'     => __( 'Sort by average rating', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
				'date'       => __( 'Sort by latest', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
				'price'      => __( 'Sort by price: low to high', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
				'price-desc' => __( 'Sort by price: high to low', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			)
		);
		if ( 'menu_order' !== $default ) {
			unset( $options['menu_order'] );
		}
		if ( function_exists( 'wc_review_ratings_enabled' ) && ! wc_review_ratings_enabled() ) {
			unset( $options['rating'] );
		}
		if ( ! $options ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- solo lectura (como el selector de WooCommerce); se limpia con sanitize_key.
		$current = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : $default;
		if ( ! isset( $options[ $current ] ) ) {
			$current = (string) array_key_first( $options );
		}
		$base = add_query_arg( self::kept_args(), $base );
		$html = '';
		foreach ( $options as $key => $label ) {
			$url   = (string) $key === $default ? $base : add_query_arg( 'orderby', rawurlencode( (string) $key ), $base );
			$html .= '<a href="' . esc_url( $url ) . '" rel="nofollow"' . ( (string) $key === $current ? ' aria-current="true"' : '' ) . '><span>' . esc_html( wp_strip_all_tags( (string) $label ) ) . '</span>' . $check . '</a>';
		}
		return $html;
	}

	/**
	 * Filtros activos (con × para quitarlos) y accesos rápidos, como enlaces reales: funcionan sin JS y
	 * conservan el orden y los demás filtros.
	 *
	 * @param list<string>         $texts Textos compilados: En oferta, Disponibles, Quitar todo, Quitar filtro: %s, Desde %s, Hasta %s, %s estrellas, icono ×.
	 * @param array<string, mixed> $l     Opciones compiladas del listado.
	 */
	private static function chips( string $base, array $texts, array $l ): string {
		if ( count( $texts ) < 8 ) {
			return '';
		}
		list( $sale, $stock, $clear, $remove, $from, $to, $stars, $x ) = $texts;
		$args  = self::kept_args( array( 'orderby' ) );
		$chip  = static fn( array $query, string $text, bool $on ) => '<a href="' . esc_url( add_query_arg( $query, $base ) ) . '" rel="nofollow"' . ( $on ? ' aria-current="true" aria-label="' . str_replace( '%s', $text, $remove ) . '"' : '' ) . '>' . $text . ( $on ? $x : '' ) . '</a>';
		$html  = '';
		$quick = '';
		$n     = 0;
		foreach ( array( 'sale' => array( ListingQuery::SALE, $sale ), 'stock' => array( ListingQuery::STOCK, $stock ) ) as $key => list( $param, $text ) ) {
			$on = isset( $args[ $param ] );
			if ( $on ) {
				++$n;
				$html .= $chip( array_diff_key( $args, array( $param => 1 ) ), $text, true );
			} elseif ( in_array( $key, (array) ( $l['quick'] ?? array() ), true ) ) {
				$quick .= $chip( $args + array( $param => '1' ), $text, false );
			}
		}
		if ( ! empty( $l['chips'] ) ) {
			$price = array();
			foreach ( array( 'min_price' => $from, 'max_price' => $to ) as $key => $text ) {
				if ( isset( $args[ $key ] ) && is_numeric( $args[ $key ] ) ) {
					$price[ $key ] = str_replace( '%s', esc_html( wp_strip_all_tags( wc_price( (float) $args[ $key ], array( 'decimals' => 0 ) ) ) ), $text );
				}
			}
			if ( $price ) {
				++$n;
				$html .= $chip( array_diff_key( $args, $price ), implode( ' · ', $price ), true );
			}
			$seen = array();
			foreach ( $args as $key => $value ) {
				$key  = (string) $key;
				$same = strtolower( $key ); // filter_color y filter_COLOR son el mismo filtro.
				if ( ( 'rating_filter' !== $key && ! str_starts_with( $key, 'filter_' ) ) || isset( $seen[ $same ] ) || $n >= self::MAX_CHIPS ) {
					continue;
				}
				$seen[ $same ] = true;
				$values        = array_values( array_unique( array_filter( explode( ',', rawurldecode( $value ) ), static fn( $v ) => '' !== $v ) ) );
				$shown         = array_slice( $values, 0, self::MAX_CHIPS );
				$names         = 'rating_filter' === $key ? array() : self::filter_names( substr( $key, 7 ), $shown );
				foreach ( $shown as $v ) {
					$name = 'rating_filter' === $key ? str_replace( '%s', (string) (int) $v, $stars ) : ( $names[ $v ] ?? '' );
					if ( '' === $name || ++$n > self::MAX_CHIPS ) {
						continue;
					}
					$rest  = array_diff( $values, array( $v ) );
					$html .= $chip( $rest ? array( $key => rawurlencode( implode( ',', $rest ) ) ) + $args : array_diff_key( $args, array( $key => 1, 'query_type_' . substr( $key, 7 ) => 1 ) ), $name, true );
				}
			}
			if ( $n > 1 ) {
				$html .= $chip( array_filter( $args, static fn( $k ) => ! self::is_filter( (string) $k ), ARRAY_FILTER_USE_KEY ), $clear, false );
			}
		}
		return $html . $quick;
	}

	/** ¿Es un parámetro de filtro (nuestro o de WooCommerce)? */
	private static function is_filter( string $key ): bool {
		return in_array( $key, array( ListingQuery::SALE, ListingQuery::STOCK, 'min_price', 'max_price', 'rating_filter' ), true ) || str_starts_with( $key, 'filter_' ) || str_starts_with( $key, 'query_type_' );
	}

	/**
	 * Nombres (ya escapados) de los valores de un filtro: «Rojo», «Agotado»… Sin los que no existen. Una
	 * sola consulta por filtro, vengan los valores que vengan en la URL.
	 *
	 * @param list<string> $values
	 * @return array<int|string, string>
	 */
	private static function filter_names( string $attribute, array $values ): array {
		$out = array();
		if ( 'stock_status' === $attribute ) {
			foreach ( $values as $value ) {
				$out[ $value ] = esc_html( (string) ( wc_get_product_stock_status_options()[ $value ] ?? '' ) );
			}
			return $out;
		}
		$taxonomy = wc_attribute_taxonomy_name( $attribute );
		$terms    = $values && taxonomy_exists( $taxonomy ) ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'slug'       => $values,
				'hide_empty' => false,
				'number'     => self::MAX_CHIPS,
			)
		) : array();
		$names    = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term instanceof \WP_Term ) {
				$names[ $term->slug ] = esc_html( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) );
			}
		}
		foreach ( $values as $value ) {
			$out[ $value ] = $names[ sanitize_title( $value ) ] ?? '';
		}
		return $out;
	}

	/**
	 * Parámetros de la URL que siguen al cambiar el orden (filtros, idioma, vista previa…), con
	 * nombres simples y valores de texto, ya codificados para add_query_arg.
	 *
	 * @param list<string> $also Parámetros que normalmente no se conservan y aquí sí.
	 * @return array<string, string>
	 */
	private static function kept_args( array $also = array() ): array {
		$out = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo lectura.
		foreach ( $_GET as $key => $value ) {
			if ( count( $out ) >= 20 || ! is_string( $key ) || ! is_string( $value ) || ( in_array( $key, self::DROP, true ) && ! in_array( $key, $also, true ) ) || ! preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $key ) || preg_match( self::TRACKING, $key ) ) {
				continue;
			}
			$out[ $key ] = rawurlencode( mb_substr( sanitize_text_field( wp_unslash( $value ) ), 0, 200 ) );
		}
		return $out;
	}

	/** Filtros activos en la URL (los de WooCommerce y sus bloques): cada valor cuenta. */
	private static function active_filters(): int {
		$count = 0;
		$price = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo se cuentan.
		foreach ( $_GET as $key => $value ) {
			if ( ! is_string( $key ) || ! is_string( $value ) || '' === $value ) {
				continue;
			}
			if ( str_starts_with( $key, 'filter_' ) || 'rating_filter' === $key ) {
				$count += count( array_filter( explode( ',', $value ) ) );
			} elseif ( 'min_price' === $key || 'max_price' === $key ) {
				$price = true;
			}
		}
		return min( 99, $count + ( $price ? 1 : 0 ) );
	}

	private static function inner( string $html, string $start, string $end ): string {
		$a = strpos( $html, $start );
		$b = false === $a ? false : strpos( $html, $end, $a );
		return false === $a || false === $b ? '' : substr( $html, $a + strlen( $start ), $b - $a - strlen( $start ) );
	}

	private static function cut( string $html, string $start, string $end ): string {
		$a = strpos( $html, $start );
		$b = false === $a ? false : strpos( $html, $end, $a );
		return false === $a || false === $b ? $html : substr( $html, 0, $a ) . substr( $html, $b + strlen( $end ) );
	}

	/** Solo para las pruebas. */
	public static function reset(): void {
		self::$done = false;
	}
}
