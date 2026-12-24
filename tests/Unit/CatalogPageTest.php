<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Frontend\Catalog;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/listing-wp.php';

/**
 * v0.8.0: página «Todas las categorías» ([imagina_menu_categories]) y su botón en la barra inferior.
 */
final class CatalogPageTest extends TestCase {

	private const SITE = array(
		'name'             => 'Tienda',
		'logo'             => '',
		'home_url'         => 'https://tienda.test/',
		'account_url'      => 'https://tienda.test/mi-cuenta/',
		'cart_url'         => 'https://tienda.test/carrito/',
		'wishlist_url'     => '',
		'catalog_url'      => 'https://tienda.test/categorias/',
		'search_post_type' => 'product',
		'breakpoint'       => 1024,
	);

	/** Moda (30): Mujer (31: Vestidos 32, Blusas 33 vacía), Bolsos (39); Hogar (42); Vacía (50). */
	private const MAP = array(
		'cats'  => array(
			30 => array( 'n' => 'Moda', 'u' => 'https://tienda.test/c/moda/', 'i' => 'https://tienda.test/m.jpg', 'I' => '', 'c' => 9, 'a' => 'M' ),
			31 => array( 'n' => 'Mujer', 'u' => 'https://tienda.test/c/mujer/', 'i' => '', 'I' => '', 'c' => 3, 'a' => 'M' ),
			32 => array( 'n' => 'Vestidos', 'u' => 'https://tienda.test/c/vestidos/', 'i' => '', 'I' => '', 'c' => 1, 'a' => 'V' ),
			33 => array( 'n' => 'Blusas', 'u' => 'https://tienda.test/c/blusas/', 'i' => '', 'I' => '', 'c' => 0, 'a' => 'B' ),
			39 => array( 'n' => 'Bolsos', 'u' => 'https://tienda.test/c/bolsos/', 'i' => '', 'I' => '', 'c' => 2, 'a' => 'B' ),
			42 => array( 'n' => 'Hogar', 'u' => 'https://tienda.test/c/hogar/', 'i' => '', 'I' => '', 'c' => 4, 'a' => 'H' ),
			50 => array( 'n' => 'Vacía', 'u' => 'https://tienda.test/c/vacia/', 'i' => '', 'I' => '', 'c' => 0, 'a' => 'V' ),
		),
		'kids'  => array(
			30 => array( 31, 39 ),
			31 => array( 32, 33 ),
		),
		'roots' => array( '' => array( 30, 42, 50 ) ),
		'shop'  => array( '' => 'https://tienda.test/tienda/' ),
	);

	protected function setUp(): void {
		Catalog::reset();
		$_GET = array();
	}

	private static function profile( array $catalog = array(), array $extra = array() ): array {
		return Normalizer::profile( array_merge( array( 'catalog' => array_merge( array( 'enabled' => true ), $catalog ) ), $extra ) );
	}

	/** @return array<string, string> */
	private static function parts( array $profile, array $site = array() ): array {
		return ( new Renderer( $profile, array_merge( self::SITE, $site ) ) )->render( array() );
	}

	private static function page( array $catalog = array() ): string {
		$profile = self::profile( $catalog );
		$css     = CssBuilder::build( $profile, Normalizer::settings( array() ) );
		return Catalog::render(
			array(
				'parts'       => self::parts( $profile ),
				'catalog'     => $profile['catalog'],
				'catalog_css' => $css['catalog'],
			),
			self::MAP
		);
	}

	public function test_model_template_and_css(): void {
		$this->assertFalse( Normalizer::profile( array() )['catalog']['enabled'] );
		$this->assertSame( 'rail', self::profile( array( 'layout' => 'masonry' ) )['catalog']['layout'] );
		$this->assertSame( '', self::parts( Normalizer::profile( array() ) )['catalog'], 'Apagada: nada' );
		$this->assertSame( '', self::parts( self::profile(), array( 'cart_url' => '' ) )['catalog'], 'Sin WooCommerce: nada' );
		$this->assertStringStartsWith( '<div data-imm-catalog><div class="imm-cat imm-cat--list"', self::parts( self::profile( array( 'layout' => 'list' ) ) )['catalog'] );

		$settings = Normalizer::settings( array() );
		$this->assertSame( '', CssBuilder::build( Normalizer::profile( array() ), $settings )['catalog'] );
		$rail = CssBuilder::build( self::profile(), $settings )['catalog'];
		$this->assertStringContainsString( '.imm-cat--rail', $rail );
		$this->assertStringNotContainsString( '.imm-cat--tiles', $rail, 'Solo el diseño elegido' );
	}

