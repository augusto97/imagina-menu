<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Selector de moneda en el pie del panel, con el plugin de monedas de la tienda: WOOCS (FOX) o CURCY.
 * Otros plugins pueden dar su lista con el filtro `imagina_menu_currencies`, o usarse con su shortcode
 * en el texto libre del panel.
 *
 * Son enlaces a la misma página con el parámetro que ya entiende ese plugin: cambiar los precios (y
 * convivir con la caché de página) es cosa suya.
 */
final class Currency {

	public static function provider(): string {
		$fox = $GLOBALS['WOOCS'] ?? null;
		if ( is_object( $fox ) && method_exists( $fox, 'get_currencies' ) ) {
			return 'fox';
		}
		if ( class_exists( 'WOOMULTI_CURRENCY_F_Data' ) || class_exists( 'WOOMULTI_CURRENCY_Data' ) ) {
			return 'curcy';
		}
		return has_filter( 'imagina_menu_currencies' ) ? 'filter' : '';
	}

	/**
	 * Monedas de la tienda.
	 *
	 * @return array{param: string, current: string, codes: list<string>}
	 */
	private static function currencies(): array {
		$out = array(
			'param'   => 'currency',
			'current' => '',
			'codes'   => array(),
		);
		if ( 'fox' === self::provider() ) {
			$fox            = $GLOBALS['WOOCS'];
			$out['codes']   = array_keys( array_filter( (array) $fox->get_currencies(), static fn( $c ) => empty( $c['hide_on_front'] ) ) );
			$out['current'] = (string) ( $fox->current_currency ?? '' );
		} elseif ( 'curcy' === self::provider() ) {
			$ins  = array( class_exists( 'WOOMULTI_CURRENCY_Data' ) ? 'WOOMULTI_CURRENCY_Data' : 'WOOMULTI_CURRENCY_F_Data', 'get_ins' );
			$data = is_callable( $ins ) ? call_user_func( $ins ) : null;
			if ( is_object( $data ) && method_exists( $data, 'get_currencies' ) && method_exists( $data, 'get_current_currency' ) ) {
				$out['param']   = 'wmc-currency';
				$out['codes']   = array_values( (array) $data->get_currencies() );
				$out['current'] = (string) $data->get_current_currency();
			}
		}
		/**
		 * Monedas del selector del panel.
		 *
		 * @param array{param: string, current: string, codes: list<string>} $out
		 */
		$out = (array) apply_filters( 'imagina_menu_currencies', $out );
		return array(
			'param'   => sanitize_key( (string) ( $out['param'] ?? 'currency' ) ),
			'current' => strtoupper( (string) ( $out['current'] ?? '' ) ),
			'codes'   => array_values( array_filter( array_map( static fn( $c ) => is_scalar( $c ) ? strtoupper( (string) $c ) : '', (array) ( $out['codes'] ?? array() ) ), static fn( $c ) => 1 === preg_match( '/^[A-Z0-9]{2,8}$/', $c ) ) ),
		);
	}

	/** Enlaces a esta misma página en cada moneda; vacío con una sola. */
	public static function switcher( string $url ): string {
		try {
			$list = self::currencies();
		} catch ( \Throwable $e ) {
			return ''; // Un cambio en el plugin de monedas no puede tumbar la página.
		}
		if ( count( $list['codes'] ) < 2 || '' === $list['param'] ) {
			return '';
		}
		$html = '<ul class="imm-langs" role="list" aria-label="' . esc_attr__( 'Moneda', 'imagina-menu' ) . '">';
		// La lista completa: get_woocommerce_currency_symbol() la cambian estos plugins por el de la moneda elegida.
		$symbols = function_exists( 'get_woocommerce_currency_symbols' ) ? get_woocommerce_currency_symbols() : array();
		foreach ( $list['codes'] as $code ) {
			$symbol = html_entity_decode( (string) ( $symbols[ $code ] ?? '' ), ENT_QUOTES, 'UTF-8' );
			$label  = '' !== $symbol && $symbol !== $code ? $code . ' ' . $symbol : $code;
			$html  .= '<li><a href="' . esc_url( add_query_arg( $list['param'], $code, $url ) ) . '" rel="nofollow"' . ( $code === $list['current'] ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
		}
		return $html . '</ul>';
	}
}
