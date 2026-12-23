<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Core\Health;
use ImaginaMenu\Model\Defaults;
use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Model\Presets;
use PHPUnit\Framework\TestCase;

/** Fallos de la auditoría de la v0.8.0: que no vuelvan. */
final class StabilityTest extends TestCase {

	/**
	 * @param array<string, mixed> $profile
	 * @param array<mixed>         $items
	 * @return array<string, string>
	 */
	private static function render( array $profile, array $items = array() ): array {
		$site = array(
			'name'             => 'Tienda',
			'logo'             => '',
			'home_url'         => 'https://tienda.test/',
			'account_url'      => 'https://tienda.test/mi-cuenta/',
			'cart_url'         => 'https://tienda.test/carrito/',
			'search_post_type' => 'product',
		);
		return ( new Renderer( Normalizer::profile( $profile ), $site ) )->render( Normalizer::menu( array( 'items' => $items ) )['items'] );
	}

	public function test_moved_site_links_follow_the_new_domain(): void {
		$data = array(
			'css_url' => 'https://viejo.com/wp/wp-content/uploads/imm-1.css',
			'parts'   => array( 'drawer' => '<a href="https://viejo.com/a/">A</a><a href="https://viejo.com">B</a><a href="https://viejo.com.co/x">C</a>' ),
			'n'       => 3,
		);
		$out = Health::rebase( $data, array( 'https://viejo.com', 'https://viejo.com/wp' ), array( 'https://nuevo.com/$1', 'https://nuevo.com' ) );
		$this->assertSame( 'https://nuevo.com/wp-content/uploads/imm-1.css', $out['css_url'] );
		$this->assertStringContainsString( 'href="https://nuevo.com/$1/a/"', $out['parts']['drawer'] );
		$this->assertStringContainsString( 'href="https://nuevo.com/$1">B', $out['parts']['drawer'] );
		$this->assertStringContainsString( 'https://viejo.com.co/x', $out['parts']['drawer'], 'Otro dominio que empieza igual no se toca' );
		$this->assertSame( 3, $out['n'] );
		$this->assertSame( $data, Health::rebase( $data, array( 'https://viejo.com' ), array( 'https://viejo.com' ) ) );
	}

	public function test_default_colors_are_readable(): void {
		$pairs = array( array( 'accent_fg', 'accent' ), array( 'fg', 'bg' ), array( 'muted', 'bg' ), array( 'muted', 'hover_bg' ), array( 'head_fg', 'head_bg' ), array( 'bbar_fg', 'bbar_bg' ), array( 'bbar_active', 'bbar_bg' ), array( 'bbar_active', 'bbar_active_bg' ), array( 'fab_fg', 'fab_bg' ), array( 'badge_fg', 'badge_bg' ) );
		$all = array_column( Presets::all(), 'tokens', 'key' );
		$this->assertNotEmpty( $all );
		foreach ( $all as $name => $t ) {
			foreach ( $pairs as [ $fg, $bg ] ) {
				$this->assertGreaterThanOrEqual( 4.5, self::contrast( $t[ $fg ], $t[ $bg ] ), "$name: $fg sobre $bg" );
			}
		}
		// Modo oscuro: el activo de la barra inferior se aclara si no se lee.
		$profile                         = Defaults::profile();
		$profile['design']['color_mode'] = 'dark';
		$css                             = CssBuilder::build( Normalizer::profile( $profile ), Normalizer::settings( array() ) )['critical'];
		preg_match_all( '/--imm-bbar-active:(#[0-9a-f]{6})/', $css, $m );
		$this->assertCount( 2, $m[1], 'Claro y, después, el corregido para el oscuro' );
		$this->assertGreaterThanOrEqual( 4.5, self::contrast( $m[1][1], Presets::dark_tokens()['bbar_bg'] ) );

		$c = Defaults::profile()['product']['colors'];
		$this->assertGreaterThanOrEqual( 4.5, self::contrast( $c['add_fg'], $c['add_bg'] ) );
		$this->assertGreaterThanOrEqual( 4.5, self::contrast( $c['buy_fg'], $c['buy_bg'] ) );
	}

	private static function contrast( string $a, string $b ): float {
		$lum = static function ( string $hex ): float {
			$v = array();
			foreach ( array( 1, 3, 5 ) as $i ) {
				$x   = hexdec( substr( $hex, $i, 2 ) ) / 255;
				$v[] = $x <= 0.03928 ? $x / 12.92 : ( ( $x + 0.055 ) / 1.055 ) ** 2.4;
			}
			return 0.2126 * $v[0] + 0.7152 * $v[1] + 0.0722 * $v[2];
		};
		$x = array( $lum( $a ), $lum( $b ) );
		return ( max( $x ) + 0.05 ) / ( min( $x ) + 0.05 );
	}

