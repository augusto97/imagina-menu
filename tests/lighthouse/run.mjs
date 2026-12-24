// Lighthouse en un celular simulado, con el menú y sin él (?sin_menu=1, ver tests/ci/off.php), en la
// portada, una categoría y un producto. Lo que se mide es la diferencia: así no dependemos de lo
// rápido que sean el tema o la máquina.
//   IMM_URL=http://localhost:8890 node tests/lighthouse/run.mjs
// RUNS: veces por página (se usa la mediana; con 1 solo sirve para probar el script). PAGES: rutas separadas por comas.
import { execFile } from 'node:child_process';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { promisify } from 'node:util';

const VERSION = '12.8.2';
const BASE = ( process.env.IMM_URL || 'http://localhost:8890' ).replace( /\/$/, '' );
const RUNS = Number( process.env.RUNS || 5 );
const PAGES = ( process.env.PAGES || '/,/product-category/moda/,/product/vestido-aurora/' ).split( ',' );
const chrome = process.env.CHROME_PATH || createRequire( import.meta.url )( 'playwright' ).chromium.executablePath();
const run = promisify( execFile );
// Red y procesador limitados de verdad (devtools). La red simulada, que es lo normal en Lighthouse, no
// sirve con un sitio local: la misma página da 2,4 o 4,2 s según qué archivo termine antes.

/** Lo que el menú puede añadir a cada medida (docs/03). */
const LIMITS = [
	[ 'CLS', ( r ) => r.audits[ 'cumulative-layout-shift' ].numericValue, 0.002, ( v ) => v.toFixed( 4 ) ],
	[ 'Bloqueo del hilo principal (ms)', ( r ) => r.audits[ 'total-blocking-time' ].numericValue, 50, Math.round ],
	[ 'Primer pintado (ms)', ( r ) => r.audits[ 'first-contentful-paint' ].numericValue, 150, Math.round ],
	[ 'Pintado principal, LCP (ms)', ( r ) => r.audits[ 'largest-contentful-paint' ].numericValue, 200, Math.round ],
	[ 'Peso transferido (KB)', ( r ) => r.audits[ 'total-byte-weight' ].numericValue / 1024, 60, Math.round ],
	[ 'Peticiones', ( r ) => r.audits[ 'network-requests' ].details.items.length, 6, String ],
];

const dir = await mkdtemp( join( tmpdir(), 'imm-lh-' ) );
let failures = 0;
const check = ( ok, text ) => {
	console.log( `  ${ ok ? '✔' : '✘' } ${ text }` );
	if ( ! ok ) failures++;
};

async function audit( path, off, n ) {
	const url = BASE + path + ( off ? ( path.includes( '?' ) ? '&' : '?' ) + 'sin_menu=1' : '' );
	const out = join( dir, `${ off ? 'sin' : 'con' }-${ n }.json` );
	await run( 'npx', [ '--yes', `lighthouse@${ VERSION }`, url, '--quiet', '--output=json', `--output-path=${ out }`, '--only-categories=performance,accessibility,best-practices,seo', '--throttling-method=devtools', '--chrome-flags=--headless=new --no-sandbox --disable-dev-shm-usage' ], { env: { ...process.env, CHROME_PATH: chrome }, maxBuffer: 1 << 26 } );
	return JSON.parse( await readFile( out, 'utf8' ) );
}

const median = ( list, get ) => list.map( get ).sort( ( a, b ) => a - b )[ Math.floor( list.length / 2 ) ];
/** Fallos de una categoría (no los avisos), para decir cuáles añade el menú. */
const failing = ( r, category ) => new Set( r.categories[ category ].auditRefs.filter( ( a ) => a.weight > 0 && r.audits[ a.id ].score !== null && r.audits[ a.id ].score < 0.9 ).map( ( a ) => a.id ) );

for ( const path of PAGES ) {
	console.log( path );
	const on = [];
	const off = [];
	for ( let i = 0; i < RUNS; i++ ) {
		// Una detrás de otra: dos a la vez se quitan procesador y las medidas no sirven.
		off.push( await audit( path, true, i ) );
		on.push( await audit( path, false, i ) );
	}
	check( off[ 0 ].finalDisplayedUrl.includes( 'sin_menu' ) && on[ 0 ].audits[ 'network-requests' ].details.items.some( ( x ) => x.url.includes( '/imagina-menu/' ) ) && ! off[ 0 ].audits[ 'network-requests' ].details.items.some( ( x ) => x.url.includes( '/imagina-menu/' ) ), 'Se compara la misma página con y sin el menú' );
	for ( const [ name, get, max, show ] of LIMITS ) {
		const a = median( off, get );
		const b = median( on, get );
		check( b - a <= max, `${ name }: ${ show( a ) } → ${ show( b ) } (tope +${ max })` );
	}
	for ( const category of [ 'accessibility', 'best-practices', 'seo' ] ) {
		const before = failing( off[ 0 ], category );
		const added = [ ...failing( on[ 0 ], category ) ].filter( ( id ) => ! before.has( id ) );
		check( ! added.length, `${ on[ 0 ].categories[ category ].title }: ${ Math.round( on[ 0 ].categories[ category ].score * 100 ) }${ added.length ? ` — el menú añade: ${ added.join( ', ' ) }` : '' }` );
		for ( const id of added ) for ( const item of on[ 0 ].audits[ id ].details?.items?.slice( 0, 4 ) || [] ) console.log( '     ', ( item.node?.snippet || JSON.stringify( item ) ).slice( 0, 200 ) );
	}
	const [ before, after ] = [ off, on ].map( ( list ) => Math.round( median( list, ( r ) => r.categories.performance.score ) * 100 ) );
	check( after >= before - 1, `Rendimiento: ${ before } → ${ after } (como mucho 1 punto menos)` );
}
await rm( dir, { recursive: true, force: true } );
console.log( failures ? `\n${ failures } comprobaciones fallaron` : '\nTodo en verde' );
process.exit( failures ? 1 : 0 );
