<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Frontend\Listing;
use ImaginaMenu\Frontend\ListingQuery;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/listing-wp.php';

/**
 * v0.11.0: franja de anuncio, hoja de opciones, accesos rápidos del listado y categorías en el buscador.
 */
final class SellMoreTest extends TestCase {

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

	private const MAP = array(
		'cats'  => array( 30 => array( 'n' => 'Moda', 'u' => 'https://tienda.test/c/moda/', 'i' => '', 'I' => '', 'c' => 9, 'a' => 'M' ) ),
		'kids'  => array(),
		'roots' => array( '' => array( 30 ) ),
		'shop'  => array( '' => 'https://tienda.test/tienda/' ),
	);

	protected function setUp(): void {
		Listing::reset();
		$GLOBALS['imm_test'] = array();
		$_GET                = array();
		$GLOBALS['wp_query'] = new \WP_Query();
	}

	/** @return array<string, string> */
	private static function parts( array $profile, array $site = array() ): array {
		return ( new Renderer( Normalizer::profile( $profile ), array_merge( self::SITE, $site ) ) )->render( array() );
	}

	private static function css( array $profile ): array {
		return CssBuilder::build( Normalizer::profile( $profile ), Normalizer::settings( array() ) );
	}

	private static function announce( array $items, array $more = array() ): array {
		return array( 'announce' => array_merge( array( 'enabled' => true, 'items' => $items ), $more ) );
	}

	// ── Franja de anuncio ───────────────────────────────────────────────────────────────────────

	public function test_announcement_is_clean(): void {
		$a = Normalizer::profile( self::announce( array( array( 'text' => '<b>Envío</b> gratis', 'url' => 'javascript:alert(1)', 'icon' => 'x"><script>' ), 'nada' ), array( 'bg' => 'red;}body{', 'place' => 'x' ) ) )['announce'];
		$this->assertCount( 1, $a['items'] );
		$this->assertSame( 'Envío gratis', $a['items'][0]['text'] );
		$this->assertSame( '', $a['items'][0]['url'] );
		$this->assertStringNotContainsString( '<', $a['items'][0]['icon'] );
		$this->assertNotSame( '', $a['items'][0]['id'] );
		$this->assertSame( array( '#111827', 'below' ), array( $a['bg'], $a['place'] ) );
	}

	public function test_first_message_in_its_dates(): void {
		$profile = Normalizer::profile(
			self::announce(
				array(
					array( 'id' => 'a_1', 'text' => 'Black Friday', 'from' => '2020-11-01T00:00', 'to' => '2020-11-30T00:00' ),
					array( 'id' => 'a_2', 'text' => '' ),
					array( 'id' => 'a_3', 'text' => 'Envío gratis' ),
				)
			)
		);
		$this->assertSame( 'a_3', Renderer::announcement( $profile, time() )['id'] );
		$this->assertSame( 'a_1', Renderer::announcement( $profile, (int) strtotime( '2020-11-15 12:00' ) )['id'] );
		$this->assertNull( Renderer::announcement( Normalizer::profile( array() ), time() ), 'Apagada' );
		$this->assertNotSame( Renderer::announce_key( $profile['announce']['items'][0] ), Renderer::announce_key( $profile['announce']['items'][2] ), 'Otro mensaje, otra clave: vuelve a salir' );
	}

	public function test_strip_markup(): void {
		$this->assertSame( '', self::parts( array() )['announce'] );
		$this->assertSame( '', self::parts( self::announce( array() ) )['announce'], 'Sin mensajes, nada' );
		$html = self::parts( self::announce( array( array( 'id' => 'a_1', 'text' => 'Envío "gratis"', 'url' => '/ofertas/' ) ) ) )['announce'];
		$this->assertStringContainsString( '<span>Envío &quot;gratis&quot;</span>', $html );
		$this->assertStringContainsString( 'class="imm-ann-m" href="', $html );
		$this->assertStringContainsString( 'class="imm-ann-x" hidden', $html, 'Cerrar solo con JS' );
		$this->assertStringNotContainsString( 'data-end', $html, 'Sin fecha final no hay cuenta regresiva' );
		$html = self::parts( self::announce( array( array( 'text' => 'Ya', 'countdown' => true, 'to' => '2099-01-01T00:00' ) ), array( 'close' => false ) ) )['announce'];
		$this->assertMatchesRegularExpression( '#<p class="imm-ann-m">.*<b data-end="\d+" role="timer"></b></p></div>$#', $html );
	}

