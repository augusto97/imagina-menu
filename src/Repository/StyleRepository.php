<?php
declare(strict_types=1);

namespace ImaginaMenu\Repository;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Model\Normalizer;

/**
 * Estilos propios: el diseño de un perfil guardado con un nombre, para usarlo en otro perfil o llevarlo
 * a otro sitio. Se guarda lo mismo que cambia un estilo prediseñado (colores, estilo y forma del panel y
 * de la barra inferior); nunca el CSS propio, que tiene su permiso aparte. Solo se leen en el admin.
 */
final class StyleRepository {

	public const OPTION = 'imm_styles';
	public const MAX    = 30;

	private const STRUCTURE = array(
		'drawer'     => array( 'submenu_mode', 'close_position', 'side', 'width', 'max_width' ),
		'bottom_bar' => array( 'shape', 'indicator', 'style', 'blur' ),
	);

	/** @return array<string, array<string, mixed>> */
	public static function all(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? array_filter( $all, static fn( $s ) => is_array( $s ) && isset( $s['name'], $s['design'], $s['structure'] ) ) : array();
	}

	/**
	 * Guarda el diseño con ese nombre, o actualiza el que tenga ese id.
	 *
	 * @param array<mixed> $profile Perfil (o la parte que interesa: design, drawer, bottom_bar).
	 * @return string|null Id, o null si ya no caben más o falta el nombre.
	 */
	public static function save( string $name, array $profile, string $id = '' ): ?string {
		$all  = self::all();
		$name = Normalizer::text( $name, 40 );
		if ( isset( $all[ $id ] ) ) {
			$name = '' !== $name ? $name : $all[ $id ]['name'];
		} else {
			if ( '' === $name || count( $all ) >= self::MAX ) {
				return null;
			}
			$id = substr( md5( $name . uniqid( '', true ) ), 0, 10 );
		}
		$all[ $id ] = array( 'name' => $name ) + self::pick( $profile );
		update_option( self::OPTION, $all, false );
		return $id;
	}

	public static function delete( string $id ): void {
		$all = self::all();
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Estilos de otro sitio (o de una copia de este: el que ya está igual no se repite).
	 *
	 * @param mixed $styles
	 */
	public static function import( $styles ): void {
		foreach ( is_array( $styles ) ? array_slice( $styles, 0, self::MAX ) : array() as $style ) {
			if ( ! is_array( $style ) || ! is_string( $style['name'] ?? null ) || ! is_array( $style['design'] ?? null ) ) {
				continue;
			}
			$profile = array( 'design' => $style['design'] ) + ( is_array( $style['structure'] ?? null ) ? $style['structure'] : array() );
			$new     = array( 'name' => Normalizer::text( $style['name'], 40 ) ) + self::pick( $profile );
			if ( ! in_array( $new, self::all(), false ) ) { // phpcs:ignore WordPress.PHP.StrictInArray.FoundNonStrictFalse -- el orden de las claves no importa.
				self::save( $style['name'], $profile );
			}
		}
	}

	/**
	 * Lo que forma el estilo, validado como en un perfil.
	 *
	 * @param array<mixed> $profile
	 * @return array{design: array<string, mixed>, structure: array<string, array<string, mixed>>}
	 */
	private static function pick( array $profile ): array {
		$clean = Normalizer::profile(
			array(
				'design'     => is_array( $profile['design'] ?? null ) ? $profile['design'] : array(),
				'drawer'     => is_array( $profile['drawer'] ?? null ) ? $profile['drawer'] : array(),
				'bottom_bar' => is_array( $profile['bottom_bar'] ?? null ) ? $profile['bottom_bar'] : array(),
			)
		);
		$structure = array();
		foreach ( self::STRUCTURE as $part => $keys ) {
			$structure[ $part ] = array_intersect_key( $clean[ $part ], array_flip( $keys ) );
		}
		return array(
			'design'    => array_diff_key( $clean['design'], array( 'custom_css' => 1 ) ),
			'structure' => $structure,
		);
	}
}
