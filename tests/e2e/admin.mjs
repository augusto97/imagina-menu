// Pruebas e2e del panel de administración. Uso:
//   IMM_URL=http://localhost:8890 IMM_USER=admin IMM_PASS=admin npm run test:admin
// Trabaja sobre un menú propio («Prueba e2e»), que crea al empezar y borra al terminar: no cambia los
// menús ni los perfiles del sitio (el perfil copiado y el estilo de prueba también se borran). No publica nada.
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { chromium } = require( 'playwright' );
const BASE = ( process.env.IMM_URL || 'http://localhost:8890' ).replace( /\/$/, '' );
const ADMIN = `${ BASE }/wp-admin/admin.php?page=imagina-menu`;
const SCREEN = '.imm-root [data-imm-screen]';
const EDITOR = 'aside[aria-label="Editar el ítem"]';
const LABEL = `${ EDITOR } input[type="text"], ${ EDITOR } input:not([type])`;

let failures = 0;
const check = ( ok, label, extra = '' ) => {
	console.log( `${ ok ? '✔' : '✘' } ${ label }${ extra ? ' — ' + extra : '' }` );
	if ( ! ok ) failures++;
};

const browser = await chromium.launch();
const ctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
const errors = [];

async function login() {
	const page = await ctx.newPage();
	await page.goto( `${ BASE }/wp-login.php` );
	await page.fill( '#user_login', process.env.IMM_USER || 'admin' );
	await page.fill( '#user_pass', process.env.IMM_PASS || 'admin' );
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
	return page;
}

async function open( route, opts ) {
	const page = opts ? await ( await browser.newContext( { ...opts, storageState: await ctx.storageState() } ) ).newPage() : await ctx.newPage();
	page.setDefaultTimeout( 15000 );
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	await page.goto( `${ ADMIN }#/${ route }` );
	await page.waitForSelector( `${ SCREEN } h1` );
	return page;
}

/** Llama a la API del plugin con la sesión de la página. */
const api = ( page, method, path, body ) => page.evaluate( async ( [ m, p, b ] ) => {
	const c = window.immAdmin;
	const r = await fetch( c.restUrl + p, { method: m, credentials: 'same-origin', headers: { 'X-WP-Nonce': c.nonce, 'Content-Type': 'application/json' }, body: b ? JSON.stringify( b ) : undefined } );
	return { status: r.status, data: await r.json() };
}, [ method, path, body ] );

const rows = ( page ) => page.$$eval( `${ SCREEN } [data-imm-item]`, ( e ) => e.map( ( x ) => x.innerText.split( '\n' )[ 0 ].toLowerCase() ) );
const saved = ( page ) => page.waitForFunction( () => ! /Guardando/.test( document.querySelector( '.imm-root' ).innerText ) );
const pick = async ( page, id ) => {
	await page.locator( `${ SCREEN } select` ).first().selectOption( String( id ) );
	await page.waitForSelector( `${ SCREEN } [data-imm-item]` );
};

