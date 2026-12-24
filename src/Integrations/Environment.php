<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

/** Detección del entorno para el admin (avisos y sugerencias). Solo se usa en el admin. */
final class Environment {

	/** Selectores del botón del menú móvil en temas populares. */
	/** En los temas de bloques, la cabecera y el botón los imprime WordPress: son iguales en todos. */
	private const BLOCK_HEADER = 'header.wp-block-template-part';
	private const BLOCK_TOGGLE = '.wp-block-navigation__responsive-container-open';

	private const THEME_SELECTORS = array(
		'astra'             => array( '.menu-toggle', '.ast-mobile-menu-trigger-minimal' ),
		'generatepress'     => array( '.menu-toggle' ),
		'kadence'           => array( '.menu-toggle-open' ),
		'blocksy'           => array( '[data-id="trigger"]' ),
		'hello-elementor'   => array( '.site-navigation-toggle', '.elementor-menu-toggle' ),
		'woodmart'          => array( '.wd-header-mobile-nav > a' ),
		'flatsome'          => array( '[data-open="#main-menu"]' ),
		'oceanwp'           => array( '.oceanwp-mobile-menu-icon a' ),
		'storefront'        => array( '.menu-toggle' ),
		'twentytwentyfive'  => array( self::BLOCK_TOGGLE ),
		'twentytwentyfour'  => array( self::BLOCK_TOGGLE ),
	);

	/** Cabecera de temas populares (para reemplazarla en celulares por la barra superior). */
	private const HEADER_SELECTORS = array(
		'astra'            => array( '#masthead' ),
		'generatepress'    => array( '.site-header' ),
		'kadence'          => array( '#masthead' ),
		'blocksy'          => array( 'header#header' ),
		'hello-elementor'  => array( '.elementor-location-header', '.site-header' ),
		'woodmart'         => array( '.whb-header' ),
		'flatsome'         => array( '#header' ),
		'oceanwp'          => array( '#site-header' ),
		'storefront'       => array( '#masthead' ),
		'twentytwentyfive' => array( self::BLOCK_HEADER ),
		'twentytwentyfour' => array( self::BLOCK_HEADER ),
	);

	/** Barra inferior propia de algunos temas de tienda: con la nuestra encima se ven dos. */
	private const BAR_SELECTORS = array(
		'storefront' => '.storefront-handheld-footer-bar',
		'woodmart'   => '.wd-toolbar',
	);

	/** Selector de la barra inferior del tema activo («» si no tiene una conocida). */
	public static function theme_bar(): string {
		return self::BAR_SELECTORS[ (string) get_template() ] ?? '';
	}

	/**
	 * Temas cuyo botón móvil existe siempre (verificado con Playwright). Hello Elementor no está:
	 * sin el constructor de cabeceras de Elementor no imprime botón de menú.
	 *
	 * @return list<string>
	 */
	public static function known_themes(): array {
		return array_values( array_diff( array_keys( self::THEME_SELECTORS ), array( 'hello-elementor' ) ) );
	}

	/** @return array<string, mixed> */
	public static function info(): array {
		$theme    = wp_get_theme();
		$template = (string) $theme->get_template();
		$blocks   = wp_is_block_theme();
		$menus    = array();
		$used     = MenuImport::used();
		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[] = array(
				'id'    => (int) $menu->term_id,
				'name'  => $menu->name,
				'count' => (int) $menu->count,
				'plugin' => $used[ (int) $menu->term_id ] ?? '', // Plugin de menú que lo muestra hoy.
			);
		}
		return array(
			'woo'              => class_exists( 'WooCommerce' ),
			'wp_menus'         => $menus,
			'theme'            => array(
				'name'      => $theme->get( 'Name' ),
				'template'  => $template,
				'bar'       => self::theme_bar(),
				'hbar'      => \ImaginaMenu\Frontend\HeaderBar::placeable( $template ), // Se sabe dónde va la barra horizontal.
				'selectors' => self::THEME_SELECTORS[ $template ] ?? array( $blocks ? self::BLOCK_TOGGLE : '.menu-toggle' ),
				// Elementor Pro (constructor de temas) usa .elementor-location-header con cualquier tema.
				'header_known' => $blocks || isset( self::HEADER_SELECTORS[ $template ] ),
				'header'    => array_values( array_unique( array_merge( self::HEADER_SELECTORS[ $template ] ?? array( $blocks ? self::BLOCK_HEADER : '.site-header' ), defined( 'ELEMENTOR_PRO_VERSION' ) ? array( '.elementor-location-header' ) : array() ) ) ),
			),
			'optimizers'       => self::optimizers(),
			'imagina_turbo'    => defined( 'ITB_VERSION' ),
			'wishlist'         => Wishlist::provider(),
			// Imagina Search es el plugin «Woo Smart Search» (carpeta woo-smart-search).
			'imagina_search'   => SmartSearch::active() ? SmartSearch::version() : '',
			'writable'         => wp_is_writable( WP_CONTENT_DIR ),
			'has_logo'         => (bool) get_theme_mod( 'custom_logo' ),
			'logo'             => (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ),
		);
	}

	/** @return list<array{name: string, advice: string}> */
	private static function optimizers(): array {
		$out = array();
		if ( defined( 'LSCWP_V' ) ) {
			$out[] = array(
				'name'   => 'LiteSpeed Cache',
				'advice' => 'Page Optimization → CSS Settings: si usas UCSS, agrega «.imm-» a la lista blanca de selectores (UCSS Selector Allowlist). El JS del menú puede retrasarse sin problema.',
			);
		}
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$out[] = array(
				'name'   => 'WP Rocket',
				'advice' => 'File Optimization → Remove Unused CSS: agrega «.imm-(.*)» en «CSS safelist». «Delay JavaScript execution» no afecta la apertura del menú.',
			);
		}
		if ( defined( 'PERFMATTERS_VERSION' ) ) {
			$out[] = array(
				'name'   => 'Perfmatters',
				'advice' => 'Assets → Remove Unused CSS: agrega «.imm-» en «Excluded Selectors».',
			);
		}
		if ( defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) ) {
			$out[] = array(
				'name'   => 'Autoptimize',
				'advice' => 'Excluye «imagina-menu» de la agregación de CSS: el archivo ya está minificado y es pequeño.',
			);
		}
		return $out;
	}
}
