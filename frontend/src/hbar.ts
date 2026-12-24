/**
 * Imagina Menu — desplegables de la barra horizontal de escritorio (módulo bajo demanda: lo pide
 * desktop.js, solo en pantallas anchas).
 *
 * El HTML de la barra son enlaces y, junto a los que tienen subcategorías, un botón que sin JS abre
 * el panel. Aquí ese botón pasa a mostrar un desplegable, también al pasar el mouse por el enlace. Las
 * subcategorías no viajan dos veces: se copian del panel, que ya está en la página.
 */
import css from '../css/hbar-drop.css';

type Group = { head: HTMLElement | null; links: HTMLElement[] };

/** Intención: al cruzar la barra no se abren todos, y al salir un instante no se cierra. */
const OPEN = 110;
const CLOSE = 240;

const doc = document;

const label = ( el: Element ): string => ( el.querySelector( '.imm-t,.imm-tile-l' ) || el ).firstChild?.textContent?.trim() || '';

/** Copia de un enlace del panel (dirección, rel, destino y el id de analítica), solo con su texto. */
function copy( a: Element, text = label( a ) ): HTMLElement {
	const n = a.cloneNode( false ) as HTMLElement;
	n.removeAttribute( 'class' );
	n.textContent = text;
	return n;
}

function bold( text: string ): HTMLElement {
	const n = doc.createElement( 'b' );
	n.textContent = text;
	return n;
}

/** Ítems de un submenú: los que ya están en la página y los que esperan en su <template>. */
function rows( sub: Element ): Element[] {
	const level = sub.querySelector( ':scope > .imm-level' ) || doc.getElementById( 'imm-l-' + sub.id ); // Ya abierto en el panel: se movió.
	const tpl = sub.querySelector<HTMLTemplateElement>( ':scope > template.imm-tpl' );
	return [ ...( tpl ? tpl.content.children : [] ), ...( level ? level.children : [] ) ];
}

const viewAll = ( list: Element[] ) => list.find( ( li ) => li.matches( '.imm-all' ) )?.querySelector( 'a' );

/** El enlace de un ítem; si abre un submenú, el de su página («Ver todo») con su nombre. */
function entry( li: Element ): HTMLElement | null {
	const sub = li.querySelector( ':scope > details' );
	const a = sub ? viewAll( rows( sub ) ) : li.querySelector( ':scope > a' );
	return a ? copy( a, sub ? label( sub.firstElementChild as Element ) : undefined ) : null;
}

/** Los grupos de una categoría, del panel deslizante, el acordeón o la rejilla. */
function fromLevels( sub: Element ): { all?: Element | null; groups: Group[] } {
	const list = rows( sub );
	const groups: Group[] = [];
	let loose: Group | null = null;
	for ( const li of list ) {
		const inner = li.querySelector( ':scope > details' );
		if ( li.matches( '.imm-head' ) ) {
			groups.push( ( loose = { head: bold( label( li ) ), links: [] } ) );
		} else if ( inner ) {
			const links = rows( inner ).filter( ( x ) => ! x.matches( '.imm-all' ) ).map( entry ).filter( ( x ): x is HTMLElement => !! x );
			groups.push( { head: entry( li ) || bold( label( inner.firstElementChild as Element ) ), links } );
		} else if ( ! li.matches( '.imm-all' ) ) {
			const a = entry( li );
			if ( a && ! loose ) groups.unshift( ( loose = { head: null, links: [] } ) );
			if ( a ) loose?.links.push( a );
		}
	}
	return { all: viewAll( list ), groups };
}

/** Los mismos, del panel de dos columnas o de pestañas. */
function fromPane( pane: Element ): { all?: Element | null; groups: Group[] } {
	const tpl = pane.querySelector<HTMLTemplateElement>( ':scope > template.imm-tpl' );
	const secs = [ ...( tpl ? tpl.content.children : [] ), ...pane.querySelectorAll( ':scope > .imm-tp-sec' ) ];
	return {
		all: pane.querySelector( ':scope > .imm-tp-all' ),
		groups: secs.map( ( s ) => {
			const h = s.querySelector( '.imm-tp-h' );
			const a = h?.querySelector( 'a' );
			return { head: a ? copy( a ) : h ? bold( label( h ) ) : null, links: [ ...s.querySelectorAll( 'a.imm-tile' ) ].map( ( x ) => copy( x ) ) };
		} ),
	};
}

