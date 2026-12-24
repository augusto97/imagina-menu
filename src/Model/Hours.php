<?php
declare(strict_types=1);

namespace ImaginaMenu\Model;

defined( 'ABSPATH' ) || exit;

/** Horarios de atención: tramos de días con hora de apertura y cierre (24 h, hora del sitio). */
final class Hours {

	/** 0 = domingo … 6 = sábado, como en JavaScript. */
	public const DAYS = array( 'el domingo', 'el lunes', 'el martes', 'el miércoles', 'el jueves', 'el viernes', 'el sábado' );

	private const SHORT = array( 'Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb' );

	/**
	 * Para el navegador, que decide si está abierto (las páginas están en caché):
	 * «1,2,3,4,5|08:00|18:00;6|09:00|13:00;-300» (el último, desfase con UTC en minutos).
	 *
	 * @param list<array{days: list<int>, from: string, to: string}> $hours
	 */
	public static function attr( array $hours, int $offset ): string {
		$out = array();
		foreach ( $hours as $h ) {
			if ( $h['days'] ) {
				$out[] = implode( ',', $h['days'] ) . '|' . $h['from'] . '|' . $h['to'];
			}
		}
		$out[] = (string) $offset;
		return implode( ';', $out );
	}

	/**
	 * «Lun a Vie: 8:00 a. m. – 6:00 p. m.»
	 *
	 * @param list<array{days: list<int>, from: string, to: string}> $hours
	 * @param callable(string): string                               $s Traductor de los textos.
	 * @return list<string>
	 */
	public static function lines( array $hours, callable $s ): array {
		$out = array();
		foreach ( $hours as $h ) {
			if ( ! $h['days'] ) {
				continue;
			}
			$time  = $h['from'] === $h['to'] ? $s( '24 horas' ) : self::time( $h['from'] ) . ' – ' . self::time( $h['to'] );
			$out[] = self::days( $h['days'], $s ) . ': ' . $time;
		}
		return $out;
	}

	/** @param list<int> $days */
	private static function days( array $days, callable $s ): string {
		if ( 7 === count( $days ) ) {
			return $s( 'Todos los días' );
		}
		// De lunes a domingo, juntando los seguidos: «Lun a Vie», «Lun, Mié, Vie».
		$order = array_values( array_filter( array( 1, 2, 3, 4, 5, 6, 0 ), static fn( $d ) => in_array( $d, $days, true ) ) );
		$runs  = array();
		foreach ( $order as $d ) {
			$last = count( $runs ) - 1;
			if ( $last >= 0 && ( end( $runs[ $last ] ) + 1 ) % 7 === $d ) {
				$runs[ $last ][] = $d;
			} else {
				$runs[] = array( $d );
			}
		}
		$out = array();
		foreach ( $runs as $run ) {
			$a = $s( self::SHORT[ $run[0] ] );
			$b = $s( self::SHORT[ $run[ count( $run ) - 1 ] ] );
			if ( count( $run ) > 2 ) {
				/* «Lun a Vie» */
				$out[] = str_replace( array( '%1$s', '%2$s' ), array( $a, $b ), $s( '%1$s a %2$s' ) );
			} else {
				$out[] = count( $run ) > 1 ? $a . ', ' . $b : $a;
			}
		}
		return implode( ', ', $out );
	}

	/** «08:00» → «8:00 a. m.», con el formato de hora del sitio. */
	private static function time( string $time ): string {
		list( $h, $m ) = array_map( 'intval', explode( ':', $time . ':0' ) );
		$format = function_exists( 'get_option' ) ? (string) get_option( 'time_format', 'g:i a' ) : 'g:i a';
		return function_exists( 'date_i18n' ) ? (string) date_i18n( '' !== $format ? $format : 'g:i a', gmmktime( $h, $m, 0, 1, 1, 2024 ), true ) : $time;
	}
}
