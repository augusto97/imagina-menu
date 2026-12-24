<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * v0.13: barra inferior con compartir, abrir una categoría y mini-carrito.
 */
final class BottomActionsTest extends TestCase {

	/** Barra inferior con los accesos dados y un menú de prueba. */
	private static function bar( array $buttons, array $profile = array(), array $site = array() ): string {
		$site += array(
			'name'     => 'Tienda',
			'logo'     => '',
			'home_url' => 'https://tienda.test/',
			'cart_url' => 'https://tienda.test/carrito/',
			'cart_api' => '',
		);
		$profile['bottom_bar'] = array(
			'enabled' => true,
			'items'   => $buttons,
		);
		$link = static fn( string $id, array $children = array(), array $more = array() ): array => $more + array(
			'id'       => $id,
			'type'     => 'link',
			'label'    => ucfirst( $id ),
			'url'      => 'https://tienda.test/' . $id . '/',
			'children' => $children,
		);
		$items = array(
			$link( 'mujer', array( $link( 'zapatos', array( $link( 'botas', array( $link( 'altas' ) ) ) ) ) ) ),
			$link( 'grupo', array(), array( 'type' => 'heading', 'children' => array( $link( 'ropa', array( $link( 'camisas' ) ) ) ) ) ),
			$link( 'ofertas' ),
			$link( 'sinpagina', array( $link( 'algo' ) ), array( 'url' => '' ) ),
			$link( 'mayorista', array( $link( 'cajas' ) ), array( 'visibility' => 'logged_in', 'roles' => array( 'mayorista' ) ) ),
		);
		return ( new Renderer( Normalizer::profile( $profile ), $site ) )->render( Normalizer::menu( array( 'items' => $items ) )['items'] )['bbar'];
	}

	private static function to( string $target ): array {
		return array( array( 'action' => 'submenu', 'label' => 'Ir', 'target' => $target ) );
	}

	public function test_category_button_opens_the_panel_and_links_to_its_page(): void {
		$html = self::bar( self::to( 'mujer' ) );
		$this->assertStringContainsString( 'data-imm-open="mujer"', $html );
		$this->assertStringContainsString( 'href="https://tienda.test/mujer/"', $html );
		// Dentro de un encabezado de sección: el encabezado no es un nivel.
		$this->assertStringContainsString( 'data-imm-open="ropa"', self::bar( self::to( 'ropa' ) ) );
	}

	public function test_category_button_opens_the_closest_level_that_is_always_in_the_page(): void {
		$html = self::bar( self::to( 'botas' ) );
		$this->assertStringContainsString( 'data-imm-open="zapatos"', $html );
		$this->assertStringContainsString( 'href="https://tienda.test/botas/"', $html );
		$panes = self::bar( self::to( 'zapatos' ), array( 'drawer' => array( 'submenu_mode' => 'two_pane' ) ) );
		$this->assertStringContainsString( 'data-imm-open="mujer"', $panes );
	}

	public function test_category_button_without_submenu_page_or_item(): void {
		$plain = self::bar( self::to( 'ofertas' ) );
		$this->assertStringContainsString( 'href="https://tienda.test/ofertas/"', $plain );
		$this->assertStringNotContainsString( 'data-imm-open', $plain );
		$button = self::bar( self::to( 'sinpagina' ) );
		$this->assertStringContainsString( '<button type="button"', $button );
		$this->assertStringContainsString( 'data-imm-open="sinpagina"', $button );
		$this->assertStringNotContainsString( 'Ir', self::bar( self::to( 'borrada' ) ) );
		$this->assertStringNotContainsString( 'Ir', self::bar( self::to( '' ) ) );
		// Un ítem para un rol no se le anuncia a los demás en la barra.
		$this->assertStringNotContainsString( 'mayorista', self::bar( self::to( 'mayorista' ) ) );
	}

	public function test_category_button_without_panel_is_a_plain_link(): void {
		$html = self::bar( self::to( 'mujer' ), array( 'drawer' => array( 'enabled' => false ) ) );
		$this->assertStringContainsString( 'href="https://tienda.test/mujer/"', $html );
		$this->assertStringNotContainsString( 'data-imm-open', $html );
	}

	public function test_share_button_works_without_javascript(): void {
		$html = self::bar( array( array( 'action' => 'share', 'label' => 'Compartir' ) ) );
		$this->assertStringContainsString( 'href="https://wa.me/?text=' . Renderer::PAGE_URL_TOKEN . '"', $html );
		$this->assertStringContainsString( 'data-imm-do="share"', $html );
	}

	public function test_mini_cart_is_optional_and_keeps_the_link(): void {
		$cart = array( array( 'action' => 'cart', 'label' => 'Carrito', 'badge' => 'cart' ) );
		$api  = array(
			'cart_api'     => 'https://tienda.test/wp-json/wc/store/v1/cart',
			'checkout_url' => 'https://tienda.test/pago/',
		);
		$off = self::bar( $cart, array(), $api );
		$this->assertStringNotContainsString( 'data-imm-do', $off );
		$on = self::bar( $cart, array( 'cart' => array( 'mini' => true ) ), $api );
		$this->assertStringContainsString( 'href="https://tienda.test/carrito/"', $on );
		$this->assertMatchesRegularExpression( '/data-imm-do="cart" data-imm-cart="([^"]+)"/', $on );
		preg_match( '/data-imm-cart="([^"]+)"/', $on, $m );
		$conf = json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true );
		$this->assertSame( $api['cart_api'], $conf['u'] );
		$this->assertSame( $api['checkout_url'], $conf['c'] );
		// Sin WooCommerce no hay API: queda el enlace.
		$this->assertStringNotContainsString( 'data-imm-do', self::bar( $cart, array( 'cart' => array( 'mini' => true ) ) ) );
	}

	public function test_target_is_only_kept_for_category_buttons(): void {
		$items = Normalizer::profile( array( 'bottom_bar' => array( 'items' => array(
			array( 'action' => 'submenu', 'target' => 'T_12"><b>' ),
			array( 'action' => 'link', 'target' => 't_12' ),
		) ) ) )['bottom_bar']['items'];
		$this->assertSame( 't_12', $items[0]['target'] );
		$this->assertSame( '', $items[1]['target'] );
	}
}
