<?php
declare(strict_types=1);

namespace ImaginaMenu\Repository;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Model\SvgIcon;

/**
 * Iconos propios (subidos como SVG). Solo se leen al compilar y en el admin; la página lleva los que usa.
 */
final class IconRepository {

	public const OPTION = 'imm_icons';
	public const MAX    = 100;

	/** @var array<string, array{name: string, vb: string, body: string}>|null */
	private static ?array $cache = null;

	/** @return array<string, array{name: string, vb: string, body: string}> */
	public static function all(): array {
		if ( null === self::$cache ) {
			$icons       = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
			self::$cache = is_array( $icons ) ? array_filter( $icons, static fn( $i ) => is_array( $i ) && isset( $i['name'], $i['vb'], $i['body'] ) ) : array();
		}
		return self::$cache;
	}

	/** Guarda un SVG ya limpio. @return string|null Nombre para usarlo («own-…») o null si no sirve o no cabe. */
	public static function add( string $name, string $svg ): ?string {
		$icon = SvgIcon::clean( $svg );
		$all  = self::all();
		if ( null === $icon || count( $all ) >= self::MAX ) {
			return null;
		}
		$name = Normalizer::text( preg_replace( '/\.svg$/i', '', $name ), 40 );
		$name = '' !== $name ? $name : 'Icono';
		$slug = substr( md5( $icon['vb'] . $icon['body'] ), 0, 10 ); // El mismo dibujo no se guarda dos veces.
		$all[ $slug ] = array(
			'name' => $name,
			'vb'   => $icon['vb'],
			'body' => $icon['body'],
		);
		self::save( $all );
		return 'own-' . $slug;
	}

	public static function delete( string $slug ): void {
		$all = self::all();
		unset( $all[ $slug ] );
		self::save( $all );
	}

	/**
	 * Iconos de otro sitio: se vuelven a limpiar, y el nombre sale del dibujo, así que coincide.
	 *
	 * @param mixed $icons
	 */
	public static function import( $icons ): void {
		foreach ( is_array( $icons ) ? array_slice( $icons, 0, self::MAX ) : array() as $icon ) {
			if ( is_array( $icon ) && is_string( $icon['vb'] ?? null ) && is_string( $icon['body'] ?? null ) ) {
				self::add( is_string( $icon['name'] ?? null ) ? $icon['name'] : '', '<svg viewBox="' . esc_attr( $icon['vb'] ) . '">' . $icon['body'] . '</svg>' );
			}
		}
	}

	/** @param array<string, array{name: string, vb: string, body: string}> $all */
	private static function save( array $all ): void {
		self::$cache = $all;
		update_option( self::OPTION, $all, false );
	}
}
