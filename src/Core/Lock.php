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
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- un cerrojo no puede pasar por la caché de opciones.
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", $name, (string) $now ) ) ) {
			return true;
		}
		$since = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( '' === $since || (int) $since > $now - $ttl ) {
			return false;
		}
		// Huérfano: se lo queda el primero que lo cambie.
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, $name, $since ) );
		// phpcs:enable
	}

	public static function release( string $name ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $name, 'options' );
	}
}
