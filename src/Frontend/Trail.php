<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Dónde está el visitante. La página exacta lleva aria-current="page"; si lo que se ve no está en el
 * menú (un artículo, un proyecto, un producto), la sección a la que pertenece lleva aria-current="true":
 * «Blog», «Proyectos» o la categoría. En el panel también se marca el ítem de primer nivel que lo contiene.
 *
 * Qué sección es la de cada tipo de contenido y de cada categoría se decide al compilar
 * (Compiler\ContentMap::trail): en la visita solo se comparan textos, sin consultas a la base de datos.
 */
final class Trail {

	/** Marca de los ítems de primer nivel del panel (Renderer::item). */
	public const ROOT = '<li data-r';

	/**
	 * Marca la página actual o su sección en una parte del menú (panel, barra inferior u horizontal).
	 *
	 * @param list<string> $page     Formas de escribir la URL actual (con y sin barra final).
	 * @param list<string> $sections URLs de su sección, de la más cercana a la más general.
	 */
	public static function mark( string $html, array $page, array $sections ): string {
		foreach ( $page as $url ) {
			$attr = 'href="' . esc_url( $url ) . '"';
			$at   = strpos( $html, $attr );
			if ( false !== $at ) {
				$html = self::root( $html, $at );
				return str_replace( $attr, $attr . ' aria-current="page"', $html );
			}
		}
		foreach ( $sections as $url ) {
			$attr = 'href="' . esc_url( $url ) . '"';
			$at   = strpos( $html, $attr );
			if ( false !== $at ) {
				$html = self::root( $html, $at );
				$html = str_replace( $attr, $attr . ' aria-current="true"', $html );
				break;
			}
		}
		// Esta página no está en el menú: el JS no tiene que buscarla entre cientos de enlaces al abrir.
		return str_replace( ' data-active="1"', '', $html );
	}

	/** El ítem de primer nivel del panel que contiene ese enlace, si tiene submenú. */
	private static function root( string $html, int $at ): string {
		$root = strrpos( $html, self::ROOT, $at - strlen( $html ) );
		if ( false === $root ) {
			return $html;
		}
		$summary = strpos( $html, '<summary class="imm-a"', $root );
		if ( false === $summary || $summary > $at ) {
			return $html; // El enlace está en el primer nivel.
		}
		return substr_replace( $html, ' aria-current="true"', $summary + strlen( '<summary class="imm-a"' ), 0 );
	}

	/**
	 * URLs de la sección de lo que se ve.
	 *
	 * @param array<string, mixed> $map Mapa compilado: h (portada), a (tipo => archivo), t (término => enlace del menú), x (tipo => taxonomías), y (taxonomía => tipo).
	 * @return list<string>
	 */
	public static function sections( array $map, string $home, string $path ): array {
		if ( ! $map || is_front_page() || is_404() || is_search() ) {
			return array();
		}
		$above = self::above( $home, $path );
		$out   = array();
		$type  = '';
		if ( is_singular() ) {
			$post = get_queried_object();
			$type = $post instanceof \WP_Post ? $post->post_type : '';
			if ( is_post_type_hierarchical( $type ) ) {
				$out = $above; // Un servicio dentro de otro: primero su padre.
			}
			foreach ( (array) ( $map['x'][ $type ] ?? array() ) as $taxonomy ) {
				$terms = get_the_terms( (int) get_queried_object_id(), (string) $taxonomy ); // En caché: los cargó la consulta principal.
				$links = array();
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					if ( isset( $map['t'][ $term->term_id ] ) ) {
						$links[] = (string) $map['t'][ $term->term_id ];
					}
				}
				usort( $links, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) ); // La más específica.
				$out = array_merge( $out, $links );
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$out[] = (string) ( $map['t'][ $term->term_id ] ?? '' );
				$type  = (string) ( $map['y'][ $term->taxonomy ] ?? '' );
			}
		} elseif ( is_date() || is_author() ) {
			$type = 'post';
		}
		$out   = array_merge( $out, $above );
		$out[] = (string) ( $map['a'][ $type ] ?? '' );
		$top   = (string) ( $map['h'] ?? '' );
		return array_values( array_unique( array_filter( $out, static fn( $url ) => '' !== $url && rtrim( $url, '/' ) !== $top ) ) );
	}

	/**
	 * Enlaces del menú a secciones de esta misma página («#servicios», «/#contacto» en la portada).
	 *
	 * @param list<string> $page Formas de escribir la URL actual.
	 */
	public static function anchors( string $html, array $page ): int {
		$n = (int) preg_match_all( '/<a [^>]*?href="#[^"]/', $html ); // Solo enlaces: los iconos también usan «#».
		foreach ( $page as $url ) {
			$n += substr_count( $html, ' href="' . esc_url( $url ) . '#' );
		}
		return $n;
	}

	/**
	 * Rutas que contienen a esta: /servicios/ortodoncia/brackets/ → /servicios/ortodoncia/ y /servicios/.
	 *
	 * @return list<string>
	 */
	public static function above( string $home, string $path ): array {
		$end  = str_ends_with( $path, '/' ) ? '/' : '';
		$bits = array_values( array_filter( explode( '/', $path ), static fn( $b ) => '' !== $b ) );
		$out  = array();
		for ( $n = min( 8, count( $bits ) ) - 1; $n > 0; $n-- ) {
			$out[] = $home . '/' . implode( '/', array_slice( $bits, 0, $n ) ) . $end;
		}
		return $out;
	}
}