/** Pantallas de los sitios de empresa. `page` ya tiene activo el perfil `id` (una copia apagada). */
async function contentScreens( page, id ) {
	const go = async ( r ) => {
		await page.evaluate( ( x ) => ( location.hash = '#/' + x ), r );
		await page.waitForTimeout( 350 );
	};
	const draft = async () => {
		await page.waitForTimeout( 900 ); // El guardado espera a que se deje de escribir.
		await saved( page );
		const all = await api( main, 'GET', 'state' );
		return all.data.profiles.find( ( x ) => x.id === id );
	};
	const live = page.frameLocator( 'iframe' );

	await go( 'panel' );
	const start = page.locator( 'section', { has: page.locator( 'h2', { hasText: 'Empieza por tu tipo de sitio' } ) } );
	const fold = start.locator( 'h2 button' );
	if ( await fold.count() && await fold.getAttribute( 'aria-expanded' ) === 'false' ) await fold.click();
	await start.getByLabel( 'Tu WhatsApp' ).fill( '573001112233' );
	const kit = start.locator( 'button[aria-pressed]' );
	await kit.filter( { hasText: 'Restaurante' } ).click();
	await kit.filter( { hasText: 'Empresa de servicios' } ).click();
	let doc = await draft();
	check( doc.action_bar.enabled && doc.action_bar.items[ 0 ].types.join() === 'servicio' && doc.sections.enabled && doc.bottom_bar.enabled && doc.app_bar.enabled && doc.drawer.whatsapp.number === '573001112233', 'Tipo de sitio: deja listos el panel, las barras y los botones', JSON.stringify( doc.action_bar.items.map( ( i ) => i.types ) ) );

	await go( 'accion' );
	const bar = live.locator( '.imm-buy' );
	await bar.waitFor( { state: 'visible', timeout: 20000 } );
	check( /Cotizar/.test( await bar.innerText() ), 'Barra de acción: la vista previa abre un servicio y baja hasta la barra' );
	await page.locator( SCREEN ).getByRole( 'button', { name: 'Icono', exact: true } ).click();
	doc = await draft();
	check( doc.action_bar.items[ 0 ].buttons.length === 3, 'Barra de acción: añadir un botón', String( doc.action_bar.items[ 0 ].buttons.length ) );

	await go( 'secciones' );
	await page.locator( `${ SCREEN } button[aria-pressed]`, { hasText: 'Mosaico' } ).click();
	await live.locator( '.imm-secs.imm-lst--tiles' ).first().waitFor( { timeout: 20000 } );
	check( true, 'Secciones a un toque: el diseño elegido se ve en la vista previa' );

	await go( 'directorios' );
	const before = ( await draft() ).directory.items.map( ( i ) => i.id );
	await page.locator( SCREEN ).getByRole( 'button', { name: 'Sedes', exact: true } ).click();
	doc = await draft();
	const added = doc.directory.items.find( ( i ) => ! before.includes( i.id ) );
	const box = page.locator( `${ SCREEN } section`, { has: page.locator( 'h2', { hasText: /^Sedes$/ } ) } ).last();
	const [ made ] = await Promise.all( [ page.waitForResponse( ( r ) => /directory-page/.test( decodeURIComponent( r.url() ) ) ), box.getByRole( 'button', { name: /^Crear la página/ } ).click() ] );
	const own = await made.json();
	check( made.ok() && added?.type === 'sede' && own.id > 0, 'Directorios: crear uno y su página', own.path );
	await box.getByRole( 'button', { name: 'Poner en la barra inferior' } ).click();
	doc = await draft();
	check( doc.bottom_bar.items.some( ( i ) => i.url === own.path ), 'Directorios: su página en la barra inferior' );
	const wiped = await page.evaluate( async ( x ) => ( await fetch( `${ window.immAdmin.restUrl.replace( 'imagina-menu/v1/', '' ) }wp/v2/pages/${ x }?force=true`, { method: 'DELETE', headers: { 'X-WP-Nonce': window.immAdmin.nonce } } ) ).status, own.id );
	check( wiped === 200, 'Borrar la página de prueba', String( wiped ) );

	await go( 'panel-lateral/sedes' );
	const places = page.locator( `${ SCREEN } section`, { has: page.locator( 'h2', { hasText: 'Sedes y horario' } ) } ).last();
	const add = places.getByRole( 'button', { name: 'Añadir sede' } );
	await ( await add.count() ? add : places.getByRole( 'switch' ) ).click();
	await places.getByLabel( 'Dirección' ).last().fill( 'Calle 1 # 2-3' );
	doc = await draft();
	check( doc.drawer.places.enabled && doc.drawer.places.items.at( -1 ).address === 'Calle 1 # 2-3', 'Sedes: añadir una con su dirección' );
}

const home = await login();
await home.close();
const main = await open( 'constructor' );
const link = ( id, label ) => ( { id, type: 'link', label, url: `/${ id }/`, children: [] } );
const created = await api( main, 'POST', 'menus', { title: 'Prueba e2e' } );
const id = created.data?.menu?.id;
check( created.status === 201 && id > 0, 'Crear un menú' );

