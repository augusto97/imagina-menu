<?php
declare(strict_types=1);

namespace ImaginaMenu\Core;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Compiler;

/**
 * Detecta cambios fuera del plugin que alteran el menú compilado (un menú de WordPress sincronizado,
 * una categoría renombrada, reordenada o que recibe su primer producto, el logo, la dirección del
 * sitio…) y programa una recompilación en segundo plano. Mientras tanto se sigue sirviendo la
 * compilación anterior. Lo que no avisa lo recoge la recompilación diaria (Compiler::DAILY).
 *
 * Los parámetros no se tipan de forma estricta: otros plugins disparan estos eventos con menos
 * argumentos o con números como texto, y un error aquí les rompería el guardado.
 */
final class Invalidator {

	/** Opciones que cambian enlaces o textos del menú. */
	private const OPTIONS = array(
		'home',
		'siteurl',
		'blogname',
		'site_logo',
		'permalink_structure',
		'category_base',
		'tag_base',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'timezone_string',
		'gmt_offset',
		'WPLANG',
		'default_product_cat',
		'woocommerce_permalinks',
		'woocommerce_shop_page_id',
		'woocommerce_cart_page_id',
		'woocommerce_myaccount_page_id',
		'woocommerce_enable_myaccount_registration',
		'users_can_register',
	);

	/** Datos de una categoría que salen en el menú: el orden (arrastrar en WooCommerce) y la foto. */
	private const TERM_META = array( 'order', 'thumbnail_id' );

	private static float $marked = 0.0;

	/** @var array<int, bool> Términos que estaban vacíos antes de recontar. */
	private static array $was_empty = array();

