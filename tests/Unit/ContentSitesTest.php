<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Frontend\ActionBar;
use ImaginaMenu\Frontend\Catalog;
use ImaginaMenu\Frontend\Sections;
use ImaginaMenu\Frontend\Trail;
use ImaginaMenu\Model\Hours;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/content-wp.php';

/** v0.14: sitios sin tienda (sección actual, barra de acción, secciones, directorios y sedes). */
final class ContentSitesTest extends TestCase {

	private const SITE = array(
		'name'             => 'Clínica',
		'logo'             => '',
		'home_url'         => 'https://tienda.test/',
		'account_url'      => 'https://tienda.test/entrar/',
		'cart_url'         => '',
		'wishlist_url'     => '',
		'search_post_type' => '',
		'breakpoint'       => 1024,
		'now'              => 1780000000,
	);

	/** Ortodoncia (10): Brackets (11) e Invisible (12); Estética (20), sin nada dentro. */
	private const MAP = array(
		'cats'  => array(
			10 => array( 'n' => 'Ortodoncia', 'u' => 'https://tienda.test/s/orto/', 'i' => '', 'I' => '', 'c' => 1, 'a' => 'O', 'd' => 'Dientes derechos' ),
			11 => array( 'n' => 'Brackets', 'u' => 'https://tienda.test/s/orto/brackets/', 'i' => '', 'I' => '', 'c' => 1, 'a' => 'B' ),
			12 => array( 'n' => 'Invisible', 'u' => 'https://tienda.test/s/orto/invisible/', 'i' => '', 'I' => '', 'c' => 1, 'a' => 'I' ),
			20 => array( 'n' => 'Estética', 'u' => 'https://tienda.test/s/estetica/', 'i' => '', 'I' => '', 'c' => 1, 'a' => 'E' ),
		),
		'kids'  => array( 10 => array( 11, 12 ) ),
		'roots' => array( '' => array( 10, 20 ) ),
		'shop'  => array( '' => 'https://tienda.test/servicios/' ),
	);

	protected function setUp(): void {
		$GLOBALS['imm_test'] = array();
		$_GET                = array();
		Sections::reset();
		Catalog::reset();
	}

	protected function tearDown(): void {
		$GLOBALS['imm_test'] = array();
	}

	/**
	 * @param array<string, mixed> $raw
	 * @return array<string, string>
	 */
	private static function parts( array $raw, array $items = array() ): array {
		return ( new Renderer( Normalizer::profile( $raw ), self::SITE ) )->render( $items );
	}

	// ── Sección actual ──────────────────────────────────────────────────────────────────────────

	private const MENU = '<ul><li data-r class="imm-it imm-has"><details><summary class="imm-a"><span>Servicios</span></summary><ul><li class="imm-it"><a class="imm-a" href="https://tienda.test/s/orto/">Ortodoncia</a></li></ul></details></li><li data-r class="imm-it"><a class="imm-a" href="https://tienda.test/blog/">Blog</a></li></ul>';

	public function test_the_section_is_marked_when_the_page_is_not_in_the_menu(): void {
		$here = array( 'https://tienda.test/s/orto/brackets/', 'https://tienda.test/s/orto/brackets' );
		$html = Trail::mark( '<dialog data-active="1">' . self::MENU . '</dialog>', $here, Trail::above( 'https://tienda.test', '/s/orto/brackets/' ) );
		$this->assertStringContainsString( 'href="https://tienda.test/s/orto/" aria-current="true"', $html );
		$this->assertStringContainsString( '<summary class="imm-a" aria-current="true"><span>Servicios', $html, 'También el de primer nivel que lo contiene' );
		$this->assertStringNotContainsString( 'aria-current="page"', $html );
		$this->assertStringNotContainsString( 'data-active', $html, 'El panel abre desde el inicio' );
	}

	public function test_the_exact_page_wins_and_the_first_level_is_not_marked_twice(): void {
		$html = Trail::mark( self::MENU, array( 'https://tienda.test/blog/' ), array( 'https://tienda.test/s/orto/' ) );
		$this->assertSame( 1, substr_count( $html, 'aria-current' ) );
		$this->assertStringContainsString( 'href="https://tienda.test/blog/" aria-current="page"', $html );
	}

