<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * v0.6.0: ficha de producto (barra de compra y cabecera sobre las fotos).
 */
final class ProductModuleTest extends TestCase {

	private const SITE = array(
		'name'             => 'Tienda',
		'logo'             => '',
		'home_url'         => 'https://tienda.test/',
		'account_url'      => 'https://tienda.test/mi-cuenta/',
		'cart_url'         => 'https://tienda.test/carrito/',
		'wishlist_url'     => '',
		'search_post_type' => 'product',
		'breakpoint'       => 1024,
	);

	private static function profile( array $product = array(), array $extra = array() ): array {
		return Normalizer::profile( array_merge( array( 'product' => array_merge( array( 'enabled' => true ), $product ) ), $extra ) );
	}

	/** @return array<string, string> */
	private static function parts( array $profile, array $site = array() ): array {
		return ( new Renderer( $profile, array_merge( self::SITE, $site ) ) )->render( array() );
	}

	private static function dist( string $file ): string {
		return trim( (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/dist/' . $file ) );
	}

	public function test_defaults_and_normalization(): void {
		$p = Normalizer::profile( array() )['product'];
		$this->assertFalse( $p['enabled'], 'Opcional: apagado por defecto' );
		$this->assertSame( array( 'scroll', true, 'none', array(), 'bar', 'normal' ), array( $p['bar'], $p['price'], $p['second'], $p['icons'], $p['shape'], $p['header'] ) );

		$p = self::profile(
			array(
				'bar'       => 'magic',
				'icons'     => array( 'cart', 'rocket', 'whatsapp', 'share' ),
				'whatsapp'  => '+57 300 123 4567',
				'add_label' => str_repeat( 'x', 50 ),
				'colors'    => array( 'add_bg' => 'red' ),
			)
		)['product'];
		$this->assertSame( 'scroll', $p['bar'] );
		$this->assertSame( array( 'cart', 'whatsapp' ), $p['icons'], 'Hasta 2 y de la lista' );
		$this->assertSame( '573001234567', $p['whatsapp'] );
		$this->assertSame( 30, mb_strlen( $p['add_label'] ) );
		$this->assertSame( '#f97316', $p['colors']['add_bg'] );
	}

	public function test_buy_bar_markup(): void {
		$this->assertSame( '', self::parts( Normalizer::profile( array() ) )['buy'], 'Apagado: nada' );
		$this->assertSame( '', self::parts( self::profile( array( 'bar' => 'none' ) ) )['buy'] );
		$this->assertSame( '', self::parts( self::profile(), array( 'cart_url' => '' ) )['buy'], 'Sin WooCommerce: nada' );

		$bar = self::parts( self::profile( array( 'second' => 'buy_now', 'icons' => array( 'cart' ) ) ) )['buy'];
		$this->assertStringContainsString( 'class="imm-buy imm-buy--bar imm-buy--scroll imm-buy--full' . Renderer::P_STATE . '"', $bar, 'Precio y dos botones: versión compacta' );
		$this->assertStringContainsString( 'class="imm-buy imm-buy--bar imm-buy--scroll' . Renderer::P_STATE . '"', self::parts( self::profile() )['buy'] );
		$this->assertStringContainsString( 'data-mode="scroll"', $bar );
		$this->assertStringContainsString( Renderer::P_PRICE, $bar );
		$this->assertStringContainsString( 'href="' . Renderer::P_ADD . '" rel="nofollow" data-imm-add>Agregar al carrito</a>', $bar, 'Sin JS: un enlace real' );
		$this->assertStringContainsString( 'href="' . Renderer::P_BUY . '" rel="nofollow" data-imm-buy>Comprar ahora</a>', $bar );
		$this->assertStringContainsString( Renderer::P_OOS_ON, $bar, 'El «Agotado» va listo para cambiarse en cada visita' );
		$this->assertStringContainsString( 'data-imm-count="cart"', $bar );

		// WhatsApp: el número del panel si la ficha no tiene uno, con el producto en el mensaje.
		$wa = self::parts( self::profile( array( 'second' => 'whatsapp' ), array( 'drawer' => array( 'whatsapp' => array( 'number' => '573001112233' ) ) ) ) )['buy'];
		$this->assertStringContainsString( 'https://wa.me/573001112233?text=Hola%2C%20me%20interesa%20' . Renderer::PAGE_TITLE_TOKEN, $wa );
		$this->assertStringNotContainsString( 'data-imm-buy', $wa );
		// Sin número, sin botón de WhatsApp.
		$this->assertStringNotContainsString( 'wa.me', self::parts( self::profile( array( 'second' => 'whatsapp', 'icons' => array( 'whatsapp' ) ) ) )['buy'] );
	}

	public function test_product_head_needs_the_app_bar(): void {
		$this->assertSame( '', self::parts( self::profile( array( 'header' => 'transparent' ) ) )['prodhead'] );
		$parts = self::parts( self::profile( array( 'header' => 'transparent' ), array( 'app_bar' => array( 'enabled' => true, 'search' => false ) ) ) );
		$head  = $parts['prodhead'];
		$this->assertStringContainsString( 'href="' . Renderer::P_BACK . '" data-imm-back', $head, 'Sin JS vuelve a la categoría' );
		$this->assertStringContainsString( Renderer::P_TITLE, $head );
		$this->assertStringContainsString( 'data-imm-share hidden', $head, 'Compartir solo con JS' );
		$this->assertStringContainsString( 'popovertarget="imm-search"', $head );
		$this->assertNotSame( '', $parts['search'], 'Su botón de buscar necesita el buscador' );
		$this->assertStringNotContainsString( '<use', $head, 'Iconos en línea (primer pintado)' );
	}

	public function test_product_css_only_when_used(): void {
		$settings = Normalizer::settings( array() );
		$this->assertSame( '', CssBuilder::build( Normalizer::profile( array() ), $settings )['product'] );
		$css = CssBuilder::build( self::profile(), $settings )['product'];
		$this->assertStringContainsString( self::dist( 'product.css' ), $css );
		$this->assertStringNotContainsString( self::dist( 'product-head.css' ), $css, 'Sin cabecera transparente' );
		$this->assertStringStartsWith( '@media (max-width:1024px){', $css, 'Solo en celulares' );
		$this->assertStringContainsString( '@media (min-width:1025px){.imm-buy,.imm-ph{display:none!important}}', $css );
		$this->assertStringNotContainsString( self::dist( 'product.css' ), CssBuilder::build( self::profile(), $settings )['critical'], 'No va en el CSS de todas las páginas' );

		$head = CssBuilder::build( self::profile( array( 'header' => 'transparent', 'custom_colors' => true, 'colors' => array( 'add_bg' => '#16a34a' ) ), array( 'app_bar' => array( 'enabled' => true ) ) ), $settings )['product'];
		$this->assertStringContainsString( self::dist( 'product-head.css' ), $head );
		$this->assertStringContainsString( '--imm-buy-ab:#16a34a', $head );
	}

	public function test_breadcrumbs_hidden_only_with_the_transparent_head(): void {
		$settings = Normalizer::settings( array() );
		$crumbs   = 'body.single-product :is(.woocommerce-breadcrumb,.wp-block-woocommerce-breadcrumbs){display:none!important}';
		$app_bar  = array( 'app_bar' => array( 'enabled' => true ) );

		$this->assertTrue( Normalizer::profile( array() )['product']['hide_crumbs'], 'Por defecto se ocultan' );
		$this->assertStringNotContainsString( $crumbs, CssBuilder::build( self::profile(), $settings )['product'], 'Con la cabecera normal se ven' );

		$head = CssBuilder::build( self::profile( array( 'header' => 'transparent' ), $app_bar ), $settings )['product'];
		$this->assertStringContainsString( 'html:not(.imm-framed) ' . $crumbs, $head );
		$this->assertStringStartsWith( '@media (max-width:1024px){', $head, 'Solo en el celular' );

		$kept = CssBuilder::build( self::profile( array( 'header' => 'transparent', 'hide_crumbs' => false ), $app_bar ), $settings )['product'];
		$this->assertStringNotContainsString( 'woocommerce-breadcrumb', $kept, 'El dueño puede dejarlas' );
	}

	public function test_nothing_inside_a_foreign_iframe(): void {
		$profile = self::profile( array( 'header' => 'transparent' ), array( 'app_bar' => array( 'enabled' => true ) ) );
		$on      = CssBuilder::build( $profile, Normalizer::settings( array() ) )['product'];
		$this->assertStringContainsString( '.imm-framed :is(.imm-buy,.imm-ph){display:none!important}', $on );
		$this->assertStringContainsString( 'html:not(.imm-framed) body.single-product{padding-bottom:', $on, 'Sin espacio reservado en el iframe' );

		$off = CssBuilder::build( $profile, Normalizer::settings( array( 'exclude' => array( 'iframes' => false ) ) ) )['product'];
		$this->assertStringNotContainsString( '.imm-framed :is(', $off );
		$this->assertStringContainsString( 'html body.single-product{padding-bottom:', $off );
	}
}
