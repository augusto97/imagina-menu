<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\Icons;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Frontend\Frontend;
use ImaginaMenu\Integrations\MenuImport;
use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Model\SvgIcon;
use PHPUnit\Framework\TestCase;

/**
 * v0.13: piezas del panel (llamar, texto libre, cuenta, moneda), iconos propios y emojis, ítems por rol
 * e importación desde otros plugins de menú.
 */
final class FlexiblePanelTest extends TestCase {

	/** @return array<string, string> */
	private static function render( array $profile, array $items, array $extra = array() ): array {
		$site = array(
			'name'             => 'Tienda',
			'logo'             => '',
			'home_url'         => 'https://tienda.test/',
			'account_url'      => 'https://tienda.test/mi-cuenta/',
			'orders_url'       => 'https://tienda.test/mi-cuenta/pedidos/',
			'cart_url'         => 'https://tienda.test/carrito/',
			'search_post_type' => 'product',
		);
		return ( new Renderer( Normalizer::profile( $profile ), $extra + $site ) )->render( Normalizer::menu( array( 'items' => $items ) )['items'] );
	}

	private static function link( string $label, array $more = array() ): array {
		return $more + array(
			'id'    => strtolower( $label ),
			'label' => $label,
			'url'   => 'https://tienda.test/' . strtolower( $label ) . '/',
		);
	}

	private static function for_roles( string $label, array $roles, array $more = array() ): array {
		return self::link( $label, $more + array( 'visibility' => 'logged_in', 'roles' => $roles ) );
	}

	// ── Panel ───────────────────────────────────────────────────────────────────────────────────

	public function test_new_panel_pieces_are_off_by_default(): void {
		$html = implode( '', self::render( array(), array( self::link( 'Uno' ) ), array( 'multicurrency' => 'fox' ) ) );
		foreach ( array( 'imm-call', 'imm-blk', 'imm-acl', Renderer::CURRENCY_TOKEN, Renderer::LOGOUT_TOKEN, 'name="imm-g-' ) as $piece ) {
			$this->assertStringNotContainsString( $piece, $html, $piece );
		}
	}

	public function test_call_button_needs_a_valid_number(): void {
		$on = self::render( array( 'drawer' => array( 'call' => array( 'enabled' => true, 'number' => '+57 (606) 123-45 67', 'label' => 'Llama <b>ya</b>' ) ) ), array() )['drawer_guest'];
		$this->assertStringContainsString( 'href="tel:+576061234567"', $on );
		$this->assertStringNotContainsString( '<b>', $on );
		$off = self::render( array( 'drawer' => array( 'call' => array( 'enabled' => true, 'number' => 'javascript:alert(1)' ) ) ), array() )['drawer_guest'];
		$this->assertStringNotContainsString( 'javascript', $off );
	}

	public function test_free_text_is_compiled_and_shortcodes_run_per_visit(): void {
		$plain = self::render( array( 'drawer' => array( 'block' => array( 'enabled' => true, 'content' => 'Abierto <script>alert(1)</script><a href="/x">hoy</a>' ) ) ), array() );
		$this->assertStringContainsString( 'imm-blk', $plain['drawer_guest'] );
		$this->assertStringContainsString( '<a href="/x">hoy</a>', $plain['drawer_guest'] );
		$this->assertStringNotContainsString( '<script', $plain['drawer_guest'] );
		$code = self::render( array( 'drawer' => array( 'block' => array( 'enabled' => true, 'content' => '[formulario id="3"]' ) ) ), array() );
		$this->assertStringContainsString( Renderer::BLOCK_TOKEN, $code['drawer_guest'] );
		$this->assertStringNotContainsString( '[formulario', $code['drawer_guest'] );
		$this->assertSame( '[formulario id="3"]', $code['block'] );
	}

	public function test_account_links_only_for_logged_in_people(): void {
		$parts = self::render( array( 'drawer' => array( 'account' => true, 'account_links' => true ) ), array() );
		$this->assertStringNotContainsString( 'imm-acl', $parts['drawer_guest'] );
		$this->assertStringContainsString( 'href="https://tienda.test/mi-cuenta/pedidos/"', $parts['drawer_user'] );
		$this->assertStringContainsString( Renderer::LOGOUT_TOKEN, $parts['drawer_user'] );
	}

