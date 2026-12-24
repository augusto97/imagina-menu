<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Analytics\Stats;
use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Model\SvgIcon;
use PHPUnit\Framework\TestCase;

/** Regresiones de la auditoría de seguridad. */
final class SecurityTest extends TestCase {

	/** @return array<string, array{string, string}> */
	public static function selectors(): array {
		return array(
			'combinador hijo se conserva'      => array( '.wd-header-mobile-nav > a', '.wd-header-mobile-nav > a' ),
			'escape de clase se conserva'      => array( '.md\\:hidden', '.md\\:hidden' ),
			'comillas equilibradas'            => array( '[data-open="#main-menu"]', '[data-open="#main-menu"]' ),
			'llaves no abren reglas'           => array( '.a}body{display:none', '.abodydisplay:none' ),
			'comentario no se abre'            => array( '.a/* resto', '.a resto' ),
			'barra final no escapa la llave'   => array( '.a\\', '.a' ),
			'comilla sin cerrar se rechaza'    => array( '[data-x="a]', '' ),
			'paréntesis sin cerrar se rechaza' => array( ':not(.a', '' ),
			'corchete sobrante se rechaza'     => array( '.a]', '' ),
			'cruzados se rechazan'             => array( ':is([)]', '' ),
			'no se rehace el comentario'       => array( '.x //**', '.x' ),
			'ni con otro signo en medio'       => array( '.x /@* y', '.x  y' ),
		);
	}

	/** @dataProvider selectors */
	public function test_selector_cannot_break_the_css_rule( string $in, string $out ): void {
		$this->assertSame( $out, Normalizer::selector( $in ) );
	}

	public function test_protocol_relative_and_obfuscated_urls_become_https(): void {
		$this->assertSame( 'https://otro.test/x', Normalizer::url( '//otro.test/x' ) );
		$this->assertSame( '', Normalizer::url( 'javascript:alert(1)' ) );
		$this->assertSame( '', Normalizer::url( 'data:text/html,<script>' ) );
	}

	public function test_cloudflare_ranges(): void {
		$cf = array( '173.245.48.0/20', '2606:4700::/32' );
		$this->assertTrue( Stats::in_ranges( '173.245.48.10', $cf ) );
		$this->assertTrue( Stats::in_ranges( '173.245.63.255', $cf ) );
		$this->assertFalse( Stats::in_ranges( '173.245.64.1', $cf ) );
		$this->assertTrue( Stats::in_ranges( '2606:4700:10::1', $cf ) );
		$this->assertFalse( Stats::in_ranges( '2607:4700::1', $cf ) );
		$this->assertFalse( Stats::in_ranges( 'no-es-ip', $cf ) );
	}

	public function test_cf_header_is_only_trusted_from_cloudflare(): void {
		$_SERVER['REMOTE_ADDR']           = '203.0.113.7';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1';
		$this->assertSame( '203.0.113.7', Stats::client_ip(), 'Cabecera falsa desde fuera de Cloudflare' );
		$_SERVER['REMOTE_ADDR'] = '172.64.1.1';
		$this->assertSame( '198.51.100.1', Stats::client_ip(), 'Desde Cloudflare sí se usa' );
		unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
	}

	public function test_free_text_is_cut_before_cleaning(): void {
		// La limpieza alarga lo que recibe y el corte caía en medio de una etiqueta: comilla abierta.
		$html = Normalizer::rich( str_repeat( 'a', 4990 ) . '<a title="' . str_repeat( 'b', 50 ) . '">x</a>' );
		$this->assertSame( 0, substr_count( $html, '"' ) % 2 );
		$html = Normalizer::rich( '<p>uno <strong>dos' );
		$this->assertSame( '<p>uno <strong>dos</strong></p>', $html, 'Lo abierto se cierra' );
		$this->assertSame( $html, Normalizer::rich( $html ), 'Volver a guardar no cambia nada' );
	}

	public function test_plugin_markers_cannot_be_written_by_hand(): void {
		$this->assertStringNotContainsString( '<!--', Normalizer::rich( 'hola <!--imm:r1:x--> <!<!-- a -->--imm:block--> chao <!-- abierto' ) );
		foreach ( array( Normalizer::url( 'https://otro.test/i.png?l=%%IMM_LOGOUT%%&n=%%IMM_NAME%%' ), Normalizer::text( '%%IMM_%%IMM_NAME%%', 80 ), Normalizer::rich( '<img src="https://otro.test/%%IMM_LOGOUT%%">' ) ) as $out ) {
			$this->assertNotSame( '', $out );
			$this->assertStringNotContainsString( '%%IMM_', $out );
		}
	}

	public function test_custom_css_cannot_rebuild_an_import(): void {
		$css = Normalizer::css( '@im@import x;port url(https://otro.test/a.css); .a{color:red;width:exexpression(pression(1)}' );
		$this->assertStringNotContainsStringIgnoringCase( '@import', $css );
		$this->assertStringNotContainsStringIgnoringCase( 'expression(', $css );
		$this->assertStringContainsString( '.a{color:red', $css );
	}

	public function test_heavy_svg_does_not_hold_the_server(): void {
		$rules = '';
		for ( $i = 0; $i < 1000; $i++ ) {
			$rules .= 'p' . $i . ':1;';
		}
		$svg   = '<svg viewBox="0 0 9 9" xmlns="http://www.w3.org/2000/svg"><style>.a{' . $rules . 'fill:#f00}</style>' . str_repeat( '<g class="' . trim( str_repeat( 'a ', 100 ) ) . '"><path d="M1 1h2"/></g>', 110 ) . '</svg>';
		$start = microtime( true );
		$icon  = SvgIcon::clean( $svg );
		$this->assertLessThan( 0.5, microtime( true ) - $start );
		$this->assertNotNull( $icon );
		$this->assertNull( SvgIcon::clean( '<svg viewBox="0 0 9 9">' . str_repeat( '<path d="M1 1h2"/>', 2500 ) . '</svg>' ), 'Demasiadas formas: no es un icono' );
	}

	public function test_svg_only_in_utf8(): void {
		$svg = '<svg viewBox="0 0 9 9" xmlns="http://www.w3.org/2000/svg"><path d="M1 1h2"/></svg>';
		$this->assertNotNull( SvgIcon::clean( '<?xml version="1.0" encoding="UTF-8"?>' . $svg ) );
		$this->assertNotNull( SvgIcon::clean( '<?xml version="1.0" encoding="iso-8859-1"?>' . $svg ), 'La línea se ignora: el archivo es texto simple' );
		$this->assertNotNull( SvgIcon::clean( '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">' . $svg ) );
		$this->assertNull( SvgIcon::clean( mb_convert_encoding( '<?xml version="1.0" encoding="UTF-16BE"?>' . $svg, 'UTF-16BE' ) ) );
		$this->assertNull( SvgIcon::clean( '<!DOCTYPE svg [<!ELEMENT a ANY>]>' . $svg ) );
	}

	public function test_origin_of_a_connection(): void {
		$this->assertSame( Stats::origin( '2800:e2::1' ), Stats::origin( '2800:e2::ffff:1' ), 'Mismo bloque /64: la misma conexión' );
		$this->assertNotSame( Stats::origin( '2800:e2::1' ), Stats::origin( '2800:e2:0:1::1' ) );
		$this->assertSame( '203.0.113.7', Stats::origin( '203.0.113.7' ) );
		$_SERVER['REMOTE_ADDR']           = '::ffff:172.64.1.1';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1';
		$this->assertSame( '198.51.100.1', Stats::client_ip(), 'Cloudflare por un servidor que escucha en IPv6' );
		unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
	}
}
