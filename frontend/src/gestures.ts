/**
 * Imagina Menu — gestos del panel (módulo bajo demanda: se descarga la primera vez que se abre el
 * panel, si «Cerrar deslizando» está activo). Deslizar hacia el borde cierra; hacia el otro lado
 * vuelve un nivel. La hoja inferior se cierra arrastrando hacia abajo.
 */
export {};

export type Nav = { back: () => void; depth: () => number; hide: () => void };

/** ¿Lo que se toca se desplaza por su cuenta? De lado (banners, pestañas) o, si no está arriba, hacia abajo. */
function scrolls( from: Element | null, d: Element ): { x: boolean; y: boolean } {
	const out = { x: false, y: false };
	for ( let el = from; el && el !== d; el = el.parentElement ) {
		if ( el.scrollWidth > el.clientWidth + 1 && /auto|scroll/.test( getComputedStyle( el ).overflowX ) ) out.x = true;
		if ( el.scrollTop > 0 ) out.y = true;
	}
	return out;
}

export function start( d: HTMLDialogElement, nav: Nav ): void {
	let x0 = 0;
	let y0 = 0;
	let own = { x: false, y: false };
	let one = false; // Un solo dedo: con dos se está ampliando la página.
	const rtl = getComputedStyle( d ).direction === 'rtl';
	const sheet = d.classList.contains( 'imm-side-bottom' );
	d.addEventListener( 'touchstart', ( e ) => {
		one = e.touches.length === 1;
		x0 = e.touches[ 0 ].clientX;
		y0 = e.touches[ 0 ].clientY;
		own = scrolls( e.target as Element, d );
	}, { passive: true } );
	d.addEventListener( 'touchend', ( e ) => {
		if ( ! one ) return;
		const dx = ( e.changedTouches[ 0 ].clientX - x0 ) * ( rtl ? -1 : 1 );
		const dy = e.changedTouches[ 0 ].clientY - y0;
		if ( sheet && ! own.y && dy > 90 && Math.abs( dx ) < dy * 0.6 ) {
			nav.hide();
			return;
		}
		if ( own.x || Math.abs( dx ) < 60 || Math.abs( dy ) > Math.abs( dx ) * 0.7 ) return;
		const deep = nav.depth() > 0;
		if ( sheet ) {
			if ( dx > 0 && deep ) nav.back();
			return;
		}
		// Lado físico del panel: en RTL «dx» ya viene invertido.
		const right = d.classList.contains( 'imm-side-right' ) !== rtl;
		if ( ( dx < 0 && ! right ) || ( dx > 0 && right && ! deep ) ) nav.hide();
		else if ( dx > 0 && deep ) nav.back();
	}, { passive: true } );
}
