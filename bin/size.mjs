// Presupuesto de rendimiento (docs/03): falla si algún archivo lo supera.
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

// La barra inferior y la superior van en el CSS crítico solo si el perfil las usa, con solo las
// variantes elegidas (bbar/, appbar/). Peor caso: la variante más pesada de cada opción.
const dist = 'assets/dist/';
const size = ( f ) => readFileSync( dist + f ).length;
const heaviestOf = ( files ) => files.reduce( ( a, b ) => ( size( a ) >= size( b ) ? a : b ) );
const bbarWorst = [ 'bbar.css', heaviestOf( [ 'bbar/ind-pill.css', 'bbar/ind-line.css', 'bbar/ind-dot.css' ] ), 'bbar/labels-hidden.css', heaviestOf( [ 'bbar/floating.css', 'bbar/rounded.css' ] ), 'bbar/blur.css', 'bbar/main.css' ];
// El logo centrado y la distribución en una fila no van juntos.
const appbarWorst = [ 'appbar.css', heaviestOf( [ 'appbar/shape-curved.css', 'appbar/shape-floating.css', 'appbar/shape-line.css' ] ), heaviestOf( [ 'appbar/field-rounded.css', 'appbar/field-soft.css' ] ), 'appbar/glass.css', heaviestOf( [ 'appbar/inline.css', 'appbar/center.css' ] ), heaviestOf( [ 'appbar/size-sm.css', 'appbar/size-lg.css' ] ), 'appbar/cta.css' ];
const fabWorst = [ 'fab.css', heaviestOf( [ 'fab/bottom-left.css', 'fab/bottom-right.css', 'fab/top-left.css', 'fab/top-right.css' ] ), 'fab/shape-rounded.css', heaviestOf( [ 'fab/style-light.css', 'fab/style-glass.css' ] ) ];
// Peor caso: el botón flotante y la barra inferior con la variante más pesada de cada opción (el
// botón flotante sale con la barra inferior si esta no abre el panel; con la superior, en escritorio).
const critical = [ 'critical.css', ...fabWorst, ...bbarWorst ].map( ( f ) => dist + f );
// Diseño de la cascada y del buscador (van en el CSS completo): la variante más pesada de cada opción.
const deskWorst = [ heaviestOf( [ 'desktop/headings-accent.css', 'desktop/headings-caps.css' ] ), 'desktop/groups-cards.css', heaviestOf( [ 'desktop/active-bar.css', 'desktop/active-solid.css' ] ), 'desktop/images.css', 'desktop/view-all-bottom.css' ].map( ( f ) => dist + f );
const searchWorst = [ 'search/header-color.css', heaviestOf( [ 'search/field-rounded.css', 'search/field-underline.css' ] ), 'search/list.css', 'search/cats.css', 'search/sheet.css' ].map( ( f ) => dist + f );

