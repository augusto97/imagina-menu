<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Multi-idioma con WPML, Polylang o TranslatePress (solo APIs públicas de cada uno).
 *
 * - Al compilar se genera el HTML de cada idioma: se cambia de idioma, se traducen los textos del
 *   usuario (registrados como cadenas) y los contenidos enlazados (página o categoría traducida).
 * - En cada visita se elige el HTML del idioma actual (una llamada barata del plugin de idiomas).
 * - El selector de idioma depende de la página: se imprime en tiempo de ejecución.
 *
 * TranslatePress traduce el HTML final por su cuenta (incluido el del menú), así que con él basta
 * compilar una sola vez.
 */
final class Languages {

	public const CONTEXT = 'Imagina Menu';

	private static ?string $provider = null;

	/** Idioma por defecto (se pregunta por cada texto al compilar). */
	private static ?string $default = null;

	public static function provider(): string {
		if ( null === self::$provider ) {
			if ( defined( 'ICL_SITEPRESS_VERSION' ) && has_filter( 'wpml_active_languages' ) ) {
				self::$provider = 'wpml';
			} elseif ( function_exists( 'pll_languages_list' ) ) {
				self::$provider = 'polylang';
			} elseif ( class_exists( 'TRP_Translate_Press' ) ) {
				self::$provider = 'translatepress';
			} else {
				self::$provider = '';
			}
		}
		return self::$provider;
	}

