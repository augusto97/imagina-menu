/**
 * Imagina Menu — resultados mientras se escribe (módulo bajo demanda: se descarga al abrir el buscador
 * propio, si el perfil los usa).
 *
 * - Al instante y sin red: los enlaces del menú que coinciden (categorías, servicios, páginas).
 * - Después, una petición: productos (Store API de WooCommerce) o páginas y entradas (/wp/v2/search).
 * - Si la petición falla o el sitio cierra su API, queda el buscador de siempre: Enter y la página de resultados.
 *
 * Lo que llega se pinta con textContent: nunca se inserta HTML de la respuesta en la página.
 */
import css from '../css/search-live.css';

interface Conf {
	u: string;
	t: Record<'m' | 'r' | 'a' | 'n' | 'e' | 'o' | 'c1' | 'c', string>;
	y?: Record<string, string>;
}
interface Item {
	label: string;
	url: string;
	img?: string;
	note?: string;
	price?: boolean;
	was?: string;
	icon?: Element | null;
	top?: boolean;
}

const doc = document;
const started = new WeakSet<HTMLElement>();

const el = ( tag: string, cls = '', text = '' ): HTMLElement => {
	const e = doc.createElement( tag );
	if ( cls ) e.className = cls;
	if ( text ) e.textContent = text;
	return e;
};

