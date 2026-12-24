/**
 * Imagina Menu — ficha de producto (módulo bajo demanda: solo se descarga en las fichas con la
 * barra de compra o la cabecera sobre las fotos).
 *
 * - Barra de compra «cuando el botón sale de la vista»: aparece cuando el botón de comprar de la
 *   ficha ya no se ve (y la barra inferior baja mientras tanto).
 * - Agregar al carrito / Comprar ahora: usan el formulario de la ficha, así respetan las tallas y
 *   colores, la cantidad y el añadido por AJAX del tema. Si falta elegir algo, se lleva al
 *   formulario y se resalta. «Comprar ahora» envía el formulario con imm_buy_now (el servidor
 *   redirige al pago). Sin JS, los botones son enlaces reales (product() en PHP).
 * - Cabecera sobre las fotos: sólida al pasar la galería; volver a la página anterior del sitio;
 *   compartir (Web Share o copiar el enlace).
 */
export {};

const doc = document;
const qs = <T extends Element>( sel: string, ctx: ParentNode = doc ) => ctx.querySelector<T>( sel );
/** Web Share y el portapapeles no existen en todos los navegadores (los tipos los dan por hechos). */
const nav = navigator as Partial<Pick<Navigator, 'share' | 'clipboard'>>;

export function start(): void {
	const root = doc.documentElement;
	if ( root.dataset.immProduct ) return; // La vista previa en vivo vuelve a llamar al arranque.
	root.dataset.immProduct = '1';

	const bar = qs<HTMLElement>( '.imm-buy' );
	const head = qs<HTMLElement>( '[data-imm-ph]' );
	const form = qs<HTMLFormElement>( 'form.cart' );
	const button = form && qs<HTMLButtonElement>( '.single_add_to_cart_button', form );

	/** ¿Falta elegir talla, color o cantidades? Lleva al formulario y lo resalta. */
	const pick = (): boolean => {
		if ( ! form || ! button ) return false;
		if ( ! button.disabled && ! /\b(disabled|wc-variation-selection-needed)\b/.test( button.className ) ) return false;
		form.scrollIntoView( { behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'center' } );
		form.classList.add( 'imm-pick' );
		// El foco en la primera opción sin elegir: se ve cuál falta y el lector de pantalla la dice.
		[ ...form.querySelectorAll<HTMLSelectElement>( 'select' ) ].find( ( s ) => ! s.value )?.focus( { preventScroll: true } );
		setTimeout( () => form.classList.remove( 'imm-pick' ), 1800 );
		return true;
	};

	/** Hoja de opciones (options.js): solo si el perfil la usa. Devuelve si se abrió. */
	const sheet = async ( label: string, done: () => void ): Promise<boolean> => {
		if ( ! form || ! button || ! bar?.dataset.sheet ) return false;
		try {
			const url = new URL( 'options.js', import.meta.url );
			url.search = new URL( import.meta.url ).search;
			const m = await import( /* @vite-ignore */ url.href );
			if ( ! m.fits( form ) ) return false;
			m.open( form, button, label, qs( '.imm-buy-price', bar ), JSON.parse( bar.dataset.sheet ), done );
			return true;
		} catch {
			return false; // Sin red o textos no válidos: se lleva al formulario.
		}
	};
	const needs = () => !! button && ( button.disabled || /\b(disabled|wc-variation-selection-needed)\b/.test( button.className ) || !! form?.matches( '.grouped_form' ) );

	doc.addEventListener( 'click', ( e ) => {
		// «Volver» solo el de la cabecera de la ficha: el panel tiene el suyo (vuelve un nivel).
		const t = ( e.target as Element ).closest<HTMLElement>( '[data-imm-add],[data-imm-buy],[data-imm-share],.imm-ph [data-imm-back]' );
		if ( ! t ) return;
		if ( t.hasAttribute( 'data-imm-back' ) ) {
			// A la página anterior si es del sitio; si no, el enlace (la categoría del producto).
			try {
				if ( history.length > 1 && new URL( doc.referrer ).origin === location.origin ) {
					e.preventDefault();
					history.back();
				}
			} catch {
				// Sin referrer: se sigue el enlace.
			}
			return;
		}
		if ( t.hasAttribute( 'data-imm-share' ) ) {
			e.preventDefault();
			const url = location.href;
			if ( nav.share ) {
				nav.share( { title: doc.title, url } ).catch( () => {} );
			} else {
				nav.clipboard?.writeText( url ).then( () => t.classList.add( 'imm-done' ) ).catch( () => {} );
			}
			return;
		}
		if ( ! form || ! button ) return; // Sin formulario en la ficha: se sigue el enlace.
		e.preventDefault();
		const go = () => ( t.hasAttribute( 'data-imm-add' ) ? button.click() /* El tema decide: AJAX o envío normal. */ : buy() );
		if ( needs() ) sheet( ( t.textContent || '' ).trim(), go ).then( ( ok ) => ok || pick() || go() );
		else go();
	} );

	const buy = () => {
		if ( ! form || ! button ) return;
		// Comprar ahora: envío normal (sin el AJAX del tema) con la marca para ir al pago.
		const field = ( name: string, value: string ) => {
			if ( form.querySelector( `input[name="${ name }"]` ) ) return;
			const input = doc.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			form.append( input );
		};
		field( 'imm_buy_now', '1' );
		if ( button.name === 'add-to-cart' && button.value ) field( 'add-to-cart', button.value );
		HTMLFormElement.prototype.submit.call( form );
	};

	// Al volver con «Atrás» la ficha puede salir de la memoria del navegador con la marca puesta: sin
	// quitarla, «Agregar al carrito» llevaría al pago.
	addEventListener( 'pageshow', () => {
		for ( const el of doc.querySelectorAll( 'input[name="imm_buy_now"]' ) ) el.remove();
	} );

	// Compartir solo donde se puede (Web Share o portapapeles).
	if ( nav.share || nav.clipboard ) {
		for ( const el of doc.querySelectorAll<HTMLElement>( '[data-imm-share]' ) ) el.hidden = false;
	}

	// Barra de compra cuando el botón de la ficha sale de la vista (por arriba).
	if ( bar?.dataset.mode === 'button' && button && 'IntersectionObserver' in window ) {
		const bbar = qs<HTMLElement>( '.imm-bbar' );
		new IntersectionObserver( ( [ entry ] ) => {
			const on = ! entry!.isIntersecting && entry!.boundingClientRect.top < 0;
			bar.classList.toggle( 'imm-on', on );
			bbar?.classList.toggle( 'imm-off', on );
		} ).observe( button );
	}

	// Cabecera sobre las fotos: sólida al pasar la galería (o media pantalla si no la hay).
	if ( head && head.dataset.immPh !== 'solid' ) {
		const gallery = qs<HTMLElement>( '.woocommerce-product-gallery, .product .images' );
		let ticking = false;
		const update = () => {
			const limit = gallery ? gallery.getBoundingClientRect().bottom + scrollY - head.offsetHeight : innerHeight / 2;
			head.classList.toggle( 'imm-solid', scrollY > Math.max( 40, limit ) );
			ticking = false;
		};
		addEventListener( 'scroll', () => {
			if ( ticking ) return;
			ticking = true;
			requestAnimationFrame( update );
		}, { passive: true } );
		update();
	}
}