export function start( drawer: HTMLElement ): void {
	const nav = doc.querySelector<HTMLElement>( 'nav.imm-hbar' );
	const list = nav?.querySelector( 'ul' );
	if ( ! nav || ! list || nav.dataset.ready ) return;
	nav.dataset.ready = '1';
	const style = doc.createElement( 'style' );
	style.textContent = css;
	nav.append( style );

	const panels = new Map<HTMLElement, HTMLElement>();
	let cur: HTMLElement | null = null;
	let hovered = false;
	let timer = 0;

	const build = ( btn: HTMLElement ): HTMLElement => {
		const id = btn.dataset.hb || '';
		const sub = drawer.querySelector( `[id="imm-s-${ CSS.escape( id ) }"]` );
		const pane = drawer.querySelector( `[id="imm-tp-${ CSS.escape( id ) }"]` )?.nextElementSibling;
		const { all, groups } = sub ? fromLevels( sub ) : pane ? fromPane( pane ) : { all: null, groups: [] };
		const p = doc.createElement( 'div' );
		p.className = 'imm-hd';
		p.id = 'imm-hd-' + id;
		p.hidden = true;
		if ( all ) {
			const v = copy( all );
			v.className = 'imm-hd-v';
			p.append( v );
		}
		for ( const g of groups ) {
			if ( ! g.head && ! g.links.length ) continue;
			const ul = doc.createElement( 'ul' );
			ul.setAttribute( 'role', 'list' );
			if ( g.links.length > 12 ) ul.className = 'imm-hd-m'; // Lista larga: en varias columnas.
			g.head?.classList.add( 'imm-hd-h' );
			for ( const x of g.head ? [ g.head, ...g.links ] : g.links ) {
				const li = doc.createElement( 'li' );
				li.append( x );
				ul.append( li );
			}
			p.append( ul );
		}
		p.style.setProperty( '--imm-n', String( p.querySelector( '.imm-hd-m' ) ? 4 : Math.min( 4, p.querySelectorAll( 'ul' ).length || 1 ) ) );
		nav.append( p );
		btn.setAttribute( 'aria-controls', p.id );
		panels.set( btn, p );
		return p;
	};

	const close = () => {
		clearTimeout( timer );
		if ( ! cur ) return;
		( panels.get( cur ) as HTMLElement ).hidden = true;
		cur.ariaExpanded = 'false';
		cur.parentElement?.removeAttribute( 'data-on' );
		cur = null;
	};

	const show = ( btn: HTMLElement, byHover: boolean ) => {
		clearTimeout( timer );
		hovered = byHover;
		if ( cur === btn ) return;
		close();
		const p = panels.get( btn ) || build( btn );
		if ( ! p.querySelector( 'a' ) ) return;
		cur = btn;
		btn.ariaExpanded = 'true';
		btn.parentElement?.setAttribute( 'data-on', '' );
		p.hidden = false;
		// Debajo de su categoría, sin salirse de la barra.
		const box = nav.getBoundingClientRect();
		const at = ( btn.parentElement as HTMLElement ).getBoundingClientRect();
		const left = getComputedStyle( nav ).direction === 'rtl' ? at.right - p.offsetWidth : at.left;
		p.style.left = Math.max( 8, Math.min( left - box.left, box.width - p.offsetWidth - 8 ) ) + 'px';
		p.style.maxHeight = Math.max( 220, innerHeight - box.bottom - 16 ) + 'px';
	};

	const first = () => ( cur && panels.get( cur ) )?.querySelector<HTMLElement>( 'a' )?.focus();

	for ( const btn of nav.querySelectorAll<HTMLElement>( '[data-hb]' ) ) {
		btn.removeAttribute( 'popovertarget' ); // Ya no abre el panel.
		btn.ariaExpanded = 'false';
	}

	const over = ( t: Element ) => {
		clearTimeout( timer );
		if ( t.closest( '.imm-hd' ) ) return;
		const btn = t.closest( 'li' )?.querySelector<HTMLElement>( '[data-hb]' );
		if ( btn !== cur ) timer = window.setTimeout( () => ( btn ? show( btn, true ) : close() ), OPEN );
	};
	nav.addEventListener( 'pointerover', ( e ) => e.pointerType === 'mouse' && over( e.target as Element ) );
	nav.addEventListener( 'pointerleave', ( e ) => {
		clearTimeout( timer );
		if ( e.pointerType === 'mouse' ) timer = window.setTimeout( close, CLOSE );
	} );

	nav.addEventListener( 'click', ( e ) => {
		const btn = ( e.target as Element ).closest<HTMLElement>( '[data-hb]' );
		if ( ! btn ) return;
		if ( cur === btn && ! hovered ) return close();
		show( btn, false );
		if ( ! e.detail ) first(); // Con el teclado: al primer enlace.
	} );
	doc.addEventListener( 'pointerdown', ( e ) => nav.contains( e.target as Node ) || close() );
	nav.addEventListener( 'focusout', ( e ) => e.relatedTarget && ! nav.contains( e.relatedTarget as Node ) && close() );

	doc.addEventListener( 'keydown', ( e ) => {
		const t = e.target as HTMLElement;
		const here = nav.contains( t );
		if ( e.key === 'Escape' && cur ) {
			const btn = cur;
			close();
			if ( here ) btn.focus();
			return;
		}
		if ( ! here ) return;
		const p = cur && panels.get( cur );
		if ( e.key === 'ArrowDown' && ! t.closest( '.imm-hd' ) ) {
			const btn = t.closest( 'li' )?.querySelector<HTMLElement>( '[data-hb]' );
			if ( ! btn ) return;
			e.preventDefault();
			show( btn, false );
			first();
		} else if ( e.key === 'Tab' && cur && p ) {
			// El desplegable está al final de la barra: el orden del teclado es el que se ve.
			const links = [ ...p.querySelectorAll<HTMLElement>( 'a' ) ];
			let to: HTMLElement | null | undefined;
			if ( t === cur && ! e.shiftKey ) to = links[ 0 ];
			else if ( t === links[ 0 ] && e.shiftKey ) to = cur;
			else if ( t === links[ links.length - 1 ] && ! e.shiftKey ) {
				const next = cur.parentElement?.nextElementSibling as HTMLElement | null;
				to = next && next.style.visibility !== 'hidden' ? next.querySelector<HTMLElement>( 'a,button' ) : null;
				close();
			}
			if ( to ) {
				e.preventDefault();
				to.focus();
			}
		}
	} );

	// Lo que no cabe en la fila tampoco se alcanza con el teclado («☰ Todo» lo tiene todo).
	const items = [ ...list.children ] as HTMLElement[];
	const fit = () => {
		list.scrollTop = 0;
		for ( const li of items ) li.style.visibility = li.offsetTop > items[ 0 ].offsetTop + 4 ? 'hidden' : '';
	};
	if ( items.length ) new ResizeObserver( fit ).observe( list );

	// El mouse ya estaba encima mientras se descargaba el módulo.
	const now = nav.querySelector( 'li:hover' );
	if ( now ) over( now );
}
