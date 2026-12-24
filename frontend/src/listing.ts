/**
 * Imagina Menu — listado de categoría (módulo bajo demanda: solo se descarga donde está el bloque).
 *
 * - Barra de Ordenar / Filtrar fija arriba al bajar (debajo de la barra superior si se ve). No usa
 *   position: sticky porque muchos temas ponen overflow: hidden en su contenedor y la anulan: el
 *   envoltorio guarda el alto y la barra pasa a fixed en la misma posición (sin saltos).
 * - Filtrar: busca los filtros que ya tiene la tienda (lo que indicó el dueño o, si no, los widgets
 *   y bloques de filtros de WooCommerce) y los lleva a su panel mientras está abierto; al cerrar
 *   vuelven a su sitio. Se mueven (no se copian) para que sigan funcionando.
 * - Cápsula flotante: baja cuando la barra inferior se oculta al hacer scroll.
 * - Sin Popover API (navegadores viejos): abre y cierra los paneles con una clase.
 */
import css from '../css/listing-filter.css';

const doc = document;
const qs = <T extends Element>( sel: string, ctx: ParentNode = doc ) => ctx.querySelector<T>( sel );

/** Filtros conocidos de WooCommerce (widgets clásicos y bloques). */
const FILTERS = '.widget_layered_nav,.widget_price_filter,.widget_rating_filter,.widget_layered_nav_filters,.wp-block-woocommerce-product-filters,.wp-block-woocommerce-filter-wrapper,.wc-block-product-filters';

/**
 * Lo que va al panel: lo que indicó el dueño (p. ej. toda la barra lateral) o, si no, solo los
 * filtros de WooCommerce que haya en la página (sin el resto de los widgets de la barra lateral).
 */
function filters( sheet: HTMLElement ): HTMLElement[] {
	let found: HTMLElement[];
	try {
		found = [ ...doc.querySelectorAll<HTMLElement>( sheet.dataset.sel || FILTERS ) ];
	} catch {
		return []; // Selector no válido.
	}
	if ( sheet.dataset.sel ) found = found.slice( 0, 1 );
	// Nunca algo del propio menú, la página entera ni un filtro dentro de otro.
	return found.filter( ( el ) => ! el.closest( '.imm-lst,.imm-drawer,.imm-appbar' ) && ! el.contains( sheet ) && el !== doc.body && ! found.some( ( o ) => o !== el && o.contains( el ) ) );
}

export function start(): void {
	const box = qs<HTMLElement>( '[data-imm-listing]' );
	if ( ! box || box.dataset.on ) return; // La vista previa en vivo vuelve a llamar al arranque.
	box.dataset.on = '1';
	const bar = qs<HTMLElement>( '[data-imm-lbar]', box );
	const sheet = qs<HTMLElement>( '[data-imm-fsheet]', box );
	const native = typeof HTMLElement.prototype.togglePopover === 'function';

	// Filtrar: el botón aparece solo si se encuentran los filtros de la tienda.
	const found = sheet ? filters( sheet ) : [];
	const button = qs<HTMLElement>( '[data-imm-filter]', box );
	const body = sheet && qs<HTMLElement>( '.imm-fsheet-b', sheet );
	if ( sheet && body && button && found.length ) {
		const marks = found.map( () => doc.createComment( 'imm' ) );
		const style = doc.createElement( 'style' );
		style.textContent = css;
		box.append( style );
		button.hidden = false;
		const back = () => {
			found.forEach( ( el, i ) => {
				if ( marks[ i ].parentNode ) {
					marks[ i ].replaceWith( el );
					el.classList.remove( 'imm-fmoved' );
				}
			} );
		};
		const into = () => {
			found.forEach( ( el, i ) => {
				if ( marks[ i ].parentNode ) return;
				el.before( marks[ i ] );
				el.classList.add( 'imm-fmoved' );
				body.append( el );
			} );
		};
		sheet.addEventListener( 'beforetoggle', ( e ) => ( ( e as ToggleEvent ).newState === 'open' ? into() : 0 ) );
		sheet.addEventListener( 'toggle', ( e ) => ( ( e as ToggleEvent ).newState === 'closed' ? back() : 0 ) );
		if ( ! native ) {
			sheet.addEventListener( 'imm:open', into );
			sheet.addEventListener( 'imm:close', back );
		}
	}

	// Sin Popover API: los botones con popovertarget abren y cierran con una clase.
	if ( ! native ) {
		box.addEventListener( 'click', ( e ) => {
			const t = ( e.target as Element ).closest<HTMLElement>( '[popovertarget]' );
			const panel = t && doc.getElementById( t.getAttribute( 'popovertarget' ) || '' );
			if ( ! t || ! panel || ! box.contains( panel ) ) return;
			const open = t.getAttribute( 'popovertargetaction' ) !== 'hide' && ! panel.classList.contains( 'imm-open' );
			panel.dispatchEvent( new Event( open ? 'imm:open' : 'imm:close' ) );
			panel.classList.toggle( 'imm-open', open );
		} );
	}

	// Una o dos columnas: se recuerda en este navegador (Listing::render la aplica antes de pintar).
	const cols = qs<HTMLElement>( '[data-imm-cols]', box );
	const grid = qs<HTMLElement>( 'ul.products,.wc-block-product-template' );
	if ( cols && grid ) {
		const root = doc.documentElement;
		/** ¿Cuántas columnas se ven? Por la posición: cada tema las arma a su manera. */
		const one = () => {
			const [ a, b ] = [ ...grid.children ].filter( ( x ) => ( x as HTMLElement ).offsetWidth > 0 ).map( ( x ) => x.getBoundingClientRect().top );
			return b === undefined || Math.abs( a - b ) > 4;
		};
		cols.hidden = grid.childElementCount < 2;
		cols.setAttribute( 'aria-pressed', String( one() ) );
		cols.addEventListener( 'click', () => {
			const n = one() ? '2' : '1';
			root.style.setProperty( '--imm-pcols', n );
			root.classList.add( 'imm-cols' );
			cols.setAttribute( 'aria-pressed', String( n === '1' ) );
			try {
				localStorage.immCols = n;
			} catch {
				// Sin almacenamiento: solo en esta página.
			}
		} );
	}

	if ( ! bar ) return;
	const wrap = bar.parentElement as HTMLElement;
	const sticky = box.hasAttribute( 'data-sticky' );
	const floating = bar.classList.contains( 'imm-lbar--floating' );
	if ( ! sticky && ! floating ) return;
	const appbar = qs<HTMLElement>( '.imm-appbar,.imm-ph' );
	const bbar = qs<HTMLElement>( '.imm-bbar' );
	let frame = 0;
	const update = () => {
		frame = 0;
		if ( floating ) {
			bar.classList.toggle( 'imm-low', ! bbar || bbar.classList.contains( 'imm-hidden' ) || bbar.classList.contains( 'imm-off' ) );
			return;
		}
		// Debajo de la barra superior mientras se ve (puede ocultarse al bajar).
		const top = appbar && getComputedStyle( appbar ).display !== 'none' ? Math.max( 0, appbar.getBoundingClientRect().bottom ) : 0;
		const stuck = wrap.getBoundingClientRect().top < top;
		bar.style.setProperty( '--imm-lbar-top', top + 'px' );
		bar.classList.toggle( 'imm-stuck', stuck );
	};
	const queue = () => {
		if ( ! frame ) frame = requestAnimationFrame( update );
	};
	addEventListener( 'scroll', queue, { passive: true } );
	addEventListener( 'resize', queue, { passive: true } );
	update();
}
