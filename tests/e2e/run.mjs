// Pruebas e2e móviles del frontend. Uso: IMM_URL=http://localhost:8890 npm run test:e2e
// Requiere un WordPress con el plugin activo y los datos de tests/e2e/seed-demo.php.
// Comprueba: apertura con y sin JS, drill-down, gestos de teclado, buscador, barra inferior,
// CLS = 0, nodos DOM añadidos, accesibilidad (axe-core) y errores de consola.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire( import.meta.url );
const { chromium, devices } = require( 'playwright' );
const BASE = ( process.env.IMM_URL || 'http://localhost:8890' ).replace( /\/$/, '' );
const axe = readFileSync( new URL( '../../node_modules/axe-core/axe.min.js', import.meta.url ), 'utf8' );

let failures = 0;
const check = ( ok, label, extra = '' ) => {
	console.log( `${ ok ? '✔' : '✘' } ${ label }${ extra ? ' — ' + extra : '' }` );
	if ( ! ok ) failures++;
};

const browser = await chromium.launch();

async function mobile( opts = {} ) {
	const ctx = await browser.newContext( { ...devices[ 'Pixel 7' ], deviceScaleFactor: 1, ...opts } );
	const page = await ctx.newPage();
	const errors = [];
	page.on( 'console', ( m ) => m.type() === 'error' && errors.push( m.text() ) );
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	return { ctx, page, errors };
}

const isOpen = ( page, id ) => page.evaluate( ( i ) => {
	const el = document.getElementById( i );
	return !! el && ( el.open || el.matches( ':popover-open' ) );
}, id );

