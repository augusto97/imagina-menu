<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Frontend\Listing;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/listing-wp.php';

/**
 * v0.7.0: listado de categoría (subcategorías con foto y barra de Ordenar / Filtrar).
 */
final class ListingModuleTest extends TestCase {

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

	/** Moda (30) → Mujer (31: Vestidos 32, Blusas 33 vacía) y Hombre (35); Hogar (42) sin hijas. */
	private const MAP = array(
		'cats'  => array(
			30 => array( 'n' => 'Moda', 'u' => 'https://tienda.test/c/moda/', 'i' => 'https://tienda.test/m.jpg', 'I' => 'https://tienda.test/m-300.jpg', 'c' => 9, 'a' => 'M' ),
			31 => array( 'n' => 'Mujer', 'u' => 'https://tienda.test/c/moda/mujer/', 'i' => '', 'I' => '', 'c' => 3, 'a' => 'M' ),
			32 => array( 'n' => 'Vestidos', 'u' => 'https://tienda.test/c/moda/mujer/vestidos/', 'i' => 'https://tienda.test/v.jpg', 'I' => '', 'c' => 1, 'a' => 'V' ),
			33 => array( 'n' => 'Blusas', 'u' => 'https://tienda.test/c/moda/mujer/blusas/', 'i' => '', 'I' => '', 'c' => 0, 'a' => 'B' ),
			35 => array( 'n' => 'Hombre &amp; niños', 'u' => 'https://tienda.test/c/moda/hombre/', 'i' => '', 'I' => '', 'c' => 3, 'a' => 'H' ),
			42 => array( 'n' => 'Hogar', 'u' => 'https://tienda.test/c/hogar/', 'i' => '', 'I' => '', 'c' => 4, 'a' => 'H' ),
		),
		'kids'  => array(
			30 => array( 31, 35 ),
			31 => array( 32, 33 ),
		),
		'roots' => array( '' => array( 30, 42 ) ),
		'shop'  => array( '' => 'https://tienda.test/tienda/' ),
	);

	protected function setUp(): void {
		Listing::reset();
		$GLOBALS['imm_test'] = array();
		$_GET                = array();
		$GLOBALS['wp_query'] = new \WP_Query();
	}

	private static function profile( array $listing = array(), array $extra = array() ): array {
		return Normalizer::profile( array_merge( array( 'listing' => array_merge( array( 'enabled' => true ), $listing ) ), $extra ) );
	}

	/** @return array<string, string> */
	private static function parts( array $profile, array $site = array() ): array {
		return ( new Renderer( $profile, array_merge( self::SITE, $site ) ) )->render( array() );
	}

	/** Perfil compilado como lo usa el frontend. */
	private static function compiled( array $profile ): array {
		$css = CssBuilder::build( $profile, Normalizer::settings( array() ) );
		return array(
			'parts'       => self::parts( $profile ),
			'listing'     => $profile['listing'],
			'listing_css' => $css['listing'],
		);
	}

	private static function page( ?int $term, int $parent = 0, int $found = 9 ): void {
		$GLOBALS['imm_test']['term']      = null === $term ? null : new \WP_Term( $term, $parent );
		$GLOBALS['imm_test']['shop']      = null === $term;
		$GLOBALS['wp_query']->found_posts = $found;
	}

	/** @return list<string> Nombres de las subcategorías (con * la marcada). */
	private static function subs( string $html ): array {
		preg_match_all( '#<a class="imm-sub-i[^"]*" href="[^"]*"( aria-current="page")?>.*?<span class="imm-sub-t">(.*?)</span></a>#', $html, $m, PREG_SET_ORDER );
		return array_map( static fn( $x ) => strip_tags( $x[2] ) . ( '' !== $x[1] ? '*' : '' ), $m );
	}

	public function test_defaults_and_normalizer(): void {
		$l = Normalizer::profile( array() )['listing'];
		$this->assertFalse( $l['enabled'] );
		$this->assertSame( array( 'circles', 'pills', 'site', 'auto' ), array( $l['style'], $l['bar'], $l['filter'], $l['placement'] ) );

		$bad = self::profile( array( 'style' => 'huge', 'bar' => 'x', 'filter' => 'meili', 'size' => 'xl', 'placement' => 'header', 'filter_selector' => '#secondary}body{display:none' ) )['listing'];
		$this->assertSame( array( 'circles', 'pills', 'site', 'md', 'auto' ), array( $bad['style'], $bad['bar'], $bad['filter'], $bad['size'], $bad['placement'] ) );
		$this->assertStringNotContainsString( '}', $bad['filter_selector'], 'El selector no puede cerrar la regla' );
	}

