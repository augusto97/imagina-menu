/**
 * Imagina Menu — acciones de los botones de las barras (módulo bajo demanda, con el primer toque):
 * volver arriba, compartir la página y ver el carrito sin salir de ella. Los botones son enlaces
 * reales: si algo falla, core.js sigue el enlace.
 */
const nav = navigator as Partial<Pick<Navigator, 'share' | 'clipboard'>>;

/** El menú de compartir exige que el toque sea reciente: con un botón de compartir, core.js trae este módulo al cargar. */
export function start(): void {}

async function share( el: HTMLAnchorElement ): Promise<void> {
	const url = location.href;
	if ( nav.share ) {
		try {
			return await nav.share( { title: document.title, url } );
		} catch ( e ) {
			if ( ( e as Error ).name === 'AbortError' ) return; // Lo cerró sin compartir.
		}
	}
	if ( ! nav.clipboard ) throw 0;
	await nav.clipboard.writeText( url );
	// Aviso en el propio botón: «Enlace copiado».
	const label = el.querySelector( '.imm-bb-l' );
	if ( ! label || el.dataset.was ) return;
	el.dataset.was = label.textContent || '';
	label.textContent = el.dataset.ok || '✓';
	label.setAttribute( 'role', 'status' );
	setTimeout( () => {
		label.textContent = el.dataset.was || '';
		delete el.dataset.was;
	}, 2000 );
}

export async function run( el: HTMLAnchorElement ): Promise<void> {
	const what = el.dataset.immDo;
	if ( what === 'share' ) return share( el );
	if ( what === 'cart' ) {
		const url = new URL( 'cart.js', import.meta.url );
		url.search = new URL( import.meta.url ).search;
		return ( await import( /* @vite-ignore */ url.href ) ).open( el );
	}
	scrollTo( { top: 0, behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
}