try {
	const put = await api( main, 'PUT', `menus/${ id }`, { menu: { ...created.data.menu, items: [ link( 'e2ea', 'Uno' ), link( 'e2eb', 'Dos' ), link( 'e2ec', 'Tres' ) ] }, rev: created.data.rev } );
	check( put.status === 200, 'Guardar el menú por la API', String( put.status ) );
	const old = await api( main, 'PUT', `menus/${ id }`, { menu: created.data.menu, rev: 'otra' } );
	check( old.status === 409 && old.data.code === 'imm_conflict' && old.data.data.doc.items.length === 3, 'Una versión vieja no pisa los cambios de otra persona', String( old.status ) );

	// ── Constructor ─────────────────────────────────────────────────────────────────────────────
	const p = await open( 'constructor' );
	await pick( p, id );
	await p.locator( '[data-imm-item]' ).first().focus();
	await p.keyboard.press( 'Alt+ArrowDown' );
	await p.waitForTimeout( 250 );
	check( ( await rows( p ) ).join() === 'dos,uno,tres', 'Alt + flecha mueve el ítem', ( await rows( p ) ).join() );
	check( await p.evaluate( () => document.activeElement?.dataset.immItem === 'e2ea' ), 'El foco sigue en el ítem movido' );
	await p.locator( 'button[aria-label^="Acciones de"]' ).nth( 2 ).click();
	await p.getByRole( 'button', { name: 'Eliminar', exact: true } ).last().click();
	await p.waitForTimeout( 300 );
	const less = await rows( p );
	await p.locator( 'button:has-text("Deshacer")' ).last().click();
	await p.waitForTimeout( 300 );
	check( less.length === 2 && ( await rows( p ) ).length === 3, 'Eliminar se puede deshacer' );

	// ── Guardado: falla, se avisa y se reintenta sin perder lo escrito ──────────────────────────
	await saved( p );
	let down = true;
	await p.route( '**/menus/**', ( r ) => ( down && r.request().method() !== 'GET' ? r.fulfill( { status: 500, contentType: 'application/json', body: '{"code":"x","message":"Error del servidor"}' } ) : r.continue() ) );
	await p.locator( '[data-imm-item="e2ea"]' ).click();
	await p.locator( LABEL ).first().fill( 'Sin conexión' );
	await p.locator( 'button:has-text("Reintentar")' ).first().waitFor();
	check( ( await p.locator( LABEL ).first().inputValue() ) === 'Sin conexión', 'Si guardar falla, avisa y conserva lo escrito' );
	down = false;
	await p.locator( 'button:has-text("Reintentar")' ).first().click();
	await p.waitForTimeout( 1200 );
	const names = async () => ( await api( main, 'GET', 'state' ) ).data.menus.find( ( m ) => m.id === id ).items.map( ( i ) => i.label );
	check( ( await names() ).includes( 'Sin conexión' ), '«Reintentar» guarda' );

	// ── Dos pestañas ────────────────────────────────────────────────────────────────────────────
	const q = await open( 'constructor' );
	await pick( q, id );
	await p.locator( LABEL ).first().fill( 'De la primera' );
	await p.waitForTimeout( 2000 );
	await q.locator( '[data-imm-item="e2ea"]' ).click();
	await q.locator( LABEL ).first().fill( 'De la segunda' );
	await q.locator( 'button:has-text("Conservar la mía")' ).waitFor();
	check( ( await names() ).includes( 'De la primera' ), 'Dos pestañas: avisa y no pisa' );
	await q.locator( 'button:has-text("Conservar la mía")' ).click();
	await q.waitForTimeout( 1500 );
	check( ( await names() ).includes( 'De la segunda' ), 'Dos pestañas: «Conservar la mía» guarda' );
	await q.close();
	await p.close();

	// ── Duplicar un perfil: la copia queda apagada (no cambia el sitio) ─────────────────────────
	const d = await open( 'perfiles' );
	const copies = () => d.getByRole( 'button', { name: /^Duplicar perfil/ } );
	const had = await copies().count();
	const [ made ] = await Promise.all( [ d.waitForResponse( ( r ) => /duplicate/.test( decodeURIComponent( r.url() ) ) ), copies().first().click() ] );
	const { profile } = await made.json();
	await d.waitForTimeout( 400 );
	check( await copies().count() === had + 1 && profile.enabled === false && /\(copia\)/.test( profile.title ), 'Duplicar un perfil: copia apagada', profile.title );

	// ── Sin tienda: tipo de sitio, barra de acción, secciones, directorios y sedes, sobre la copia ──
	if ( ! await d.evaluate( () => window.immAdmin.woo ) ) {
		await contentScreens( d, profile.id );
	}
	check( ( await api( main, 'DELETE', `profiles/${ profile.id }` ) ).status === 200, 'Borrar la copia' );
	await d.close();

	// ── Estilos propios: guardar el diseño con un nombre y borrarlo ────────────────────────────
	const e = await open( 'diseno' );
	const mine = e.getByRole( 'region', { name: 'Tus estilos' } );
	await mine.getByRole( 'textbox' ).fill( 'Prueba e2e' );
	await mine.getByRole( 'button', { name: 'Guardar', exact: true } ).click();
	const card = mine.locator( 'button[aria-pressed]', { hasText: 'Prueba e2e' } );
	await card.waitFor();
	check( ( await card.getAttribute( 'aria-pressed' ) ) === 'true', 'Tus estilos: guarda el diseño actual y lo marca en uso' );
	await mine.getByRole( 'button', { name: 'Eliminar: Prueba e2e' } ).click();
	await e.getByRole( 'dialog' ).getByRole( 'button', { name: 'Eliminar' } ).click();
	await card.waitFor( { state: 'detached' } );
	check( true, 'Tus estilos: se borra' );
	await e.close();

	// ── Todas las pantallas, en computador y en celular: sin errores ni desplazamiento lateral ──
	for ( const [ name, opts ] of [ [ 'computador', undefined ], [ 'celular', { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } ] ] ) {
		const s = await open( 'panel', opts );
		const routes = await s.$$eval( '.imm-root nav a[href^="#/"]', ( a ) => a.map( ( x ) => x.getAttribute( 'href' ).slice( 2 ) ) );
		const wide = [];
		for ( const r of routes ) {
			await s.evaluate( ( x ) => ( location.hash = '#/' + x ), r );
			await s.waitForTimeout( 350 );
			await s.waitForSelector( `${ SCREEN } h1` );
			if ( await s.evaluate( () => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1 ) ) wide.push( r );
			// Los selectores de opciones no se montan sobre su etiqueta.
			const over = await s.$$eval( `${ SCREEN } [role="radiogroup"][aria-labelledby]`, ( list ) => list.flatMap( ( g ) => {
				const label = document.getElementById( g.getAttribute( 'aria-labelledby' ).split( ' ' )[ 0 ] );
				if ( ! label || ! g.offsetWidth ) return [];
				const [ a, b ] = [ label.getBoundingClientRect(), g.getBoundingClientRect() ];
				return a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1 || a.width < 60 ? [ label.innerText ] : [];
			} ) );
			if ( over.length ) wide.push( `${ r } (${ over.join() })` );
		}
		if ( name === 'computador' ) {
			const shop = await s.evaluate( () => window.immAdmin.woo );
			check( routes.includes( 'producto' ) === shop, shop ? 'Con tienda: están las pantallas de producto y categorías' : 'Sin tienda: no salen las pantallas que solo sirven con WooCommerce' );
		}
		check( routes.length >= 13 && ! wide.length, `Las ${ routes.length } pantallas caben en el ${ name }`, wide.join() );
		await s.close();
	}
} finally {
	const gone = await api( main, 'DELETE', `menus/${ id }` );
	check( gone.status === 200, 'Borrar el menú de prueba', String( gone.status ) );
}
check( errors.length === 0, 'Sin errores de JS', errors.join( ' | ' ) );

await browser.close();
console.log( failures ? `\n${ failures } prueba(s) fallida(s)` : '\nTodo en verde' );
process.exit( failures ? 1 : 0 );
