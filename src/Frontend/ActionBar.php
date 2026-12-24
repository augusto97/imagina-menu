<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Compiler\ContentParts;
use ImaginaMenu\Compiler\Renderer;

/**
 * Barra de acción de un servicio, proyecto, sede o página: cuál toca en esta página y lo que depende de
 * ella (nombre, volver y los destinos que salen de un campo personalizado). Lo que se ve ya lo cargó
 * la consulta principal, con sus campos: sin consultas propias.
 */
final class ActionBar {

	/**
	 * Barra que corresponde a esta página (-1: ninguna). No sale en la portada, el blog ni las páginas
	 * de la tienda (carrito, pago, cuenta).
	 *
	 * @param list<array<string, mixed>> $bars types, ids (páginas elegidas y lo que tienen dentro) y fields.
	 */
	public static function pick( array $bars ): int {
		if ( ! $bars || ! is_singular() || is_front_page() ) {
			return -1;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || post_password_required( $post ) ) {
			return -1;
		}
		foreach ( array( 'is_cart', 'is_checkout', 'is_account_page' ) as $check ) {
			if ( function_exists( $check ) && $check() ) {
				return -1;
			}
		}
		foreach ( $bars as $i => $bar ) {
			$ids = (array) ( $bar['ids'] ?? array() );
			// El padre también: una página recién creada dentro de una elegida ya cuenta.
			if ( in_array( $post->post_type, (array) ( $bar['types'] ?? array() ), true ) || ( $ids && ( in_array( $post->ID, $ids, true ) || in_array( $post->post_parent, $ids, true ) ) ) ) {
				return (int) $i;
			}
		}
		return -1;
	}

	/**
	 * Destinos que salen de campos personalizados y nombre de lo que se ve.
	 *
	 * @param array<string, mixed> $bar
	 */
	public static function fill( string $html, array $bar ): string {
		foreach ( (array) ( $bar['fields'] ?? array() ) as $n => $f ) {
			$url   = self::field_url( (array) $f );
			$start = ContentParts::FIELD . $n . '-->';
			$end   = ContentParts::FIELD_END . $n . '-->';
			if ( '' === $url ) {
				$a = strpos( $html, $start );
				$b = false === $a ? false : strpos( $html, $end, $a );
				if ( false !== $a && false !== $b ) {
					$html = substr( $html, 0, $a ) . substr( $html, $b + strlen( $end ) ); // Sin ese dato, sin botón.
				}
				continue;
			}
			$html = str_replace( array( $start, $end, ContentParts::FIELD_URL . $n . '%%' ), array( '', '', $url ), $html );
		}
		if ( str_contains( $html, ContentParts::TITLE_ON ) ) {
			$html = str_replace( array( ContentParts::TITLE_ON, ContentParts::TITLE_OFF ), array( Normalizer::inert( esc_html( self::title() ) ), '' ), $html );
		}
		return str_contains( $html, '<a ' ) || str_contains( $html, '<button' ) ? $html : '';
	}

	/**
	 * Cabecera: nombre y a dónde lleva «volver» sin JS.
	 *
	 * @param array<string, string> $backs Página que lista cada tipo de contenido.
	 */
	public static function head( string $html, array $backs ): string {
		$post = get_queried_object();
		$back = '';
		if ( $post instanceof \WP_Post ) {
			$up   = $post->post_parent > 0 ? Trail::above( '', (string) wp_make_link_relative( (string) get_permalink( $post ) ) ) : array();
			$back = $up ? home_url( self::inside( $up[0] ) ) : (string) ( $backs[ $post->post_type ] ?? '' );
		}
		return str_replace( array( Renderer::P_TITLE, Renderer::P_BACK ), array( Normalizer::inert( esc_html( self::title() ) ), esc_url( '' !== $back ? $back : home_url( '/' ) ) ), $html );
	}

	/** Ruta desde la portada: WordPress puede estar en una carpeta (/sitio/servicios/ → /servicios/). */
	private static function inside( string $path ): string {
		$base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		return '' !== $base && str_starts_with( $path, $base . '/' ) ? substr( $path, strlen( $base ) ) : $path;
	}

	private static function title(): string {
		return html_entity_decode( wp_strip_all_tags( get_the_title( (int) get_queried_object_id() ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Enlace (escapado) de un botón cuyo destino lleva {campo:nombre}, o vacío si el campo no tiene dato.
	 *
	 * @param array<string, mixed> $f a (acción), v (destino) y m (mensaje).
	 */
	private static function field_url( array $f ): string {
		$id     = (int) get_queried_object_id();
		$action = (string) ( $f['a'] ?? 'link' );
		$value  = trim( (string) ( $f['v'] ?? '' ) );
		$alone  = 1 === preg_match( '/^\{campo:[A-Za-z0-9_\-]+\}$/', $value );
		$empty  = false;
		$value  = (string) preg_replace_callback(
			'/\{campo:([A-Za-z0-9_\-]{1,60})\}/',
			static function ( array $m ) use ( $id, $action, $alone, &$empty ): string {
				// Los campos que empiezan por «_» son internos de WordPress y de otros plugins: nunca salen.
				$meta = is_protected_meta( $m[1], 'post' ) ? '' : get_post_meta( $id, $m[1], true );
				$meta = is_scalar( $meta ) ? trim( wp_strip_all_tags( (string) $meta ) ) : '';
				$empty = $empty || '' === $meta;
				return 'link' === $action && ! $alone ? rawurlencode( $meta ) : $meta;
			},
			$value
		);
		if ( $empty || '' === $value ) {
			return '';
		}
		$url = ContentParts::action_url( $action, $value, (string) ( $f['m'] ?? '' ) );
		return Normalizer::inert( esc_url( $url, array( 'http', 'https', 'tel', 'mailto' ) ) );
	}
}
