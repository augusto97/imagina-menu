/**
 * Imagina Menu — franja de anuncio (módulo bajo demanda: solo si la página la lleva).
 *
 * - Cerrar: guarda la clave del mensaje; en las demás páginas se oculta antes de pintar (Frontend::head).
 * - Cuenta regresiva hasta el fin de la campaña: «3 d 04 h» y, el último día, «04:12:09».
 */
import css from '../css/announce-close.css';

const two = ( n: number ): string => String( n ).padStart( 2, '0' );

export function start(): void {
	const box = document.querySelector<HTMLElement>( '[data-imm-ann]' );
	if ( ! box || box.dataset.on ) return; // La vista previa en vivo vuelve a llamar al arranque.
	box.dataset.on = '1';

	const close = box.querySelector<HTMLElement>( '.imm-ann-x' );
	if ( close ) {
		const style = document.createElement( 'style' );
		style.textContent = css;
		box.append( style );
		close.hidden = false;
		close.addEventListener( 'click', () => {
			document.documentElement.classList.add( 'imm-a0' );
			try {
				localStorage.immAnn = box.dataset.immAnn || '';
			} catch {
				// Sin almacenamiento: se cierra solo en esta página.
			}
		} );
	}

	const clock = box.querySelector<HTMLElement>( '[data-end]' );
	const end = Number( clock?.dataset.end ) || 0;
	if ( ! clock || ! end ) return;
	const tick = () => {
		const left = end - Math.floor( Date.now() / 1000 );
		if ( left < 0 || ! clock.isConnected ) {
			clock.hidden = left < 0;
			clearInterval( timer );
			return;
		}
		const days = Math.floor( left / 86400 );
		const [ h, m, s ] = [ ( left % 86400 ) / 3600, ( left % 3600 ) / 60, left % 60 ].map( ( n ) => two( Math.floor( n ) ) );
		clock.textContent = days ? `${ days } d ${ h } h` : `${ h }:${ m }:${ s }`;
	};
	const timer = setInterval( tick, 1000 );
	tick();
}