	public function test_strip_css(): void {
		$msg = array( array( 'text' => 'Hola' ) );
		$this->assertSame( '', self::css( array() )['announce'] );
		$below = self::css( self::announce( $msg ) )['announce'];
		$this->assertStringContainsString( 'background:#111827', $below );
		$this->assertStringNotContainsString( 'div.imm-ann{position:fixed', $below );
		$this->assertStringContainsString( '@media (min-width:1025px)', $below, 'Solo en celulares' );
		$above = self::css( self::announce( $msg, array( 'place' => 'above' ) ) + array( 'app_bar' => array( 'enabled' => true ) ) )['announce'];
		$this->assertStringContainsString( 'div.imm-ann{position:fixed', $above );
		$float = self::css( self::announce( $msg, array( 'place' => 'above' ) ) + array( 'app_bar' => array( 'enabled' => true, 'shape' => 'floating' ) ) )['announce'];
		$this->assertStringNotContainsString( 'div.imm-ann{position:fixed', $float, 'La isla no lleva nada encima' );
	}

	// ── Ficha ───────────────────────────────────────────────────────────────────────────────────

	public function test_options_sheet_and_low_stock(): void {
		$buy = self::parts( array( 'product' => array( 'enabled' => true ) ) )['buy'];
		$this->assertMatchesRegularExpression( '# data-sheet="\{&quot;t&quot;:#', $buy );
		$this->assertStringNotContainsString( 'imm-buy-q', $buy, '«Quedan 3» es opcional' );
		$buy = self::parts( array( 'product' => array( 'enabled' => true, 'sheet' => false, 'low_stock' => true ) ) )['buy'];
		$this->assertStringNotContainsString( 'data-sheet', $buy );
		$this->assertStringContainsString( Renderer::P_LEFT_ON . '<small class="imm-buy-q">Quedan %s</small>', $buy );
	}

	// ── Listado ─────────────────────────────────────────────────────────────────────────────────

	private static function listing( array $listing, array $get = array(), int $found = 9 ): string {
		Listing::reset();
		$_GET                             = $get;
		$GLOBALS['imm_test']['term']      = new \WP_Term( 30 );
		$GLOBALS['wp_query']->found_posts = $found;
		$profile                          = Normalizer::profile( array( 'listing' => array_merge( array( 'enabled' => true ), $listing ) ) );
		return Listing::render(
			array(
				'parts'       => ( new Renderer( $profile, self::SITE ) )->render( array() ),
				'listing'     => $profile['listing'],
				'listing_css' => 'x',
			),
			self::MAP
		);
	}

	/** @return array<string, string> Texto → dirección. */
	private static function chips( string $html ): array {
		preg_match( '#<nav class="imm-sub imm-q".*?</nav>#', $html, $nav );
		preg_match_all( '#<a href="([^"]*)"[^>]*>(.*?)</a>#', $nav[0] ?? '', $m, PREG_SET_ORDER );
		return array_column( array_map( static fn( $x ) => array( trim( strip_tags( $x[2] ) ), html_entity_decode( $x[1] ) ), $m ), 1, 0 );
	}

	public function test_quick_links(): void {
		$this->assertStringNotContainsString( 'imm-q', self::listing( array() ), 'Sin elegir ninguno y sin filtros: nada' );
		$this->assertSame( array( 'sale' ), Normalizer::profile( array( 'listing' => array( 'quick' => array( 'sale', 'x', 'sale' ) ) ) )['listing']['quick'] );

		$c = self::chips( self::listing( array( 'quick' => array( 'sale', 'stock' ) ), array( 'orderby' => 'price', 'paged' => '3' ) ) );
		$this->assertSame( array( 'En oferta', 'Disponibles' ), array_keys( $c ) );
		$this->assertSame( 'https://tienda.test/c/moda/?orderby=price&imm_sale=1', $c['En oferta'], 'Conserva el orden, sin la página' );

		$c = self::chips( self::listing( array( 'quick' => array( 'sale' ) ), array( ListingQuery::SALE => '1' ) ) );
		$this->assertSame( array( 'En oferta' => 'https://tienda.test/c/moda/' ), $c, 'Activo: lo quita' );
	}