	public function test_template_markup(): void {
		$this->assertSame( '', self::parts( Normalizer::profile( array() ) )['listing'], 'Apagado: nada' );
		$this->assertSame( '', self::parts( self::profile(), array( 'cart_url' => '' ) )['listing'], 'Sin WooCommerce: nada' );

		$html = self::parts( self::profile( array( 'filter_selector' => '[data-x="a"] > .side' ) ) )['listing'];
		$this->assertStringStartsWith( '<div class="imm-lst imm-lst--circles" data-imm-listing data-sticky>', $html );
		$this->assertStringContainsString( Renderer::L_SUBS, $html );
		$this->assertStringContainsString( 'popovertarget="imm-sort" aria-haspopup="dialog"', $html, 'Ordenar abre sin JS' );
		$this->assertStringContainsString( '<div popover id="imm-sort" class="imm-sheet"', $html );
		$this->assertStringContainsString( 'data-imm-filter hidden', $html, 'Filtrar solo con JS' );
		$this->assertStringContainsString( 'data-sel="[data-x=&quot;a&quot;] &gt; .side"', $html, 'El selector va escapado' );

		$chips = self::parts( self::profile( array( 'style' => 'chips', 'sticky' => false ) ) )['listing'];
		$this->assertStringNotContainsString( 'imm-sub-img', $chips, 'Chips: «Todo» sin foto' );
		$this->assertStringNotContainsString( 'data-sticky', $chips );

		$none = self::parts( self::profile( array( 'sort' => false, 'filter' => 'none' ) ) )['listing'];
		$this->assertStringNotContainsString( 'imm-lbar', $none, 'Sin Ordenar ni Filtrar, sin barra' );
		$this->assertSame( '', self::parts( self::profile( array( 'subcats' => false, 'bar' => 'none' ) ) )['listing'], 'Sin nada que mostrar' );
	}

	public function test_css_only_what_is_used(): void {
		$settings = Normalizer::settings( array() );
		$this->assertSame( '', CssBuilder::build( Normalizer::profile( array() ), $settings )['listing'] );

		$css = CssBuilder::build( self::profile(), $settings )['listing'];
		$this->assertStringContainsString( '.imm-sheet', $css );
		$this->assertStringNotContainsString( 'grid-auto-flow', $css, 'Sin la plantilla de dos filas' );
		$this->assertStringNotContainsString( '--imm-lst-bb', $css );
		$this->assertStringContainsString( 'html:not(.imm-framed) :is(.woocommerce-ordering,', $css, 'El orden del tema vuelve en un iframe ajeno' );
		$this->assertStringContainsString( '@media (min-width:1025px){.imm-lst{display:none!important}}', $css );
		$this->assertStringContainsString( '.imm-framed .imm-lst{display:none!important}', $css );
		$this->assertStringNotContainsString( 'listing', CssBuilder::build( self::profile(), $settings )['critical'], 'No va en el CSS de todas las páginas' );

		$rows = CssBuilder::build( self::profile( array( 'style' => 'rows', 'bar' => 'floating', 'desktop' => true ) ), $settings, )['listing'];
		$this->assertStringContainsString( 'grid-auto-flow', $rows );
		$this->assertStringContainsString( '@media (min-width:1025px){.imm-lbar-w{display:none!important}}', $rows, 'En escritorio, solo las subcategorías' );

		$float = CssBuilder::build( self::profile( array( 'bar' => 'floating' ), array( 'bottom_bar' => array( 'enabled' => true, 'items' => array( array( 'action' => 'cart' ) ) ) ) ), $settings )['listing'];
		$this->assertStringContainsString( '.imm-lbar{--imm-lst-bb:var(--imm-bb-h)}', $float, 'Encima de la barra inferior' );

		$off = CssBuilder::build( self::profile(), Normalizer::settings( array( 'exclude' => array( 'iframes' => false ) ) ) )['listing'];
		$this->assertStringNotContainsString( 'imm-framed', $off );
	}

	public function test_children_and_all(): void {
		self::page( 30 );
		$html = Listing::render( self::compiled( self::profile() ), self::MAP );
		$this->assertSame( array( 'Todo*', 'Mujer', 'Hombre &amp; niños' ), self::subs( $html ) );
		$this->assertStringContainsString( 'href="https://tienda.test/c/moda/" aria-current="page"', $html, '«Todo» es la categoría que se ve' );
		$this->assertStringContainsString( '<span class="imm-sub-img" aria-hidden="true">M</span>', $html, 'Sin foto: la inicial' );
		$this->assertStringContainsString( '<span class="imm-lbar-n">9 resultados</span>', $html );
		$this->assertStringStartsWith( '<div class="imm-lst imm-lst--circles" data-imm-listing data-sticky><style id="imm-listing-css">', $html, 'El CSS viaja dentro del bloque' );
		$this->assertStringNotContainsString( '<!--imm:', $html, 'Sin marcadores a la vista' );
		$this->assertStringNotContainsString( '%%IMM', $html );
		$this->assertSame( '', Listing::render( self::compiled( self::profile() ), self::MAP ), 'Una vez por página' );
	}

