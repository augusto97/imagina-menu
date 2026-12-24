<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Integrations\Languages;

/**
 * Secciones a un toque: los temas en el blog, los sectores en el archivo de proyectos y, dentro de un
 * servicio o de una página, lo que tiene dentro o lo de su mismo nivel. Salen del mapa compilado (ya
 * escapado, sin consultas) y se pintan como las subcategorías de una tienda (Listing::items).
 */
final class Sections {

	private static bool $done = false;

	/**
	 * ¿Qué sección toca en esta página? (-1: ninguna)
	 *
	 * @param list<array<string, mixed>>          $items type, taxonomy y map (clave del mapa).
	 * @param array<string, array<string, mixed>> $maps
	 */
	public static function pick( array $items, array $maps ): int {
		foreach ( $items as $i => $s ) {
			$type = (string) $s['type'];
			$tax  = (string) $s['taxonomy'];
			if ( '' === $tax ) {
				if ( is_singular( $type ) && ! is_front_page() && isset( $maps[ $s['map'] ]['cats'][ (int) get_queried_object_id() ] ) ) {
					return (int) $i;
				}
				continue;
			}
			if ( ( 'post' === $type && is_home() ) || is_post_type_archive( $type ) || ( 'category' === $tax && is_category() ) || ( 'post_tag' === $tax && is_tag() ) || is_tax( $tax ) ) {
				return (int) $i;
			}
		}
		return -1;
	}

	/** Dónde va: antes de la lista o, dentro de un contenido, arriba o abajo de su texto. */
	public static function hooks( string $single ): void {
		if ( is_singular() ) {
			add_filter( 'the_content', 'bottom' === $single ? array( self::class, 'after' ) : array( self::class, 'before' ), 20 );
			return;
		}
		if ( wp_is_block_theme() ) {
			add_filter( 'render_block_core/post-template', array( self::class, 'template_block' ), 10, 3 );
			return;
		}
		add_action( 'loop_start', array( self::class, 'loop' ), 5 );
		add_action( 'loop_no_results', array( self::class, 'loop' ), 5 );
	}

	/** Temas clásicos: justo antes de la primera entrada de la lista principal. */
	public static function loop( mixed $query = null ): void {
		if ( $query instanceof \WP_Query && $query->is_main_query() && did_action( 'wp_head' ) && ! doing_action( 'wp_head' ) ) {
			echo Frontend::sections(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML compilado; los datos ya van escapados en el mapa.
		}
	}

	/**
	 * Temas de bloques: antes de las entradas de la consulta que hereda la lista de la página.
	 *
	 * @param mixed $html
	 * @param mixed $block
	 * @param mixed $instance
	 * @return mixed
	 */
	public static function template_block( $html, $block = array(), $instance = null ) {
		if ( ! is_string( $html ) || ! $instance instanceof \WP_Block || empty( $instance->context['query']['inherit'] ) ) {
			return $html;
		}
		$sections = Frontend::sections();
		if ( '' === $sections ) {
			return $html;
		}
		// La lista suele ocupar todo el ancho y cada entrada pone su margen: la franja toma el mismo del tema
		// (WordPress lo quita solo si el contenedor ya lo tiene) y, si no es una rejilla, el ancho del texto.
		$attrs = is_array( $block ) && is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		$wide  = ! empty( $attrs['align'] ) || 'grid' === ( $attrs['layout']['type'] ?? '' );
		return '<div class="has-global-padding' . ( $wide ? '' : ' is-layout-constrained' ) . '">' . $sections . '</div>' . $html;
	}

	/**
	 * @param mixed $html
	 * @return mixed
	 */
	public static function before( $html ) {
		return self::here( $html ) ? Frontend::sections() . $html : $html;
	}

	/**
	 * @param mixed $html
	 * @return mixed
	 */
	public static function after( $html ) {
		return self::here( $html ) ? $html . Frontend::sections() : $html;
	}

	/** El texto de lo que se está viendo (no un resumen ni el contenido de otra entrada). */
	private static function here( mixed $html ): bool {
		return is_string( $html ) && ! doing_filter( 'get_the_excerpt' ) && (int) get_the_ID() === (int) get_queried_object_id() && ( in_the_loop() || did_action( 'wp_body_open' ) > 0 );
	}

	/**
	 * @param array<string, mixed> $o    Opciones compiladas.
	 * @param array<string, mixed> $s    La sección que toca.
	 * @param array<string, mixed> $map  Su mapa.
	 * @param string               $type Pedida con [imagina_menu_sections type="…"]: siempre su primer nivel.
	 */
	public static function render( string $html, array $o, array $s, array $map, string $css, string $type = '' ): string {
		if ( '' === $html || ( self::$done && '' === $type ) ) {
			return '';
		}
		$lang    = Languages::current();
		$roots   = (array) ( $map['roots'][ $lang ] ?? reset( $map['roots'] ) ?: array() );
		$all     = (string) ( $map['shop'][ $lang ] ?? reset( $map['shop'] ) ?: '' );
		$cats    = (array) $map['cats'];
		$kids    = (array) $map['kids'];
		$ids     = $roots;
		$current = 0;
		$here    = '' === $type; // «Todo» es la página que se ve.
		$object  = '' === $type ? get_queried_object() : null;
		$id      = 0;
		$parent  = 0;
		if ( '' !== $s['taxonomy'] && $object instanceof \WP_Term ) {
			$id     = $object->term_id;
			$parent = $object->parent;
		} elseif ( '' === $s['taxonomy'] && $object instanceof \WP_Post ) {
			$id     = $object->ID;
			$parent = $object->post_parent;
		}
		if ( $id > 0 ) {
			$ids = (array) ( $kids[ $id ] ?? array() );
			$own = $all;
			$all = (string) ( $cats[ $id ]['u'] ?? '' );
			if ( ! $ids ) {
				if ( empty( $o['siblings'] ) ) {
					return '';
				}
				$up      = isset( $cats[ $parent ] );
				$ids     = $up ? (array) ( $kids[ $parent ] ?? array() ) : ( in_array( $id, $roots, true ) ? $roots : array() );
				$all     = $up ? (string) $cats[ $parent ]['u'] : $own;
				$current = $id;
				$here    = false;
			}
		}
		$items = Listing::items( array_map( 'intval', $ids ), $current, $cats, $o );
		// Una sola (la que se ve) no lleva a ninguna parte.
		if ( '' === $items || ( $current > 0 && 1 === count( $ids ) ) ) {
			return '';
		}
		self::$done = self::$done || '' === $type;
		$html = str_replace( Renderer::L_SUBS, $items, $html );
		if ( '' === $all ) {
			$html = (string) preg_replace( '#' . preg_quote( Renderer::L_ALL_ON, '#' ) . '.*?' . preg_quote( Renderer::L_ALL_OFF, '#' ) . '#s', '', $html );
		}
		$html = str_replace( array( Renderer::L_ALL_ON, Renderer::L_ALL_OFF, Renderer::L_ALL_URL, Renderer::L_ALL_CUR ), array( '', '', $all, $here ? ' aria-current="page"' : '' ), $html );
		$at   = (int) strpos( $html, '>' ) + 1;
		return substr( $html, 0, $at ) . '<style>' . $css . '</style>' . substr( $html, $at );
	}

	/** Solo para las pruebas. */
	public static function reset(): void {
		self::$done = false;
	}
}