// ── Con JavaScript ──────────────────────────────────────────────────────────────────────────────
{
	const { page, errors } = await mobile();
	await page.addInitScript( () => {
		window.__cls = 0;
		new PerformanceObserver( ( l ) => {
			for ( const e of l.getEntries() ) if ( ! e.hadRecentInput ) window.__cls += e.value;
		} ).observe( { type: 'layout-shift', buffered: true } );
	} );
	await page.goto( BASE + '/', { waitUntil: 'networkidle' } );

	const nodes = await page.evaluate( () => {
		const parts = [ '#imm-drawer', '#imm-search', '.imm-bbar', '.imm-fab', '.imm-sprite' ];
		return parts.reduce( ( n, s ) => n + [ ...document.querySelectorAll( s ) ].reduce( ( a, el ) => a + 1 + el.querySelectorAll( '*' ).length, 0 ), 0 );
	} );
	check( nodes <= 600, 'Nodos DOM añadidos por el menú', String( nodes ) );

	// El botón flotante solo de escritorio (desktop.floating) no se ve en el celular.
	if ( await page.$( '.imm-appbar' ) ) {
		// Barra superior: al inicio del <body>, fija arriba y con su alto ya reservado (sin saltos).
		const ab = await page.evaluate( () => {
			const a = document.querySelector( '.imm-appbar' );
			return { top: a.getBoundingClientRect().top, h: a.offsetHeight, pad: parseFloat( getComputedStyle( document.body ).paddingTop ), early: [ ...document.body.children ].indexOf( a ) < 3 };
		} );
		check( ab.top === 0 && ab.pad >= ab.h && ab.early, 'Barra superior al inicio, con su alto reservado', JSON.stringify( ab ) );
	}

	const opener = ( await page.$( '.imm-fab:not(.imm-only-desktop)' ) ) ? '.imm-fab:not(.imm-only-desktop)' : ( await page.$( '.imm-bbar [data-imm-open=""]' ) ) ? '.imm-bbar [data-imm-open=""]' : '.imm-appbar [data-imm-open]';
	await page.click( opener );
	await page.waitForTimeout( 450 );
	check( await page.evaluate( () => document.getElementById( 'imm-drawer' ).open ), 'El panel abre como diálogo modal' );
	if ( await page.$( '#imm-drawer .imm-banners img' ) ) {
		await page.waitForTimeout( 400 );
		check( await page.evaluate( () => { const i = document.querySelector( '#imm-drawer .imm-banners img' ); return i.complete && i.naturalWidth > 0; } ), 'Banners: la imagen se carga al abrir el panel' );
	}
	check( await page.evaluate( () => document.documentElement.classList.contains( 'imm-lock' ) ), 'Scroll del body bloqueado' );

	if ( await page.$( '#imm-drawer .imm-tp' ) ) {
		const tab = page.locator( '#imm-drawer label.imm-tp-tab' ).nth( 1 );
		await tab.click();
		await page.waitForTimeout( 300 );
		check( await tab.evaluate( ( el ) => el.classList.contains( 'imm-on' ) ), 'Dos columnas: pestaña activa' );
		const visible = await page.evaluate( () => [ ...document.querySelectorAll( '.imm-tp-pane' ) ].filter( ( e ) => getComputedStyle( e ).display !== 'none' ).length );
		check( visible === 1, 'Dos columnas: un solo panel visible' );
		const pending = await page.evaluate( () => document.querySelector( '.imm-tp-r:checked + .imm-tp-pane' ).querySelectorAll( 'img[data-src]' ).length );
		check( pending === 0, 'Dos columnas: imágenes cargadas al seleccionar' );
	} else {
		// El primer ítem con página propia (los que solo agrupan no llevan «Ver todo»).
		const firstParent = page.locator( '#imm-drawer .imm-root > .imm-has > details:has(> .imm-level > .imm-all) > summary' ).first();
		const parentLabel = ( await firstParent.innerText() ).trim();
		await firstParent.click();
		await page.waitForTimeout( 450 );
		const depth = await page.evaluate( () => document.getElementById( 'imm-drawer' ).dataset.depth );
		check( depth === '1', 'Drill-down al submenú', 'profundidad ' + depth );
		// Con el dedo o el ratón el foco va a la lista: ningún ítem aparece marcado (el tema puede pintar a:focus).
		check( await page.evaluate( () => document.activeElement?.matches( '#imm-drawer .imm-vp > .imm-level' ) ?? false ), 'Al entrar con el dedo ningún ítem queda enfocado' );
		const title = await page.locator( '.imm-level-t' ).innerText();
		check( title.trim() === parentLabel, 'Título del nivel', title );
		check( await page.locator( '.imm-vp > .imm-level[data-pos="cur"] > .imm-all' ).count() === 1, 'Enlace «Ver todo» en el submenú' );

		await page.keyboard.press( 'ArrowLeft' );
		await page.waitForTimeout( 400 );
		check( ( await page.evaluate( () => document.getElementById( 'imm-drawer' ).dataset.depth ) ) === '0', 'Flecha izquierda vuelve un nivel' );
	}

	await page.addScriptTag( { content: axe } );
	const a11y = await page.evaluate( async () => {
		const r = await window.axe.run( '#imm-drawer', { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag22aa' ] } );
		return r.violations.map( ( v ) => `${ v.id } (${ v.nodes.length })` );
	} );
	check( a11y.length === 0, 'Accesibilidad del panel (axe)', a11y.join( ', ' ) );

	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 400 );
	check( ! ( await isOpen( page, 'imm-drawer' ) ), 'Esc cierra el panel' );
	check( ! ( await page.evaluate( () => document.documentElement.classList.contains( 'imm-lock' ) ) ), 'Scroll del body liberado' );

	if ( await page.$( '[data-imm-search]' ) ) {
		await page.click( ( await page.$( '.imm-bbar [data-imm-search]' ) ) ? '.imm-bbar [data-imm-search]' : '[data-imm-search]' );
		await page.waitForTimeout( 300 );
		check( await isOpen( page, 'imm-search' ), 'El buscador abre' );
		// Con Imagina Search activo el campo es el de su widget.
		check( [ 'imm-s-input', 'wss-search-input' ].includes( await page.evaluate( () => document.activeElement?.className ) ), 'El campo de búsqueda recibe el foco' );
		if ( await page.$( '#imm-search .wss-search-wrapper' ) ) {
			// Imagina Search: resultados dentro del diálogo, debajo de la cabecera del menú.
			await page.keyboard.type( process.env.IMM_SEARCH || 'pro', { delay: 50 } );
			await page.waitForTimeout( 1500 );
			const r = await page.evaluate( () => {
				const d = document.querySelector( '#imm-search .wss-results-dropdown' );
				const head = document.querySelector( '#imm-search .imm-s-form' ).getBoundingClientRect();
				return { visible: !! d?.classList.contains( 'wss-visible' ), below: ( d?.getBoundingClientRect().top || 0 ) >= head.bottom - 1, back: getComputedStyle( document.querySelector( '#imm-search .wss-mobile-back-btn' ) ).display };
			} );
			check( r.visible && r.below, 'Imagina Search: resultados bajo la cabecera del menú', JSON.stringify( r ) );
			check( r.back === 'none', 'Imagina Search: una sola flecha de regreso (la del menú)' );
			await page.click( '#imm-search .imm-s-back' );
			await page.waitForTimeout( 400 );
			check( ! ( await page.evaluate( () => document.body.classList.contains( 'wss-body-locked' ) ) ), 'Imagina Search: al cerrar se libera el scroll' );
		} else {
			if ( await page.$( '#imm-search[data-live]' ) ) {
				// Resultados mientras se escribe: los del menú al instante; los del servidor, después.
				const asked = [];
				page.on( 'request', ( r ) => r.url().includes( 'imm=1' ) && asked.push( decodeURIComponent( r.url() ) ) );
				const term = process.env.IMM_SEARCH || 'celulares';
				const reply = page.waitForResponse( ( r ) => r.url().includes( 'imm=1' ), { timeout: 8000 } ).catch( () => null );
				await page.keyboard.type( term, { delay: 40 } );
				check( ( await page.locator( '#imm-search .imm-lv section' ).first().isVisible() ), 'Buscador: algo que mostrar sin esperar la red' );
				const r = await reply;
				await page.waitForTimeout( 200 );
				check( !! r && r.ok() && asked.length === 1, 'Buscador: una sola petición al dejar de escribir', `${ r?.status() } × ${ asked.length }` );
				const live = await page.evaluate( ( q ) => {
					const s = document.getElementById( 'imm-search' );
					const all = s.querySelector( '.imm-lv-all' );
					return { status: s.querySelector( '[role="status"]' )?.textContent, wait: !! s.querySelector( '.imm-lv-wait' ), all: all && new URL( all.href ).searchParams.get( 's' ) === q, bad: [ ...s.querySelectorAll( '.imm-lv a' ) ].filter( ( a ) => ! /^https?:/.test( a.href ) || ! a.textContent.trim() ).length, wide: s.scrollWidth > s.clientWidth };
				}, term );
				check( !! live.status && live.all && ! live.wait && ! live.bad && ! live.wide, 'Buscador: resultados, anuncio y enlace a todos', JSON.stringify( live ) );
				await page.addScriptTag( { content: axe } );
				const v = await page.evaluate( () => window.axe.run( '#imm-search', { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag22aa' ] } ).then( ( x ) => x.violations.map( ( y ) => y.id + ': ' + y.nodes[ 0 ].target ) ) );
				check( v.length === 0, 'Buscador: accesibilidad (axe-core)', v.join( ' | ' ) );
				await page.keyboard.press( 'ArrowDown' );
				check( await page.evaluate( () => !! document.activeElement?.closest( '.imm-lv' ) ), 'Buscador: con la flecha se pasa a los resultados' );
			}
			await page.keyboard.press( 'Escape' );
			await page.waitForTimeout( 400 );
			check( ! ( await isOpen( page, 'imm-search' ) ), 'Esc cierra el buscador' );
		}
	}

	if ( await page.$( '.imm-bbar' ) ) {
		const pad = await page.evaluate( () => parseFloat( getComputedStyle( document.body ).paddingBottom ) );
		check( pad >= 50, 'Espacio reservado para la barra inferior', pad + 'px' );
		check( ( await page.locator( '.imm-bbar [aria-current="page"]' ).count() ) === 1, 'Ítem activo marcado en la barra (servidor)' );
	}

	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	const cls = await page.evaluate( () => window.__cls );
	check( cls === 0, 'CLS aportado', String( cls ) );
	check( errors.length === 0, 'Sin errores de consola', errors.join( ' | ' ) );
}

// ── Contador del carrito (cookie imm_cc, sin peticiones) ────────────────────────────────────────
{
	const { ctx, page } = await mobile();
	const host = new URL( BASE ).hostname;
	await ctx.addCookies( [ { name: 'imm_cc', value: '3', domain: host, path: '/' }, { name: 'imm_wl', value: '2', domain: host, path: '/' } ] );
	const requests = [];
	page.on( 'request', ( r ) => r.url().includes( '/wp-json/' ) || r.url().includes( 'wc-ajax' ) ? requests.push( r.url() ) : null );
	await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
	if ( await page.$( '[data-imm-count="cart"]' ) ) {
		const badge = await page.locator( '[data-imm-count="cart"]' ).first().evaluate( ( el ) => [ el.textContent, el.hidden ] );
		check( badge[ 0 ] === '3' && ! badge[ 1 ], 'Insignia del carrito desde la cookie', badge.join( ' ' ) );
		// Las que hace la página por su cuenta (p. ej. el mini carrito de bloques del tema) no cuentan:
		// se miden con el JS del menú bloqueado y se descuentan.
		const base = await mobile();
		await base.ctx.addCookies( [ { name: 'imm_cc', value: '3', domain: host, path: '/' } ] );
		await base.page.route( /imagina-menu\/assets\/dist\/.*\.js/, ( r ) => r.abort() );
		const theirs = new Set();
		base.page.on( 'request', ( r ) => r.url().includes( '/wp-json/' ) || r.url().includes( 'wc-ajax' ) ? theirs.add( r.url() ) : null );
		await base.page.goto( BASE + '/', { waitUntil: 'networkidle' } );
		await base.ctx.close();
		const ours = requests.filter( ( u ) => ! theirs.has( u ) );
		check( ours.length === 0, 'Sin peticiones AJAX/REST para el carrito (del menú)', ours.join( ' ' ) );
		if ( await page.$( '[data-imm-count="wishlist"]' ) ) {
			const wl = await page.locator( '[data-imm-count="wishlist"]' ).first().evaluate( ( el ) => [ el.textContent, el.hidden ] );
			check( wl[ 0 ] === '2' && ! wl[ 1 ], 'Insignia de favoritos desde la cookie', wl.join( ' ' ) );
		}
	}
}

// ── Escritorio (si el perfil lo usa) ────────────────────────────────────────────────────────────
{
	const ctx = await browser.newContext( { viewport: { width: 1366, height: 820 } } );
	const page = await ctx.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
	const casc = await page.$( '#imm-drawer.imm-casc' );
	const fab = await page.$( 'button.imm-fab' );
	if ( casc && fab && ( await fab.isVisible() ) ) {
		await fab.click();
		await page.waitForTimeout( 500 );
		const summaries = page.locator( '#imm-drawer .imm-root > li > details > summary' );
		await summaries.first().hover();
		await page.waitForTimeout( 400 );
		const st = await page.evaluate( () => {
			const d = document.querySelector( '#imm-drawer' );
			const cur = d.querySelector( '.imm-vp > .imm-level[data-pos="cur"]:not(.imm-root)' );
			const r = cur?.getBoundingClientRect();
			const panel = d.getBoundingClientRect();
			return { open: !! cur, right: !! r && r.left >= panel.right - 1, rootActive: ! d.querySelector( '.imm-root' ).inert, groups: cur ? cur.querySelectorAll( ':scope > li > details[open]' ).length : 0 };
		} );
		check( st.open && st.right, 'Escritorio: la columna de subcategorías se abre a la derecha', JSON.stringify( st ) );
		check( st.rootActive, 'Escritorio: la lista principal sigue activa' );
		await summaries.nth( 1 ).hover();
		await page.waitForTimeout( 400 );
		check( ( await page.evaluate( () => document.querySelector( '#imm-drawer .imm-sub[data-on]' )?.closest( 'li' ) === document.querySelectorAll( '#imm-drawer .imm-root > li.imm-has' )[ 1 ] ) ), 'Escritorio: pasar el mouse cambia de categoría' );
		await page.keyboard.press( 'Escape' );
		check( errors.length === 0, 'Escritorio: sin errores de consola', errors.join( ' | ' ) );
	} else {
		console.log( '· Escritorio en cascada no activo en este perfil; se omite' );
	}
	await ctx.close();
}

// ── Ficha de producto (si el perfil usa el módulo) ──────────────────────────────────────────────
{
	const { page } = await mobile();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	// Una ficha cualquiera: el primer producto de la tienda.
	await page.goto( BASE + '/?post_type=product' );
	const href = await page.evaluate( () => [ ...document.querySelectorAll( 'a[href]' ) ].map( ( a ) => a.href ).find( ( h ) => /\/(product|producto)\/[^/]+\/?$/.test( h ) ) || '' );
	if ( href ) await page.goto( href );
	if ( href && await page.$( '.imm-buy, [data-imm-ph]' ) ) {
		await page.touchscreen.tap( 200, 600 ); // el JS se carga con el primer gesto
		await page.waitForTimeout( 900 );
		const vis = () => page.evaluate( () => {
			const v = ( s ) => { const e = document.querySelector( s ); return !! e && e.getBoundingClientRect().top < innerHeight - 10; };
			return { buy: v( '.imm-buy' ), bbar: v( '.imm-bbar' ), solid: !! document.querySelector( '.imm-ph.imm-solid' ) };
		} );
		const mode = await page.evaluate( () => document.querySelector( '.imm-buy' )?.dataset.mode || '' );
		const links = await page.evaluate( () => ( { add: document.querySelector( '[data-imm-add]' )?.getAttribute( 'href' ) || '', oos: !! document.querySelector( '.imm-buy.imm-oos' ) } ) );
		check( links.oos || /add-to-cart=|#product-|^http/.test( links.add ), 'Ficha: el botón de compra es un enlace real (sin JS)', links.add );
		for ( let i = 0; i < 10; i++ ) {
			await page.mouse.wheel( 0, 150 );
			await page.waitForTimeout( 80 );
		}
		await page.waitForTimeout( 700 );
		const down = await vis();
		if ( mode && mode !== 'none' ) check( down.buy, 'Ficha: al bajar se ve la barra de compra', JSON.stringify( down ) );
		const over = await page.evaluate( () => {
			const [ f, b ] = [ '.imm-fab', '.imm-buy' ].map( ( s ) => [ ...document.querySelectorAll( s ) ].find( ( e ) => e.checkVisibility( { visibilityProperty: true } ) )?.getBoundingClientRect() );
			return !! f && !! b && f.bottom > b.top && f.top < b.bottom;
		} );
		check( ! over, 'Ficha: el botón flotante no tapa la barra de compra' );
		if ( mode === 'scroll' && await page.$( '.imm-bbar' ) ) {
			check( ! down.bbar, 'Ficha: la barra de compra reemplaza a la inferior al bajar' );
			for ( let i = 0; i < 3; i++ ) {
				await page.mouse.wheel( 0, -150 );
				await page.waitForTimeout( 80 );
			}
			await page.waitForTimeout( 700 );
			const up = await vis();
			check( up.bbar && ! up.buy, 'Ficha: al subir vuelve la barra inferior', JSON.stringify( up ) );
		}
		if ( await page.$( '[data-imm-ph]' ) ) check( down.solid, 'Ficha: la cabecera sobre las fotos se vuelve sólida al bajar' );
		check( errors.length === 0, 'Ficha: sin errores de JS', errors.join( ' | ' ) );
	} else {
		console.log( '· Ficha de producto: módulo no activo en este perfil; se omite' );
	}
}

// ── Listado de categoría (si el perfil usa el módulo) ──────────────────────────────────────────
{
	const { page } = await mobile();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	// La primera categoría con subcategorías que enlace el panel (o la tienda).
	await page.goto( BASE + '/?post_type=product' );
	if ( await page.$( '[data-imm-listing]' ) ) {
		const subs = await page.$$eval( '.imm-sub-i:not(.imm-sub-all)', ( a ) => a.map( ( x ) => x.getAttribute( 'href' ) || '' ) );
		if ( subs.length ) await page.goto( subs[ 0 ] );
		const sort = await page.$$eval( '.imm-sort a', ( a ) => a.map( ( x ) => x.getAttribute( 'href' ) || '' ) );
		check( ! ( await page.$( '.imm-sort' ) ) || ( sort.length > 1 && sort.every( ( h ) => /^https?:/.test( h ) ) ), 'Listado: «Ordenar» son enlaces reales', String( sort.length ) );
		check( await page.$$eval( '.imm-sub-i', ( a ) => a.every( ( x ) => /^https?:/.test( x.getAttribute( 'href' ) || '' ) ) ), 'Listado: las subcategorías son enlaces reales' );
		const shift = await page.evaluate( () => new Promise( ( done ) => {
			let cls = 0;
			new PerformanceObserver( ( l ) => l.getEntries().forEach( ( e ) => ( cls += e.hadRecentInput ? 0 : e.value ) ) ).observe( { type: 'layout-shift', buffered: true } );
			setTimeout( () => done( cls ), 500 );
		} ) );
		check( shift < 0.01, 'Listado: sin saltos de diseño (CLS)', String( shift ) );
		if ( await page.$( '[popovertarget="imm-sort"]' ) ) {
			await page.tap( '[popovertarget="imm-sort"]' );
			await page.waitForTimeout( 500 );
			check( await page.evaluate( () => document.getElementById( 'imm-sort' )?.matches( ':popover-open' ) ), 'Listado: «Ordenar» abre su panel' );
			await page.keyboard.press( 'Escape' );
		}
		await page.touchscreen.tap( 200, 700 ); // el JS se carga con el primer gesto
		await page.waitForTimeout( 900 );
		if ( await page.$( '[data-imm-listing][data-sticky]' ) ) {
			for ( let i = 0; i < 8; i++ ) {
				await page.mouse.wheel( 0, 150 );
				await page.waitForTimeout( 80 );
			}
			await page.waitForTimeout( 600 );
			const bar = await page.evaluate( () => {
				const b = document.querySelector( '[data-imm-lbar]' );
				const r = b?.getBoundingClientRect();
				return { stuck: !! b?.classList.contains( 'imm-stuck' ), top: r ? Math.round( r.top ) : -1 };
			} );
			check( ! ( await page.$( '[data-imm-lbar]' ) ) || ( bar.stuck && bar.top >= 0 && bar.top < 140 ), 'Listado: la barra queda fija arriba al bajar', JSON.stringify( bar ) );
		}
		const filter = await page.$( '[data-imm-filter]:not([hidden])' );
		if ( filter ) {
			await page.evaluate( () => scrollTo( 0, 0 ) );
			await filter.tap();
			await page.waitForTimeout( 600 );
			check( await page.evaluate( () => document.querySelectorAll( '#imm-filters .imm-fsheet-b > *' ).length > 0 ), 'Listado: «Filtrar» lleva los filtros de la tienda a su panel' );
			await page.keyboard.press( 'Escape' );
			await page.waitForTimeout( 400 );
			check( await page.evaluate( () => ! document.querySelector( '#imm-filters .imm-fsheet-b > *' ) ), 'Listado: al cerrar, los filtros vuelven a su sitio' );
		}
		check( errors.length === 0, 'Listado: sin errores de JS', errors.join( ' | ' ) );
	} else {
		console.log( '· Listado de categoría: módulo no activo en este perfil; se omite' );
	}
}

// ── Vender más: hoja de talla y color, accesos rápidos, columnas, código y franja (0.11) ────────
{
	const { page, errors } = await mobile();
	const visit = async ( slug ) => {
		await page.goto( BASE + '/?product=' + slug, { waitUntil: 'networkidle' } );
		if ( ! await page.$( '.imm-buy[data-sheet]' ) ) return false;
		await page.evaluate( () => window.scrollTo( 0, 900 ) );
		await page.waitForTimeout( 700 );
		return true;
	};
	const sheet = page.locator( 'dialog.imm-opt' );
	const says = () => sheet.locator( '.imm-opt-s' ).innerText();
	const pick = ( name ) => sheet.getByRole( 'button', { name, exact: true } ).tap();
	if ( await visit( 'vestido-aurora' ) ) {
		await page.locator( '.imm-buy [data-imm-add]' ).tap();
		await sheet.waitFor();
		check( await sheet.locator( 'select:visible' ).count() === 0, 'Hoja: tallas y colores como botones' );
		await sheet.locator( '.imm-opt-ok' ).tap();
		check( /Talla/.test( await says() ), 'Hoja: dice qué falta elegir', await says() );
		await pick( 'S' );
		await pick( 'Azul' );
		await page.waitForTimeout( 500 );
		await sheet.locator( '.imm-opt-ok' ).tap();
		check( /agotado|existencias|stock/i.test( await says() ), 'Hoja: avisa que esa combinación está agotada', await says() );
		await pick( 'M' );
		await page.waitForTimeout( 500 );
		check( /63[.,]000/.test( await sheet.locator( '.imm-opt-p' ).innerText() ), 'Hoja: muestra el precio de la combinación' );
		await page.evaluate( axe );
		const bad = await page.evaluate( async () => ( await window.axe.run( 'dialog.imm-opt', { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] } ) ).violations.map( ( v ) => v.id ) );
		check( ! bad.length, 'Hoja: accesibilidad (axe)', bad.join() );
		await sheet.locator( '.imm-opt-ok' ).tap();
		await page.waitForTimeout( 2500 );
		const cart = await page.evaluate( async () => ( await ( await fetch( '/?rest_route=/wc/store/v1/cart' ) ).json() ).items.map( ( i ) => i.name + i.variation.map( ( v ) => ' ' + v.value ).join( '' ) ).join() );
		check( /Aurora.*M.*Azul/.test( cart ), 'Hoja: agrega la combinación elegida', cart );
		await visit( 'conjunto-marea' );
		check( await page.locator( '.imm-buy.imm-oos' ).count() === 0, 'Un producto agrupado no sale como agotado' );
		await visit( 'vestido-brisa' );
		if ( await page.$( '.imm-buy-q' ) ) check( /2/.test( await page.locator( '.imm-buy-q' ).innerText() ), '«Quedan 2»' );
	} else {
		console.log( '· Hoja de opciones: sin el producto de ejemplo o módulo no activo; se omite' );
	}
	await page.goto( BASE + '/?product_cat=vestidos' );
	if ( await page.$( '.imm-q' ) ) {
		const names = () => page.evaluate( () => [ ...document.querySelectorAll( 'ul.products > li, .wc-block-product-template > li' ) ].map( ( e ) => e.textContent ).join() );
		const link = ( text ) => page.locator( '.imm-q a', { hasText: text } );
		await Promise.all( [ page.waitForURL( /imm_sale/ ), link( 'En oferta' ).tap() ] );
		let list = await names();
		check( /Aurora/.test( list ) && /Brisa/.test( list ) && ! /Ceniza/.test( list ), 'Accesos rápidos: «En oferta», también con una variación rebajada' );
		await Promise.all( [ page.waitForURL( /imm_stock/ ), link( 'Disponibles' ).tap() ] );
		check( await page.locator( '.imm-q a[aria-current]' ).count() === 2, 'Accesos rápidos: se combinan' );
		await Promise.all( [ page.waitForURL( ( u ) => ! /imm_/.test( u.search ) ), link( 'Quitar todo' ).tap() ] );
		list = await names();
		check( /Ceniza/.test( list ), 'Accesos rápidos: «Quitar todo» vuelve a la lista completa' );
		if ( await page.$( '[data-imm-cols]' ) ) {
			const cols = () => page.evaluate( () => {
				const [ a, b ] = [ ...document.querySelectorAll( 'ul.products > li, .wc-block-product-template > li' ) ].map( ( e ) => Math.round( e.getBoundingClientRect().top ) );
				return a === b ? 2 : 1;
			} );
			const before = await cols();
			await page.locator( '[data-imm-cols]' ).tap();
			await page.waitForTimeout( 300 );
			const after = await cols();
			await page.reload();
			check( before !== after && after === await cols(), 'Una o dos columnas: cambia y se recuerda', `${ before } → ${ after }` );
		}
	}
	const demo = ( await page.request.get( BASE + '/product/vestido-aurora/' ) ).ok();
	await page.goto( BASE + '/?s=VES-100-L&post_type=product' );
	if ( demo && ( await page.$( '.imm-buy, .imm-bbar' ) ) ) {
		check( /Vestido Aurora/.test( await page.content() ), 'Buscar por código encuentra el producto de esa variación' );
	}
	await page.goto( BASE + '/' );
	if ( await page.$( '.imm-ann' ) ) {
		const close = page.locator( '.imm-ann-x' );
		if ( await close.count() ) {
			await close.tap();
			await page.reload();
			check( ! await page.locator( '.imm-ann' ).isVisible(), 'Franja de anuncio: cerrada, no vuelve a salir' );
		}
	}
	check( errors.length === 0, 'Vender más: sin errores de JS', errors.join( ' | ' ) );
}

// ── Página de categorías (si existe y el perfil la usa) ────────────────────────────────────────
{
	const { page } = await mobile( { javaScriptEnabled: false } );
	await page.goto( BASE + '/categorias/' ).catch( () => {} );
	if ( await page.$( '[data-imm-catalog]' ) ) {
		const bad = await page.$$eval( '.imm-cat a[href]', ( a ) => a.filter( ( x ) => ! /^https?:/.test( x.getAttribute( 'href' ) || '' ) ).length );
		check( bad === 0, 'Página de categorías: enlaces reales' );
		const labels = await page.$$( '.imm-cat label[for]' );
		if ( labels.length > 1 ) {
			await labels[ 1 ].tap();
			const shown = await page.$$eval( '.imm-cat-p', ( p ) => p.filter( ( x ) => getComputedStyle( x ).display !== 'none' ).length );
			const which = await page.$eval( '.imm-cat-r:checked', ( r ) => r.id );
			check( shown === 1 && which === ( await labels[ 1 ].getAttribute( 'for' ) ), 'Página de categorías: cambia de categoría sin JS', `${ shown } ${ which }` );
		}
		const field = page.locator( '[data-imm-catalog] [popovertarget="imm-search"]' );
		if ( await field.count() ) {
			await field.tap();
			check( await isOpen( page, 'imm-search' ), 'Página de categorías: su campo abre el buscador (sin JS)' );
		}
	} else {
		console.log( '· Página de categorías: no existe /categorias/ o el perfil no la usa; se omite' );
	}
}

// ── Más flexible: abrir una categoría, mini-carrito y barra horizontal (0.13) ──────────────────
{
	const { page, errors } = await mobile();
	page.setDefaultTimeout( 8000 );
	const asked = [];
	page.on( 'request', ( r ) => asked.push( r.url() ) );
	await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
	const jump = page.locator( '.imm-bbar [data-imm-open]:not([data-imm-open=""])' ).first();
	if ( await jump.count() ) {
		await jump.tap();
		await page.waitForTimeout( 500 );
		check( await page.evaluate( () => ( document.querySelector( '#imm-drawer' ).open && Number( document.querySelector( '#imm-drawer' ).dataset.depth ) > 0 ) || !! document.querySelector( '#imm-drawer .imm-tp' ) ), 'Barra inferior: abre el panel en su categoría' );
		await page.evaluate( () => window.immMenu.close() );
		await page.waitForTimeout( 400 );
	} else {
		console.log( '· Ningún acceso de la barra abre una categoría; se omite' );
	}
	const cart = page.locator( '.imm-bbar [data-imm-do="cart"]' );
	if ( await cart.count() ) {
		asked.length = 0; // El mini-carrito del tema pudo preguntar al cargar la página.
		await cart.tap();
		await page.waitForSelector( 'dialog.imm-mc[open]' );
		await page.waitForTimeout( 300 );
		check( ! asked.some( ( u ) => u.includes( 'wc/store' ) ), 'Mini-carrito vacío: no pregunta al sitio' );
		await page.keyboard.press( 'Escape' );
		const simple = await page.evaluate( async ( base ) => {
			const list = await ( await fetch( base + '/wp-json/wc/store/v1/products?per_page=50' ) ).json();
			return list.find( ( x ) => x.type === 'simple' && x.is_in_stock && x.is_purchasable && ! x.low_stock_remaining )?.id;
		}, BASE );
		await page.goto( `${ BASE }/?add-to-cart=${ simple }` );
		await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
		await cart.tap();
		await page.waitForSelector( 'dialog.imm-mc li' );
		const saved = page.waitForResponse( ( r ) => r.url().includes( 'update-item' ) );
		await page.locator( '.imm-mc li' ).first().getByRole( 'button', { name: /^Más/ } ).tap();
		await saved;
		check( ( await page.locator( '.imm-mc-q span' ).first().textContent() ) === '2', 'Mini-carrito: cambia la cantidad' );
		const removed = page.waitForResponse( ( r ) => r.url().includes( 'remove-item' ) );
		await page.locator( '.imm-mc li' ).first().getByRole( 'button', { name: /^Quitar/ } ).tap();
		await removed;
		await page.waitForFunction( () => ! document.querySelector( '.imm-mc li' ) );
		check( true, 'Mini-carrito: quita el producto' );
	} else {
		console.log( '· Mini-carrito no activo en este perfil; se omite' );
	}
	check( errors.length === 0, 'Categoría y mini-carrito: sin errores de consola', errors.join( ' | ' ) );
	check( ! ( await page.locator( 'nav.imm-hbar' ).isVisible() ), 'Celular: sin la barra horizontal de escritorio' );

	const wide = await ( await browser.newContext( { viewport: { width: 1280, height: 800 } } ) ).newPage();
	wide.setDefaultTimeout( 8000 );
	await wide.goto( BASE + '/', { waitUntil: 'networkidle' } );
	const item = wide.locator( 'nav.imm-hbar li:has([data-hb])' ).first();
	if ( await item.count() ) {
		await item.locator( 'a, button' ).first().hover();
		const drop = wide.locator( 'nav.imm-hbar .imm-hd:not([hidden])' );
		await drop.waitFor();
		const hrefs = await drop.locator( 'a' ).evaluateAll( ( a ) => a.map( ( x ) => x.href ) );
		check( hrefs.length > 1 && hrefs.every( ( h ) => h.startsWith( 'http' ) ), 'Barra horizontal: el desplegable tiene enlaces reales', String( hrefs.length ) );
		await item.locator( '[data-hb]' ).focus();
		await wide.keyboard.press( 'Escape' );
		check( await drop.count() === 0, 'Barra horizontal: Escape lo cierra' );
		await wide.keyboard.press( 'Enter' );
		check( await wide.evaluate( () => !! document.activeElement.closest( '.imm-hd' ) ), 'Barra horizontal: se abre con el teclado' );
		await wide.waitForTimeout( 300 );
		await wide.evaluate( axe );
		const bad = await wide.evaluate( async () => ( await window.axe.run( 'nav.imm-hbar', { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] } ) ).violations.map( ( v ) => v.id ) );
		check( ! bad.length, 'Barra horizontal: accesible (axe)', bad.join() );
	} else {
		console.log( '· Barra horizontal no activa en este perfil; se omite' );
	}
}

// ── Sin JavaScript ──────────────────────────────────────────────────────────────────────────────
{
	const { page } = await mobile( { javaScriptEnabled: false } );
	await page.goto( BASE + '/' );
	const opener = ( await page.$( '.imm-fab:not(.imm-only-desktop)' ) ) ? '.imm-fab:not(.imm-only-desktop)' : '.imm-bbar [data-imm-open=""]';
	if ( await page.$( opener ) ) {
		await page.click( opener );
		// Espera a que termine la entrada escalonada (si el estilo la usa): con JS desactivado,
		// Playwright no logra comprobar la estabilidad de un elemento que se está animando.
		await page.waitForTimeout( 1200 );
		check( await isOpen( page, 'imm-drawer' ), 'Sin JS: el panel abre (Popover API)' );
		const dead = await page.locator( '.imm-bbar button[data-imm-open]:not([popovertarget])' ).count();
		check( ! dead, 'Sin JS: todos los botones de la barra inferior abren algo' );
		if ( await page.$( '#imm-drawer .imm-tp' ) ) {
			await page.locator( '#imm-drawer label.imm-tp-tab' ).nth( 1 ).click();
			const visible = await page.evaluate( () => [ ...document.querySelectorAll( '.imm-tp-pane' ) ].filter( ( e ) => getComputedStyle( e ).display !== 'none' ).length );
			check( visible === 1, 'Sin JS: dos columnas funciona (radios + CSS)' );
		} else {
			const summary = page.locator( '#imm-drawer .imm-root > .imm-has > details > summary' ).first();
			await summary.click();
			check( await page.evaluate( () => document.querySelector( '#imm-drawer .imm-root > .imm-has > details' ).open ), 'Sin JS: los submenús funcionan como acordeón' );
		}
		const links = await page.locator( '#imm-drawer a[href]' ).count();
		check( links > 5, 'Enlaces reales en el HTML', String( links ) );
	} else {
		console.log( '· Sin JS: el disparador depende del tema; se omite' );
	}
}

// ── Sitio de empresa sin tienda (tests/ci/company.php): barra de acción, secciones, directorio y sedes ──
if ( ( await fetch( BASE + '/servicio/consultoria/' ) ).status === 200 ) {
	const { ctx, page, errors } = await mobile();
	await page.addInitScript( () => {
		window.__cls = 0;
		new PerformanceObserver( ( l ) => {
			for ( const e of l.getEntries() ) if ( ! e.hadRecentInput ) window.__cls += e.value;
		} ).observe( { type: 'layout-shift', buffered: true } );
	} );
	const hrefs = ( selector ) => page.$$eval( selector, ( list ) => list.map( ( a ) => decodeURIComponent( a.href ) ) );
	const marked = ( selector ) => page.$$eval( selector, ( list ) => list.map( ( a ) => a.innerText.trim() + '=' + a.getAttribute( 'aria-current' ) ).join() );

	await page.goto( BASE + '/servicio/consultoria/', { waitUntil: 'load' } );
	const bar = page.locator( '.imm-buy' );
	await page.mouse.wheel( 0, 900 );
	await bar.waitFor( { state: 'visible' } );
	await page.waitForTimeout( 500 );
	const box = await bar.boundingBox();
	check( !! box && Math.abs( box.y + box.height - page.viewportSize().height ) < 2 && /Consultoría/.test( await bar.innerText() ), 'Barra de acción: abajo y con el nombre del servicio' );
	const links = await hrefs( '.imm-buy a' );
	check( links.some( ( h ) => h.endsWith( '/contacto/?asunto=Consultoría' ) ) && links.some( ( h ) => /wa\.me\/573001112233\?text=.*Consultoría/.test( h ) ), 'Barra de acción: los enlaces llevan el nombre', links.join( ' ' ) );
	check( await page.locator( '.imm-ph [data-imm-back]' ).isVisible(), 'Barra de acción: cabecera con volver' );
	const inside = ( await page.$$eval( '.imm-secs a', ( l ) => l.map( ( a ) => a.innerText.trim() ) ) ).join();
	check( /Estrategia.*Finanzas.*Procesos/.test( inside ), 'Secciones: dentro de un servicio, lo que tiene dentro', inside );
	await page.evaluate( axe );
	const bad = await page.evaluate( async () => ( await window.axe.run( { include: [ [ '.imm-buy' ], [ '.imm-ph' ], [ '.imm-secs' ] ] }, { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] } ) ).violations.map( ( v ) => v.id + ': ' + v.nodes[ 0 ].target ) );
	check( ! bad.length, 'Barra de acción y secciones: accesibilidad (axe)', bad.join( ' | ' ) );
	check( await page.evaluate( () => window.__cls < 0.005 ), 'Barra de acción y secciones: sin saltos (CLS)', String( await page.evaluate( () => window.__cls ) ) );

	await page.goto( BASE + '/servicio/consultoria/finanzas/' );
	check( /Finanzas=page/.test( await marked( '.imm-secs [aria-current]' ) ), 'Secciones: marca la que se está viendo', await marked( '.imm-secs [aria-current]' ) );
	await page.goto( BASE + '/category/guias/' );
	check( /^Guías=page$/.test( await marked( '.imm-secs [aria-current]' ) ), 'Secciones: marca el tema del blog', await marked( '.imm-secs [aria-current]' ) );
	await page.goto( BASE + '/proyecto/museo-digital/' );
	check( ( await page.$$eval( '#imm-drawer [aria-current]', ( l ) => l.map( ( a ) => a.textContent ).join() ) ).includes( 'Proyectos' ), 'Panel: en un proyecto queda marcada su sección' );

	await page.goto( BASE + '/sede/manizales/' );
	check( ( await hrefs( '.imm-buy a' ) ).includes( 'tel:+576061111111' ), 'Barra de acción: usa el teléfono de cada sede' );
	await page.goto( BASE + '/sede/medellin/' );
	check( ! ( await hrefs( '.imm-buy a' ) ).some( ( h ) => h.startsWith( 'tel:' ) ), 'Barra de acción: sin teléfono en la sede, sin botón' );

	await page.goto( BASE + '/todos-los-servicios/' );
	const all = await hrefs( '[data-imm-catalog] a, .imm-cat a' );
	check( [ 'consultoria/', 'consultoria/finanzas/', 'legal/contratos/', 'marketing/' ].every( ( p ) => all.some( ( h ) => h.endsWith( '/servicio/' + p ) ) ), 'Directorio: todos los servicios con enlaces reales', String( all.length ) );

	const map = await hrefs( '#imm-drawer .imm-pl a' );
	await page.evaluate( () => window.immMenu.open() );
	await page.locator( '#imm-drawer .imm-pl', { hasText: 'Abierto ahora' } ).waitFor( { timeout: 5000 } ).catch( () => {} );
	check( map.some( ( h ) => /google\.[^/]+\/maps.*Carrera 23/.test( h.replace( /\+/g, ' ' ) ) ) && /Abierto ahora/.test( await page.locator( '#imm-drawer' ).evaluate( ( e ) => e.textContent ) ), 'Sedes en el panel: «Cómo llegar» y si está abierto', map[ 0 ] );
	check( ! errors.length, 'Sitio de empresa: sin errores de JS', errors.join( ' | ' ) );
	await ctx.close();

	const plain = await mobile( { javaScriptEnabled: false } );
	await plain.page.goto( BASE + '/servicio/consultoria/' );
	check( await plain.page.locator( '.imm-secs a' ).first().isVisible() && await plain.page.locator( '.imm-bbar a[href^="https://wa.me/"]' ).isVisible(), 'Sin JS: se ven las secciones y la barra inferior con WhatsApp' );
	await plain.ctx.close();
}

// ── Una copia del menú dentro del contenido no lo suplanta ──────────────────────────────────────
{
	const { ctx, page, errors } = await mobile();
	await page.route( BASE + '/', async ( r ) => {
		const res = await r.fetch();
		const cfg = JSON.stringify( { p: 1, a: { s: 1, g: 0, r: 100, u: BASE + '/?otra=1' } } ).replaceAll( '"', '&quot;' );
		await r.fulfill( { response: res, body: ( await res.text() ).replace( /(<body[^>]*>)/, `$1<dialog id="imm-drawer" class="imm-drawer" data-copia data-imm-cfg="${ cfg }"><p>Copia</p></dialog>` ) } );
	} );
	const asked = [];
	page.on( 'request', ( r ) => r.url().includes( 'otra=1' ) && asked.push( r.url() ) );
	await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
	await page.evaluate( () => import( [ ...document.querySelectorAll( 'script[type=module]' ) ].map( ( x ) => x.src || x.textContent.match( /"([^"]*core\.js[^"]*)"/ )?.[ 1 ]?.replaceAll( '\\/', '/' ) ).find( ( u ) => u?.includes( 'core.js' ) ) ) );
	await page.evaluate( () => window.immMenu.open() );
	await page.waitForTimeout( 500 );
	const got = await page.evaluate( () => [ ...document.querySelectorAll( 'dialog#imm-drawer' ) ].map( ( d ) => ( d.hasAttribute( 'data-copia' ) ? 'copia' : 'menú' ) + ( d.open ? ' abierto' : '' ) ).join( ', ' ) );
	check( got === 'copia, menú abierto', 'Con una copia en el contenido se abre el menú de verdad', got );
	check( asked.length === 0 && errors.length === 0, 'Y no usa la configuración de la copia', [ ...asked, ...errors ].join( ' | ' ) );
	await ctx.close();
}

await browser.close();
console.log( failures ? `\n${ failures } prueba(s) fallida(s)` : '\nTodo en verde' );
process.exit( failures ? 1 : 0 );
