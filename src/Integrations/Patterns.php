<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Patrones del editor de bloques: una cabecera con el botón del menú (para el editor del sitio, en
 * «Cabecera → Reemplazar») y la página de categorías. Son bloques normales: después se editan libremente.
 */
final class Patterns {

	public static function register(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}
		register_block_pattern_category( 'imagina-menu', array( 'label' => __( 'Imagina Menu', 'imagina-menu' ) ) );
		foreach ( self::all( class_exists( 'WooCommerce' ) ) as $name => $pattern ) {
			register_block_pattern( 'imagina-menu/' . $name, $pattern );
		}
	}

	/** @return array<string, array<string, mixed>> */
	public static function all( bool $woo ): array {
		$pad   = '"style":{"spacing":{"padding":{"top":"12px","bottom":"12px","left":"16px","right":"16px"},"blockGap":"12px"}}';
		$style = 'style="padding-top:12px;padding-right:16px;padding-bottom:12px;padding-left:16px"';
		$start = '<!-- wp:group {"align":"full",' . $pad . ',"layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"space-between"}} -->' . "\n"
			. '<div class="wp-block-group alignfull" ' . $style . '>'
			. '<!-- wp:group {"style":{"spacing":{"blockGap":"12px"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->' . "\n"
			. '<div class="wp-block-group"><!-- wp:imagina-menu/toggle /-->' . "\n\n"
			. '<!-- wp:site-logo {"width":40} /-->' . "\n\n"
			. '<!-- wp:site-title {"level":0} /--></div>' . "\n" . '<!-- /wp:group -->' . "\n\n";
		$end   = $woo
			? '<!-- wp:group {"style":{"spacing":{"blockGap":"4px"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->' . "\n"
				. '<div class="wp-block-group"><!-- wp:woocommerce/customer-account {"displayStyle":"icon_only"} /-->' . "\n\n"
				. '<!-- wp:woocommerce/mini-cart /--></div>' . "\n" . '<!-- /wp:group -->'
			: '<!-- wp:buttons -->' . "\n" . '<div class="wp-block-buttons"><!-- wp:button -->' . "\n"
				. '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/contacto/">' . esc_html__( 'Contacto', 'imagina-menu' ) . '</a></div>' . "\n"
				. '<!-- /wp:button --></div>' . "\n" . '<!-- /wp:buttons -->';
		$out = array(
			'cabecera' => array(
				'title'       => __( 'Cabecera con el botón del menú', 'imagina-menu' ),
				'description' => $woo ? __( 'Botón de Imagina Menu, logo, cuenta y carrito.', 'imagina-menu' ) : __( 'Botón de Imagina Menu, logo y un botón de contacto.', 'imagina-menu' ),
				'categories'  => array( 'imagina-menu', 'header' ),
				'keywords'    => array( 'menu', 'cabecera', 'header', 'imagina' ),
				'blockTypes'  => array( 'core/template-part/header' ),
				'content'     => $start . $end . '</div>' . "\n" . '<!-- /wp:group -->',
			),
		);
		if ( $woo ) {
			$out['categorias'] = array(
				'title'       => __( 'Todas las categorías', 'imagina-menu' ),
				'description' => __( 'Las categorías de la tienda con sus fotos (se activa en Imagina Menu → Página de categorías).', 'imagina-menu' ),
				'categories'  => array( 'imagina-menu' ),
				'keywords'    => array( 'categorias', 'tienda', 'imagina' ),
				'content'     => '<!-- wp:heading -->' . "\n" . '<h2 class="wp-block-heading">' . esc_html__( 'Categorías', 'imagina-menu' ) . '</h2>' . "\n" . '<!-- /wp:heading -->' . "\n\n"
					. '<!-- wp:shortcode -->' . "\n" . CatalogPage::SHORTCODE . "\n" . '<!-- /wp:shortcode -->',
			);
		}
		return $out;
	}
}