	public function test_active_filters_can_be_removed(): void {
		$GLOBALS['imm_test']['terms'] = array( 'pa_color' => array( 'rojo' => 'Rojo <b>', 'azul' => 'Azul' ) );
		$html = self::listing( array(), array( 'filter_color' => 'rojo,azul,falso', 'query_type_color' => 'or', 'min_price' => '1000', 'rating_filter' => '4' ), 0 );
		$c    = self::chips( $html );
		$this->assertSame( array( 'Desde $1.000', 'Rojo &lt;b&gt;', 'Azul', '4 estrellas', 'Quitar todo' ), array_keys( $c ), 'También sin productos: para poder quitarlos' );
		$this->assertStringContainsString( 'filter_color=azul', $c['Rojo &lt;b&gt;'] );
		$this->assertStringNotContainsString( 'min_price', $c['Desde $1.000'] );
		$this->assertSame( 'https://tienda.test/c/moda/', $c['Quitar todo'] );
		$this->assertStringNotContainsString( '<!--imm:', $html );
		$this->assertStringNotContainsString( 'imm-q', self::listing( array( 'chips' => false ), array( 'min_price' => '1000' ) ) );
	}

	public function test_crafted_filters_do_not_multiply_queries(): void {
		$GLOBALS['imm_test']['terms']   = array( 'pa_color' => array( 'rojo' => 'Rojo' ) );
		$GLOBALS['imm_test']['queries'] = 0;
		$many = implode( ',', array_map( static fn( $i ) => 'v' . $i, range( 1, 60 ) ) );
		$html = self::listing( array(), array( 'filter_color' => 'rojo,rojo,rojo,' . $many, 'filter_Color' => 'rojo,' . $many ) );
		$this->assertSame( 1, $GLOBALS['imm_test']['queries'], 'Una consulta por filtro, con los valores que vengan' );
		$this->assertSame( array( 'Rojo' ), array_keys( self::chips( $html ) ), 'Repetido, sale una vez' );
	}

	public function test_links_forget_ads_and_one_time_values(): void {
		$get  = array( 'filter_size' => 'm', 'lang' => 'en', 'utm_source' => 'x', 'gclid' => 'abc', 'fbclid' => 'abc', 'gbraid' => 'a', 'msclkid' => 'a', 'mc_eid' => '1', '_ga' => '1', '_wpnonce' => 'abc', 'customer-logout' => 'true', 'preview_nonce' => 'x', 'wc-ajax' => 'x' );
		$link = self::chips( self::listing( array( 'quick' => array( 'sale' ) ), $get ) )['En oferta'];
		$this->assertSame( 'https://tienda.test/c/moda/?filter_size=m&lang=en&imm_sale=1', $link );
	}

	public function test_columns_button(): void {
		$html = self::listing( array( 'columns' => true ) );
		$this->assertStringContainsString( 'data-imm-cols hidden', $html );
		$this->assertStringContainsString( 'localStorage.immCols', $html );
		$this->assertStringNotContainsString( 'data-imm-cols', self::listing( array( 'columns' => true, 'bar' => 'floating' ) ) );
		$css = self::css( array( 'listing' => array( 'enabled' => true, 'columns' => true ) ) )['listing'];
		$this->assertStringContainsString( '.imm-cols', $css );
		$this->assertStringNotContainsString( '--imm-cols', $css, 'Esa variable es de la cascada' );
	}

	// ── Buscador ────────────────────────────────────────────────────────────────────────────────

	public function test_search_categories(): void {
		$cats = array( array( 'name' => 'Moda', 'url' => 'https://tienda.test/c/moda/', 'img' => 'https://tienda.test/m.jpg' ), array( 'name' => 'Hogar & <b>', 'url' => 'https://tienda.test/c/hogar/', 'img' => '' ) );
		$on   = array( 'search' => array( 'cats' => true ), 'app_bar' => array( 'enabled' => true ) );
		$this->assertStringNotContainsString( 'imm-s-cats', self::parts( $on )['search'], 'Sin categorías, sin el título' );
		$html = self::parts( $on, array( 'search_cats' => $cats ) )['search'];
		$this->assertStringContainsString( 'imm-s-cats', $html );
		$this->assertStringContainsString( '<a href="https://tienda.test/c/hogar/"><i aria-hidden="true">H</i><span>Hogar &amp; &lt;b&gt;</span></a>', $html, 'Sin foto: la inicial' );
		$this->assertStringContainsString( 'src="https://tienda.test/m.jpg" alt="" width="150" height="150" loading="lazy"', $html );
		$this->assertStringContainsString( 'imm-s-cats', self::css( $on )['full'] );
		$this->assertStringNotContainsString( 'imm-s-cats', self::css( array() )['full'] );
	}
}
