<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Páginas de directorio (todos los servicios, los proyectos por sector, las sedes, los temas del blog)
 * con [imagina_menu_directory id="…"]. Las crea el admin; si ya existe y sigue publicada, se reutiliza.
 */
final class DirectoryPage {

	/** Id del directorio => id de su página. */
	public const OPTION = 'imm_directory_pages';

	public static function shortcode( string $dir ): string {
		return '[imagina_menu_directory id="' . sanitize_key( $dir ) . '"]';
	}

	/**
	 * @return array{id: int, url: string, path: string, title: string, edit_url: string, created: bool}|\WP_Error
	 */
	public static function ensure( string $dir, string $title ): array|\WP_Error {
		$dir     = sanitize_key( $dir );
		$current = self::id( $dir );
		if ( $current > 0 ) {
			return self::describe( $current, false );
		}
		$title = '' !== $title ? $title : __( 'Directorio', 'imagina-menu' );
		$id    = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => wp_slash( $title ),
				'post_content' => wp_slash( '<!-- wp:shortcode -->' . self::shortcode( $dir ) . '<!-- /wp:shortcode -->' ),
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$pages         = self::pages();
		$pages[ $dir ] = (int) $id;
		update_option( self::OPTION, $pages, false );
		return self::describe( (int) $id, true );
	}

	/** Id de la página publicada de un directorio (0 si no hay). */
	public static function id( string $dir ): int {
		$id = self::pages()[ $dir ] ?? 0;
		return $id > 0 && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Página publicada con todo lo de cada tipo de contenido.
	 *
	 * @param array<string, mixed> $profile
	 * @return array<string, int>
	 */
	public static function by_type( array $profile ): array {
		$out = array();
		foreach ( $profile['directory']['enabled'] ? $profile['directory']['items'] : array() as $dir ) {
			$id = 0 === (int) $dir['parent'] ? self::id( (string) $dir['id'] ) : 0;
			if ( $id > 0 ) {
				$out[ (string) $dir['type'] ] ??= $id;
			}
		}
		return $out;
	}

	/** @return array<string, int> */
	public static function pages(): array {
		$pages = get_option( self::OPTION, array() );
		return is_array( $pages ) ? array_map( 'intval', $pages ) : array();
	}

	/** @return array<string, array{id: int, url: string, path: string, title: string, edit_url: string, created: bool}> */
	public static function all(): array {
		$out = array();
		foreach ( array_keys( self::pages() ) as $dir ) {
			$id = self::id( (string) $dir );
			if ( $id > 0 ) {
				$out[ (string) $dir ] = self::describe( $id, false );
			}
		}
		return $out;
	}

	/** @return array{id: int, url: string, path: string, title: string, edit_url: string, created: bool} */
	private static function describe( int $id, bool $created ): array {
		$url = (string) get_permalink( $id );
		return array(
			'id'       => $id,
			'url'      => $url,
			'path'     => wp_make_link_relative( $url ),
			'title'    => html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
			'created'  => $created,
		);
	}
}
