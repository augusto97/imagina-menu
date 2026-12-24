<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Analytics\Stats;
use ImaginaMenu\Model\Normalizer;
use PHPUnit\Framework\TestCase;

/**
 * v0.12.0: qué se busca (sin datos personales) y condiciones nuevas de los perfiles.
 */
final class AnalyticsTest extends TestCase {

	/** @return array<string, array{string, string}> */
	public static function searches(): array {
		return array(
			'normal'             => array( '  Audífonos   Bluetooth ', 'audífonos bluetooth' ),
			'talla y pulgadas'   => array( 'TV 55" 4K', 'tv 55 4k' ),
			'código'             => array( 'VES-100-M', 'ves-100-m' ),
			'decimales y %'      => array( 'broca 3.5mm 100% acero', 'broca 3.5mm 100% acero' ),
			'etiquetas'          => array( '<b>vestido</b>', 'b vestido /b' ),
			'tabuladores'        => array( "vestido\trojo\n", 'vestido rojo' ),
			'fórmula'            => array( '=HYPERLINK("x")', 'hyperlink x' ),
			'correo'             => array( 'juan@correo.com', '' ),
			'teléfono'           => array( 'juan 300 123 4567', '' ),
			'teléfono con guion' => array( '+57 (300) 123-45-67', '' ),
			'cédula'             => array( '1.053.812.345', '' ),
			'enlace'             => array( 'https://spam.example/x', '' ),
			'dominio'            => array( 'casino-gratis.xyz bono', '' ),
			'una letra'          => array( 'a', '' ),
			'solo signos'        => array( '-- %%', '' ),
			'frase larga'        => array( str_repeat( 'palabra ', 12 ), '' ),
			'mal codificado'     => array( "vestido \xff", '' ),
		);
	}

	/** @dataProvider searches */
	public function test_searches_are_cleaned( string $raw, string $expected ): void {
		$this->assertSame( $expected, Stats::clean_term( $raw ) );
		$this->assertSame( $expected, Stats::clean_term( $expected ), 'Limpiar dos veces da lo mismo (se limpia al recibir y al guardar)' );
	}

	public function test_settings_and_new_conditions(): void {
		$this->assertTrue( Normalizer::settings( array() )['analytics']['terms'] );
		$this->assertFalse( Normalizer::settings( array() )['analytics']['enabled'], 'La analítica sigue apagada por defecto' );
		$types = array_column( Normalizer::conditions( array( array( 'type' => 'search' ), array( 'type' => 'not_found', 'not' => true ), array( 'type' => 'archive' ), array( 'type' => 'otra' ) ) ), 'type' );
		$this->assertSame( array( 'search', 'not_found', 'archive' ), $types );
	}
}