	/**
	 * Idiomas para el admin y el compilador.
	 *
	 * @return list<array{code: string, name: string, default: bool}>
	 */
	public static function languages(): array {
		$out = array();
		switch ( self::provider() ) {
			case 'wpml':
				$default = (string) apply_filters( 'wpml_default_language', null );
				foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $lang ) {
					$out[] = array(
						'code'    => (string) $code,
						'name'    => (string) ( $lang['native_name'] ?? $lang['translated_name'] ?? $code ),
						'default' => $default === (string) $code,
					);
				}
				break;
			case 'polylang':
				$default = (string) pll_default_language( 'slug' );
				$names   = (array) pll_languages_list( array( 'fields' => 'name' ) );
				foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $i => $code ) {
					$out[] = array(
						'code'    => (string) $code,
						'name'    => (string) ( $names[ $i ] ?? $code ),
						'default' => $default === (string) $code,
					);
				}
				break;
		}
		return $out;
	}

	/**
	 * Idiomas que se compilan por separado (TranslatePress y sitios de un idioma: uno solo).
	 *
	 * @return list<string>
	 */
	public static function compiled(): array {
		$codes = array_column( self::languages(), 'code' );
		return $codes ? $codes : array( '' );
	}

	public static function default(): string {
		if ( null === self::$default ) {
			self::$default = '';
			foreach ( self::languages() as $lang ) {
				if ( $lang['default'] ) {
					self::$default = $lang['code'];
				}
			}
		}
		return self::$default;
	}

	/** Portada de un idioma (vacío si no hay plugin de idiomas o es el idioma por defecto sin prefijo). */
	public static function home( string $lang ): string {
		if ( '' === $lang ) {
			return '';
		}
		if ( 'polylang' === self::provider() && function_exists( 'pll_home_url' ) ) {
			return (string) pll_home_url( $lang );
		}
		if ( 'wpml' === self::provider() ) {
			return (string) apply_filters( 'wpml_permalink', home_url( '/' ), $lang );
		}
		return '';
	}

	/** Locale de WordPress de un idioma (para las traducciones .mo de los textos propios). */
	public static function locale( string $lang ): string {
		if ( '' === $lang ) {
			return '';
		}
		if ( 'wpml' === self::provider() ) {
			$details = apply_filters( 'wpml_language_details', null, $lang );
			return is_array( $details ) ? (string) ( $details['default_locale'] ?? '' ) : '';
		}
		if ( 'polylang' === self::provider() && function_exists( 'PLL' ) ) {
			$language = PLL()->model->get_language( $lang );
			return $language ? (string) $language->locale : '';
		}
		return '';
	}

	/** Idioma de la página actual (frontend). */
	public static function current(): string {
		return match ( self::provider() ) {
			'wpml'     => (string) apply_filters( 'wpml_current_language', null ),
			'polylang' => (string) pll_current_language( 'slug' ),
			default    => '',
		};
	}

	/** Cambia el idioma activo mientras se compila. Devuelve el anterior para restaurarlo. */
	public static function switch_to( string $lang ): string {
		if ( '' === $lang ) {
			return '';
		}
		$previous = '';
		if ( 'wpml' === self::provider() ) {
			$previous = (string) apply_filters( 'wpml_current_language', null );
			do_action( 'wpml_switch_language', $lang );
		} elseif ( 'polylang' === self::provider() && function_exists( 'PLL' ) ) {
			$pll      = PLL();
			$previous = isset( $pll->curlang->slug ) ? (string) $pll->curlang->slug : '';
			$language = $pll->model->get_language( $lang );
			if ( $language ) {
				$pll->curlang = $language;
			}
		}
		return $previous;
	}

	public static function restore( string $previous ): void {
		if ( 'wpml' === self::provider() ) {
			do_action( 'wpml_switch_language', '' !== $previous ? $previous : null );
		} elseif ( 'polylang' === self::provider() && function_exists( 'PLL' ) ) {
			PLL()->curlang = '' !== $previous ? PLL()->model->get_language( $previous ) : null;
		}
	}

	/** Id del contenido traducido (página, producto, término). */
	public static function object_id( int $id, string $kind, string $type, string $lang ): int {
		if ( '' === $lang || $id <= 0 ) {
			return $id;
		}
		if ( 'wpml' === self::provider() ) {
			$translated = apply_filters( 'wpml_object_id', $id, '' !== $type ? $type : ( 'term' === $kind ? 'category' : 'any' ), true, $lang );
			return (int) ( $translated ?: $id );
		}
		if ( 'polylang' === self::provider() ) {
			$translated = 'term' === $kind ? pll_get_term( $id, $lang ) : pll_get_post( $id, $lang );
			return (int) ( $translated ?: $id );
		}
		return $id;
	}

	/** @var array<string, array{kind: string, type: string, id: int}|null> Direcciones internas ya buscadas. */
	private static array $urls = array();

	/**
	 * Dirección interna escrita a mano («/contacto/») en el idioma pedido: la de su página o categoría
	 * traducida (la original si no tiene traducción). '' si no es de este sitio o no se reconoce.
	 */
	public static function local_url( string $url, string $lang ): string {
		$path = self::internal( $url, $lang );
		if ( null === $path ) {
			return '';
		}
		$rest = substr( $path, strcspn( $path, '?#' ) );
		$path = substr( $path, 0, strcspn( $path, '?#' ) );
		if ( '' === trim( $path, '/' ) ) {
			$home = self::home( $lang );
			return '' !== $home ? $home . $rest : '';
		}
		$found = self::lookup( $path );
		if ( ! $found ) {
			return '';
		}
		$id   = self::object_id( $found['id'], $found['kind'], $found['type'], $lang );
		if ( 'post' === $found['kind'] ) {
			self::$linked[ $found['id'] ] = true;
			self::$linked[ $id ]          = true;
		}
		$link = 'term' === $found['kind'] ? get_term_link( $id, $found['type'] ) : ( 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '' );
		return is_string( $link ) && '' !== $link ? $link . $rest : '';
	}

	/**
	 * Texto de un enlace: si es el título de la página o categoría que enlaza, el de su traducción. Lo
	 * que la persona tradujo a mano (o escribió distinto) se respeta.
	 */
	public static function local_label( string $label, string $kind, string $type, int $id, string $lang ): string {
		if ( '' === $label || '' === $lang || $id <= 0 || '' === $kind ) {
			return $label;
		}
		$other = self::object_id( $id, $kind, $type, $lang );
		if ( $other === $id || self::object_title( $id, $kind ) !== $label ) {
			return $label;
		}
		if ( 'post' === $kind && ( 'publish' !== get_post_status( $other ) || '' !== (string) get_post_field( 'post_password', $other ) ) ) {
			return $label; // La traducción aún es un borrador: su título no se adelanta.
		}
		$title = self::object_title( $other, $kind );
		return '' !== $title ? $title : $label;
	}

	/** Igual que local_label(), para un enlace escrito a mano. */
	public static function local_label_of_url( string $label, string $url, string $lang ): string {
		$path  = self::internal( $url, $lang );
		$found = null !== $path ? self::lookup( substr( $path, 0, strcspn( $path, '?#' ) ) ) : null;
		return $found ? self::local_label( $label, $found['kind'], $found['type'], $found['id'], $lang ) : $label;
	}

	private static function object_title( int $id, string $kind ): string {
		$term = 'term' === $kind ? get_term( $id ) : null;
		$text = $term instanceof \WP_Term ? $term->name : ( 'post' === $kind ? get_the_title( $id ) : '' );
		return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	/** Ruta de una dirección de este sitio («/contacto/?x=1»), o null si es de otro o no hay idiomas. */
	private static function internal( string $url, string $lang ): ?string {
		if ( '' === $url || '' === $lang || ! in_array( self::provider(), array( 'wpml', 'polylang' ), true ) ) {
			return null;
		}
		$home = untrailingslashit( (string) get_option( 'home' ) );
		if ( str_starts_with( $url, $home . '/' ) || $url === $home ) {
			return '/' . ltrim( substr( $url, strlen( $home ) ), '/' );
		}
		return str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ? $url : null;
	}

	/**
	 * Página, entrada o categoría de una ruta (solo al compilar).
	 *
	 * @return array{kind: string, type: string, id: int}|null
	 */
	private static function lookup( string $path ): ?array {
		if ( '' === trim( $path, '/' ) ) {
			return null;
		}
		if ( array_key_exists( $path, self::$urls ) ) {
			return self::$urls[ $path ];
		}
		$found = null;
		$url   = untrailingslashit( (string) get_option( 'home' ) ) . $path;
		$same  = static fn( mixed $link ): bool => is_string( $link ) && untrailingslashit( (string) wp_parse_url( $link, PHP_URL_PATH ) ) === untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$shop  = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$id    = $shop > 0 && $same( get_permalink( $shop ) ) ? $shop : (int) url_to_postid( $url );
		if ( $id > 0 ) {
			$found = array(
				'kind' => 'post',
				'type' => (string) get_post_type( $id ),
				'id'   => $id,
			);
		} else {
			$terms = get_terms(
				array(
					'taxonomy'   => array_values( array_filter( get_taxonomies( array( 'public' => true ) ), 'is_taxonomy_viewable' ) ),
					'slug'       => sanitize_title( basename( untrailingslashit( $path ) ) ),
					'hide_empty' => false,
					'number'     => 20,
					'lang'       => '', // Polylang: en todos los idiomas.
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( $term instanceof \WP_Term && $same( get_term_link( $term ) ) ) {
					$found = array(
						'kind' => 'term',
						'type' => $term->taxonomy,
						'id'   => (int) $term->term_id,
					);
					break;
				}
			}
		}
		self::$urls[ $path ] = $found;
		return $found;
	}

	/** @var array<int, true> Páginas enlazadas con una dirección escrita a mano. */
	private static array $linked = array();

	/** @return list<int> Páginas que hay que vigilar: si cambian su enlace o su título, se recompila. */
	public static function linked_posts(): array {
		return array_keys( self::$linked );
	}

	/** Las direcciones se vuelven a buscar en cada compilación. */
	public static function forget_urls(): void {
		self::$urls   = array();
		self::$linked = array();
	}

	/**
	 * Argumentos extra de get_terms para filtrar por idioma.
	 *
	 * @return array<string, string>
	 */
	public static function terms_args( string $lang ): array {
		return ( '' !== $lang && 'polylang' === self::provider() ) ? array( 'lang' => $lang ) : array();
	}

	/**
	 * Traduce un texto del usuario. El nombre es estable (id del ítem + campo) para que la
	 * traducción sobreviva a cambios de orden.
	 */
	public static function translate( string $name, string $value, string $lang ): string {
		if ( '' === $value || '' === $lang || $lang === self::default() ) {
			return $value;
		}
		if ( 'wpml' === self::provider() ) {
			return (string) apply_filters( 'wpml_translate_single_string', $value, self::CONTEXT, $name, $lang );
		}
		if ( 'polylang' === self::provider() && function_exists( 'pll_translate_string' ) ) {
			return (string) pll_translate_string( $value, $lang );
		}
		return $value;
	}

	/**
	 * Registra las cadenas compiladas para que aparezcan en WPML → Traducción de cadenas o en
	 * Idiomas → Traducciones de cadenas (Polylang las pide en cada carga del admin).
	 */
	public static function register_strings(): void {
		$strings = get_option( 'imm_i18n_strings', array() );
		if ( ! is_array( $strings ) || ! $strings ) {
			return;
		}
		foreach ( $strings as $name => $value ) {
			if ( 'wpml' === self::provider() ) {
				do_action( 'wpml_register_single_string', self::CONTEXT, (string) $name, (string) $value );
			} elseif ( 'polylang' === self::provider() && function_exists( 'pll_register_string' ) ) {
				pll_register_string( (string) $name, (string) $value, self::CONTEXT );
			}
		}
	}

	/**
	 * Selector de idioma para la página actual (enlaces a sus traducciones).
	 */
	public static function switcher(): string {
		$links = array();
		if ( 'wpml' === self::provider() ) {
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $lang ) {
				$links[] = array( (string) $code, (string) ( $lang['native_name'] ?? $code ), (string) ( $lang['url'] ?? '' ), ! empty( $lang['active'] ) );
			}
		} elseif ( 'polylang' === self::provider() && function_exists( 'pll_the_languages' ) ) {
			foreach ( (array) pll_the_languages( array( 'raw' => 1, 'hide_if_empty' => 0 ) ) as $lang ) {
				$links[] = array( (string) $lang['slug'], (string) $lang['name'], (string) $lang['url'], ! empty( $lang['current_lang'] ) );
			}
		}
		if ( count( $links ) < 2 ) {
			return '';
		}
		$html = '<ul class="imm-langs" role="list" aria-label="' . esc_attr__( 'Idioma', 'imagina-menu' ) . '">';
		foreach ( $links as [ $code, $name, $url, $active ] ) {
			$html .= '<li><a href="' . esc_url( $url ) . '" hreflang="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '"' . ( $active ? ' aria-current="true"' : '' ) . '>' . esc_html( $name ) . '</a></li>';
		}
		return $html . '</ul>';
	}
}
