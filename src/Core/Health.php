<?php
declare(strict_types=1);

namespace ImaginaMenu\Core;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Storage;

/**
 * ¿Lo que reciben los visitantes está completo y al día? Si no, se repara solo.
 *
 * Casos reales: se restauró la base de datos sin wp-content/imagina-menu, el hosting limpió la
 * carpeta, se mudó el sitio de dominio o falló la compilación al actualizar el plugin.
 */
final class Health {

	/** Tras un intento fallido (p. ej. carpeta sin permisos) no se insiste en cada visita. */
	private const RETRY     = 'imm_retry';
	private const RETRY_FOR = 10 * MINUTE_IN_SECONDS;

	/** Qué está mal: missing (sin configuración), css, home (otro dominio), version o '' (todo bien). */
	public static function issue(): string {
		$config = Storage::load();
		if ( null === $config ) {
			return 'missing';
		}
		foreach ( (array) $config['profiles'] as $profile ) {
			$url = (string) ( $profile['css_url'] ?? '' );
			$css = Storage::public_dir()['dir'] . '/' . basename( $url );
			if ( '' !== $url && ( ! is_file( $css ) || 0 === filesize( $css ) ) ) {
				return 'css';
			}
		}
		if ( isset( $config['home'] ) && $config['home'] !== self::origin() ) {
			return 'home';
		}
		return IMM_VERSION !== $config['version'] ? 'version' : '';
	}

	/**
	 * Dirección del sitio con la que se compila. Se lee la opción (ya está en memoria), no home_url():
	 * los plugins de idiomas la cambian según la página.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function origin(): array {
		return array( untrailingslashit( (string) get_option( 'home' ) ), untrailingslashit( (string) get_option( 'siteurl' ) ) );
	}

	/**
	 * Compila otra vez si no se intentó hace poco. En una visita no espera a otra compilación.
	 *
	 * @return array<string, mixed>|null Configuración nueva (null si no se pudo).
	 */
	public static function repair(): ?array {
		// Sin versión guardada el plugin aún no se ha activado del todo: nada que reparar.
		if ( false === get_option( Installer::VERSION_OPTION ) || self::waiting() ) {
			return null;
		}
		self::wait();
		try {
			$state = Plugin::compiler()->publish( true, 0, true );
		} catch ( \Throwable $e ) {
			return null; // Es la visita de alguien: la página se ve sin menú, nunca un error.
		}
		if ( empty( $state['ok'] ) || ! empty( $state['queued'] ) ) {
			return null;
		}
		delete_transient( self::RETRY );
		return Storage::load();
	}

	public static function waiting(): bool {
		return false !== get_transient( self::RETRY );
	}

	public static function wait(): void {
		set_transient( self::RETRY, 1, self::RETRY_FOR );
	}

	public static function clear(): void {
		delete_transient( self::RETRY );
	}

	/**
	 * Tras una mudanza, los enlaces compilados apuntan al dominio anterior: se cambian al vuelo en
	 * cada visita hasta que se vuelva a compilar (al abrir el admin o al publicar). No se compila aquí:
	 * en sitios que responden por varios dominios cada visita desharía el trabajo de la anterior.
	 *
	 * @param array<string, mixed> $data
	 * @param array<int, string>   $from Dirección con la que se compiló (inicio e instalación).
	 * @param array<int, string>   $to   Dirección actual.
	 * @return array<string, mixed>
	 */
	public static function rebase( array $data, array $from, array $to ): array {
		$map = array();
		foreach ( $from as $i => $old ) {
			if ( '' !== (string) $old && isset( $to[ $i ] ) && $old !== $to[ $i ] ) {
				$map[ (string) $old ] = (string) $to[ $i ];
			}
		}
		if ( ! $map ) {
			return $data;
		}
		// La más larga primero (https://x.com/wp antes que https://x.com).
		uksort( $map, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		$search = array();
		foreach ( array_keys( $map ) as $old ) {
			// Solo si ahí termina la dirección: https://x.com no es https://x.com.co.
			$search[] = '~' . preg_quote( $old, '~' ) . '(?![\w.:-])~';
		}
		$replace = array_map( static fn( $new ) => addcslashes( $new, '\\$' ), array_values( $map ) );
		array_walk_recursive(
			$data,
			static function ( &$value ) use ( $search, $replace ) {
				if ( is_string( $value ) && str_contains( $value, '://' ) ) {
					$value = preg_replace( $search, $replace, $value ) ?? $value;
				}
			}
		);
		return $data;
	}
}