	public function test_sections_of_each_kind_of_page(): void {
		$map = array(
			'h' => 'https://tienda.test',
			'a' => array( 'post' => 'https://tienda.test/blog/', 'proyecto' => 'https://tienda.test/proyectos/' ),
			't' => array( 5 => 'https://tienda.test/sector/salud/', 6 => 'https://tienda.test/sector/salud/publica/' ),
			'x' => array( 'proyecto' => array( 'sector' ) ),
			'y' => array( 'category' => 'post' ),
		);
		$GLOBALS['imm_test'] = array( 'term' => new \WP_Post( 9, 'post' ) );
		$this->assertSame( array( 'https://tienda.test/blog/' ), Trail::sections( $map, 'https://tienda.test', '/articulo/' ) );

		$GLOBALS['imm_test'] = array(
			'term' => new \WP_Post( 9, 'proyecto' ),
			'of'   => array( 'sector' => array( new \WP_Term( 5 ), new \WP_Term( 6 ), new \WP_Term( 7 ) ) ),
		);
		$this->assertSame( array( 'https://tienda.test/sector/salud/publica/', 'https://tienda.test/sector/salud/', 'https://tienda.test/proyecto/', 'https://tienda.test/proyectos/' ), Trail::sections( $map, 'https://tienda.test', '/proyecto/hospital/' ), 'El sector más específico primero' );

		$category           = new \WP_Term( 40 );
		$category->taxonomy = 'category';
		$GLOBALS['imm_test'] = array( 'term' => $category, 'is' => array( 'category' ) );
		$this->assertSame( array( 'https://tienda.test/category/', 'https://tienda.test/blog/' ), Trail::sections( $map, 'https://tienda.test', '/category/guias/' ) );

		foreach ( array( 'front', '404', 'search' ) as $page ) {
			$GLOBALS['imm_test'] = array( 'is' => array( $page ) );
			$this->assertSame( array(), Trail::sections( $map, 'https://tienda.test', '/x/y/' ), $page );
		}
	}

	public function test_anchors_count_links_but_not_icons(): void {
		$html = '<use href="#imm-i-house"/><a href="#">Arriba</a><a class="x" href="#servicios">S</a><a href="https://tienda.test/#contacto">C</a><a href="https://tienda.test/otra/#x">X</a>';
		$this->assertSame( 2, Trail::anchors( $html, array( 'https://tienda.test/' ) ) );
	}

	public function test_first_level_items_carry_the_mark_and_the_rest_do_not(): void {
		$items = array(
			array( 'id' => 'a', 'type' => 'link', 'label' => 'A', 'url' => 'https://tienda.test/a/', 'children' => array( array( 'id' => 'b', 'type' => 'link', 'label' => 'B', 'url' => 'https://tienda.test/b/', 'children' => array() ) ) ),
		);
		$items = array_map( static fn( $i ) => $i + array( 'icon' => '', 'image' => array( 'id' => 0, 'url' => '' ) ), Normalizer::menu( array( 'items' => $items ) )['items'] );
		$html  = self::parts( array( 'drawer' => array( 'enabled' => true ) ), $items )['drawer_guest'];
		$this->assertSame( 1, substr_count( $html, Trail::ROOT . ' class="imm-it' ) );
	}

	// ── Barra de acción ─────────────────────────────────────────────────────────────────────────

	private static function bar( array $buttons, array $extra = array(), array $module = array() ): array {
		return array(
			'drawer'     => array( 'enabled' => true, 'whatsapp' => array( 'number' => '573001112233' ) ),
			'action_bar' => array(
				'enabled' => true,
				'items'   => array( array( 'id' => 's', 'types' => array( 'servicio' ), 'buttons' => $buttons ) + $extra ),
			) + $module,
		);
	}

	public function test_values_are_cleaned_and_limited(): void {
		$p = Normalizer::profile(
			self::bar(
				array(
					array( 'action' => 'link', 'label' => 'Uno', 'value' => 'javascript:alert(1)' ),
					array( 'action' => 'link', 'label' => 'Dos', 'value' => '/cotizar/?s={titulo}&u={url}' ),
					array( 'action' => 'link', 'label' => 'Tres', 'value' => '/x/' ),
					array( 'action' => 'phone', 'style' => 'icon', 'value' => '601 123-45 67' ),
					array( 'action' => 'link', 'style' => 'icon', 'value' => 'javascript:{campo:x}' ),
					array( 'action' => 'share', 'style' => 'main' ),
					array( 'action' => 'whatsapp', 'style' => 'icon' ),
				)
			)
		)['action_bar']['items'][0];
		$this->assertSame( array( 'Uno', 'Dos', '', '' ), array_column( $p['buttons'], 'label' ), 'Dos botones y dos iconos' );
		$this->assertSame( '', $p['buttons'][0]['value'] );
		$this->assertSame( '/cotizar/?s={titulo}&u={url}', $p['buttons'][1]['value'] );
		$this->assertSame( '6011234567', $p['buttons'][2]['value'] );
		$this->assertSame( '', $p['buttons'][3]['value'] );
		$many = Normalizer::profile( array( 'action_bar' => array( 'items' => array_fill( 0, 9, array( 'types' => array( 'x' ) ) ) ) ) );
		$this->assertCount( Normalizer::MAX_BARS, $many['action_bar']['items'] );
	}