const str = ( v: unknown ): string => ( typeof v === 'string' ? v : '' );
/** HTML de la respuesta («&#8211;», precio con etiquetas) en un documento inerte: no carga ni ejecuta nada. */
const parse = ( html: unknown ): HTMLElement => new DOMParser().parseFromString( str( html ), 'text/html' ).body;
const web = ( v: unknown ): string => ( /^https?:\/\//.test( str( v ) ) ? str( v ) : '' );

/** Palabras sin tildes ni plural: «Audífonos» → «audifono», que también encuentra el singular. */
const words = ( s: string ): string[] =>
	s
		.toLowerCase()
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.split( /[^\p{L}\p{N}]+/u )
		.filter( Boolean )
		.map( ( w ) => ( w.length > 5 ? w.replace( /e?s$/, '' ) : w.length > 4 ? w.replace( /s$/, '' ) : w ) );

/** Lo que se buscó, sin las palabras que no dicen nada («camisas para hombre»). */
const asked = ( s: string ): string[] => {
	const all = words( s );
	const said = all.filter( ( w ) => ! /^(de|del|las?|el|los|con|sin|para|por|en|un|una|[yeoua])$/.test( w ) );
	return said.length ? said : all;
};

/** Enlaces del menú, también los de los niveles que aún están en <template>. */
function links( root: ParentNode, out: Item[] ): Item[] {
	for ( const a of root.querySelectorAll<HTMLAnchorElement>( '.imm-nav a[href],.imm-links a[href],a.imm-a,a.imm-tile' ) ) {
		const level = a.closest<HTMLElement>( '[data-title]' );
		const li = a.closest( 'li' );
		const all = li?.matches( '.imm-all' ) || a.matches( '.imm-tp-all' );
		const text = a.querySelector( '.imm-t,.imm-tile-l,span' ) || a;
		const own = all && level ? level.dataset.title : text.firstChild?.nodeType === 3 ? text.firstChild.textContent : text.textContent;
		const label = ( own || '' ).trim();
		if ( ! label || ! web( a.href ) || out.some( ( i ) => i.url === a.href ) ) continue;
		const sub = level?.closest( 'details' );
		const img = a.querySelector( 'img' ) || ( all && sub?.querySelector( 'summary img' ) ) || null;
		const up = all ? level?.parentElement?.closest<HTMLElement>( '[data-title]' ) : level;
		out.push( {
			label,
			url: a.href,
			img: img ? web( img.dataset.src || img.src ) : '',
			note: up?.dataset.title,
			icon: a.querySelector( '.imm-i:not(.imm-chev)' ) || ( all && sub?.querySelector( 'summary .imm-i:not(.imm-chev)' ) ) || null,
			top: !! a.closest( '.imm-nav' ) && ! up,
		} );
	}
	for ( const t of root.querySelectorAll( 'template' ) ) links( t.content, out );
	return out;
}

/** Respuesta de la Store API o de /wp/v2/search. Se valida todo: es un dato externo al script. */
function items( data: unknown, conf: Conf ): Item[] {
	if ( ! Array.isArray( data ) ) return [];
	return data
		.filter( Boolean )
		.map( ( d ) => {
			const price = parse( d.price_html );
			for ( const x of price.querySelectorAll( '.screen-reader-text' ) ) x.remove();
			const del = price.querySelector( 'del' );
			del?.remove();
			return {
				label: ( parse( d.name || d.title ).textContent || '' ).trim(),
				url: web( d.permalink || d.url ),
				img: web( d.imm_img || d.images?.[ 0 ]?.thumbnail ),
				note: d.is_in_stock === false ? conf.t.o : ( price.textContent || '' ).trim() || str( conf.y?.[ str( d.subtype ) ] ),
				price: !! str( d.price_html ),
				was: d.is_in_stock === false ? '' : ( del?.textContent || '' ).trim(),
			};
		} )
		.filter( ( i ) => i.label && i.url );
}

export function open( s: HTMLDialogElement, track: ( e: 'term', found: string, q: string ) => void ): void {
	const form = s.querySelector<HTMLFormElement>( 'form.imm-s-form' );
	const input = form?.querySelector<HTMLInputElement>( '.imm-s-input' );
	const body = s.querySelector<HTMLElement>( '.imm-s-body' );
	if ( ! form || ! input || ! body || started.has( s ) ) return;
	let conf: Conf;
	let api: URL;
	try {
		conf = JSON.parse( s.dataset.live || '' );
		const u = new URL( conf.u );
		// Siempre al dominio de la página: con www o un dominio por idioma, el guardado puede ser otro.
		api = new URL( u.pathname + u.search, location.origin );
	} catch {
		return;
	}
	started.add( s );
	s.prepend( el( 'style', '', css ) );

	const t = conf.t;
	const box = el( 'div', 'imm-lv' );
	const status = el( 'p', 'imm-sr' );
	status.setAttribute( 'role', 'status' );
	body.append( box, status );

	const list = ( title: string, rows: Item[], cls = '' ): HTMLElement => {
		const sec = el( 'section' );
		const ul = el( 'ul', 'imm-lv-l' + cls );
		ul.setAttribute( 'role', 'list' );
		for ( const r of rows ) {
			const li = el( 'li' );
			const a = el( 'a', 'imm-lv-a' ) as HTMLAnchorElement;
			const pic = el( 'span', 'imm-lv-i' );
			const text = el( 'span', 'imm-lv-t', r.label );
			if ( r.url ) a.href = r.url;
			if ( r.img ) {
				const img = el( 'img' ) as HTMLImageElement;
				img.alt = '';
				img.decoding = 'async';
				img.src = r.img;
				pic.append( img );
			} else pic.append( r.icon?.cloneNode( true ) || ( r.label || '' ).charAt( 0 ).toUpperCase() );
			if ( r.note ) {
				const n = el( 'small', r.price ? 'imm-lv-p' : '', r.note );
				if ( r.was ) n.append( ' ', el( 'del', '', r.was ) );
				text.append( n );
			}
			a.append( pic, text );
			li.append( a );
			ul.append( li );
		}
		sec.append( el( 'p', 'imm-s-h', title ), ul );
		return sec;
	};

	let menu: Item[] | undefined;
	const index = () => ( menu ||= links( [ ...doc.querySelectorAll( 'dialog#imm-drawer' ) ].pop() || el( 'div' ), [] ) );
	const inMenu = ( q: string[] ) => {
		const hits = ( w: string[] ) => q.filter( ( x ) => w.some( ( y ) => y.startsWith( x ) ) ).length;
		// «celulares samsung» encuentra «Samsung», dentro de «Celulares».
		return index()
			.map( ( i ) => ( { i, own: hits( words( i.label ) ), all: hits( words( i.label + ' ' + ( i.note || '' ) ) ) } ) )
			.filter( ( x ) => x.own && x.all === q.length )
			.sort( ( a, b ) => b.own - a.own || Number( words( b.i.label )[ 0 ].startsWith( q[ 0 ] ) ) - Number( words( a.i.label )[ 0 ].startsWith( q[ 0 ] ) ) )
			.slice( 0, 4 )
			.map( ( x ) => x.i );
	};

	const cache = new Map<string, Item[]>();
	let timer = 0;
	let now = '';
	let ctrl: AbortController | undefined;

	/** found: resultados del servidor; undefined mientras llegan; null si no se pudo preguntar. */
	const paint = ( q: string, found?: Item[] | null ) => {
		const near = inMenu( asked( q ) );
		// Lo que ya salió del menú no se repite abajo (y toma su imagen si no tenía).
		found = found && found.filter( ( f ) => {
			const same = near.find( ( i ) => i.url === f.url );
			if ( same ) same.img ||= f.img;
			return ! same;
		} );
		const more = new URL( form.action );
		for ( const [ k, v ] of new FormData( form ) ) more.searchParams.set( k, String( v ) );
		const all = el( 'a', 'imm-lv-all', t.a.replace( '%s', q ) ) as HTMLAnchorElement;
		all.href = more.href;
		// Mientras llega la respuesta quedan los resultados anteriores, atenuados.
		const old = box.querySelector( '.imm-lv-r' );
		const rows = found === undefined ? old || list( t.r, [ {}, {}, {} ] as Item[], ' imm-lv-wait' ) : found?.length ? list( t.r, found ) : null;
		rows?.classList.add( 'imm-lv-r' );
		rows?.classList.toggle( 'imm-lv-old', found === undefined );
		box.replaceChildren();
		if ( near.length ) box.append( list( t.m, near ) );
		if ( rows ) box.append( rows );
		if ( found && ! found.length && ! near.length ) box.append( el( 'p', 'imm-lv-n', t.n.replace( '%s', q ) ) );
		box.append( all );
		const n = near.length + ( found?.length || 0 );
		// No apareció nada y ahí se quedó: es lo que más le sirve saber a la tienda.
		if ( found && ! n ) setTimeout( () => now === q && track( 'term', '0', q ), 1500 );
		if ( found !== undefined ) status.textContent = ! n ? ( found ? t.n.replace( '%s', q ) : '' ) : n > 1 ? t.c.replace( '%s', String( n ) ) : t.c1;
	};

	const ask = async ( q: string ) => {
		ctrl = new AbortController();
		const u = new URL( api );
		u.searchParams.set( 'search', q );
		let found: Item[] | null = null;
		try {
			const r = await fetch( u, { signal: ctrl.signal } );
			if ( r.ok ) {
				found = items( await r.json(), conf );
				// Con varias palabras: si algún producto las tiene todas, solo esos.
				const full = found.filter( ( i ) => i.price && asked( q ).every( ( w ) => words( i.label ).join( ' ' ).includes( w ) ) );
				if ( full.length ) found = full;
				cache.set( q, found );
			}
		} catch {}
		if ( now === q ) paint( q, found );
	};

	const typed = () => {
		const q = input.value.trim().slice( 0, 80 );
		if ( q === now ) return;
		now = q;
		clearTimeout( timer );
		ctrl?.abort();
		const on = words( q ).join( '' ).length > 1;
		body.classList.toggle( 'imm-lv-on', on );
		if ( ! on ) {
			box.replaceChildren();
			status.textContent = '';
			explore();
			return;
		}
		const known = cache.get( q );
		paint( q, known );
		// Dos letras («TV») también buscan, pero con una pausa más larga: casi siempre se sigue escribiendo.
		if ( ! known ) timer = window.setTimeout( ask, q.length < 3 ? 650 : 250, q );
	};

	/** Sin búsquedas populares la pantalla no queda vacía: los enlaces principales del menú. */
	const explore = () => {
		if ( ! body.querySelector( '.imm-s-sec:not(.imm-s-recent)' ) ) {
			const top = index().filter( ( i ) => i.top ).slice( 0, 8 );
			if ( top.length ) box.append( list( t.e, top ) );
		}
	};

	input.addEventListener( 'input', typed );
	// Elegir un resultado también es una búsqueda: se guarda en las recientes y se cuenta en la analítica.
	box.addEventListener( 'click', ( e ) => {
		if ( ! now || ! ( e.target as Element ).closest( 'a' ) ) return;
		if ( ! ( e.target as Element ).closest( '.imm-lv-all' ) ) track( 'term', '1', now );
		form.dispatchEvent( new Event( 'submit' ) );
	} );
	// Al deslizar los resultados se guarda el teclado, como en las apps.
	box.addEventListener( 'touchmove', () => input.blur(), { passive: true } );
	s.addEventListener( 'keydown', ( e ) => {
		const step = e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0;
		const stops = [ input, ...body.querySelectorAll<HTMLElement>( 'a' ) ].filter( ( x ) => x.offsetParent );
		const at = stops.indexOf( doc.activeElement as HTMLElement );
		if ( ! step || at < 0 ) return;
		e.preventDefault();
		stops[ Math.max( 0, at + step ) ]?.focus();
	} );
	explore();
	typed(); // Lo que se alcanzó a escribir mientras se descargaba el módulo.
}
