<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Integrations\SmartSearch;
use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Rest\LiveSearch;
use PHPUnit\Framework\TestCase;

/** Resultados mientras se escribe en el buscador propio (v0.10). */
final class LiveSearchTest extends TestCase {

	/**
	 * @param array<string, mixed> $search
	 * @param array<string, mixed> $site
	 */
	private static function html( array $search = array(), array $site = array() ): string {
		$site += array(
			'name'             => 'Tienda',
			'logo'             => '',
			'home_url'         => 'https://tienda.test/',
			'account_url'      => '',
			'cart_url'         => 'https://tienda.test/carrito/',
			'search_post_type' => 'product',
			'live_url'         => 'https://tienda.test/wp-json/wc/store/v1/products?imm=1&per_page=8',
			'live_types'       => array( 'page' => 'Página "x"' ),
		);
		return ( new Renderer( Normalizer::profile( array( 'search' => $search ) ), $site ) )->render( array() )['search'];
	}

	/** @return array<string, mixed>|null */
	private static function conf( string $html ): ?array {
		return preg_match( '/ data-live="([^"]*)"/', $html, $m ) ? json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true ) : null;
	}

	public function test_words_lose_plural_and_stop_words(): void {
		$this->assertSame( array( 'audífono', 'bluetooth' ), LiveSearch::words( '  audífonos con  bluetooth ' ) );
		$this->assertSame( array( 'celular', 'samsung' ), LiveSearch::words( 'celulares samsung' ) );
		$this->assertSame( array( 'tv', '50' ), LiveSearch::words( 'tv 50' ), 'Las cortas que sí dicen algo se quedan' );
		$this->assertSame( array( 'mesa', 'noche' ), LiveSearch::words( 'mesa de noche' ) );
		$this->assertSame( array( 'la', 'de' ), LiveSearch::words( 'la de' ), 'Si no hay nada más, se busca lo escrito' );
		$this->assertSame( array(), LiveSearch::words( '   ' ) );
		$this->assertLessThanOrEqual( 5, count( LiveSearch::words( str_repeat( 'uno dos tres cuatro cinco seis siete ', 9 ) ) ) );
	}

	public function test_config_travels_in_the_dialog(): void {
		$conf = self::conf( self::html() );
		$this->assertIsArray( $conf );
		$this->assertSame( 'https://tienda.test/wp-json/wc/store/v1/products?imm=1&per_page=8', $conf['u'] );
		$this->assertSame( 'Productos', $conf['t']['r'] );
		$this->assertStringContainsString( '%s', $conf['t']['a'] );
		$this->assertArrayNotHasKey( 'y', $conf, 'En tiendas no hacen falta los tipos de contenido' );

		$conf = self::conf( self::html( array(), array( 'search_post_type' => '' ) ) );
		$this->assertSame( array( 'page' => 'Página "x"' ), $conf['y'] ?? null );
		$this->assertSame( 'Resultados', $conf['t']['r'] );
	}

	public function test_it_is_optional_and_yields_to_imagina_search(): void {
		$this->assertNull( self::conf( self::html( array( 'live' => false ) ) ) );
		$this->assertNull( self::conf( self::html( array(), array( 'live_url' => '' ) ) ), 'Sin API de productos no se ofrece' );
		$this->assertTrue( Normalizer::profile( array() )['search']['live'] );
		// Sin Imagina Search, los atributos se quedan.
		$this->assertStringContainsString( 'data-live=', SmartSearch::apply( self::html(), 'auto' ) );
	}
}
