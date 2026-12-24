/**
 * Envío de eventos de analítica (módulo bajo demanda).
 * - Servidor: navigator.sendBeacon a /hit (sin cookies, sin datos personales).
 * - GA4: gtag('event', …) si existe; si no, dataLayer.push para Google Tag Manager.
 */
import type { Cfg } from './core';

const NAMES: Record<string, string> = { click: 'imm_menu_click', bbar: 'imm_bbar_click', open: 'imm_menu_open', search: 'imm_search', term: 'imm_search_term' };

/** El panel se abrió y todavía no se ha tocado ningún enlace. */
let fresh = false;

/** En «term», id es '1' si encontró algo o '0' si no, y label lo que se buscó. */
export function send( cfg: Cfg, e: string, id: string, label: string ): void {
	const a = cfg.a;
	if ( ! a ) return;
	// Un correo, un teléfono, un documento o un enlace no son una búsqueda: no salen del celular.
	if ( e === 'term' && ( ! a.t || /@|:\/\/|www\.|\d([\s().+-]*\d){6,}/i.test( label ) ) ) return;
	const beacon = ( data: object ) => {
		if ( ! a.s ) return;
		try {
			navigator.sendBeacon( a.u, JSON.stringify( { p: cfg.p, ...data } ) );
		} catch {}
	};
	beacon( e === 'term' ? { e, i: id, t: label.slice( 0, 80 ) } : { e, i: id } );
	if ( e === 'open' ) fresh = true;
	if ( e === 'click' && fresh && document.querySelector( '.imm-drawer[open],.imm-drawer:popover-open' ) ) {
		// Esta apertura sirvió: terminó en un toque.
		fresh = false;
		beacon( { e: 'tap', i: '' } );
	}
	if ( a.g ) {
		const w = window as unknown as { gtag?: ( ...args: unknown[] ) => void; dataLayer?: unknown[] };
		const params = e === 'term' ? { search_term: label, imm_found: id } : { imm_id: id, imm_label: label };
		if ( typeof w.gtag === 'function' ) w.gtag( 'event', NAMES[ e ], params );
		else ( w.dataLayer = w.dataLayer || [] ).push( { event: NAMES[ e ], ...params } );
	}
}

/** Página de resultados del sitio: solo si se llegó buscando aquí (no desde un enlace de otro sitio). */
export function page( cfg: Cfg, term: string, found: number ): void {
	const host = ( url: string ) => new URL( url || 'about:blank', location.href ).host;
	if ( cfg.a && Math.random() * 100 < cfg.a.r && [ cfg.a.u, document.referrer ].every( ( u ) => host( u ) === location.host ) ) send( cfg, 'term', found ? '1' : '0', term );
}
