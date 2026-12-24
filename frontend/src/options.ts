/**
 * Imagina Menu — hoja de opciones de la ficha (Temu, AliExpress): talla, color y cantidad desde abajo.
 * Módulo bajo demanda: se descarga al tocar la barra de compra de un producto con opciones.
 *
 * No recrea el formulario: mueve el del tema a la hoja y lo devuelve al cerrar. La hoja se abre en el
 * mismo lugar del formulario (va en la capa superior del navegador), así que conserva los estilos del
 * tema, las muestras de color de otros plugins, los campos extra y la validación de WooCommerce.
 */
import css from '../css/options.css';

export interface Texts {
	t: string;
	c: string;
	e: string;
	p: string;
	m: string;
}

const doc = document;
const el = <K extends keyof HTMLElementTagNameMap>( tag: K, cls = '', text = '' ): HTMLElementTagNameMap[ K ] => {
	const e = doc.createElement( tag );
	if ( cls ) e.className = cls;
	if ( text ) e.textContent = text;
	return e;
};
const change = ( e: HTMLElement ) => e.dispatchEvent( new Event( 'change', { bubbles: true } ) );
const visible = ( e: HTMLElement ) => e.offsetWidth > 0;

/** ¿Se puede abrir con este formulario? Variaciones o grupo de WooCommerce, sin marcos (botones de pago) que se recarguen al moverlos. */
export const fits = ( form: HTMLFormElement ): boolean =>
	form.matches( '.variations_form,.grouped_form' ) && ! form.querySelector( 'iframe' ) && 'showModal' in HTMLDialogElement.prototype;

/** Botones en lugar de los desplegables del tema (si otro plugin ya puso sus muestras, se dejan). */
function chips( form: HTMLFormElement, seen: Map<HTMLSelectElement, Map<string, string>> ): () => void {
	const selects = [ ...form.querySelectorAll<HTMLSelectElement>( '.variations select' ) ].filter( visible );
	const rows = selects.map( ( s ) => {
		const all = seen.get( s ) || new Map<string, string>();
		seen.set( s, all );
		const box = el( 'div', 'imm-opt-c' );
		const label = ( s.id && form.querySelector( `label[for="${ CSS.escape( s.id ) }"]` )?.textContent ) || '';
		box.setAttribute( 'role', 'group' );
		box.setAttribute( 'aria-label', label.trim() );
		box.addEventListener( 'click', ( e ) => {
			const b = ( e.target as Element ).closest( 'button' );
			if ( ! b ) return;
			const value = b.dataset.v || '';
			if ( ! [ ...s.options ].some( ( o ) => o.value === value && ! o.disabled ) ) {
				// No existe con lo ya elegido: se quita lo demás y queda esta.
				for ( const o of selects ) {
					if ( o === s || ! o.value ) continue;
					o.value = '';
					change( o );
				}
			}
			s.value = s.value === value ? '' : value;
			change( s );
		} );
		s.after( box );
		return { s, box, all };
	} );
	const table = selects[ 0 ]?.closest( 'table' );
	table?.classList.add( 'imm-chipped' );
	return () => {
		for ( const { s, box, all } of rows ) {
			// WooCommerce quita del desplegable lo que no combina: se recuerda para mostrarlo tachado.
			for ( const o of s.options ) if ( o.value ) all.set( o.value, o.text );
			if ( box.childElementCount !== all.size ) {
				box.replaceChildren( ...[ ...all ].map( ( [ v, t ] ) => {
					const b = el( 'button', '', t );
					b.type = 'button';
					b.dataset.v = v;
					return b;
				} ) );
			}
			for ( const b of box.children as HTMLCollectionOf<HTMLButtonElement> ) {
				b.setAttribute( 'aria-pressed', String( s.value === b.dataset.v ) );
				b.classList.toggle( 'imm-no', ! [ ...s.options ].some( ( o ) => o.value === b.dataset.v && ! o.disabled ) );
			}
		}
	};
}

/** − y + junto a la cantidad, si el tema no los trae. */
function steps( form: HTMLFormElement, t: Texts ): void {
	for ( const box of form.querySelectorAll<HTMLElement>( '.quantity' ) ) {
		const input = box.querySelector<HTMLInputElement>( 'input.qty[type=number]' );
		if ( ! input || box.querySelector( 'button,.plus,.minus,a' ) || input.readOnly ) continue;
		const add = ( text: string, name: string, step: 'stepUp' | 'stepDown' ) => {
			const b = el( 'button', '', text );
			b.type = 'button';
			b.setAttribute( 'aria-label', name );
			b.addEventListener( 'click', () => {
				if ( ! input.value ) input.value = input.min || '0';
				input[ step ]();
				change( input );
			} );
			return b;
		};
		box.classList.add( 'imm-step' );
		input.before( add( '−', t.m, 'stepDown' ) );
		input.after( add( '+', t.p, 'stepUp' ) );
	}
}

const memory = new WeakMap<HTMLFormElement, Map<HTMLSelectElement, Map<string, string>>>();

/**
 * @param form   Formulario de la ficha.
 * @param button Su botón de agregar.
 * @param label  Texto del botón tocado en la barra («Agregar al carrito», «Comprar ahora»).
 * @param price  Precio de la barra de compra.
 * @param t      Textos.
 * @param done   Con todo elegido: agrega o compra.
 */