	/** El estilo general de Elementor o del tema («.kit button:hover») no puede pintar nuestros botones. */
	public function test_controls_outrank_theme_styles(): void {
		$profile                          = Defaults::profile();
		$profile['app_bar']['enabled']    = true;
		$profile['bottom_bar']['enabled'] = true;
		$profile['bottom_bar']['items']   = Defaults::suggested_bottom_items( true );
		$css                              = CssBuilder::build( Normalizer::profile( $profile ), Normalizer::settings( array() ) );
		foreach ( array( '.imm-bb-it', '.imm-ab-btn', 'button.imm-ab-field' ) as $selector ) {
			$this->assertStringContainsString( $selector . ':not(#_){', $css['critical'] );
		}
		foreach ( array( 'button.imm-close', '.imm-wa', '.imm-cta', 'button.imm-close--out' ) as $selector ) {
			$this->assertStringContainsString( $selector . ':not(#_){', $css['full'] );
		}
		$this->assertStringContainsString( 'scroll-padding-top:', $css['critical'] );
	}

	public function test_custom_css_still_wins(): void {
		$profile                         = Defaults::profile();
		$profile['design']['custom_css'] = "/* a{b} */ .imm-a, .otra:is(.x, .y) { color: red }\n@media (max-width:300px){ .imm-cta::before { content:'x' } }\n.sitio a{color:blue}\n@keyframes imm-x{from{opacity:0}}";
		$css                             = CssBuilder::build( Normalizer::profile( $profile ), Normalizer::settings( array() ) )['full'];
		$this->assertStringContainsString( '.imm-a:not(#_), .otra:is(.x, .y) {', $css );
		$this->assertStringContainsString( '.imm-cta:not(#_)::before{', $css );
		$this->assertStringContainsString( '.sitio a{color:blue}', $css );
		$this->assertStringContainsString( '@keyframes imm-x{from{', $css );
	}

	public function test_contact_buttons_need_a_number(): void {
		$profile                          = Defaults::profile();
		$profile['bottom_bar']['enabled'] = true;
		$profile['bottom_bar']['items']   = array(
			array( 'action' => 'whatsapp', 'label' => 'WhatsApp', 'icon' => 'message-circle' ),
			array( 'action' => 'phone', 'label' => 'Llamar', 'icon' => 'phone' ),
			array( 'action' => 'cart', 'label' => 'Carrito', 'icon' => 'shopping-cart' ),
		);
		$html = self::render( $profile )['bbar'];
		$this->assertStringNotContainsString( 'WhatsApp', $html );
		$this->assertStringNotContainsString( 'Llamar', $html );
		$this->assertStringContainsString( 'Carrito', $html );
		// Con el número del panel, el de WhatsApp sí sale (y lo usa).
		$profile['drawer']['whatsapp']['number'] = '+57 300 111 2233';
		$this->assertStringContainsString( 'https://wa.me/573001112233', self::render( $profile )['bbar'] );
	}

	public function test_items_without_target_are_not_empty_links(): void {
		$items = array(
			array( 'label' => 'Borrada', 'url' => '' ),
			array(
				'label'    => 'Ropa',
				'url'      => '/ropa/',
				'children' => array( array( 'label' => 'Sin destino', 'url' => '' ), array( 'label' => 'Camisas', 'url' => '/camisas/' ) ),
			),
		);
		foreach ( array( 'slide', 'accordion', 'two_pane', 'tabs', 'grid' ) as $mode ) {
			$profile                           = Defaults::profile();
			$profile['drawer']['submenu_mode'] = $mode;
			$html                              = self::render( $profile, $items )['drawer_guest'];
			$this->assertStringNotContainsString( 'href=""', $html, $mode );
			$this->assertStringContainsString( 'Camisas', $html, $mode );
		}
	}

	public function test_relative_urls_of_cta_and_banners_hang_from_home(): void {
		$profile                      = Defaults::profile();
		$profile['drawer']['cta']     = array( 'enabled' => true, 'label' => 'Ofertas', 'url' => '/ofertas/' );
		$profile['drawer']['banners'] = array( array( 'image' => array( 'id' => 0, 'url' => 'https://tienda.test/b.jpg' ), 'url' => '/promo/', 'alt' => 'Promo' ) );
		$html                         = self::render( $profile )['drawer_guest'];
		$this->assertStringContainsString( 'class="imm-cta" href="https://tienda.test/ofertas/"', $html );
		$this->assertStringContainsString( 'class="imm-bn" href="https://tienda.test/promo/"', $html );
	}

	public function test_names_match_what_is_read(): void {
		$profile                     = Defaults::profile();
		$profile['trigger']['label'] = 'Categorías';
		$fab                         = self::render( $profile )['fab'];
		$this->assertStringContainsString( 'Categorías', $fab );
		$this->assertStringNotContainsString( 'aria-label', $fab, 'Con texto a la vista, el nombre es ese texto' );
		$profile['trigger']['label'] = '';
		$this->assertStringContainsString( 'aria-label="Abrir menú"', self::render( $profile )['fab'] );
		// El número del carrito forma parte del nombre del botón.
		$profile['app_bar']['enabled'] = true;
		$this->assertMatchesRegularExpression( '~<a class="imm-ab-btn" href="https://tienda.test/carrito/"[^>]*>(?:(?!</a>).)*<span class="imm-sr">~s', self::render( $profile )['appbar'] );
	}
}