	public function test_buttons_use_the_panel_number_and_the_name_of_the_page(): void {
		$parts = self::parts( self::bar( array( array( 'id' => 'w', 'action' => 'whatsapp', 'message' => 'Me interesa {titulo}' ), array( 'id' => 'c', 'action' => 'link', 'style' => 'alt', 'label' => 'Cotizar', 'value' => '/cotizar/?s={titulo}' ), array( 'action' => 'phone' ) ) ) );
		$this->assertStringContainsString( 'href="https://wa.me/573001112233?text=Me%20interesa%20' . Renderer::PAGE_TITLE_TOKEN . '"', $parts['act_0'] );
		$this->assertStringContainsString( '/cotizar/?s=' . Renderer::PAGE_TITLE_TOKEN . '"', $parts['act_0'] );
		$this->assertStringNotContainsString( 'tel:', $parts['act_0'], 'Sin teléfono en el panel, sin botón' );
		$this->assertArrayNotHasKey( 'act_0', self::parts( array( 'drawer' => array( 'enabled' => true ) ) ), 'Apagada: nada' );
	}

	public function test_custom_fields_are_read_per_page_and_never_the_private_ones(): void {
		$raw   = self::bar( array( array( 'id' => 't', 'action' => 'phone', 'value' => '{campo:telefono}' ), array( 'id' => 'm', 'action' => 'map', 'style' => 'alt', 'value' => '{campo:_clave}' ) ), array( 'name' => true ) );
		$html  = self::parts( $raw )['act_0'];
		$bar   = array( 'fields' => array( 0 => array( 'a' => 'phone', 'v' => '{campo:telefono}', 'm' => '' ), 1 => array( 'a' => 'map', 'v' => '{campo:_clave}', 'm' => '' ) ) );
		$GLOBALS['imm_test'] = array( 'term' => new \WP_Post( 3, 'servicio' ), 'meta' => array( 'telefono' => '601 555 "><b>', '_clave' => 'secreto' ) );
		$out   = ActionBar::fill( $html, $bar );
		$this->assertStringContainsString( 'href="tel:601555"', $out );
		$this->assertStringNotContainsString( 'secreto', $out );
		$this->assertStringNotContainsString( '%%IMM_AF', $out );
		$this->assertStringContainsString( 'Ortodoncia – Brackets', $out );
		$GLOBALS['imm_test']['meta'] = array();
		$this->assertSame( '', ActionBar::fill( $html, $bar ), 'Sin ningún dato no hay barra' );
		$link = array( 'fields' => array( 0 => array( 'a' => 'link', 'v' => '{campo:enlace}', 'm' => '' ) ) );
		$GLOBALS['imm_test']['meta'] = array( 'enlace' => 'javascript:alert(1)' );
		$html = self::parts( self::bar( array( array( 'action' => 'link', 'value' => '{campo:enlace}' ) ) ) )['act_0'];
		$this->assertStringNotContainsString( 'javascript', ActionBar::fill( $html, $link ) );
	}

	public function test_each_page_gets_its_bar(): void {
		$bars = array( array( 'types' => array( 'servicio' ), 'ids' => array() ), array( 'types' => array(), 'ids' => array( 50, 51 ) ) );
		$pick = static function ( ?\WP_Post $post, array $is = array() ) use ( $bars ): int {
			$GLOBALS['imm_test'] = array( 'term' => $post, 'is' => $is );
			return ActionBar::pick( $bars );
		};
		$this->assertSame( 0, $pick( new \WP_Post( 3, 'servicio' ) ) );
		$this->assertSame( 1, $pick( new \WP_Post( 50, 'page' ) ) );
		$this->assertSame( 1, $pick( new \WP_Post( 77, 'page', 51 ) ), 'Página nueva dentro de una elegida' );
		$this->assertSame( -1, $pick( new \WP_Post( 78, 'page' ) ) );
		$this->assertSame( -1, $pick( new \WP_Post( 50, 'page' ), array( 'front' ) ) );
		$this->assertSame( -1, $pick( new \WP_Post( 3, 'servicio' ), array( 'password' ) ) );
		$this->assertSame( -1, $pick( null ) );
	}

