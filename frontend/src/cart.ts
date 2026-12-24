/**
 * Imagina Menu — mini-carrito (módulo bajo demanda, al tocar el carrito de una barra). Usa la Store API
 * de WooCommerce: la misma sesión, los mismos precios y los mismos límites que la página del carrito.
 *
 * Sin la cookie de carrito no hace ninguna petición. Si la API no responde (bloqueada por un plugin de
 * seguridad), se sigue el enlace a la página del carrito.
 */
import css from '../css/cart.css';

interface Money {
	currency_minor_unit: number;
	currency_prefix: string;
	currency_suffix: string;
	currency_decimal_separator: string;
	currency_thousand_separator: string;
}
interface Item {
	key: string;
	name: string;
	permalink: string;
	quantity: number;
	quantity_limits?: { minimum: number; maximum: number; multiple_of: number; editable: boolean };
	images: { thumbnail?: string }[];
	variation: { value: string }[];
	prices: Money & { price: string };
}
interface Cart {
	items: Item[];
	items_count: number;
	totals: Money & Record<'total_items' | 'total_items_tax' | 'total_discount' | 'total_discount_tax', string>;
}
interface Conf {
	/** Store API, página de pago y si los precios del carrito se muestran con impuestos. */
	u: string;
	c: string;
	i: number;
	t: Record<'t' | 'x' | 'e' | 'k' | 's' | 'd' | 'v' | 'p' | 'q' | 'm' | 'a' | 'l' | 'f', string>;
}

const doc = document;
const el = <K extends keyof HTMLElementTagNameMap>( tag: K, cls = '', text = '' ): HTMLElementTagNameMap[ K ] => {
	const e = doc.createElement( tag );
	if ( cls ) e.className = cls;
	if ( text ) e.textContent = text;
	return e;
};
/** Los nombres llegan con entidades («&#8211;»): se leen como texto, sin ejecutar nada. */
const plain = ( s: string ) => new DOMParser().parseFromString( s, 'text/html' ).body.textContent || '';
const web = ( s?: string ) => /^https?:\/\//.test( s || '' );
const money = ( minor: number, c: Money ) => {
	const [ int, dec ] = ( minor / 10 ** c.currency_minor_unit ).toFixed( c.currency_minor_unit ).split( '.' );
	return c.currency_prefix + int!.replace( /\B(?=(\d{3})+$)/g, () => c.currency_thousand_separator ) + ( dec ? c.currency_decimal_separator + dec : '' ) + c.currency_suffix;
};

