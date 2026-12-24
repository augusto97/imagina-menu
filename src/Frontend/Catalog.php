<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Integrations\Languages;

/**
 * Página «Todas las categorías» ([imagina_menu_categories]) en cada visita: las categorías salen
 * del mapa compilado (ya escapadas, sin consultas). Funciona sin JS: en «columna + rejilla» y en
 * «chips» cada categoría principal es un radio con su etiqueta y su panel, y el CSS muestra el del
 * radio marcado; en «desplegable», <details>. Solo se carga si el perfil usa la página.
 */
final class Catalog {

	/** @var array<string, bool> Las que ya se imprimieron en esta página. */
	private static array $done = array();

	/** Fotos que se cargan enseguida (las demás al verse; las de los paneles ocultos, nunca). */
	private const EAGER = 6;

	private static int $images = 0;

	/** @var array<int, string> Banner de cada categoría (compilado). */
	private static array $banners = array();

	/**
	 * @param array<string, mixed> $profile Perfil compilado (con parts['catalog'], catalog y catalog_css).
	 * @param array<string, mixed> $map     Mapa de categorías compilado.
	 * @param string               $key     Página de directorio (cada una se imprime una vez).
	 */
	public static function render( array $profile, array $map, string $key = '' ): string {
		$html = (string) ( $profile['parts']['catalog'] ?? '' );
		$c    = (array) ( $profile['catalog'] ?? array() );
		if ( isset( self::$done[ $key ] ) || '' === $html || ! $c || empty( $map['cats'] ) ) {
			return '';
		}
		self::$done[ $key ] = true;
		self::$images = 0;
		$lang  = Languages::current();
		$roots = (array) ( $map['roots'][ $lang ] ?? reset( $map['roots'] ) ?: array() );
		$cats  = (array) $map['cats'];
		$kids  = (array) $map['kids'];
		$all   = self::inner( $html, Renderer::C_ALL_ON, Renderer::C_ALL_OFF );
		$chev  = self::inner( $html, Renderer::C_CHEV_ON, Renderer::C_CHEV_OFF );
		self::$banners = array();
		if ( preg_match_all( '#<!--imm:cb:(\d+)-->(.*?)<!--/imm:cb-->#s', $html, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $m ) {
				self::$banners[ (int) $m[1] ] = ( self::$banners[ (int) $m[1] ] ?? '' ) . $m[2];
			}
		}
		$html  = (string) preg_replace( '#<!--imm:(va|chev|cb)(?::\d+)?-->.*?<!--/imm:\1-->#s', '', $html );
		$roots = array_values( array_filter( $roots, static fn( $id ) => self::visible( (int) $id, $cats, $c ) ) );
		if ( ! $roots ) {
			return '';
		}
		// ?cat=ID abre esa categoría (p. ej. desde un enlace del menú); si no, la primera.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige qué panel se ve.
		$open = isset( $_GET['cat'] ) && is_string( $_GET['cat'] ) ? absint( $_GET['cat'] ) : 0;
		$open = in_array( $open, $roots, true ) ? $open : (int) $roots[0];

		$layout = (string) ( $c['layout'] ?? 'rail' );
		$body   = '';
		if ( in_array( $layout, array( 'circles', 'tiles', 'cards' ), true ) ) {
			$body = '' !== $key && ! empty( $c['groups'] ) ? self::grouped( $roots, $cats, $kids, $c, $chev ) : self::grid( $roots, $cats, $c );
		} elseif ( 'list' === $layout ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige cuál se abre.
			$asked = isset( $_GET['cat'] );
			foreach ( $roots as $id ) {
				$t     = $cats[ $id ];
				$shown = $asked && $id === $open;
				$body .= '<details' . ( $shown ? ' open' : '' ) . '><summary>' . self::image( $t, $c ) . '<span class="imm-cat-t">' . $t['n'] . '</span>' . $chev . '</summary><div class="imm-cat-in">' . self::pane( (int) $id, $cats, $kids, $c, $all, $chev, ! $shown ) . '</div></details>';
			}
		} else {
			// Columna + rejilla y chips: radio, etiqueta y panel por categoría (el CSS muestra el marcado).
			foreach ( $roots as $id ) {
				$t     = $cats[ $id ];
				$rid   = 'imm-c-' . $key . (int) $id;
				$pane  = self::pane( (int) $id, $cats, $kids, $c, $all, $chev, $id !== $open );
				$body .= '<div class="imm-cat-g"><input type="radio" class="imm-cat-r" name="imm-cat' . $key . '" id="' . $rid . '"' . ( $id === $open ? ' checked' : '' ) . '><label for="' . $rid . '">' . $t['n'] . '</label><div class="imm-cat-p">' . $pane . '</div></div>';
			}
			if ( 'rail' === $layout ) {
				// Una fila por categoría y la última flexible: el panel crece sin estirar la columna.
				$html = str_replace( 'class="imm-cat ', 'style="grid-template-rows:repeat(' . count( $roots ) . ',auto) 1fr" class="imm-cat ', $html );
			}
		}
		// El CSS va dentro del bloque (primer hijo): viaja con él en la vista previa en vivo.
		return str_replace( array( '<div data-imm-catalog>', Renderer::C_BODY ), array( '<div data-imm-catalog><style' . ( '' === $key ? ' id="imm-catalog-css"' : '' ) . '>' . $profile['catalog_css'] . '</style>', $body ), $html );
	}

