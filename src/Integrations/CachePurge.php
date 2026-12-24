<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * El HTML del menú está en todas las páginas: al publicar hay que purgar la caché de página.
 * Solo se usan funciones y acciones públicas de cada plugin.
 */
final class CachePurge {

	/** Vaciado en espera. */
	public const HOOK = 'imm_purge';

	private const LOG = 'imm_purges';

	/** Vaciados que puede provocar el contenido (sin pulsar «Publicar») cada WINDOW segundos. */
	private const MAX_AUTO = 4;

	private const WINDOW = 20 * MINUTE_IN_SECONDS;

	/** Llegó la hora del vaciado en espera (WP-Cron). */
	public static function pending(): void {
		self::automatic();
	}

	/**
	 * Vaciado por un cambio de contenido. Un autor que publica y despublica sin parar no puede dejar el
	 * sitio sin caché: pasados los primeros, los demás cambios esperan y salen juntos.
	 *
	 * @return list<string> Plugins de caché purgados.
	 */
	public static function automatic(): array {
		$now = time();
		$log = array_values( array_filter( array_map( 'intval', (array) get_option( self::LOG, array() ) ), static fn( int $t ): bool => $t > $now - self::WINDOW && $t <= $now ) );
		if ( count( $log ) >= self::MAX_AUTO ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( min( $log ) + self::WINDOW + 1, self::HOOK );
			}
			return array();
		}
		$log[] = $now;
		update_option( self::LOG, $log, false );
		return self::purge_all();
	}


	/**
	 * Un plugin de caché que falle no puede impedir que se publique el menú ni que se vacíen los demás.
	 *
	 * @return list<string> Plugins de caché purgados.
	 */
	public static function purge_all(): array {
		$done = array();
		wp_clear_scheduled_hook( self::HOOK ); // Si había uno en espera, ya no hace falta.
		foreach ( self::purgers() as $name => $purge ) {
			try {
				$purge();
				$done[] = $name;
			} catch ( \Throwable $e ) {
				error_log( 'Imagina Menu: no se pudo vaciar ' . $name . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
		// Imagina Turbo y otros: pueden engancharse aquí para purgar también el edge (Cloudflare).
		do_action( 'imm/purge_all' );
		return $done;
	}

	/**
	 * Los plugins de caché activos y cómo se vacía cada uno (comprobado en su código).
	 *
	 * @return array<string, callable(): mixed>
	 */
	private static function purgers(): array {
		$out = array();
		if ( defined( 'LSCWP_V' ) || has_action( 'litespeed_purge_all' ) ) {
			$out['LiteSpeed Cache'] = static fn() => do_action( 'litespeed_purge_all', 'Imagina Menu' );
		}
		if ( class_exists( '\FlyingPress\Purge' ) && is_callable( array( '\FlyingPress\Purge', 'purge_everything' ) ) ) {
			$out['FlyingPress'] = static fn() => \FlyingPress\Purge::purge_everything();
		}
		$functions = array(
			'WP Rocket'           => 'rocket_clean_domain',
			'W3 Total Cache'      => 'w3tc_flush_all',
			'WP Super Cache'      => 'wp_cache_clear_cache',
			'WP Fastest Cache'    => 'wpfc_clear_all_cache',
			'SiteGround Optimizer' => 'sg_cachepress_purge_everything',
			'WP-Optimize'         => 'wpo_cache_flush',
		);
		foreach ( $functions as $name => $function ) {
			if ( function_exists( $function ) ) {
				$out[ $name ] = static fn() => $function();
			}
		}
		$actions = array(
			'Cache Enabler'    => 'cache_enabler_clear_site_cache',
			'Breeze'           => 'breeze_clear_all_cache',
			'Nginx Helper'     => 'rt_nginx_helper_purge_all',
			'Hummingbird'      => 'wphb_clear_page_cache',
			'Super Page Cache' => 'swcfpc_purge_cache',
		);
		foreach ( $actions as $name => $action ) {
			if ( has_action( $action ) ) {
				$out[ $name ] = static fn() => do_action( $action, '' );
			}
		}
		// El plugin oficial de Cloudflare solo guarda páginas con APO o «Plugin Specific Cache»; él lo comprueba.
		if ( class_exists( '\Cloudflare\APO\WordPress\Hooks' ) ) {
			$out['Cloudflare'] = static fn() => ( new \Cloudflare\APO\WordPress\Hooks() )->purgeCacheEverything();
		}
		return $out;
	}
}
