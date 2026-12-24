/**
 * Imagina Menu — horario de atención de WhatsApp y de las sedes (módulo bajo demanda: se descarga al
 * abrir el panel si algo tiene horario). Lo decide el navegador con la hora del sitio, porque las
 * páginas están en caché:
 * - WhatsApp: data-imm-hours = días|desde|hasta|desfase UTC en minutos. Fuera de horario cambia el
 *   texto (el enlace sigue).
 * - Sedes: data-imm-hours = días|desde|hasta;…;desfase, y data-t con los textos: «Abierto ahora ·
 *   cierra a las 6:00 p. m.» o «Cerrado · abre el lunes a las 8:00 a. m.».
 * Un atributo malformado no cambia nada.
 */
export {};

const DAY = 1440;
const min = ( s = '' ) => ( /^\d\d:\d\d$/.test( s ) ? +s.slice( 0, 2 ) * 60 + +s.slice( 3 ) : NaN );

/** Tramos de la semana en minutos desde el domingo a las 0:00: [abre, cierra]. Los que pasan de medianoche siguen al otro día. */
const spans = ( rows: string[] ): number[][] => rows.flatMap( ( row ) => {
	const [ days = '', from, to ] = row.split( '|' );
	const a = min( from );
	const b = min( to );
	if ( isNaN( a + b ) ) return [];
	return days.split( ',' ).filter( ( d ) => /^[0-6]$/.test( d ) ).map( ( d ) => [ +d * DAY + a, +d * DAY + ( b > a ? b : b + DAY ) ] );
} );

/** Minutos desde el domingo a las 0:00, a la hora del sitio. */
const now = ( off: string ): number => {
	const t = new Date( Date.now() + parseInt( off, 10 ) * 6e4 );
	return t.getUTCDay() * DAY + t.getUTCHours() * 60 + t.getUTCMinutes();
};

const time = ( m: number ): string => {
	const at = new Date( ( m % DAY ) * 6e4 );
	const o: Intl.DateTimeFormatOptions = { hour: 'numeric', minute: '2-digit', timeZone: 'UTC' };
	try {
		return at.toLocaleTimeString( document.documentElement.lang || undefined, o );
	} catch {
		return at.toLocaleTimeString( undefined, o );
	}
};

/** Abierto: hasta qué minuto (juntando tramos seguidos); cerrado: cuál es el siguiente en abrir. */
const state = ( list: number[][], m: number ): { open?: number; next?: number } => {
	const week = 7 * DAY;
	// El sábado en la noche sigue en la madrugada del domingo, y después del último tramo viene el primero.
	const all = [ -week, 0, week ].flatMap( ( w ) => list.map( ( [ a, b ] ) => [ a! + w, b! + w ] ) ).sort( ( x, y ) => x[ 0 ]! - y[ 0 ]! );
	let open: number | undefined;
	for ( const [ a, b ] of all ) if ( a! <= ( open ?? m ) && b! > ( open ?? m ) ) open = b;
	return open === undefined ? { next: all.find( ( [ a ] ) => a! > m )?.[ 0 ] } : { open };
};

export function start( root: ParentNode ): void {
	for ( const el of root.querySelectorAll<HTMLElement>( '[data-imm-hours]' ) ) {
		const raw = el.dataset.immHours || '';
		const t = el.dataset.t?.split( '|' );
		if ( ! t ) {
			const [ days, from, to, off = '' ] = raw.split( '|' );
			const list = spans( [ [ days, from, to ].join( '|' ) ] );
			if ( isNaN( min( from ) + min( to ) + parseInt( off, 10 ) ) ) continue;
			const open = state( list, now( off ) ).open !== undefined;
			el.classList.toggle( 'imm-off', ! open );
			const label = el.querySelector( 'span' );
			if ( ! open && label ) label.textContent = ( el.dataset.off || '' ).slice( 0, 60 );
			continue;
		}
		const rows = raw.split( ';' );
		const m = now( rows.pop() || '' );
		const list = spans( rows );
		if ( isNaN( m ) || ! list.length || t.length < 13 ) continue;
		const { open, next } = state( list, m );
		let text = open === undefined ? t[ 2 ]! : t[ 0 ]!;
		if ( open !== undefined && open - m < DAY ) text += ' · ' + t[ 1 ]!.replace( '%s', time( open ) );
		if ( next !== undefined ) {
			const days = Math.floor( next / DAY ) - Math.floor( m / DAY );
			text += ' · ' + t[ 3 ]!.replace( '%1$s', days < 2 ? t[ 4 + days ]! : t[ 6 + ( ( Math.floor( next / DAY ) % 7 ) + 7 ) % 7 ]! ).replace( '%2$s', time( next ) );
		}
		el.textContent = text;
		el.toggleAttribute( 'data-on', open !== undefined );
		el.hidden = false;
	}
}