export function open( form: HTMLFormElement, button: HTMLButtonElement, label: string, price: Element | null, t: Texts, done: () => void ): void {
	const root = doc.documentElement;
	const d = el( 'dialog', 'imm-opt' );
	d.setAttribute( 'aria-label', t.t );
	d.append( el( 'style', '', css ) );

	const head = el( 'div', 'imm-opt-h' );
	const img = el( 'img' );
	img.alt = '';
	const info = el( 'div' );
	const cost = el( 'div', 'imm-opt-p' );
	const said = el( 'div', 'imm-opt-s', t.t );
	said.setAttribute( 'role', 'status' );
	info.append( cost, said );
	const x = el( 'button', 'imm-opt-x', '×' );
	x.type = 'button';
	x.setAttribute( 'aria-label', t.c );
	head.append( img, info, x );

	const body = el( 'div', 'imm-opt-b' );
	const foot = el( 'div', 'imm-opt-f' );
	const ok = el( 'button', 'imm-opt-ok', label );
	ok.type = 'button';
	foot.append( ok );
	d.append( head, body, foot );

	form.before( d );
	body.append( form );
	steps( form, t );
	d.showModal();
	d.tabIndex = -1;
	d.focus();
	root.classList.add( 'imm-lock' );
	let seen = memory.get( form );
	if ( ! seen ) memory.set( form, ( seen = new Map() ) );
	const paint = chips( form, seen );

	const missing = () => button.disabled || /\b(disabled|wc-variation-selection-needed)\b/.test( button.className );
	const refresh = () => {
		paint();
		// Precio de la variación elegida (WooCommerce lo pone en el formulario); si no, el de la ficha.
		const now = form.querySelector( '.woocommerce-variation-price .price' ) || price;
		if ( now && cost.dataset.p !== now.textContent ) {
			cost.dataset.p = now.textContent || '';
			cost.replaceChildren( ...[ ...now.childNodes ].map( ( n ) => n.cloneNode( true ) ) );
			for ( const s of cost.querySelectorAll( 'small,.screen-reader-text' ) ) s.remove();
		}
		// La foto: la que WooCommerce deja en la galería con esa variación.
		const photo = doc.querySelector<HTMLImageElement>( '.woocommerce-product-gallery__image img,.woocommerce-product-gallery img,.product img.wp-post-image' );
		const src = photo?.currentSrc || photo?.src || '';
		if ( src && img.src !== src ) img.src = src;
		img.hidden = ! src;
		const picked = [ ...form.querySelectorAll<HTMLSelectElement>( '.variations select' ) ].filter( ( s ) => s.value ).map( ( s ) => s.selectedOptions[ 0 ]?.text );
		if ( ! said.classList.contains( 'imm-bad' ) || ! missing() ) {
			said.textContent = picked.length ? picked.join( ' · ' ) : t.t;
			said.classList.remove( 'imm-bad' );
		}
	};
	let frame = 0;
	const watch = new MutationObserver( () => {
		if ( ! frame ) frame = requestAnimationFrame( () => ( ( frame = 0 ), refresh() ) );
	} );
	watch.observe( form, { subtree: true, childList: true, attributes: true, attributeFilter: [ 'class', 'disabled', 'value' ] } );
	form.addEventListener( 'change', refresh );
	refresh();

	const back = () => {
		watch.disconnect();
		cancelAnimationFrame( frame );
		form.removeEventListener( 'change', refresh );
		for ( const e of form.querySelectorAll( '.imm-opt-c,.imm-step > button' ) ) e.remove();
		for ( const e of form.querySelectorAll( '.imm-step,.imm-chipped' ) ) e.classList.remove( 'imm-step', 'imm-chipped' );
		d.before( form );
		d.remove();
		root.classList.remove( 'imm-lock' );
	};
	d.addEventListener( 'close', () => d.isConnected && back() );
	x.addEventListener( 'click', () => d.close() );
	// Tocar fuera: el toque cae en el propio diálogo (el fondo), no en lo de dentro.
	d.addEventListener( 'click', ( e ) => {
		if ( e.target === d ) d.close();
	} );
	ok.addEventListener( 'click', () => {
		const empty = form.matches( '.grouped_form' ) && ! [ ...form.querySelectorAll<HTMLInputElement>( 'input.qty,input[type=checkbox]' ) ].some( ( i ) => ( i.type === 'checkbox' ? i.checked : Number( i.value ) > 0 ) );
		if ( missing() || empty ) {
			// Se dice qué falta: el nombre de la primera opción sin elegir.
			const s = [ ...form.querySelectorAll<HTMLSelectElement>( '.variations select' ) ].find( ( o ) => ! o.value );
			const name = s?.id ? form.querySelector( `label[for="${ CSS.escape( s.id ) }"]` )?.textContent?.trim() : '';
			// Todo elegido y sin botón: lo que diga WooCommerce («Agotado»).
			said.textContent = ( ! s && form.querySelector( '.woocommerce-variation-availability' )?.textContent?.trim() ) || t.e + ( name ? ': ' + name : '' );
			said.classList.add( 'imm-bad' );
			( s?.parentElement || form ).scrollIntoView( { block: 'center' } );
			( s?.parentElement?.querySelector<HTMLElement>( '.imm-opt-c button' ) || s )?.focus( { preventScroll: true } );
			return;
		}
		back();
		done();
	} );
}
