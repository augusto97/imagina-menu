<?php
declare(strict_types=1);

namespace ImaginaMenu\Core;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Compiler;
use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Storage;
use ImaginaMenu\Integrations\SiteScan;
use ImaginaMenu\Model\Defaults;
use ImaginaMenu\Repository\MenuRepository;
use ImaginaMenu\Repository\ProfileRepository;
use ImaginaMenu\Repository\SettingsRepository;

/**
 * Activación, actualización y contenido inicial.
 *
 * Al activar por primera vez se crea un menú útil desde el minuto uno: si hay WooCommerce, sus
 * categorías; si el tema tiene un menú asignado, ese menú; si no, las páginas principales.
 */
final class Installer {

	public const VERSION_OPTION = 'imm_db_version';

	public static function activate(): void {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( Plugin::CAP ) ) {
			$role->add_cap( Plugin::CAP );
		}
		// Los CPT deben existir para crear el contenido inicial.
		Plugin::register_post_types();
		$profiles = new ProfileRepository();
		if ( ! $profiles->all() ) {
			self::seed();
		}
		self::compile();
	}

	/**
	 * Tabla de estadísticas y compilación con esta versión. La versión solo se guarda si salió bien: si
	 * no (carpeta sin permisos, disco lleno), se reintenta más tarde en lugar de quedar a medias.
	 */
	private static function compile(): void {
		\ImaginaMenu\Analytics\Stats::install();
		Health::wait();
		$state = Plugin::compiler()->publish();
		if ( ! empty( $state['ok'] ) && empty( $state['queued'] ) ) {
			update_option( self::VERSION_OPTION, IMM_VERSION, false );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'imm_recompile' );
		wp_clear_scheduled_hook( 'imm_upgrade' );
		wp_clear_scheduled_hook( Compiler::DAILY );
		wp_clear_scheduled_hook( \ImaginaMenu\Analytics\Stats::CRON );
		wp_clear_scheduled_hook( Schedule::HOOK ); // Al reactivar, la compilación vuelve a agendar las campañas.
		// Sin config compilada, el frontend no imprime nada aunque quede un caché de opcode.
		\ImaginaMenu\Integrations\CachePurge::purge_all();
	}

	/**
	 * Tras actualizar el plugin: recompilar con el nuevo CSS, JS y plantillas. También repara lo que
	 * falte (archivos borrados, sitio mudado de dominio). La llaman el admin y WP-Cron.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) === IMM_VERSION ) {
			if ( '' !== Health::issue() ) {
				Health::repair();
			} elseif ( Compiler::is_dirty() && ! wp_next_scheduled( 'imm_recompile' ) ) {
				wp_schedule_single_event( time(), 'imm_recompile' );
			}
			return;
		}
		if ( Health::waiting() || ! Lock::acquire( 'imm_upgrade_lock', 2 * MINUTE_IN_SECONDS ) ) {
			return; // Falló hace poco, o la está haciendo otro proceso.
		}
		try {
			$role = get_role( 'administrator' );
			if ( $role && ! $role->has_cap( Plugin::CAP ) ) {
				$role->add_cap( Plugin::CAP );
			}
			if ( ! ( new ProfileRepository() )->all() ) {
				self::seed();
			}
			self::compile();
		} finally {
			Lock::release( 'imm_upgrade_lock' );
		}
	}

	public static function seed(): void {
		$woo     = class_exists( 'WooCommerce' );
		$menus   = new MenuRepository();
		$menu_id = $menus->create(
			array(
				'title' => __( 'Menú móvil', 'imagina-menu' ),
				'items' => self::seed_items( $woo ),
			)
		);

		$profile                         = Defaults::profile();
		$profile['title']                = __( 'Predeterminado', 'imagina-menu' );
		$profile['drawer']['menu_id']    = $menu_id;
		$profile['drawer']['footer_links'] = self::seed_footer( $woo );
		$profile['bottom_bar']['enabled'] = $woo;
		$profile['bottom_bar']['items']   = Defaults::suggested_bottom_items( $woo );
		$profile['bottom_bar']['hide_theme'] = \ImaginaMenu\Integrations\Environment::theme_bar();
		if ( ! $woo ) {
			// Sin tienda, casi nadie inicia sesión: la cuenta y el carrito estorban. Se activan cuando se quieran.
			$profile['drawer']['account']  = false;
			$contact                       = self::contact_page();
			$profile['app_bar']['actions'] = $contact > 0 ? array(
				array_merge(
					Defaults::app_bar_action(),
					array(
						'id'    => 'ab_contact',
						'style' => 'button',
						'icon'  => '',
						'label' => get_the_title( $contact ),
						'url'   => (string) get_permalink( $contact ),
					)
				),
			) : array();
		}
		if ( self::logo_needs_light_header( (int) get_theme_mod( 'custom_logo' ), $profile['design']['tokens']['head_bg'] ) ) {
			$profile['design']['tokens'] = array_merge(
				$profile['design']['tokens'],
				array(
					'head_bg'  => '#ffffff',
					'head_bg2' => '#f4f4f5',
					'head_fg'  => '#18181b',
				)
			);
		}
		$profile['search']['placeholder'] = $woo ? __( 'Buscar productos…', 'imagina-menu' ) : __( 'Buscar…', 'imagina-menu' );
		$profile['search']['popular']     = self::seed_popular( $woo );

		// Si conocemos el botón del menú móvil del tema, ese botón abre nuestro panel (sin botón flotante extra).
		$env = \ImaginaMenu\Integrations\Environment::info();
		if ( in_array( $env['theme']['template'], \ImaginaMenu\Integrations\Environment::known_themes(), true ) ) {
			$profile['trigger']['mode']     = 'theme_selector';
			$profile['trigger']['selector'] = implode( ', ', $env['theme']['selectors'] );
		}
		( new ProfileRepository() )->create( $profile );

		( new SettingsRepository() )->save( array() );
	}

	/** @return list<array<string, mixed>> */
	private static function seed_items( bool $woo ): array {
		$items = array();
		if ( $woo ) {
			$shop = (int) get_option( 'woocommerce_shop_page_id' );
			if ( $shop > 0 ) {
				$items[] = array(
					'label'  => __( 'Todos los productos', 'imagina-menu' ),
					'icon'   => 'store',
					'object' => array( 'kind' => 'post', 'id' => $shop, 'type' => 'page' ),
				);
			}
			$items[] = array( 'type' => 'heading', 'label' => __( 'Comprar por categoría', 'imagina-menu' ) );
			$items[] = array(
				'type'   => 'source',
				'source' => array( 'kind' => 'woo_categories', 'depth' => 3, 'with_images' => true ),
			);
			return $items;
		}

		$menu_id = self::site_menu();
		if ( $menu_id > 0 ) {
			$items[] = array(
				'type'   => 'source',
				'source' => array( 'kind' => 'wp_menu', 'menu_id' => $menu_id, 'depth' => 4 ),
			);
			return $items;
		}

		$items[] = array(
			'label' => __( 'Inicio', 'imagina-menu' ),
			'icon'  => 'house',
			'url'   => '/',
		);
		$pages = self::seed_pages( 0, 8 );
		$types = array();
		// Servicios, proyectos o sedes que son un tipo de contenido: se llenan solos con lo que se publique.
		foreach ( array_slice( SiteScan::types(), 0, 4 ) as $type ) {
			$inside = array(
				'type'   => 'source',
				'source' => '' !== $type['taxonomy']
					? array( 'kind' => 'taxonomy', 'taxonomy' => $type['taxonomy'], 'depth' => 2, 'limit' => 20 )
					: array( 'kind' => 'posts', 'post_type' => $type['slug'], 'depth' => 2, 'limit' => 20 ),
			);
			$icon   = SiteScan::icon( $type['role'] );
			$at     = array_search( $icon, array_column( $pages, 'icon' ), true );
			if ( false === $at ) {
				$types[] = array( 'label' => $type['label'], 'icon' => $icon, 'url' => $type['archive'], 'children' => array( $inside ) );
			} elseif ( ! $pages[ $at ]['children'] ) {
				$pages[ $at ]['children'] = array( $inside ); // Su página ya está en el menú.
			}
		}
		return array_merge( $items, $types, $pages );
	}

	/**
	 * Páginas del sitio con sus subpáginas (Servicios → Ortodoncia…), sin la portada ni los textos legales.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function seed_pages( int $parent, int $limit, int $depth = 1 ): array {
		$pages = get_pages(
			array(
				'parent'      => $parent,
				'sort_column' => 'menu_order,post_title',
				'number'      => $limit,
				'exclude'     => array_filter( array( (int) get_option( 'page_on_front' ), (int) get_option( 'wp_page_for_privacy_policy' ) ) ),
			)
		);
		$items = array();
		foreach ( is_array( $pages ) ? $pages : array() as $page ) {
			if ( preg_match( '/^(politica|privac|aviso-legal|terminos|terms|cookie|sample-page|pagina-(de-)?ejemplo)/', $page->post_name ) ) {
				continue; // Los textos legales van en el pie de la página y la de ejemplo de WordPress sobra.
			}
			$icon    = (int) get_option( 'page_for_posts' ) === $page->ID ? 'newspaper' : SiteScan::icon( SiteScan::page_role( $page->post_name, $page->post_title ) );
			$items[] = array(
				'icon'     => 1 === $depth ? $icon : '',
				'label'    => $page->post_title,
				'object'   => array( 'kind' => 'post', 'id' => $page->ID, 'type' => 'page' ),
				'children' => $depth < 3 ? self::seed_pages( $page->ID, 20, $depth + 1 ) : array(),
			);
		}
		return $items;
	}

	/** El menú principal del sitio: el asignado a una ubicación del tema o, si no hay, el que tiene más enlaces. */
	private static function site_menu(): int {
		$locations = array_filter( get_nav_menu_locations() );
		$menu_id   = (int) ( $locations['primary'] ?? $locations['menu-1'] ?? ( $locations ? reset( $locations ) : 0 ) );
		if ( $menu_id > 0 && wp_get_nav_menu_object( $menu_id ) ) {
			return $menu_id;
		}
		$best = 0;
		$max  = 1; // Un menú con un solo enlace no sirve de menú principal.
		foreach ( wp_get_nav_menus() as $menu ) {
			if ( (int) $menu->count > $max ) {
				$best = (int) $menu->term_id;
				$max  = (int) $menu->count;
			}
		}
		return $best;
	}

	/**
	 * ¿El logo del sitio se pierde sobre la cabecera oscura inicial del panel? Mira una muestra de sus píxeles:
	 * uno oscuro o de color necesita cabecera blanca, igual que uno con fondo claro propio (JPG).
	 */
	private static function logo_needs_light_header( int $logo, string $head ): bool {
		$file = $logo > 0 ? (string) get_attached_file( $logo ) : '';
		if ( '' === $file || ! function_exists( 'imagecreatefromstring' ) || ! is_readable( $file ) || filesize( $file ) > 2 * MB_IN_BYTES ) {
			return false;
		}
		$size = wp_getimagesize( $file );
		if ( ! is_array( $size ) || $size[0] * $size[1] > 4000000 || $size[0] < 1 || $size[1] < 1 ) {
			return false; // SVG o demasiado grande para abrirla aquí: se queda como está.
		}
		$image = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( false === $image ) {
			return false;
		}
		imagepalettetotruecolor( $image );
		$color = static fn( int $x, int $y ): array => array( ( ( $c = (int) imagecolorat( $image, $x, $y ) ) >> 24 ) & 127, sprintf( '#%06x', $c & 0xffffff ) );
		[ $alpha, $corner ] = $color( 0, 0 );
		if ( $alpha < 32 ) {
			return CssBuilder::contrast( $corner, '#000000' ) > 10; // Con fondo propio: manda ese fondo.
		}
		$seen = 0;
		$lost = 0;
		for ( $i = 0; $i < 1600; $i++ ) {
			[ $alpha, $hex ] = $color( intdiv( ( $i % 40 ) * $size[0], 40 ), intdiv( intdiv( $i, 40 ) * $size[1], 40 ) );
			if ( $alpha < 64 ) {
				++$seen;
				$lost += CssBuilder::contrast( $hex, $head ) < 4.5 ? 1 : 0;
			}
		}
		return $seen > 0 && $lost / $seen > .25;
	}

	/** Página de contacto publicada, por su dirección habitual (0 si no hay). */
	private static function contact_page(): int {
		foreach ( array( 'contacto', 'contactenos', 'contactanos', 'contact', 'contact-us' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
				return $page->ID;
			}
		}
		return 0;
	}

	/** @return list<string> */
	private static function seed_popular( bool $woo ): array {
		if ( ! $woo ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => 0,
				'hide_empty' => true,
				'number'     => 5,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			)
		);
		return is_array( $terms ) ? array_values( array_map( static fn( $t ) => $t->name, $terms ) ) : array();
	}

	/** @return list<array{label: string, url: string, icon: string}> */
	private static function seed_footer( bool $woo ): array {
		if ( ! $woo ) {
			return array();
		}
		$links   = array();
		$account = (int) get_option( 'woocommerce_myaccount_page_id' );
		if ( $account > 0 ) {
			$links[] = array(
				'label' => __( 'Mis pedidos', 'imagina-menu' ),
				'url'   => (string) wc_get_endpoint_url( 'orders', '', (string) get_permalink( $account ) ),
				'icon'  => 'package',
			);
		}
		$contact = self::contact_page();
		if ( $contact > 0 ) {
			$links[] = array(
				'label' => __( 'Ayuda y contacto', 'imagina-menu' ),
				'url'   => (string) get_permalink( $contact ),
				'icon'  => 'circle-help',
			);
		}
		return $links;
	}

	/** Desinstalación (la llama uninstall.php si el usuario lo pidió en Ajustes). */
	public static function uninstall(): void {
		\ImaginaMenu\Repository\JsonPostRepository::allow_writes( true );
		foreach ( array( MenuRepository::POST_TYPE, ProfileRepository::POST_TYPE ) as $type ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
			}
		}
		// La página de categorías solo tiene el shortcode del plugin: sin él mostraría «[imagina_menu_categories]».
		$catalog = \ImaginaMenu\Integrations\CatalogPage::id();
		if ( $catalog > 0 && \ImaginaMenu\Integrations\CatalogPage::SHORTCODE === trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $catalog ) ) ) ) {
			wp_trash_post( $catalog ); // A la papelera: se puede recuperar.
		}
		foreach ( \ImaginaMenu\Integrations\DirectoryPage::pages() as $dir => $page ) {
			if ( 'page' === get_post_type( $page ) && \ImaginaMenu\Integrations\DirectoryPage::shortcode( (string) $dir ) === trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $page ) ) ) ) {
				wp_trash_post( $page );
			}
		}
		foreach ( array( SettingsRepository::OPTION, Compiler::STATE_OPTION, Compiler::DIRTY_OPTION, Compiler::REFS_OPTION, Compiler::PENDING_OPTION, self::VERSION_OPTION, \ImaginaMenu\Repository\IconRepository::OPTION, \ImaginaMenu\Repository\StyleRepository::OPTION, 'imm_labels', 'imm_i18n_strings', Storage::POINTER_OPTION, 'imm_draft_rev', 'imm_upgrade_lock', 'imm_compile_lock', 'imm_write_lock', 'imm_purges', \ImaginaMenu\Analytics\Stats::DAY_OPTION, \ImaginaMenu\Integrations\OffersPage::OPTION, \ImaginaMenu\Integrations\CatalogPage::OPTION, \ImaginaMenu\Integrations\DirectoryPage::OPTION ) as $option ) {
			delete_option( $option );
		}
		// La página «Ofertas» (si se creó) es contenido del sitio: se conserva.
		foreach ( array( 'imm_recompile', 'imm_upgrade', Compiler::DAILY, Schedule::HOOK, \ImaginaMenu\Integrations\CachePurge::HOOK ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
		global $wpdb;
		// Vistas previas del admin que aún no vencían.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_imm\\_%' OR option_name LIKE '\\_transient\\_timeout\\_imm\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'DROP TABLE IF EXISTS ' . \ImaginaMenu\Analytics\Stats::table() . ', ' . \ImaginaMenu\Analytics\Stats::terms_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuerySchemaChange
		wp_clear_scheduled_hook( \ImaginaMenu\Analytics\Stats::CRON );
		Health::clear();
		Storage::delete_all();
		// El permiso puede haberse dado a otros roles (gestor de tienda, editor…).
		foreach ( wp_roles()->role_objects as $role ) {
			if ( $role->has_cap( Plugin::CAP ) ) {
				$role->remove_cap( Plugin::CAP );
			}
		}
	}
}