	public function test_one_open_at_a_time_groups_siblings(): void {
		$items = array(
			self::link( 'Ropa', array( 'children' => array( self::link( 'Mujer', array( 'children' => array( self::link( 'Faldas' ) ) ) ) ) ) ),
			self::link( 'Hogar', array( 'children' => array( self::link( 'Cocina' ) ) ) ),
		);
		$html = self::render( array( 'drawer' => array( 'submenu_mode' => 'accordion', 'single_open' => true ) ), $items )['drawer_guest'];
		$this->assertSame( 2, substr_count( $html, 'name="imm-g-root"' ), 'Los del primer nivel se cierran entre sí' );
		$this->assertSame( 1, substr_count( $html, 'name="imm-g-ropa"' ), 'Cada submenú tiene su propio grupo: abrir «Mujer» no cierra «Ropa»' );
		$slide = self::render( array( 'drawer' => array( 'submenu_mode' => 'slide', 'single_open' => true ) ), $items )['drawer_guest'];
		$this->assertStringNotContainsString( 'name="imm-g-', $slide );
	}

	// ── Iconos ──────────────────────────────────────────────────────────────────────────────────

	public function test_svg_is_rewritten_from_an_allowlist(): void {
		$icon = SvgIcon::clean(
			'<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">
			<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 48 48" onload="alert(1)">
			<script>alert(2)</script><style>@import url(https://malo.test/x.css);.a{fill:#f00}</style>
			<image href="https://malo.test/i.png"/><use xlink:href="#x"/><foreignObject><p>hola</p></foreignObject>
			<a href="javascript:alert(3)"><path d="M1 1h2"/></a>
			<g transform="translate(2 2)"><path class="a" onclick="alert(4)" d="M0 0h10v10z" style="background:url(https://malo.test)"/></g></svg>'
		);
		$this->assertNotNull( $icon );
		$this->assertSame( '0 0 48 48', $icon['vb'] );
		$this->assertTrue( $icon['mono'] );
		$this->assertStringContainsString( '<path d="M0 0h10v10z" fill="currentColor"/>', $icon['body'] );
		$this->assertStringContainsString( 'transform="translate(2 2)"', $icon['body'] );
		foreach ( array( 'script', 'alert', 'malo', 'href', 'style', 'onclick', 'onload', 'image', 'foreignObject', '<a' ) as $bad ) {
			$this->assertStringNotContainsStringIgnoringCase( $bad, $icon['body'], $bad );
		}
	}

	public function test_svg_colors(): void {
		$two = SvgIcon::clean( '<svg width="20px" height="10" xmlns="http://www.w3.org/2000/svg"><circle cx="5" cy="5" r="4" fill="#FF0000"/><circle cx="15" cy="5" r="4" fill="rgb(0, 0, 255)"/></svg>' );
		$this->assertSame( '0 0 20 10', $two['vb'], 'Sin viewBox vale el tamaño' );
		$this->assertFalse( $two['mono'] );
		$this->assertStringContainsString( 'fill="#ff0000"', $two['body'] );
		$this->assertStringContainsString( 'fill="rgb(0, 0, 255)"', $two['body'] );
		$line = SvgIcon::clean( '<svg viewBox="0 0 24 24" fill="none" stroke="#111" stroke-width="2" xmlns="http://www.w3.org/2000/svg"><path d="M3 3h18"/></svg>' );
		$this->assertStringContainsString( 'fill="none" stroke="currentColor"', $line['body'] );
		$this->assertStringContainsString( 'stroke-width="2"', $line['body'] );
		$grad = SvgIcon::clean( '<svg viewBox="0 0 9 9" xmlns="http://www.w3.org/2000/svg"><path fill="url(#g)" d="M1 1h2"/></svg>' );
		$this->assertStringNotContainsString( 'url', $grad['body'], 'Los degradados pasan al color del menú' );
	}

	public function test_bad_svg_is_refused(): void {
		$this->assertNull( SvgIcon::clean( '' ) );
		$this->assertNull( SvgIcon::clean( 'hola' ) );
		$this->assertNull( SvgIcon::clean( '<html><path d="M1 1"/></html>' ) );
		$this->assertNull( SvgIcon::clean( '<svg viewBox="0 0 9 9" xmlns="http://www.w3.org/2000/svg"><text>x</text></svg>' ), 'Sin formas' );
		$this->assertNull( SvgIcon::clean( '<!DOCTYPE svg [<!ENTITY a "b">]><svg viewBox="0 0 9 9"><path d="M1 1"/></svg>' ) );
		$this->assertNull( SvgIcon::clean( '<svg viewBox="0 0 9 9">' . str_repeat( '<path d="M1 1h2"/>', 4000 ) . '</svg>' ), 'Demasiado grande' );
	}

	public function test_emoji_icons(): void {
		$icons = new Icons();
		$this->assertStringContainsString( '#imm-i-emoji-1f525', $icons->use( 'emoji-1f525' ) );
		$this->assertStringContainsString( '&#x1f525;</text>', $icons->sprite() );
		$this->assertTrue( $icons->exists( 'emoji-1f468-200d-1f373' ), 'Cocinero: dos dibujos unidos' );
		$this->assertTrue( $icons->exists( 'emoji-1f1e8-1f1f4' ), 'Bandera' );
		foreach ( array( 'emoji-3c-73-3e', 'emoji-61', 'emoji-', 'emoji-30', 'own-0123456789', 'emoji-1f525-3c' ) as $bad ) {
			$this->assertFalse( $icons->exists( $bad ), $bad );
		}
	}

	public function test_icons_from_other_plugins(): void {
		$cases = array(
			'fas fa-shopping-cart'               => 'shopping-cart',
			'dashicons dashicons-admin-home'     => 'house',
			'fa-solid fa-truck-fast fa-lg'       => 'truck',
			'fab fa-whatsapp'                    => 'si-whatsapp',
			'fa-brands fa-x-twitter'             => 'si-x',
			'mob-icon-star-1'                    => 'star',
			'home-1'                             => 'house',
			'fa fa-clock-o'                      => 'clock',
			'disabled'                           => '',
			'custom-icon-que-no-existe'          => '',
			'<script>'                           => '',
			''                                   => '',
		);
		foreach ( $cases as $from => $to ) {
			$this->assertSame( $to, MenuImport::icon( $from ), $from );
		}
	}

	public function test_import_map_points_to_real_icons(): void {
		$map   = ( new \ReflectionClassConstant( MenuImport::class, 'MAP' ) )->getValue();
		$icons = new Icons();
		$this->assertSame( array(), array_keys( array_filter( $map, static fn( $name ) => ! $icons->exists( $name ) ) ), 'Sin equivalente en la librería' );
	}

	// ── Ítems por rol ───────────────────────────────────────────────────────────────────────────

	public function test_roles_need_a_session(): void {
		$item = Normalizer::menu( array( 'items' => array( array( 'visibility' => 'any', 'roles' => array( 'mayorista' ) ), array( 'visibility' => 'logged_in', 'roles' => array( 'Mayorista', 'mayorista', '<x>', array() ) ) ) ) )['items'];
		$this->assertSame( array(), $item[0]['roles'] );
		$this->assertSame( array( 'mayorista', 'x' ), $item[1]['roles'] );
	}

	public function test_role_items_never_reach_other_people(): void {
		foreach ( array( 'slide', 'accordion', 'two_pane', 'tabs', 'grid' ) as $mode ) {
			$parts = self::render(
				array( 'drawer' => array( 'submenu_mode' => $mode ) ),
				array(
					self::for_roles( 'Secreta', array( 'mayorista' ), array( 'children' => array( self::link( 'Dentro' ) ) ) ),
					self::link( 'Ropa', array( 'children' => array( self::link( 'Faldas' ), self::for_roles( 'Lotes', array( 'mayorista', 'editor' ) ) ) ) ),
				)
			);
			$this->assertStringNotContainsString( 'Secreta', $parts['drawer_guest'], $mode );
			$this->assertStringNotContainsString( 'Lotes', $parts['drawer_guest'], $mode );
			$this->assertStringNotContainsString( Renderer::GATE, $parts['drawer_guest'], $mode );

			$customer = Frontend::gates( $parts['drawer_user'], array( 'customer' ) );
			$editor   = Frontend::gates( $parts['drawer_user'], array( 'editor' ) );
			$whole    = Frontend::gates( $parts['drawer_user'], array( 'customer', 'mayorista' ) );
			foreach ( array( $customer, $editor, $whole ) as $html ) {
				$this->assertStringContainsString( 'Faldas', $html, $mode );
				$this->assertStringNotContainsString( 'imm:r', $html, $mode );
				$this->assertSame( substr_count( $html, '<li' ), substr_count( $html, '</li>' ), $mode );
			}
			$this->assertStringNotContainsString( 'Secreta', $customer, $mode );
			$this->assertStringNotContainsString( 'Dentro', $customer, $mode );
			$this->assertStringNotContainsString( 'Lotes', $customer, $mode );
			$this->assertStringContainsString( 'Lotes', $editor, $mode );
			$this->assertStringNotContainsString( 'Secreta', $editor, $mode );
			$this->assertStringContainsString( 'Secreta', $whole, $mode );
			$this->assertStringContainsString( 'Dentro', $whole, $mode );
			if ( str_contains( $customer, 'imm-tp-pane' ) ) {
				$this->assertSame( 1, substr_count( $customer, ' checked' ), 'Siempre hay una categoría abierta' );
			}
		}
	}

	public function test_a_submenu_never_opens_empty(): void {
		$parts = self::render(
			array(),
			array(
				self::link( 'Empresas', array( 'children' => array( self::for_roles( 'Lotes', array( 'mayorista' ) ) ) ) ),
				array( 'id' => 'sin', 'label' => 'SinPagina', 'children' => array( self::for_roles( 'Precios', array( 'mayorista' ) ) ) ),
				array( 'type' => 'heading', 'id' => 'sec', 'label' => 'SoloEllos', 'children' => array( self::for_roles( 'Catalogo', array( 'mayorista' ) ) ) ),
			)
		);
		$guest = $parts['drawer_guest'];
		$this->assertStringContainsString( 'href="https://tienda.test/empresas/"', $guest );
		$this->assertStringNotContainsString( '<details', $guest, 'Con página propia queda como enlace' );
		$this->assertStringNotContainsString( 'SinPagina', $guest );
		$this->assertStringNotContainsString( 'SoloEllos', $guest );

		$other = Frontend::gates( $parts['drawer_user'], array( 'customer' ) );
		$this->assertSame( 1, substr_count( $other, 'Empresas' ) );
		$this->assertStringNotContainsString( '<details', $other );
		$this->assertStringNotContainsString( 'SinPagina', $other );
		$this->assertStringNotContainsString( 'SoloEllos', $other );

		$whole = Frontend::gates( $parts['drawer_user'], array( 'mayorista' ) );
		$this->assertSame( 2, substr_count( $whole, '<details' ) );
		$this->assertSame( 1, substr_count( $whole, 'id="imm-s-empresas"' ) );
		foreach ( array( 'Lotes', 'Precios', 'SoloEllos', 'Catalogo' ) as $label ) {
			$this->assertStringContainsString( $label, $whole );
		}
	}

	public function test_sections_keep_their_audience_in_two_panes(): void {
		$parts = self::render(
			array( 'drawer' => array( 'submenu_mode' => 'two_pane' ) ),
			array(
				array( 'type' => 'heading', 'label' => 'Socios', 'visibility' => 'logged_in', 'children' => array( self::link( 'Club', array( 'children' => array( self::link( 'Puntos' ) ) ) ) ) ),
				self::link( 'Ropa', array( 'children' => array( self::link( 'Faldas' ) ) ) ),
			)
		);
		$this->assertStringNotContainsString( 'Club', $parts['drawer_guest'], 'Antes el encabezado se quitaba y sus ítems los veían todos' );
		$this->assertStringContainsString( 'Club', $parts['drawer_user'] );
	}

	public function test_broken_markers_never_show_restricted_items(): void {
		$this->assertSame( 'a', Frontend::gates( 'a<!--imm:r1:x-->secreto', array() ) );
		$this->assertSame( 'a', Frontend::gates( 'a<!--imm:r1:x', array( 'x' ) ) );
		$this->assertSame( 'a12b', Frontend::gates( 'a<!--imm:r1:x-->1<!--imm:r2:y-->no<!--/imm:r2--><!--imm:r3:!y-->2<!--/imm:r3--><!--/imm:r1-->b', array( 'x' ) ) );
	}
}