const budget = [
	[ 'assets/dist/core.js', 4096, 'JS inicial' ],
	[ 'assets/dist/track.js', 3072, 'Módulo de analítica (bajo demanda)' ],
	[ 'assets/dist/prefetch.js', 3072, 'Módulo de precarga (bajo demanda)' ],
	[ 'assets/dist/gestures.js', 3072, 'Módulo de gestos (bajo demanda, al abrir el panel)' ],
	[ 'assets/dist/hours.js', 3072, 'Módulo de horario de WhatsApp (bajo demanda, al abrir el panel)' ],
	[ 'assets/dist/recent.js', 3072, 'Módulo de búsquedas recientes (bajo demanda, al abrir el buscador)' ],
	[ 'assets/dist/live.js', 3072, 'Módulo de resultados mientras se escribe, con su CSS (bajo demanda, al abrir el buscador)' ],
	[ 'assets/dist/desktop.js', 3072, 'Módulo de escritorio, con el CSS de la cascada (bajo demanda, solo pantallas anchas)' ],
	[ 'assets/dist/preview.js', 3072, 'Vista previa en vivo (solo en el admin)' ],
	[ 'assets/dist/product.js', 3072, 'Módulo de la ficha de producto (bajo demanda, solo en fichas)' ],
	[ [ 'assets/dist/product.css', 'assets/dist/product-head.css' ], 1536, 'CSS de la ficha de producto (solo en fichas)' ],
	[ 'assets/dist/listing.js', 3072, 'Módulo del listado de categoría (bajo demanda, solo en listados)' ],
	[ 'assets/dist/options.js', 3072, 'Módulo de la hoja de talla y color, con su CSS (bajo demanda, al tocar la barra de compra)' ],
	[ 'assets/dist/actions.js', 3072, 'Módulo de volver arriba y compartir (bajo demanda, al tocarlos)' ],
	[ 'assets/dist/spy.js', 3072, 'Módulo de la sección en pantalla (bajo demanda, solo en páginas con enlaces a sus secciones)' ],
	[ 'assets/dist/cart.js', 3072, 'Módulo del mini-carrito, con su CSS (bajo demanda, al tocar el carrito)' ],
	[ 'assets/dist/announce.js', 3072, 'Módulo de la franja de anuncio (bajo demanda, solo con la franja)' ],
	[ [ 'assets/dist/subs.css', 'assets/dist/listing.css', 'assets/dist/listing/tiles.css', 'assets/dist/listing/columns.css', 'assets/dist/listing/bar-floating.css' ], 1536, 'CSS del listado de categoría (peor caso de sus plantillas; solo en listados)' ],
	[ [ 'assets/dist/catalog.css', 'assets/dist/catalog/rail.css' ], 1536, 'CSS de la página de categorías (peor caso de sus diseños; solo en esa página)' ],
	[ [ 'assets/dist/catalog.css', 'assets/dist/catalog/cards.css', 'assets/dist/catalog/search.css' ], 1536, 'CSS de una página de directorio (peor caso de sus diseños; solo en esa página)' ],
	[ [ 'assets/dist/product.css', 'assets/dist/action-name.css', 'assets/dist/product-head.css' ], 1536, 'CSS de la barra de acción de servicios y proyectos (solo donde sale)' ],
	[ [ 'assets/dist/subs.css', 'assets/dist/listing/tiles.css' ], 1024, 'CSS de las secciones a un toque (peor caso de sus plantillas; solo donde salen)' ],
	[ [ ...critical, 'assets/dist/hbar.css', 'assets/dist/drawer.css', 'assets/dist/slide.css', ...deskWorst, ...searchWorst ], 6144, 'CSS en escritorio con cascada y barra horizontal (peor caso de su diseño y del buscador)' ],
	[ 'assets/dist/critical.css', 1700, 'CSS crítico base (sin botón flotante ni barras)' ],
	[ [ 'critical.css', ...fabWorst ].map( ( f ) => dist + f ), 1700, 'CSS crítico con el botón flotante (peor caso de sus variantes)' ],
	[ critical, 1700, 'CSS crítico con botón flotante y barra inferior (peor caso)' ],
	[ [ ...critical, ...appbarWorst.map( ( f ) => dist + f ) ], 2150, 'CSS crítico con las dos barras y botón flotante (peor caso)' ],
	[ 'assets/dist/hbar.js', 3072, 'Módulo de los desplegables de la barra horizontal, con su CSS (bajo demanda, solo pantallas anchas)' ],
	[ 'assets/dist/hbar.css', 1024, 'CSS de la barra horizontal de escritorio (solo si el perfil la usa)' ],
	[ 'assets/dist/toggle.css', 1024, 'CSS del botón del shortcode/bloque (solo en páginas que lo usan)' ],
	[ [ ...critical, 'assets/dist/drawer.css', 'assets/dist/two-pane.css', 'assets/dist/tabs.css' ], 6144, 'CSS total (modo más pesado: pestañas)' ],
	[ [ ...critical, 'assets/dist/drawer.css', 'assets/dist/slide.css', 'assets/dist/two-pane.css', 'assets/dist/tabs.css', 'assets/dist/grid.css' ], 6656, 'CSS de todos los modos juntos (referencia)' ],
];

// Peor caso de estilos: la variante más pesada de cada opción + entrada escalonada.
import { readdirSync } from 'node:fs';
const heaviest = {};
for ( const f of readdirSync( 'assets/dist/styles' ) ) {
	const group = f.split( '-' )[ 0 ];
	const size = readFileSync( `assets/dist/styles/${ f }` ).length;
	if ( f === 'stagger.css' || group === 'panel' ) continue; // Ya están en la lista.
	if ( ! heaviest[ group ] || heaviest[ group ][ 1 ] < size ) heaviest[ group ] = [ f, size ];
}
// Piezas opcionales del panel (idioma y moneda, llamar, texto libre, enlaces de la cuenta): todas a la vez.
const panelExtras = readdirSync( 'assets/dist/panel' ).map( ( f ) => `assets/dist/panel/${ f }` );
const worstOf = ( ...mode ) => [ ...critical, 'assets/dist/announce.css', ...searchWorst, 'assets/dist/drawer.css', ...mode.map( ( f ) => dist + f + '.css' ), 'assets/dist/styles/panel-floating.css', 'assets/dist/styles/panel-glass.css', 'assets/dist/styles/stagger.css', ...Object.values( heaviest ).map( ( [ f ] ) => `assets/dist/styles/${ f }` ), ...panelExtras ];
budget.push( [ [ ...worstOf( 'slide' ), ...deskWorst ], 6144, 'CSS peor caso con submenús deslizantes y cascada en escritorio, todo activado' ] );
const worst = worstOf( 'two-pane', 'tabs' );
budget.push( [ worst, 6144, 'CSS peor caso (modo pestañas, franja de anuncio, todas las piezas del panel + el estilo más pesado de cada opción)' ] );

let fail = false;
for ( const [ files, max, label ] of budget ) {
	const list = Array.isArray( files ) ? files : [ files ];
	const raw = Buffer.concat( list.map( ( f ) => readFileSync( f ) ) );
	const gz = gzipSync( raw, { level: 9 } ).length;
	const ok = gz <= max;
	fail ||= ! ok;
	console.log( `${ ok ? '✔' : '✘' } ${ label }: ${ ( gz / 1024 ).toFixed( 2 ) } KB gzip (${ ( raw.length / 1024 ).toFixed( 2 ) } KB sin comprimir) · límite ${ ( max / 1024 ).toFixed( 2 ) } KB` );
}
process.exit( fail ? 1 : 0 );