	public function test_header_needs_the_top_bar_and_goes_back_to_the_parent(): void {
		$raw = self::bar( array( array( 'action' => 'whatsapp' ) ), array(), array( 'header' => 'solid' ) );
		$this->assertSame( '', self::parts( $raw )['acthead'] );
		$head = self::parts( $raw + array( 'app_bar' => array( 'enabled' => true ) ) )['acthead'];
		$this->assertStringContainsString( 'data-imm-ph="solid"', $head );
		$GLOBALS['imm_test'] = array( 'term' => new \WP_Post( 11, 'servicio', 10 ) );
		$this->assertStringContainsString( 'href="https://tienda.test/servicio/ortodoncia/"', ActionBar::head( $head, array() ) );
		$GLOBALS['imm_test'] = array( 'term' => new \WP_Post( 9, 'proyecto' ) );
		$this->assertStringContainsString( 'href="https://tienda.test/proyectos/"', ActionBar::head( $head, array( 'proyecto' => 'https://tienda.test/proyectos/' ) ) );
	}

	// ── Secciones y directorios ─────────────────────────────────────────────────────────────────

	private static function sections( array $options, array $s, string $type = '' ): string {
		$p = Normalizer::profile( array( 'sections' => array( 'enabled' => true, 'items' => array( array( 'type' => 'servicio', 'taxonomy' => '' ) ) ) + $options ) );
		return Sections::render( self::parts( $p )['sections'], $p['sections'], $s, self::MAP, 'x{}', $type );
	}

	public function test_inside_a_service_its_children_or_its_siblings(): void {
		$s                   = array( 'type' => 'servicio', 'taxonomy' => '' );
		$GLOBALS['imm_test'] = array( 'term' => new \WP_Post( 10, 'servicio' ) );
		$html                = self::sections( array(), $s );
		$this->assertStringContainsString( 'Brackets', $html );
		$this->assertStringNotContainsString( 'Estética', $html );
		$this->assertStringContainsString( 'href="https://tienda.test/s/orto/" aria-current="page"', $html, '«Todo» es la página que se ve' );

		Sections::reset();
		$GLOBALS['imm_test'] = array( 'term' => new \WP_Post( 12, 'servicio', 10 ) );
		$html                = self::sections( array(), $s );
		$this->assertStringContainsString( 'href="https://tienda.test/s/orto/invisible/" aria-current="page"', $html );
		$this->assertSame( 1, substr_count( $html, 'aria-current' ) );

		Sections::reset();
		$this->assertSame( '', self::sections( array( 'siblings' => false ), $s ) );

		$GLOBALS['imm_test'] = array( 'term' => new \WP_Post( 20, 'servicio' ) );
		$html                = self::sections( array( 'all' => false ), $s );
		$this->assertStringContainsString( 'Ortodoncia', $html, 'De primer nivel y sin nada dentro: los de primer nivel' );
		$this->assertStringNotContainsString( 'imm-sub-all', $html );
		$this->assertSame( '', self::sections( array(), $s ), 'Una vez por página' );
	}

	public function test_which_section_goes_on_each_page(): void {
		$items = array(
			array( 'type' => 'post', 'taxonomy' => 'category', 'map' => 'm' ),
			array( 'type' => 'proyecto', 'taxonomy' => 'sector', 'map' => 'm' ),
			array( 'type' => 'servicio', 'taxonomy' => '', 'map' => 'm' ),
		);
		$pick  = static function ( array $page ) use ( $items ): int {
			$GLOBALS['imm_test'] = $page;
			return Sections::pick( $items, array( 'm' => self::MAP ) );
		};
		$this->assertSame( 0, $pick( array( 'is' => array( 'home' ) ) ) );
		$this->assertSame( 0, $pick( array( 'is' => array( 'category' ) ) ) );
		$this->assertSame( 1, $pick( array( 'is' => array( 'archive:proyecto' ) ) ) );
		$this->assertSame( 1, $pick( array( 'is' => array( 'tax:sector' ) ) ) );
		$this->assertSame( 2, $pick( array( 'term' => new \WP_Post( 10, 'servicio' ) ) ) );
		$this->assertSame( -1, $pick( array( 'term' => new \WP_Post( 99, 'servicio' ) ) ) );
		$this->assertSame( -1, $pick( array( 'term' => new \WP_Post( 10, 'post' ) ) ) );
	}