	public static function boot(): void {
		foreach ( array( 'switch_theme', 'customize_save_after', 'activated_plugin', 'deactivated_plugin' ) as $hook ) {
			add_action( $hook, array( self::class, 'dirty' ), 10, 0 );
		}
		foreach ( self::OPTIONS as $option ) {
			add_action( 'update_option_' . $option, array( self::class, 'dirty' ), 10, 0 );
			add_action( 'add_option_' . $option, array( self::class, 'dirty' ), 10, 0 );
		}
		add_action( 'updated_option', array( self::class, 'theme_mods' ), 10, 3 );
		add_action( 'wp_update_nav_menu', array( self::class, 'nav_menu' ) );
		add_action( 'wp_delete_nav_menu', array( self::class, 'nav_menu' ) );
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( self::class, 'term' ), 10, 3 );
		}
		foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'term_meta' ), 10, 3 );
		}
		add_action( 'edit_term_taxonomy', array( self::class, 'before_count' ), 10, 2 );
		add_action( 'edited_term_taxonomy', array( self::class, 'after_count' ), 10, 2 );
		add_action( 'post_updated', array( self::class, 'post_updated' ), 10, 3 );
		add_action( 'transition_post_status', array( self::class, 'post_status' ), 10, 3 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'post_photo' ), 10, 3 );
		}
		add_action( 'set_object_terms', array( self::class, 'post_terms' ), 10, 6 );
		add_action( 'pll_save_post', array( self::class, 'translated_post' ), 10, 3 );
	}

	/** Polylang: una página del menú recibe (o cambia) su traducción. */
	public static function translated_post( mixed $id = 0, mixed $post = null, mixed $translations = array() ): void {
		if ( $post instanceof \WP_Post && 'publish' === $post->post_status && is_array( $translations ) && count( $translations ) > 1 ) {
			$refs = self::refs()['posts'];
			// Las que el menú ya conoce avisan por su cuenta si cambian (post_updated).
			if ( ! in_array( (int) $id, $refs, true ) && array_intersect( array_map( 'intval', $translations ), $refs ) ) {
				self::dirty();
			}
		}
	}

	/** @return array{posts: list<int>, taxonomies: list<string>, menus: list<int>, post_types: list<string>} */
	private static function refs(): array {
		$refs = get_option( Compiler::REFS_OPTION, array() );
		return array(
			'posts'      => array_map( 'intval', (array) ( $refs['posts'] ?? array() ) ),
			'taxonomies' => array_map( 'strval', (array) ( $refs['taxonomies'] ?? array() ) ),
			'menus'      => array_map( 'intval', (array) ( $refs['menus'] ?? array() ) ),
			'post_types' => array_map( 'strval', (array) ( $refs['post_types'] ?? array() ) ),
		);
	}

	private static function uses_taxonomy( mixed $taxonomy ): bool {
		return is_string( $taxonomy ) && '' !== $taxonomy && in_array( $taxonomy, self::refs()['taxonomies'], true );
	}

	/** El logo puede cambiar sin pasar por el Personalizador (editor del sitio, importadores, WP-CLI). */
	public static function theme_mods( mixed $option = '', mixed $old = null, mixed $value = null ): void {
		if ( is_string( $option ) && str_starts_with( $option, 'theme_mods_' ) && ( is_array( $old ) ? $old['custom_logo'] ?? 0 : 0 ) !== ( is_array( $value ) ? $value['custom_logo'] ?? 0 : 0 ) ) {
			self::dirty();
		}
	}

	/**
	 * Fuentes de entradas, páginas o contenido propio: publicar, despublicar o borrar algo de ese
	 * tipo cambia la lista del menú.
	 */
	public static function post_status( mixed $new_status = '', mixed $old_status = '', mixed $post = null ): void {
		if ( ! $post instanceof \WP_Post || $new_status === $old_status || ( 'publish' !== $new_status && 'publish' !== $old_status ) ) {
			return;
		}
		if ( in_array( $post->post_type, self::refs()['post_types'], true ) ) {
			self::dirty();
		}
	}

	/** La foto de un servicio o proyecto que sale en una sección o en un directorio. */
	public static function post_photo( mixed $meta_id = 0, mixed $post_id = 0, mixed $key = '' ): void {
		if ( '_thumbnail_id' === $key && in_array( (int) $post_id, self::refs()['posts'], true ) ) {
			self::dirty();
		}
	}

	/** Un proyecto pasa a otro sector: cambia de grupo en su directorio. */
	public static function post_terms( mixed $post_id = 0, mixed $terms = array(), mixed $tt_ids = array(), mixed $taxonomy = '', mixed $append = false, mixed $old = array() ): void {
		if ( 'product_visibility' === $taxonomy && is_array( $tt_ids ) && is_array( $old ) ) {
			self::product_visibility( array_map( 'intval', $tt_ids ), array_map( 'intval', $old ), (bool) $append );
			return;
		}
		if ( ! is_array( $tt_ids ) || ! is_array( $old ) || ! in_array( (int) $post_id, self::refs()['posts'], true ) || ! self::uses_taxonomy( $taxonomy ) ) {
			return;
		}
		$tt_ids = array_map( 'intval', $tt_ids );
		$old    = array_map( 'intval', $old );
		if ( array_diff( $tt_ids, $old ) || ( ! $append && array_diff( $old, $tt_ids ) ) ) {
			self::dirty();
		}
	}

	/**
	 * Un producto se oculta del catálogo o vuelve a él. WooCommerce guarda ahí también las existencias y la
	 * calificación: esos cambios (cada venta, cada reseña) no recompilan nada.
	 *
	 * @param list<int> $now
	 * @param list<int> $old
	 */
	private static function product_visibility( array $now, array $old, bool $append ): void {
		$hidden = function_exists( 'wc_get_product_visibility_term_ids' ) ? (int) ( wc_get_product_visibility_term_ids()['exclude-from-catalog'] ?? 0 ) : 0;
		$was    = in_array( $hidden, $old, true );
		$is     = in_array( $hidden, $now, true ) || ( $append && $was );
		if ( $hidden > 0 && $was !== $is && in_array( 'product', self::refs()['post_types'], true ) ) {
			self::dirty();
		}
	}

	public static function nav_menu( mixed $menu_id = 0 ): void {
		if ( in_array( (int) $menu_id, self::refs()['menus'], true ) ) {
			self::dirty();
		}
	}

	public static function term( mixed $term_id = 0, mixed $tt_id = 0, mixed $taxonomy = '' ): void {
		if ( self::uses_taxonomy( $taxonomy ) ) {
			self::dirty();
		}
	}

	public static function term_meta( mixed $meta_id = 0, mixed $term_id = 0, mixed $key = '' ): void {
		if ( ! in_array( $key, self::TERM_META, true ) ) {
			return;
		}
		$term = get_term( (int) $term_id );
		if ( $term instanceof \WP_Term && self::uses_taxonomy( $term->taxonomy ) ) {
			self::dirty();
		}
	}

	/**
	 * Las categorías vacías no salen en el menú: solo importa cuando una pasa de vacía a tener algo o
	 * al revés (no cada producto que entra o sale).
	 */
	public static function before_count( mixed $tt_id = 0, mixed $taxonomy = '' ): void {
		if ( self::uses_taxonomy( $taxonomy ) ) {
			self::$was_empty[ (int) $tt_id ] = self::is_empty( (int) $tt_id );
		}
	}

	public static function after_count( mixed $tt_id = 0, mixed $taxonomy = '' ): void {
		$tt_id = (int) $tt_id;
		if ( isset( self::$was_empty[ $tt_id ] ) ) {
			if ( self::$was_empty[ $tt_id ] !== self::is_empty( $tt_id ) ) {
				self::dirty();
			}
			unset( self::$was_empty[ $tt_id ] );
		}
	}

	private static function is_empty( int $tt_id ): bool {
		global $wpdb;
		return 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT count FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $tt_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- el valor en este instante, no el de la caché.
	}

	public static function dirty(): void {
		// En una importación larga llegan miles de avisos: una marca cada pocos segundos basta (cada
		// marca es nueva, para que una compilación en curso no borre la de un cambio posterior).
		if ( microtime( true ) - self::$marked < 5 && Compiler::is_dirty() ) {
			return;
		}
		self::$marked = microtime( true );
		Compiler::mark_dirty();
		if ( ! wp_next_scheduled( 'imm_recompile' ) ) {
			// Como mucho una por minuto: cada una puede vaciar la caché de todo el sitio.
			$state = get_option( Compiler::STATE_OPTION, array() );
			$last  = is_array( $state ) ? (int) ( $state['time'] ?? 0 ) : 0;
			wp_schedule_single_event( max( time() + 5, min( $last + MINUTE_IN_SECONDS, time() + MINUTE_IN_SECONDS ) ), 'imm_recompile' );
		}
	}

	/** Solo si cambió algo que sale en un menú: título, slug, estado o contraseña. */
	public static function post_updated( mixed $id = 0, mixed $after = null, mixed $before = null ): void {
		if ( ! $after instanceof \WP_Post || ! $before instanceof \WP_Post || in_array( $after->post_type, array( 'imm_menu', 'imm_profile', 'revision', 'nav_menu_item' ), true ) ) {
			return;
		}
		$refs = self::refs();
		if ( in_array( (int) $id, $refs['posts'], true ) && ( $after->post_title !== $before->post_title || $after->post_name !== $before->post_name || $after->post_status !== $before->post_status || $after->post_password !== $before->post_password || $after->post_parent !== $before->post_parent ) ) {
			self::dirty();
			return;
		}
		// En una fuente de contenido también cuentan el orden y la página padre.
		if ( in_array( $after->post_type, $refs['post_types'], true ) && 'publish' === $after->post_status && ( $after->menu_order !== $before->menu_order || $after->post_parent !== $before->post_parent ) ) {
			self::dirty();
		}
	}
}
