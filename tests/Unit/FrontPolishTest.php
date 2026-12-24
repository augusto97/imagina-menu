<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

/** Fallas visuales encontradas en la revisión de la v0.9.1: que no vuelvan. */
final class FrontPolishTest extends TestCase {

	/**
	 * @param array<string, mixed> $profile
	 * @param array<mixed>         $items
	 * @param array<string, mixed> $site
	 */
	private static function drawer( array $profile, array $items = array(), array $site = array() ): string {
		$site += array(
			'name'             => 'Clínica',
			'logo'             => 'https://sitio.test/logo.png',
			'home_url'         => 'https://sitio.test/',
			'account_url'      => 'https://sitio.test/wp-login.php',
			'cart_url'         => '',
			'search_post_type' => '',
		);
		return ( new Renderer( Normalizer::profile( $profile ), $site ) )->render( Normalizer::menu( array( 'items' => $items ) )['items'] )['drawer_guest'];
	}

	public function test_long_words_use_fewer_columns(): void {
		$item = static fn( string $label ) => array(
			array(
				'label'    => 'Servicios',
				'url'      => '/servicios/',
				'children' => array( array( 'label' => $label, 'url' => '/a/' ), array( 'label' => 'Implantes dentales', 'url' => '/b/' ) ),
			),
		);
		$pane = array( 'drawer' => array( 'submenu_mode' => 'two_pane' ) );
		$this->assertStringContainsString( 'class="imm-tp-grid imm-long"', self::drawer( $pane, $item( 'Odontopediatría' ) ) );
		$this->assertStringContainsString( 'class="imm-tp-grid imm-long"', self::drawer( $pane, $item( 'Consultoría' ) ), 'Con 11 letras ya no cabe en tres columnas de un iPhone' );
		$this->assertStringContainsString( 'class="imm-tp-grid"', self::drawer( $pane, $item( 'Accesorios' ) ) );
		$this->assertStringContainsString( 'class="imm-tp-grid"', self::drawer( $pane, $item( 'Limpieza dental y profilaxis' ) ), 'Varias palabras cortas: se parten en líneas' );
	}

	public function test_account_and_close_share_a_row_without_logo(): void {
		$inside = array( 'drawer' => array( 'close_position' => 'inside', 'show_logo' => false ) );
		$html   = self::drawer( $inside );
		$this->assertMatchesRegularExpression( '#<div class="imm-d-top"><a class="imm-account".*?</a><button type="button" class="imm-close imm-close--in"#s', $html );
		$this->assertSame( 1, substr_count( $html, 'class="imm-account"' ) );
		// Con logo, la cuenta va debajo; con el botón afuera, no hay fila de arriba.
		$this->assertMatchesRegularExpression( '#</button></div><a class="imm-account"#', self::drawer( array( 'drawer' => array( 'close_position' => 'inside' ) ) ) );
		$this->assertStringNotContainsString( 'imm-d-top', self::drawer( array( 'drawer' => array( 'show_logo' => false ) ) ) );
	}

	public function test_registration_is_only_offered_when_possible(): void {
		$this->assertStringContainsString( '<strong>Ingresar</strong>', self::drawer( array(), array(), array( 'can_register' => false ) ) );
		$this->assertStringContainsString( '<strong>Ingresar o registrarse</strong>', self::drawer( array(), array(), array( 'can_register' => true ) ) );
	}

	public function test_drawer_has_its_own_logo(): void {
		$this->assertStringContainsString( 'src="https://sitio.test/logo.png"', self::drawer( array() ) );
		$html = self::drawer( array( 'drawer' => array( 'logo_image' => array( 'id' => 5, 'url' => 'https://sitio.test/logo-blanco.png' ) ) ) );
		$this->assertStringContainsString( 'src="https://sitio.test/logo-blanco.png"', $html );
		$this->assertStringNotContainsString( 'logo.png"', $html );
		$this->assertSame( '', Normalizer::profile( array( 'drawer' => array( 'logo_image' => array( 'url' => 'javascript:alert(1)' ) ) ) )['drawer']['logo_image']['url'] );
	}

	public function test_theme_bar_is_hidden_only_with_ours(): void {
		$bar = array( 'enabled' => true, 'items' => array( array( 'action' => 'link', 'label' => 'Inicio', 'url' => '/' ) ), 'hide_theme' => '.tema-barra' );
		$css = CssBuilder::build( Normalizer::profile( array( 'bottom_bar' => $bar ) ), Normalizer::settings( array() ) );
		$this->assertMatchesRegularExpression( '/@media \(max-width:1024px\)\{[^{]*\.tema-barra\)?\{display:none!important\}/', $css['bbar_space'], 'Va con la reserva de alto: solo se imprime donde se ve nuestra barra' );
		$this->assertStringNotContainsString( '.tema-barra', $css['critical'] . $css['full'] );
		$this->assertStringNotContainsString( '{', Normalizer::profile( array( 'bottom_bar' => array( 'hide_theme' => '.a{color:red}' ) ) )['bottom_bar']['hide_theme'] );
	}

	public function test_full_width_panel_has_square_corners(): void {
		$css = static fn( int $width ) => CssBuilder::build( Normalizer::profile( array( 'drawer' => array( 'width' => $width ), 'design' => array( 'style' => array( 'panel' => 'rounded' ) ) ) ), Normalizer::settings( array() ) )['full'];
		$this->assertStringContainsString( '{.imm-side-left{border-radius:0}}', $css( 100 ) );
		$this->assertStringNotContainsString( '{.imm-side-left{border-radius:0}}', $css( 86 ) );
	}

	public function test_buy_bar_carries_the_from_label(): void {
		$parts = ( new Renderer( Normalizer::profile( array( 'product' => array( 'enabled' => true ) ) ), array( 'name' => 'T', 'logo' => '', 'home_url' => 'https://t.test/', 'account_url' => '', 'cart_url' => 'https://t.test/carrito/', 'search_post_type' => 'product' ) ) )->render( array() );
		$this->assertStringContainsString( Renderer::P_FROM_ON . 'Desde %s' . Renderer::P_FROM_OFF . Renderer::P_PRICE, $parts['buy'] );
	}
}
