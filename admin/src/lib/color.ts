/** Contraste WCAG 2.x entre dos colores #rrggbb. */
function luminance( hex: string ): number {
	let value = hex.replace( '#', '' );
	if ( value.length === 3 ) {
		value = value.split( '' ).map( ( c ) => c + c ).join( '' );
	}
	const rgb = [ 0, 2, 4 ].map( ( i ) => parseInt( value.slice( i, i + 2 ), 16 ) / 255 );
	const [ r = 0, g = 0, b = 0 ] = rgb.map( ( c ) => ( c <= 0.03928 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4 ) );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrast( a: string, b: string ): number {
	if ( ! /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( a ) || ! /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( b ) ) {
		return 0;
	}
	const [ l1, l2 ] = [ luminance( a ), luminance( b ) ].sort( ( x, y ) => y - x ) as [ number, number ];
	return ( l1 + 0.05 ) / ( l2 + 0.05 );
}

export function isHex( value: string ): boolean {
	return /^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test( value );
}

/** Contraste mínimo de WCAG AA para textos. */
export const AA = 4.5;

/** El mismo color, aclarado u oscurecido lo justo para que se lea sobre el fondo. */
export function readable( fg: string, bg: string ): string {
	const parse = ( hex: string ) => {
		const v = hex.replace( '#', '' );
		const full = v.length === 3 ? v.split( '' ).map( ( c ) => c + c ).join( '' ) : v;
		return [ 0, 2, 4 ].map( ( i ) => parseInt( full.slice( i, i + 2 ), 16 ) );
	};
	// Hacia donde haya más contraste posible: blanco sobre fondos oscuros, negro sobre claros.
	const target = contrast( '#ffffff', bg ) > contrast( '#000000', bg ) ? 255 : 0;
	const from = parse( fg );
	for ( let k = 0; k <= 1; k += 0.05 ) {
		const mixed = '#' + from.map( ( c ) => Math.round( c + ( target - c ) * k ).toString( 16 ).padStart( 2, '0' ) ).join( '' );
		if ( contrast( mixed, bg ) >= AA ) {
			return mixed;
		}
	}
	return target ? '#ffffff' : '#000000';
}
