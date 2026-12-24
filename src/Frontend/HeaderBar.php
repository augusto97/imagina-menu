<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Barra horizontal de escritorio: «☰ Todo» y las categorías del primer nivel, debajo de la cabecera
 * del tema (Amazon, Falabella). Aquí solo se decide dónde va; el HTML y su CSS ya están compilados.
 */
final class HeaderBar {

	/** Acción que cada tema dispara justo después de su cabecera (comprobadas en el código de cada tema). */
	private const HOOKS = array(
		'storefront'    => 'storefront_before_content',
		'astra'         => 'astra_header_after',
		'generatepress' => 'generate_after_header',
		'kadence'       => 'kadence_after_header',
		'blocksy'       => 'blocksy:header:after',
		'oceanwp'       => 'ocean_after_header',
		'neve'          => 'neve_after_header_wrapper_hook',
		'flatsome'      => 'flatsome_after_header',
	);

	/** Cabecera hecha con el constructor de temas de Elementor Pro, con cualquier tema. */
	private const ELEMENTOR = 'elementor/theme/after_do_header';

	private static bool $done = false;

	/** ¿Se conoce el sitio donde va en este tema? Si no, hay que poner el shortcode. */
	public static function placeable( string $template ): bool {
		return wp_is_block_theme() || isset( self::HOOKS[ $template ] ) || defined( 'ELEMENTOR_PRO_VERSION' );
	}

	public static function hooks(): void {
		if ( wp_is_block_theme() ) {
			add_filter( 'render_block_core/template-part', array( self::class, 'after_part' ), 20 );
			return;
		}
		$hook = self::HOOKS[ (string) get_template() ] ?? '';
		foreach ( array_filter( array( $hook, self::ELEMENTOR ) ) as $action ) {
			add_action( $action, array( self::class, 'output' ), 5 );
		}
	}

	/**
	 * Temas de bloques: después de la primera parte de plantilla que sea la cabecera.
	 *
	 * @param mixed $html
	 * @return mixed
	 */
	public static function after_part( $html ) {
		return is_string( $html ) && preg_match( '/^\s*<header[\s>]/', $html ) ? $html . self::render() : $html;
	}

	public static function output(): void {
		echo self::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML renderizado y escapado al compilar.
	}

	/** La barra, una vez por página. */
	public static function render(): string {
		if ( self::$done ) {
			return '';
		}
		$html       = Frontend::header_bar();
		self::$done = '' !== $html;
		return $html;
	}
}