export async function open( from: HTMLAnchorElement ): Promise<void> {
	const { u, c, i, t } = JSON.parse( from.dataset.immCart || '' ) as Conf;
	// En el carrito y en el pago la página no se enteraría del cambio: se sigue el enlace. Y solo contra este sitio.
	if ( doc.body.matches( '.woocommerce-cart,.woocommerce-checkout' ) || [ u, c ].some( ( x ) => new URL( x ).origin !== location.origin ) ) throw 0;

	let nonce = '';
	const call = async ( path = '', body?: object ): Promise<Cart> => {
		const r = await fetch( u + path, {
			method: body ? 'POST' : 'GET',
			headers: { 'Content-Type': 'application/json', Nonce: nonce },
			body: body && JSON.stringify( body ),
		} );
		nonce = r.headers.get( 'Nonce' ) || nonce;
		const data = await r.json();
		if ( ! r.ok ) throw new Error( plain( data.message || '' ) );
		return data;
	};
	const button = ( cls: string, text: string, name: string, run: () => void ) => {
		const b = el( 'button', cls, text );
		b.type = 'button';
		b.ariaLabel = name;
		b.onclick = run;
		return b;
	};
	const link = ( cls: string, text: string, href: string ) => {
		const a = el( 'a', cls, text );
		if ( web( href ) ) a.href = href;
		return a;
	};

	const d = el( 'dialog', 'imm-mc' );
	d.ariaLabel = t.t;
	const head = el( 'div', 'imm-mc-h' );
	const title = el( 'strong', '', t.t );
	head.append( title, button( 'imm-mc-x', '×', t.x, () => d.close() ) );
	const list = el( 'ul' );
	const said = el( 'p', 'imm-mc-s', t.l );
	said.setAttribute( 'role', 'status' );
	const foot = el( 'div', 'imm-mc-f' );
	d.append( el( 'style', '', css ), head, list, said, foot );

	const say = ( text: string, bad = false ) => {
		said.textContent = text;
		said.classList.toggle( 'imm-bad', bad );
	};

	let timer = 0;
	/** Cantidad que aún no se guarda: al ir a pagar se espera a que quede. */
	let late: ( () => Promise<void> ) | null = null;
	/** Guarda un cambio y vuelve a pintar lo que diga WooCommerce (puede ajustar la cantidad). */
	const send = async ( path: string, body: object ) => {
		d.ariaBusy = 'true';
		try {
			paint( await call( path, body ) );
			// El contador de las barras y el mini-carrito del tema se ponen al día.
			doc.body.dispatchEvent( new CustomEvent( 'wc-blocks_removed_from_cart', { bubbles: true } ) );
			( window as unknown as { jQuery?: ( e: unknown ) => { trigger: ( ev: string ) => void } } ).jQuery?.( doc.body ).trigger( 'wc_fragment_refresh' );
		} catch ( e ) {
			const why = ( e as Error ).message;
			await call().then( paint, () => 0 );
			say( why || t.f, true );
		}
		d.ariaBusy = null;
	};

	const row = ( item: Item ) => {
		const li = el( 'li' );
		const name = plain( item.name );
		const src = item.images[ 0 ]?.thumbnail;
		const img = el( web( src ) ? 'img' : 'i' );
		if ( img instanceof HTMLImageElement ) {
			img.alt = '';
			img.src = src!;
		}
		const info = el( 'div' );
		const kind = item.variation.map( ( v ) => plain( v.value ) ).join( ' · ' );
		const cost = el( 'b' );
		const lim = item.quantity_limits || { minimum: 1, maximum: 99, multiple_of: 1, editable: true };
		let n = item.quantity;
		const count = el( 'span' );
		const less = button( '', '−', `${ t.m }: ${ name }`, () => step( -1 ) );
		const more = button( '', '+', `${ t.a }: ${ name }`, () => step( 1 ) );
		const show = () => {
			count.textContent = String( n );
			cost.textContent = money( n * Number( item.prices.price ), item.prices );
			less.disabled = n - lim.multiple_of < lim.minimum;
			more.disabled = n + lim.multiple_of > lim.maximum;
		};
		// Varios toques seguidos: el número cambia al instante y se guarda una sola vez.
		const step = ( by: number ) => {
			n += by * lim.multiple_of;
			show();
			clearTimeout( timer );
			late = () => {
				clearTimeout( timer );
				late = null;
				return send( '/update-item', { key: item.key, quantity: n } );
			};
			timer = window.setTimeout( late, 450 );
		};
		show();
		const qty = el( 'div', 'imm-mc-q' );
		if ( lim.editable && lim.maximum > lim.minimum ) qty.append( less, count, more );
		qty.append( button( 'imm-mc-r', t.q, `${ t.q }: ${ name }`, () => {
			clearTimeout( timer );
			late = null;
			send( '/remove-item', { key: item.key } );
		} ) );
		info.append( link( '', name, item.permalink ), el( 'small', '', kind ), cost, qty );
		li.append( img, info );
		return li;
	};

	const paint = ( cart: Cart | null ) => {
		// El foco sigue en el mismo botón después de repintar; si su producto se fue, en la hoja.
		const focus = ( doc.activeElement as HTMLElement | null )?.ariaLabel;
		const items = cart?.items || [];
		list.replaceChildren( ...items.map( row ) );
		foot.replaceChildren();
		title.textContent = t.t + ( items.length ? ` (${ cart!.items_count })` : '' );
		say( items.length ? '' : t.e );
		if ( items.length ) {
			const x = cart!.totals;
			const sum = ( key: 'total_items' | 'total_discount' ) => Number( x[ key ] ) + ( i ? Number( x[ `${ key }_tax` ] ) : 0 );
			const line = ( text: string, value: string ) => {
				const p = el( 'p' );
				p.append( el( 'span', '', text ), el( 'b', '', value ) );
				return p;
			};
			const off = sum( 'total_discount' );
			foot.append( line( t.s, money( sum( 'total_items' ), x ) ) );
			if ( off ) foot.append( line( t.d, '−' + money( off, x ) ) );
			foot.append( link( 'imm-mc-v', t.v, from.href ), link( 'imm-mc-p', t.p, c ) );
		} else {
			foot.append( button( 'imm-mc-v', t.k, t.k, () => d.close() ) );
		}
		if ( d.open && focus ) ( [ ...d.querySelectorAll( 'button' ) ].find( ( b ) => b.ariaLabel === focus && ! b.disabled ) || d ).focus();
	};

	const first = /\bwoocommerce_items_in_cart=/.test( doc.cookie ) ? call() : null;
	if ( ! first ) paint( null );
	doc.body.append( d );
	d.tabIndex = -1;
	d.showModal();
	d.focus();
	doc.documentElement.classList.add( 'imm-lock' );
	d.onclick = ( e ) => {
		if ( e.target === d ) d.close(); // Tocar fuera.
	};
	d.onclose = () => {
		d.remove();
		doc.documentElement.classList.remove( 'imm-lock' );
	};
	foot.onclick = ( e ) => {
		const a = ( e.target as Element ).closest( 'a' );
		if ( ! a || ! late ) return;
		e.preventDefault();
		late().then( () => ( location.href = a.href ) );
	};
	try {
		if ( first ) paint( await first );
	} catch ( e ) {
		d.close();
		throw e;
	}
}
