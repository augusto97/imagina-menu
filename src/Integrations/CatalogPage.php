<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Página «Categorías» con todas las categorías de la tienda (como la pestaña «Categorías» de
 * AliExpress o Temu), para el botón «Categorías» de la barra inferior. La crea el admin con el
 * shortcode [imagina_menu_categories]; si ya existe y sigue publicada, se reutiliza.
 */
final class CatalogPage {

	public const OPTION = 'imm_catalog_page';

	public const SHORTCODE = '[imagina_menu_categories]';

	/**
	 * La página de categorías (existente o nueva).
	 *
	 * @return array{id: int, url: string, path: string, title: string, edit_url: string, created: bool}|\WP_Error
	 */
	public static function ensure(): array|\WP_Error {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new \WP_Error( 'imm_no_woo', __( 'La página de categorías necesita WooCommerce.', 'imagina-menu' ), array( 'status' => 400 ) );
		}
		$current = self::current();
		if ( $current ) {
			return $current;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Categorías', 'imagina-menu' ),
				'post_name'    => sanitize_title( _x( 'categorias', 'slug de la página de categorías', 'imagina-menu' ) ),
				'post_content' => '<!-- wp:shortcode -->' . self::SHORTCODE . '<!-- /wp:shortcode -->',
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_option( self::OPTION, (int) $id, false );
		return self::describe( (int) $id, true );
	}

	/**
	 * La página ya creada y publicada, o null.
	 *
	 * @return array{id: int, url: string, path: string, title: string, edit_url: string, created: bool}|null
	 */
	public static function current(): ?array {
		$id = self::id();
		return $id > 0 ? self::describe( $id, false ) : null;
	}

	/** Id de la página publicada (0 si no hay). */
	public static function id(): int {
		$id = (int) get_option( self::OPTION, 0 );
		return $id > 0 && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/** @return array{id: int, url: string, path: string, title: string, edit_url: string, created: bool} */
	private static function describe( int $id, bool $created ): array {
		$url = (string) get_permalink( $id );
		return array(
			'id'       => $id,
			'url'      => $url,
			'path'     => wp_make_link_relative( $url ),
			'title'    => get_the_title( $id ),
			'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
			'created'  => $created,
		);
	}
}
