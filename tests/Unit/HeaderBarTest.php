<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Model\Defaults;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * v0.13: barra horizontal de escritorio («☰ Todo» y las categorías del primer nivel).
 */
final class HeaderBarTest extends TestCase {

	private const SITE = array(
		'name'       => 'Tienda',
		'logo'       => '',
		'home_url'   => 'https://tienda.test/',
		'breakpoint' => 1024,
	);

	private static function profile( array $bar = array(), array $desktop = array(), array $more = array() ): array {
		return Normalizer::profile( $more + array( 'desktop' => $desktop + array( 'enabled' => true, 'bar' => $bar + array( 'enabled' => true ) ) ) );
	}

	private static function link( string $id, array $children = array(), array $more = array() ): array {
		return $more + array(
			'id'       => $id,
			'type'     => 'link',
			'label'    => ucfirst( $id ),
			'url'      => 'https://tienda.test/' . $id . '/',
			'children' => $children,
		);
	}

	private static function parts( array $profile, ?array $items = null ): array {
		$items ??= array(
			self::link( 'moda', array( self::link( 'mujer', array( self::link( 'blusas' ) ) ) ) ),
			self::link( 'titulo', array( self::link( 'hogar' ) ), array( 'type' => 'heading' ) ),
			self::link( 'marcas', array( self::link( 'nike' ) ), array( 'url' => '' ) ),
			self::link( 'nada', array(), array( 'url' => '' ) ),
			array( 'id' => 'raya', 'type' => 'divider' ),
			self::link( 'mayorista', array(), array( 'visibility' => 'logged_in' ) ),
		);
		return ( new Renderer( $profile, self::SITE ) )->render( Normalizer::menu( array( 'items' => $items ) )['items'] );
	}

	public function test_off_by_default_and_needs_the_desktop_menu(): void {
		$this->assertFalse( Defaults::profile()['desktop']['bar']['enabled'] );
		$this->assertSame( '', self::parts( Normalizer::profile( array( 'desktop' => array( 'enabled' => true ) ) ) )['hbar'] );
		$this->assertSame( '', self::parts( self::profile( array(), array( 'enabled' => false ) ) )['hbar'] );
	}

	public function test_first_level_as_real_links(): void {
		$html = self::parts( self::profile() )['hbar'];
		$this->assertStringContainsString( '<a href="https://tienda.test/moda/">Moda</a>', $html );
		$this->assertStringContainsString( 'href="https://tienda.test/hogar/"', $html ); // Dentro de un encabezado: sube.
		$this->assertStringNotContainsString( 'Titulo', $html );
		$this->assertStringNotContainsString( 'mujer', $html ); // Las subcategorías no viajan dos veces.
		$this->assertStringNotContainsString( 'Nada', $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*popovertarget="imm-drawer"[^>]*>.*?Todo/s', $html );
	}

	public function test_items_with_a_submenu_get_a_button_that_works_without_js(): void {
		$html = self::parts( self::profile() )['hbar'];
		$this->assertMatchesRegularExpression( '/<button type="button" popovertarget="imm-drawer"[^>]*data-hb="moda"[^>]*aria-label="Subcategorías de Moda"/', $html );
		$this->assertMatchesRegularExpression( '/<button type="button" popovertarget="imm-drawer"[^>]*data-hb="marcas"[^>]*>Marcas/', $html ); // Sin página propia.
		$plain = self::parts( self::profile( array( 'dropdown' => false ) ) );
		$this->assertStringNotContainsString( 'data-hb', $plain['hbar'] );
		$this->assertStringNotContainsString( 'data-desk', $plain['drawer_guest'] ); // Sin desplegables no hay módulo de escritorio.
		$this->assertStringContainsString( 'data-desk="(min-width:1025px)"', self::parts( self::profile() )['drawer_guest'] );
	}

	public function test_items_for_logged_in_users_only_go_in_their_copy(): void {
		$parts = self::parts( self::profile() );
		$this->assertStringNotContainsString( 'Mayorista', $parts['hbar'] );
		$this->assertStringContainsString( 'Mayorista', $parts['hbar_user'] );
	}

	public function test_long_menus_are_cut_and_texts_are_escaped(): void {
		$many = array_map( static fn( $i ) => self::link( 'c' . $i, array(), array( 'label' => $i ? 'Cat ' . $i : '<img src=x onerror=alert(1)>A' ) ), range( 0, 40 ) );
		$html = self::parts( self::profile( array( 'label' => '<b>Ver</b> "todo"' ) ), $many )['hbar'];
		$this->assertSame( 20, substr_count( $html, '<li>' ) );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( '<span>Ver &quot;todo&quot;</span>', $html );
	}

	public function test_css_only_with_the_bar_and_a_safe_selector(): void {
		$settings = Normalizer::settings( array() );
		$css      = CssBuilder::build( self::profile( array( 'hide' => '.main-navigation' ) ), $settings );
		$this->assertStringContainsString( '@media (max-width:1024px){nav.imm-hbar{display:none!important}}', $css['hbar'] );
		$this->assertStringContainsString( ':is(.main-navigation){display:none!important}', $css['critical'] );
		$this->assertSame( '', CssBuilder::build( Normalizer::profile( array() ), $settings )['hbar'] );
		$this->assertDoesNotMatchRegularExpression( '/[{};<]/', self::profile( array( 'hide' => 'a}body{display:none;</style>' ) )['desktop']['bar']['hide'] );
		$this->assertSame( 'plain', self::profile( array( 'style' => 'x"><script>' ) )['desktop']['bar']['style'] );
	}
}
