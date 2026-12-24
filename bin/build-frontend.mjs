// Build del frontend: TS → ES module minificado; CSS → minificado. Sin dependencias en runtime.
import { build } from 'esbuild';
import { transform } from 'lightningcss';
import { minify } from 'terser';
import { mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';

mkdirSync( 'assets/dist', { recursive: true } );

/**
 * Botones, enlaces y campos ganan al estilo general del sitio. Elementor («.elementor-kit-5 button:hover»),
 * Hello Elementor o Astra pintan todos los botones y enlaces con más especificidad que una clase; sin
 * esto las barras toman su color, su relleno y sus estados. «:not(#_)» suma un id a la especificidad
 * sin cambiar a qué se aplica. Como se añade a todas las reglas de esos elementos, entre ellas gana la
 * misma de antes. El CSS propio del dueño se refuerza igual (CssBuilder::raise). El botón del shortcode
 * (toggle.css) queda fuera: su color se elige en Elementor.
 */
const CONTROL = /^imm-(fab|bb-it|ab-(btn|logo|field|cta)|account|close|d-search|a|back|bn|cta|call|wa|tile|tp-(tab|all)|s-(input|back|go)|lv-(a|all)|buy-(ic|b|1|2|wa)|ph-btn|sub-i|lbar-b|sheet-x|fsheet-ok|cat-(i|all)|ann-(m|x)|opt-(x|ok))(--[a-z-]+)?$/;
const boost = { type: 'pseudo-class', kind: 'not', selectors: [ [ { type: 'id', name: '_' } ] ] };
const visitor = {
	Selector( selector ) {
		const last = selector.map( ( c ) => c.type ).lastIndexOf( 'combinator' ) + 1;
		const subject = selector.slice( last );
		const hit = subject.some( ( c ) => ( c.type === 'type' && /^(a|button|input|summary)$/.test( c.name ) ) || ( c.type === 'class' && CONTROL.test( c.name ) ) );
		if ( ! hit || subject.some( ( c ) => c.type === 'pseudo-class' && c.kind === 'not' && c.selectors[ 0 ][ 0 ].name === '_' ) ) return;
		const end = selector.findIndex( ( c ) => c.type === 'pseudo-element' );
		const at = end < 0 ? selector.length : end;
		return [ ...selector.slice( 0, at ), boost, ...selector.slice( at ) ];
	},
};

/** CSS que viaja dentro de un módulo bajo demanda (import css from '….css'): minificado y con el mismo refuerzo. */
const inlineCss = {
	name: 'inline-css',
	setup( b ) {
		b.onLoad( { filter: /\.css$/ }, ( { path } ) => ( {
			contents: transform( { filename: path, code: readFileSync( path ), minify: true, visitor } ).code.toString(),
			loader: 'text',
		} ) );
	},
};

const entries = [ 'core', 'track', 'prefetch', 'desktop', 'preview', 'gestures', 'recent', 'live', 'hours', 'product', 'options', 'listing', 'announce', 'actions', 'cart', 'hbar', 'spy' ];
await build( {
	entryPoints: entries.map( ( name ) => `frontend/src/${ name }.ts` ),
	outdir: 'assets/dist',
	bundle: true,
	format: 'esm',
	target: [ 'es2020' ],
	minify: true,
	legalComments: 'none',
	logLevel: 'warning',
	plugins: [ inlineCss ],
} );
// Segunda pasada con terser: ~3 % menos que esbuild solo (el JS inicial tiene un tope de 4 KB).
for ( const name of entries ) {
	const file = `assets/dist/${ name }.js`;
	const { code } = await minify( readFileSync( file, 'utf8' ), {
		module: true,
		ecma: 2020,
		compress: { passes: 3, pure_getters: true, unsafe_arrows: true },
		mangle: true,
		format: { comments: false },
	} );
	writeFileSync( file, code );
}

for ( const name of [ 'critical', 'fab', 'toggle', 'bbar', 'product', 'product-head', 'announce', 'action-name', 'subs', 'listing', 'catalog', 'drawer', 'slide', 'two-pane', 'tabs', 'grid', 'appbar', 'hbar' ] ) {
	const { code } = transform( {
		filename: `${ name }.css`,
		code: readFileSync( `frontend/css/${ name }.css` ),
		minify: true,
		visitor: name === 'toggle' ? undefined : visitor,
		// Sin targets: no se reescriben las propiedades modernas (@starting-style, :popover-open…).
	} );
	writeFileSync( `assets/dist/${ name }.css`, code );
}
// Variantes (estilos del panel, posición del botón flotante, barra inferior, barra superior): una por opción; el compilador PHP
// incluye solo las elegidas.
for ( const dir of [ 'styles', 'fab', 'bbar', 'appbar', 'desktop', 'search', 'listing', 'catalog', 'panel' ] ) {
	mkdirSync( `assets/dist/${ dir }`, { recursive: true } );
	for ( const file of readdirSync( `frontend/css/${ dir }` ) ) {
		if ( ! file.endsWith( '.css' ) ) continue;
		const { code } = transform( { filename: file, code: readFileSync( `frontend/css/${ dir }/${ file }` ), minify: true, visitor } );
		writeFileSync( `assets/dist/${ dir }/${ file }`, code );
	}
}
console.log( 'Frontend compilado en assets/dist' );
