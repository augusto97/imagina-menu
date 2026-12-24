<?php
declare(strict_types=1);

namespace ImaginaMenu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Cerrojo entre procesos con una fila de wp_options.
 *
 * add_option() no sirve: usa «ON DUPLICATE KEY UPDATE» y además mira antes la caché, así que dos
 * procesos a la vez pueden creer que lo tienen. INSERT IGNORE solo le da la fila a uno (es lo que
 * hace WordPress al actualizar plugins).
 */
final class Lock {

	/** @var array<string, string> Los que tiene este proceso y el valor con que los tomó. */
	private static array $mine = array();

	/** Intenta tomarlo durante $wait segundos. Si quien lo tenía murió, caduca a los $ttl. */
	public static function acquire( string $name, int $ttl, int $wait = 0 ): bool {
		$until = microtime( true ) + $wait;
		while ( ! self::take( $name, $ttl ) ) {
			if ( microtime( true ) >= $until ) {
				return false;
			}
			usleep( 200000 );
		}
		return true;
	}

	private static function take( string $name, int $ttl ): bool {
		global $wpdb;
		$now = time();
		// La hora va delante (para saber si caducó) y lo demás dice de quién es.
		$mine = $now . '.' . wp_generate_password( 8, false );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- un cerrojo no puede pasar por la caché de opciones.
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", $name, $mine ) ) ) {
			self::$mine[ $name ] = $mine;
			return true;
		}
		$since = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( '' === $since || (int) $since > $now - $ttl ) {
			return false;
		}
		// Huérfano: se lo queda el primero que lo cambie.
		if ( 1 !== (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, $name, $since ) ) ) {
			return false;
		}
		// phpcs:enable
		self::$mine[ $name ] = $mine;
		return true;
	}

	/** Si tardó más de la cuenta y otro proceso lo tomó, el del otro no se toca. */
	public static function release( string $name ): void {
		global $wpdb;
		$where = array(
			'option_name'  => $name,
			'option_value' => self::$mine[ $name ] ?? '',
		);
		unset( self::$mine[ $name ] );
		$wpdb->delete( $wpdb->options, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $name, 'options' );
	}
}