	/**
	 * Contenido de una categoría principal: «Ver todo» y sus hijas; con grupos, las nietas bajo el
	 * título de cada hija (Temu).
	 *
	 * @param array<int, array<string, mixed>> $cats
	 * @param array<int, list<int>>            $kids
	 * @param array<string, mixed>             $c
	 */
	private static function pane( int $id, array $cats, array $kids, array $c, string $all, string $chev, bool $hidden = false ): string {
		$html     = ( self::$banners[ $id ] ?? '' ) . ( ! empty( $c['view_all'] ) ? '<a class="imm-cat-all" href="' . $cats[ $id ]['u'] . '">' . $all . ' ' . $cats[ $id ]['n'] . $chev . '</a>' : '' );
		$children = array_values( array_filter( (array) ( $kids[ $id ] ?? array() ), static fn( $k ) => self::visible( (int) $k, $cats, $c ) ) );
		if ( ! $children ) {
			// Sin subcategorías: la categoría misma, con su foto (el panel no queda vacío).
			return $html . self::grid( array( $id ), $cats, $c, $hidden );
		}
		$groups = ! empty( $c['groups'] ) ? array_filter( $children, static fn( $k ) => (bool) array_filter( (array) ( $kids[ $k ] ?? array() ), static fn( $g ) => self::visible( (int) $g, $cats, $c ) ) ) : array();
		$single = array_values( array_diff( $children, $groups ) );
		if ( $single ) {
			$html .= self::grid( $single, $cats, $c, $hidden );
		}
		foreach ( $groups as $k ) {
			$grand = array_values( array_filter( (array) $kids[ $k ], static fn( $g ) => self::visible( (int) $g, $cats, $c ) ) );
			$html .= '<div class="imm-cat-h"><a href="' . $cats[ $k ]['u'] . '">' . $cats[ $k ]['n'] . $chev . '</a></div>' . self::grid( $grand, $cats, $c, $hidden );
		}
		return $html;
	}

	/**
	 * Directorio con todo a la vista: los que tienen algo dentro, como título con su rejilla («Salud» y sus
	 * proyectos); los demás, juntos al principio.
	 *
	 * @param list<int>                        $roots
	 * @param array<int, array<string, mixed>> $cats
	 * @param array<int, list<int>>            $kids
	 * @param array<string, mixed>             $c
	 */
	private static function grouped( array $roots, array $cats, array $kids, array $c, string $chev ): string {
		$loose = array();
		$html  = '';
		foreach ( $roots as $id ) {
			$inside = array_values( array_filter( (array) ( $kids[ $id ] ?? array() ), static fn( $k ) => self::visible( (int) $k, $cats, $c ) ) );
			if ( ! $inside ) {
				$loose[] = $id;
				continue;
			}
			$html .= '<div class="imm-cat-h"><a href="' . $cats[ $id ]['u'] . '">' . $cats[ $id ]['n'] . $chev . '</a></div>' . self::grid( $inside, $cats, $c );
		}
		return ( $loose ? self::grid( $loose, $cats, $c ) : '' ) . $html;
	}

	/**
	 * Rejilla de categorías con foto.
	 *
	 * @param list<int>                         $ids
	 * @param array<int, array<string, mixed>>  $cats
	 * @param array<string, mixed>              $c
	 */
	private static function grid( array $ids, array $cats, array $c, bool $hidden = false ): string {
		$html = '<ul class="imm-cat-grid" role="list">';
		foreach ( $ids as $id ) {
			$t     = $cats[ $id ];
			$text  = isset( $t['d'] ) && 'cards' === ( $c['layout'] ?? '' ) ? '<small>' . $t['d'] . '</small>' : '';
			$html .= '<li><a class="imm-cat-i" href="' . $t['u'] . '">' . self::image( $t, $c, $hidden ) . '<span class="imm-cat-t">' . $t['n'] . $text . '</span></a></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Foto de una categoría (ancho y alto por CSS, sin saltos) o su inicial.
	 *
	 * @param array<string, mixed> $t
	 * @param array<string, mixed> $c
	 */
	private static function image( array $t, array $c, bool $hidden = false ): string {
		if ( empty( $c['images'] ) ) {
			return '';
		}
		if ( '' === $t['i'] ) {
			return '<span class="imm-cat-img" aria-hidden="true">' . $t['a'] . '</span>';
		}
		// En los paneles ocultos, lazy: el navegador no las pide hasta que se abre el panel.
		$lazy = $hidden || self::$images++ >= self::EAGER;
		$set  = '' !== $t['I'] ? ' srcset="' . $t['i'] . ' 150w, ' . $t['I'] . ' 300w" sizes="' . ( 'tiles' === ( $c['layout'] ?? '' ) ? 200 : ( 'cards' === ( $c['layout'] ?? '' ) ? 96 : 80 ) ) . 'px"' : '';
		return '<span class="imm-cat-img"><img src="' . $t['i'] . '"' . $set . ' alt="" width="150" height="150" decoding="async"' . ( $lazy ? ' loading="lazy"' : '' ) . '></span>';
	}

	/**
	 * @param array<int, array<string, mixed>> $cats
	 * @param array<string, mixed>             $c
	 */
	private static function visible( int $id, array $cats, array $c ): bool {
		$t = $cats[ $id ] ?? null;
		return $t && '' !== $t['u'] && ( empty( $c['hide_empty'] ) || $t['c'] > 0 );
	}

	private static function inner( string $html, string $start, string $end ): string {
		$a = strpos( $html, $start );
		$b = false === $a ? false : strpos( $html, $end, $a );
		return false === $a || false === $b ? '' : substr( $html, $a + strlen( $start ), $b - $a - strlen( $start ) );
	}

	/** Solo para las pruebas. */
	public static function reset(): void {
		self::$done = array();
	}
}