	public function test_directory_groups_and_short_text(): void {
		$p    = Normalizer::profile( array( 'directory' => array( 'enabled' => true, 'items' => array( array( 'id' => 'serv', 'title' => 'Servicios', 'type' => 'servicio' ), array( 'id' => 'serv', 'type' => 'otro' ), array( 'type' => '' ) ) ) ) );
		$dir  = $p['directory']['items'];
		$this->assertCount( 1, $dir, 'Sin ids repetidos ni tipos vacíos' );
		$page = static fn( string $key ): string => Catalog::render( array( 'parts' => array( 'catalog' => self::parts( $p )['dir_serv'] ), 'catalog' => $dir[0], 'catalog_css' => CssBuilder::directory( $dir[0] ) ), self::MAP, $key );
		$html = $page( 'serv' );
		$this->assertStringContainsString( 'imm-cat--cards', $html );
		$this->assertMatchesRegularExpression( '#imm-cat-h"><a href="https://tienda.test/s/orto/">Ortodoncia.*Brackets#s', $html );
		$this->assertLessThan( strpos( $html, 'Ortodoncia' ), strpos( $html, 'Estética' ), 'Los que no tienen nada dentro, juntos al principio' );
		$this->assertSame( '', $page( 'serv' ), 'Cada una, una vez por página' );
		$this->assertNotSame( '', $page( 'otra' ) );
	}

	public function test_css_only_when_used(): void {
		$css = CssBuilder::build( Normalizer::profile( array() ), Normalizer::settings( array() ) );
		$this->assertSame( '', $css['action'] . $css['sections'] );
		$this->assertStringNotContainsString( 'imm-pl', $css['full'] );
		$css = CssBuilder::build( Normalizer::profile( self::bar( array( array( 'action' => 'whatsapp' ) ), array(), array( 'header' => 'solid' ) ) + array( 'app_bar' => array( 'enabled' => true ) ) ), Normalizer::settings( array() ) );
		$this->assertStringContainsString( '.imm-ph', $css['action'] );
		$this->assertStringNotContainsString( 'single-product', $css['action'] );
	}

	// ── Sedes ───────────────────────────────────────────────────────────────────────────────────

	public function test_places_in_the_panel(): void {
		$raw  = array( 'drawer' => array( 'enabled' => true, 'places' => array( 'enabled' => true, 'title' => 'Sedes', 'items' => array( array( 'name' => 'Centro', 'address' => 'Cra 23 # 25-32', 'phone' => '601 123', 'hours' => array( array( 'days' => array( 1, 2, 3, 4, 5 ), 'from' => '08:00', 'to' => '18:00' ) ) ), array( 'name' => '' ) ) ) ) );
		$html = self::parts( $raw )['drawer_guest'];
		$this->assertStringContainsString( 'https://www.google.com/maps/search/?api=1&amp;query=Cra%2023%20%23%2025-32', $html );
		$this->assertStringContainsString( 'href="tel:601123"', $html );
		$this->assertStringContainsString( 'Lun a Vie: ', $html );
		$this->assertMatchesRegularExpression( '/data-imm-hours="1,2,3,4,5\|08:00\|18:00;-?\d+"/', $html );
		$this->assertSame( 1, substr_count( $html, 'imm-pl-i' ), 'Una sede vacía no sale' );
		$raw['drawer']['places']['enabled'] = false;
		$this->assertStringNotContainsString( 'imm-pl', self::parts( $raw )['drawer_guest'] );
	}

	public function test_hours_as_text(): void {
		$same = static fn( string $t ): string => $t;
		$line = static fn( array $days, string $from = '08:00', string $to = '18:00' ): string => Hours::lines( array( array( 'days' => $days, 'from' => $from, 'to' => $to ) ), $same )[0];
		$this->assertStringStartsWith( 'Lun a Vie: ', $line( array( 1, 2, 3, 4, 5 ) ) );
		$this->assertStringStartsWith( 'Sáb, Dom: ', $line( array( 0, 6 ) ) );
		$this->assertStringStartsWith( 'Lun, Mié, Vie: ', $line( array( 1, 3, 5 ) ) );
		$this->assertSame( 'Todos los días: 24 horas', $line( array( 0, 1, 2, 3, 4, 5, 6 ), '00:00', '00:00' ) );
		$this->assertSame( array(), Hours::lines( array( array( 'days' => array(), 'from' => '08:00', 'to' => '18:00' ) ), $same ) );
	}
}
