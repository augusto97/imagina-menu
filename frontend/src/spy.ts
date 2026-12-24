/**
 * Imagina Menu — página única (módulo bajo demanda: solo si el menú tiene enlaces a secciones de la
 * página que se ve). Al bajar, el enlace de la sección que está en pantalla queda marcado en el panel
 * y en las barras, y «Inicio» deja de estarlo mientras tanto.
 */
export {};

/** La vista previa en vivo vuelve a llamar al arranque tras cambiar el menú. */
let io: IntersectionObserver | undefined;

const NAVS = '#imm-drawer,.imm-bbar,.imm-hbar';

const mark = ( a: Element, value: string | false ) => {
	if ( value ) a.setAttribute( 'aria-current', value );
	else a.removeAttribute( 'aria-current' );
};

export function start(): void {
	const links = new Map<Element, HTMLAnchorElement[]>();
	for ( const nav of document.querySelectorAll( NAVS ) ) {
		for ( const a of nav.querySelectorAll<HTMLAnchorElement>( 'a[href*="#"]' ) ) {
			if ( a.hash.length < 2 || a.pathname !== location.pathname || a.host !== location.host ) continue;
			let id = a.hash.slice( 1 );
			try {
				id = decodeURIComponent( id );
			} catch {}
			const target = document.getElementById( id );
			if ( target && ! target.closest( NAVS ) ) links.set( target, [ ...( links.get( target ) || [] ), a ] );
		}
	}
	io?.disconnect();
	if ( ! links.size ) return;

	// «Inicio» (la página misma): marcado solo mientras no hay ninguna sección en pantalla.
	const pages = [ ...document.querySelectorAll( NAVS ) ].flatMap( ( n ) => [ ...n.querySelectorAll( '[aria-current=page]' ) ] );
	let on: Element | undefined;
	// Un enlace puede llevar a un bloque completo o solo a su título: manda el último que ya pasó del 40 %
	// de la pantalla. El observador avisa al cruzar esa línea, sin escuchar el desplazamiento.
	const paint = () => {
		let now: Element | undefined;
		let top = -Infinity;
		for ( const el of links.keys() ) {
			const y = el.getBoundingClientRect().top;
			if ( y < innerHeight * .4 && y >= top ) {
				now = el;
				top = y;
			}
		}
		if ( now === on ) return;
		on = now;
		for ( const [ el, list ] of links ) for ( const a of list ) mark( a, el === on && 'location' );
		for ( const a of pages ) mark( a, ! on && 'page' );
	};
	io = new IntersectionObserver( paint, { rootMargin: '999999px 0px -60% 0px' } );
	for ( const el of links.keys() ) io.observe( el );
}