	public function test_rail_works_without_js(): void {
		$html = self::page();
		$this->assertStringContainsString( 'style="grid-template-rows:repeat(2,auto) 1fr"', $html, 'Una fila por categoría (sin la vacía)' );
		$this->assertStringContainsString( '<input type="radio" class="imm-cat-r" name="imm-cat" id="imm-c-30" checked><label for="imm-c-30">Moda</label>', $html, 'La primera, abierta' );
		$this->assertStringContainsString( 'id="imm-c-42"><label for="imm-c-42">Hogar</label>', $html );
		$this->assertStringNotContainsString( 'Vacía', $html );
		$this->assertStringContainsString( '<a class="imm-cat-all" href="https://tienda.test/c/moda/">Ver todo Moda<svg', $html );
		$this->assertStringContainsString( '<div class="imm-cat-h"><a href="https://tienda.test/c/mujer/">Mujer', $html, 'Mujer como grupo' );
		$this->assertStringContainsString( '>Bolsos</span>', $html, 'Bolsos sin hijas: en la rejilla' );
		$this->assertStringNotContainsString( 'Blusas', $html, 'Vacía: fuera' );
		$this->assertStringContainsString( '<style id="imm-catalog-css">', $html );
		$this->assertStringNotContainsString( '<!--imm:', $html );
		$this->assertStringNotContainsString( '%%IMM', $html );
		$this->assertSame( '', self::page(), 'Una vez por página' );
	}

	public function test_query_opens_a_category_and_lists_and_grids(): void {
		$_GET = array( 'cat' => '42' );
		$this->assertStringContainsString( 'id="imm-c-42" checked>', self::page() );

		Catalog::reset();
		$_GET = array( 'cat' => '999' );
		$this->assertStringContainsString( 'id="imm-c-30" checked>', self::page(), 'Una que no existe: la primera' );

		Catalog::reset();
		$_GET = array( 'cat' => '30' );
		$list = self::page( array( 'layout' => 'list', 'groups' => false, 'view_all' => false ) );
		$this->assertStringContainsString( '<details open><summary>', $list );
		$this->assertStringNotContainsString( '<div class="imm-cat-h">', $list, 'Sin grupos: las hijas en la rejilla' );
		$this->assertStringNotContainsString( '<a class="imm-cat-all"', $list );

		Catalog::reset();
		$_GET = array();
		$circles = self::page( array( 'layout' => 'circles', 'hide_empty' => false ) );
		$this->assertStringNotContainsString( 'type="radio"', $circles, 'Círculos: enlaces directos' );
		$this->assertStringContainsString( '>Vacía</span>', $circles );
		$this->assertStringContainsString( '<img src="https://tienda.test/m.jpg" alt=""', $circles );
	}

	public function test_bottom_bar_button(): void {
		$profile = Normalizer::profile(
			array(
				'bottom_bar' => array(
					'enabled' => true,
					'items'   => array(
						array( 'action' => 'categories', 'label' => 'Categorías', 'icon' => 'layout-grid' ),
						array( 'action' => 'cart', 'label' => 'Carrito', 'icon' => 'shopping-cart' ),
					),
				),
			)
		);
		$this->assertSame( 'categories', $profile['bottom_bar']['items'][0]['action'] );
		$this->assertStringContainsString( 'href="https://tienda.test/categorias/"', self::parts( $profile )['bbar'] );
		$this->assertStringNotContainsString( 'Categorías', self::parts( $profile, array( 'catalog_url' => '' ) )['bbar'], 'Sin la página, el botón no se muestra' );
	}

	public function test_search_field_and_banners(): void {
		$banner = static fn( int $term, string $alt, array $more = array() ): array => $more + array( 'image' => array( 'url' => 'https://tienda.test/' . $alt . '.jpg' ), 'url' => 'https://tienda.test/ofertas/', 'alt' => $alt, 'term' => $term );
		$input  = array( 'enabled' => true, 'search' => true, 'banners' => array( $banner( 0, 'general' ), $banner( 42, 'casa' ), $banner( 30, 'vencido', array( 'to' => '2020-01-01T00:00' ) ), array( 'alt' => 'sin foto', 'term' => 30 ) ) );
		$p      = Normalizer::profile( array( 'catalog' => $input ) );
		$this->assertCount( 3, $p['catalog']['banners'] );
		$html = ( new Renderer( $p, self::SITE ) )->render( array() );
		$this->assertStringContainsString( 'popovertarget="imm-search"', $html['catalog'] );
		$this->assertNotSame( '', $html['search'] ); // El campo necesita el buscador en la página.
		$this->assertStringNotContainsString( 'vencido', $html['catalog'] );
		$this->assertLessThan( strpos( $html['catalog'], 'imm-cat--' ), strpos( $html['catalog'], 'general.jpg' ) );
		$this->assertMatchesRegularExpression( '#<!--imm:cb:42-->.*casa\.jpg.*<!--/imm:cb-->#s', $html['catalog'] );
		$this->assertStringNotContainsString( 'imm-search', ( new Renderer( Normalizer::profile( array( 'catalog' => array( 'enabled' => true ) ) ), self::SITE ) )->render( array() )['catalog'] );
	}
}
