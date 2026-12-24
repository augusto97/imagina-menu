<?php
declare(strict_types=1);

namespace ImaginaMenu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Nadie imita el menú desde una entrada.
 *
 * WordPress deja que un autor escriba <dialog id class data-*>: con los mismos identificadores del menú,
 * el botón «☰» de esa página abriría un panel falso. A quien WordPress ya le limpia el HTML (no tiene
 * unfiltered_html) se le quitan además los identificadores y los atributos reservados del plugin. Lo que
 * sí se puede usar es data-imm-open, que abre el menú desde cualquier botón.
 */
final class ContentGuard {

	private const ALLOWED = array( 'data-imm-open' );

	public static function boot(): void {
		add_filter( 'content_save_pre', array( self::class, 'save' ), 20 ); // Después de la limpieza de WordPress.
		add_filter( 'excerpt_save_pre', array( self::class, 'save' ), 20 );
	}

	/** El contenido llega con barras (como lo espera wp_insert_post). */
	public static function save( mixed $content ): mixed {
		if ( ! is_string( $content ) || false === stripos( $content, 'imm-' ) || false === has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			return $content;
		}
		return wp_slash( self::clean( wp_unslash( $content ) ) );
	}

	public static function clean( string $html ): string {
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$id = $tags->get_attribute( 'id' );
			if ( is_string( $id ) && 0 === stripos( ltrim( $id ), 'imm-' ) ) {
				$tags->remove_attribute( 'id' );
			}
			foreach ( $tags->get_attribute_names_with_prefix( 'data-imm-' ) ?? array() as $name ) {
				if ( ! in_array( $name, self::ALLOWED, true ) ) {
					$tags->remove_attribute( $name );
				}
			}
		}
		return $tags->get_updated_html();
	}
}
