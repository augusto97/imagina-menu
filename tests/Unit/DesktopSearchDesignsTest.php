<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\CssBuilder;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * v0.5.12: rediseño de la cascada de escritorio con sus variantes y diseños del buscador.
 */
final class DesktopSearchDesignsTest extends TestCase {

	private static function full( array $input ): string {
		return CssBuilder::build( Normalizer::profile( $input ), Normalizer::settings( array() ) )['full'];
	}

	private static function dist( string $file ): string {
		return trim( (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/dist/' . $file ) );
	}

	public function test_defaults_and_invalid_values(): void {
		$p = Normalizer::profile( array() );
		$this->assertSame( array( 'auto', 'bold', 'plain', 'tint', false, 'top' ), array( $p['desktop']['columns'], $p['desktop']['headings'], $p['desktop']['groups'], $p['desktop']['active'], $p['desktop']['images'], $p['desktop']['view_all'] ) );
		$this->assertSame( array( 'plain', 'pill', 'chips', 'full' ), array( $p['search']['header'], $p['search']['field'], $p['search']['list'], $p['search']['layout'] ) );
		$bad = Normalizer::profile( array( 'desktop' => array( 'columns' => 7, 'active' => 'neon' ), 'search' => array( 'layout' => 'modal' ) ) );
		$this->assertSame( 'auto', $bad['desktop']['columns'] );
		$this->assertSame( 'tint', $bad['desktop']['active'] );
		$this->assertSame( 'full', $bad['search']['layout'] );
		$this->assertSame( '3', Normalizer::profile( array( 'desktop' => array( 'columns' => 3 ) ) )['desktop']['columns'], 'Un número también vale' );
	}

	public function test_cascade_is_a_clean_mega_menu(): void {
		// La base viaja en el módulo de escritorio: los celulares no la descargan.
		$css = (string) file_get_contents( IMM_DIR . '/assets/dist/desktop.js' );
		$this->assertMatchesRegularExpression( '/li:+before,[^{]*li:+after\{content:none\}/', $css, 'Sin los separadores del estilo de ítems del celular' );
		$this->assertStringContainsString( 'attr(data-title)', $css );
		$this->assertStringContainsString( 'li:not(.imm-all)>.imm-a', str_replace( ' ', '', $css ), 'Los títulos de grupo no tocan «Ver todo»' );
	}

	public function test_cascade_variants_only_when_chosen(): void {
		$base = array( 'desktop' => array( 'enabled' => true, 'layout' => 'cascade' ) );
		$plain = self::full( $base );
		$this->assertStringNotContainsString( 'attr(data-title)', $plain, 'La base va en desktop.js' );
		$this->assertStringContainsString( '--imm-fly:', $plain );
		$this->assertStringNotContainsString( '--imm-cols:', $plain );
		foreach ( array( 'headings-accent', 'headings-caps', 'groups-cards', 'active-bar', 'active-solid', 'images', 'view-all-bottom' ) as $file ) {
			$this->assertStringNotContainsString( self::dist( 'desktop/' . $file . '.css' ), $plain, $file );
		}

		$base['desktop'] += array( 'columns' => '3', 'headings' => 'caps', 'groups' => 'cards', 'active' => 'solid', 'images' => true, 'view_all' => 'bottom' );
		$css = self::full( $base );
		$this->assertStringContainsString( '.imm-drawer{--imm-cols:repeat(3,minmax(0,1fr))}', $css );
		foreach ( array( 'headings-caps', 'groups-cards', 'active-solid', 'images', 'view-all-bottom' ) as $file ) {
			$this->assertStringContainsString( self::dist( 'desktop/' . $file . '.css' ), $css, $file );
		}
		// Sin cascada (panel tipo Amazon), nada de esto.
		$panel = self::full( array( 'desktop' => array( 'enabled' => true, 'layout' => 'panel', 'groups' => 'cards' ) ) );
		$this->assertStringNotContainsString( 'imm-casc', $panel );
		$this->assertStringNotContainsString( self::dist( 'desktop/groups-cards.css' ), $panel );
	}

	public function test_search_variants_only_when_chosen(): void {
		$plain = self::full( array() );
		foreach ( array( 'header-color', 'field-rounded', 'field-underline', 'list', 'sheet' ) as $file ) {
			$this->assertStringNotContainsString( self::dist( 'search/' . $file . '.css' ), $plain, $file );
		}
		$css = self::full( array( 'search' => array( 'header' => 'color', 'field' => 'underline', 'list' => 'list', 'layout' => 'sheet' ) ) );
		foreach ( array( 'header-color', 'field-underline', 'list' ) as $file ) {
			$this->assertStringContainsString( self::dist( 'search/' . $file . '.css' ), $css, $file );
		}
		$this->assertStringContainsString( '@media (min-width:1025px){' . self::dist( 'search/sheet.css' ) . '}', $css, 'La tarjeta, solo en escritorio' );
	}

	public function test_posts_source_is_normalized(): void {
		$menu = Normalizer::menu(
			array(
				'items' => array(
					array( 'type' => 'source', 'source' => array( 'kind' => 'posts', 'post_type' => 'Servicio<script>', 'orderby' => 'date', 'limit' => 999 ) ),
					array( 'type' => 'source', 'source' => array( 'kind' => 'magic', 'orderby' => 'random' ) ),
				),
			)
		);
		$a = $menu['items'][0]['source'];
		$this->assertSame( 'posts', $a['kind'] );
		$this->assertSame( 'servicio', $a['post_type'], 'Sin etiquetas y en minúsculas' );
		$this->assertSame( 'date', $a['orderby'] );
		$this->assertSame( 300, $a['limit'] );
		$b = $menu['items'][1]['source'];
		$this->assertSame( 'woo_categories', $b['kind'] );
		$this->assertSame( 'menu_order', $b['orderby'] );
	}
}