	public function test_leaf_shows_siblings_and_hides_empty(): void {
		self::page( 32, 31, 1 );
		$html = Listing::render( self::compiled( self::profile() ), self::MAP );
		$this->assertSame( array( 'Todo', 'Vestidos*' ), self::subs( $html ), 'Las de su nivel, sin la vacía' );
		$this->assertStringContainsString( 'href="https://tienda.test/c/moda/mujer/">', $html, '«Todo» lleva a la de arriba' );
		$this->assertStringContainsString( '<span class="imm-lbar-n">1 resultado</span>', $html );
		$this->assertStringContainsString( '<img src="https://tienda.test/v.jpg" alt=""', $html, 'Solo la miniatura: sin srcset' );

		Listing::reset();
		$html = Listing::render( self::compiled( self::profile( array( 'siblings' => false, 'hide_empty' => false, 'count' => true ) ) ), self::MAP );
		$this->assertStringNotContainsString( '<nav class="imm-sub"', $html, 'Sin hijas ni hermanas: sin la fila' );

		Listing::reset();
		self::page( 31, 30 );
		$html = Listing::render( self::compiled( self::profile( array( 'hide_empty' => false, 'count' => true ) ) ), self::MAP );
		$this->assertSame( array( 'Todo*', 'Vestidos (1)', 'Blusas (0)' ), self::subs( $html ) );
	}

	public function test_shop_shows_main_categories(): void {
		self::page( null );
		$html = Listing::render( self::compiled( self::profile() ), self::MAP );
		$this->assertSame( array( 'Todo*', 'Moda', 'Hogar' ), self::subs( $html ) );
		$this->assertStringContainsString( 'srcset="https://tienda.test/m.jpg 150w, https://tienda.test/m-300.jpg 300w" sizes="80px"', $html );
	}

	public function test_sort_links_keep_filters_and_drop_page(): void {
		self::page( 30 );
		$_GET = array(
			'filter_color' => 'rojo,azul',
			'min_price'    => '10',
			'paged'        => '3',
			'orderby'      => 'price',
			'bad key'      => 'x',
			'arr'          => array( 'x' ),
		);
		$html = Listing::render( self::compiled( self::profile() ), self::MAP );
		preg_match_all( '#<a href="([^"]*)" rel="nofollow"( aria-current="true")?><span>([^<]*)</span>#', $html, $m, PREG_SET_ORDER );
		$links = array_column( $m, 1, 3 );
		$this->assertCount( 6, $links );
		$this->assertSame( 'https://tienda.test/c/moda/?filter_color=rojo%252Cazul&amp;min_price=10', $links['Default sorting'], 'El orden por defecto, sin parámetro; sin la página 3' );
		$this->assertStringContainsString( 'orderby=price-desc', $links['Sort by price: high to low'] );
		$current = array_values( array_filter( $m, static fn( $x ) => '' !== $x[2] ) );
		$this->assertSame( 'Sort by price: low to high', $current[0][3], 'Marca el orden actual' );
		$this->assertStringContainsString( '<span class="imm-lbar-c">3</span>', $html, 'Dos colores y el precio' );

		Listing::reset();
		$GLOBALS['imm_test']['filters']['woocommerce_catalog_orderby'] = array( 'menu_order' => 'Destacados', 'price' => '<b>Precio</b>' );
		$_GET = array();
		$html = Listing::render( self::compiled( self::profile() ), self::MAP );
		$this->assertStringContainsString( '<span>Precio</span>', $html, 'Las etiquetas de otros plugins, sin HTML' );
		$this->assertStringNotContainsString( '<span class="imm-lbar-c">', $html );
	}

	public function test_no_products_no_bar(): void {
		self::page( 30, 0, 0 );
		$html = Listing::render( self::compiled( self::profile() ), self::MAP );
		$this->assertStringNotContainsString( 'data-imm-lbar', $html );
		$this->assertStringNotContainsString( 'id="imm-sort"', $html );
		$this->assertStringContainsString( '<a class="imm-sub-i"', $html, 'Las subcategorías sí' );
	}

	public function test_floating_capsule_lifts_the_menu_button(): void {
		$build = static fn( array $listing, string $mode ): string => CssBuilder::build( self::profile( $listing, array( 'trigger' => array( 'mode' => $mode ), 'bottom_bar' => array( 'enabled' => false ) ) ), Normalizer::settings( array() ) )['critical'];
		$rule  = 'body:has(.imm-lbar) .imm-fab{margin-bottom:54px}';
		$this->assertStringContainsString( $rule, $build( array( 'bar' => 'floating' ), 'floating' ) );
		$this->assertStringNotContainsString( $rule, $build( array( 'bar' => 'pills' ), 'floating' ) );
		$this->assertStringNotContainsString( $rule, $build( array( 'bar' => 'floating' ), 'manual' ) );
		$this->assertStringNotContainsString( $rule, $build( array( 'bar' => 'floating', 'enabled' => false ), 'floating' ) );
	}
}
