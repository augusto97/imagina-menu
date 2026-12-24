/**
 * Imagina Menu — mejora progresiva del menú.
 *
 * El HTML ya funciona sin este archivo (Popover API + <details>). Aquí se añade:
 * - Apertura como diálogo modal (foco atrapado, fondo inerte) y bloqueo del scroll.
 * - Submenús deslizantes con barra de regreso, título del nivel y gestos.
 * - Barra inferior que se oculta al bajar, contador del carrito por cookie, búsquedas recientes.
 *
 * Sin dependencias. Un listener delegado por tipo de evento. Listeners de scroll/touch pasivos.
 */

export {};

type Level = HTMLUListElement & { _from?: HTMLDetailsElement };

const doc = document;
const root = doc.documentElement;
const qs = <T extends Element>( sel: string, ctx: ParentNode = doc ) => ctx.querySelector<T>( sel );
const qsa = <T extends Element>( sel: string, ctx: ParentNode = doc ) => Array.from( ctx.querySelectorAll<T>( sel ) );
/** Botones propios: nunca se capturan como si fueran el botón del tema. */
const OWN = '[class^=imm-]';
const LEVEL_KEY = 'imm-level';

// Solo los nodos propios (dialog + clase) y, si hay varios, el último: el menú se imprime al final de la
// página, así que una copia puesta en el contenido de una entrada queda antes y no lo suplanta.
// `let`: la vista previa en vivo los cambia por los del borrador y vuelve a arrancar (boot).
const DRAWER = 'dialog#imm-drawer.imm-drawer';
const SEARCH = 'dialog#imm-search.imm-search';
const own = <T extends HTMLElement = HTMLDialogElement>( sel: string ) => qsa<T>( sel ).pop();
let drawer = own( DRAWER );
let search = own( SEARCH );

// ── Utilidades de diálogos (modal con JS; popover si ya se abrió sin JS) ─────────────────────────

/** Sin la Popover API (iOS 16, Chrome 113 y anteriores) el selector :popover-open es un error. */
const popped = ( el: HTMLDialogElement ) => !! ( el.showPopover as unknown ) && el.matches( ':popover-open' );
const isOpen = ( el: HTMLDialogElement ) => el.open || popped( el );

function show( el: HTMLDialogElement ): void {
	if ( ! isOpen( el ) ) {
		try {
			el.showModal();
		} catch {
			el.showPopover?.();
		}
	}
	// Con barra de desplazamiento a la vista (escritorio) se guarda su espacio: la página no salta.
	if ( innerWidth > root.clientWidth ) root.classList.add( 'imm-gut' );
	root.classList.add( 'imm-lock' );
}

function hide( el: HTMLDialogElement ): void {
	if ( el.open ) el.close();
	else if ( popped( el ) ) el.hidePopover();
}

function afterHide(): void {
	if ( ! ( drawer && isOpen( drawer ) ) && ! ( search && isOpen( search ) ) ) {
		root.classList.remove( 'imm-lock', 'imm-gut' );
	}
}

function setExpanded( id: string, value: boolean ): void {
	for ( const el of qsa( `[aria-controls="${ id }"]` ) ) el.setAttribute( 'aria-expanded', '' + value );
}

/** Clic fuera del panel (en el fondo) cierra, como un popover. */
function lightDismiss( el: HTMLDialogElement ): void {
	el.setAttribute( 'closedby', 'any' );
	el.addEventListener( 'click', ( e ) => {
		if ( e.target !== el ) return;
		const r = el.getBoundingClientRect();
		const x = ( e as MouseEvent ).clientX;
		const y = ( e as MouseEvent ).clientY;
		if ( x < r.left || x > r.right || y < r.top || y > r.bottom ) hide( el );
	} );
}

/** Carga las imágenes de un nivel (data-src → src) solo cuando se muestra. */
function loadImages( level: Element | null ): void {
	if ( ! level ) return;
	for ( const img of qsa<HTMLImageElement>( 'img[data-src]', level ) ) {
		if ( ! level.classList.contains( 'imm-level' ) || img.closest( '.imm-level' ) === level ) {
			img.src = img.dataset.src as string;
			img.removeAttribute( 'data-src' );
		}
	}
}

/**
 * Catálogos grandes: los niveles profundos llegan en <template> (no cuentan como DOM hasta usarse).
 * Se clonan la primera vez que se abren.
 */
function fill( host: Element | null, target?: Element | null ): void {
	const tpl = host?.querySelector<HTMLTemplateElement>( ':scope > template.imm-tpl' );
	if ( ! tpl ) return;
	const to = ( target || host ) as Element;
	// Antes de «Ver todo …» si va al final del submenú.
	to.insertBefore( tpl.content, qs( ':scope > .imm-end', to ) );
	tpl.remove();
}

/** Enlace de la página actual, aunque esté dentro de un <template> todavía sin clonar. */
let notFound = false;
function findCurrent( d: Element ): Element | null {
	if ( notFound ) return null; // Ya se buscó en esta página: no repetir el recorrido.
	for ( let i = 0; i < 6; i++ ) {
		const found = qs( '[aria-current=page]', d );
		if ( found ) return found;
		const tpl = qsa<HTMLTemplateElement>( 'template.imm-tpl', d ).find( ( t ) => hasCurrent( t.content ) );
		if ( ! tpl ) {
			notFound = true;
			return null;
		}
		const host = tpl.parentElement;
		fill( host, host?.querySelector( ':scope > .imm-level' ) || host );
	}
	return null;
}

function hasCurrent( frag: DocumentFragment ): boolean {
	if ( frag.querySelector( '[aria-current=page]' ) ) return true;
	return Array.from( frag.querySelectorAll<HTMLTemplateElement>( 'template.imm-tpl' ) ).some( ( t ) => hasCurrent( t.content ) );
}

// ── Analítica y prefetch (opcionales, configurados en data-imm-cfg) ─────────────────────────────

export type Cfg = { p?: number; pf?: number; a?: { s: number; g: number; t?: number; r: number; u: string } };
/**
 * Configuración del JS: se lee solo de los nodos propios (el contenido de una entrada podría traer
 * otro data-imm-cfg) y se valida; la analítica solo se envía al mismo sitio.
 */
function readCfg(): Cfg {
	const host = drawer || search || own<HTMLElement>( 'nav.imm-bbar' );
	let raw: unknown = null;
	try {
		raw = JSON.parse( host?.dataset.immCfg || '{}' );
	} catch {}
	if ( ! raw || typeof raw !== 'object' ) return {};
	const c = raw as Cfg;
	try {
		if ( c.a && ( new URL( c.a.u ).origin !== location.origin || ! /\/v1\/hit\b/.test( c.a.u ) ) ) delete c.a;
	} catch {
		delete c.a;
	}
	return c;
}
const cfg: Cfg = readCfg();
const sampled = !! cfg.a && Math.random() * 100 < cfg.a.r;

/**
 * Evento de analítica. El código de envío vive en track.js y solo se descarga en sitios con la
 * analítica activa, con el primer evento (sendBeacon sobrevive a la navegación).
 */
function track( e: 'open' | 'click' | 'search' | 'bbar' | 'term', id = '', label = '' ): void {
	if ( ! cfg.a || ! sampled ) return;
	lazy( 'track' ).then( ( m: { send: ( c: Cfg, e: string, id: string, label: string ) => void } ) => m.send( cfg, e, id, label ) ).catch( () => {} );
}

/** Módulos bajo demanda, junto a core.js y con su misma versión (?ver=). */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const lazy = ( name: 'track' | 'prefetch' | 'desktop' | 'gestures' | 'recent' | 'live' | 'hours' | 'product' | 'listing' | 'announce' | 'actions' | 'spy' ): Promise<any> => {
	const url = new URL( name + '.js', import.meta.url );
	url.search = new URL( import.meta.url ).search;
	return import( /* @vite-ignore */ url.href );
};

// ── Panel ───────────────────────────────────────────────────────────────────────────────────────

let stack: Level[] = [];
let opener: HTMLElement | null = null;

function initDrawer( d: HTMLDialogElement ): void {
	let shown = false;
	let first = true;
	d.classList.add( 'imm-js' );
	lightDismiss( d );
	const slide = d.classList.contains( 'imm-mode-slide' );
	const vp = qs<HTMLElement>( '.imm-vp', d ) as HTMLElement;
	// Dos columnas y pestañas no tienen niveles: lo demás (botón del tema, gestos, horario) es igual.
	const rootLevel = qs<Level>( '.imm-root', d ) as Level;
	const bar = qs<HTMLElement>( '.imm-nav-bar', d );
	const backLabel = qs<HTMLElement>( '.imm-back-l', d );
	const title = qs<HTMLElement>( '.imm-level-t', d );
	const tp = qs<HTMLElement>( '.imm-tp', d );
	if ( tp ) initTwoPane( d, tp );
	// Escritorio (cascada o pasar el mouse): módulo bajo demanda, solo en pantallas anchas.
	if ( d.dataset.desk ) {
		const mq = matchMedia( d.dataset.desk );
		const wide = () => lazy( 'desktop' ).then( ( m ) => m.start( d ) ).catch( () => {} );
		if ( mq.matches ) wide();
		else mq.addEventListener( 'change', wide, { once: true } ); // Al girar una tableta.
	}

	stack = rootLevel ? [ rootLevel ] : [];

	const render = () => {
		const depth = stack.length - 1;
		d.dataset.depth = String( depth );
		if ( ! bar ) return;
		bar.hidden = depth === 0;
		const current = stack[ depth ];
		const parent = stack[ depth - 1 ];
		if ( backLabel ) backLabel.textContent = parent && parent !== rootLevel ? parent.dataset.title || '' : d.dataset.back || '';
		if ( title ) title.textContent = depth ? current.dataset.title || '' : '';
	};

	/**
	 * Foco al entrar a un nivel. Con teclado, al primer enlace; con el dedo o el ratón, a la lista
	 * (el lector de pantalla la anuncia y nada aparece marcado como si estuviera activo).
	 */
	const focusIn = ( level: HTMLElement, keyboard: boolean ) => {
		const to = keyboard ? qs<HTMLElement>( '.imm-a', level ) : level;
		if ( ! keyboard ) level.tabIndex = -1;
		to?.focus( { preventScroll: true } );
	};

	/** Entra al submenú de un <details>. */
	const forward = ( details: HTMLDetailsElement, animate = true, keyboard = false ) => {
		const level = details.querySelector<Level>( ':scope > .imm-level' ) || ( details as unknown as { _level?: Level } )._level;
		if ( ! level ) return;
		fill( details, level );
		if ( level.parentElement !== vp ) {
			// Primer uso: el nivel se saca del árbol y se coloca como panel hermano.
			( details as unknown as { _level?: Level } )._level = level;
			level._from = details;
			level.id = level.id || 'imm-l-' + details.id;
			level.ariaLabel = level.dataset.title || null; // Al entrar, el lector de pantalla dice en qué lista está.
			vp.appendChild( level );
		}
		const current = stack[ stack.length - 1 ];
		loadImages( level );
		if ( ! animate ) {
			level.classList.add( 'imm-now' );
			current.classList.add( 'imm-now' );
		}
		void level.offsetWidth; // Fija la posición inicial antes de animar.
		level.dataset.pos = 'cur';
		current.dataset.pos = 'prev';
		current.inert = true;
		level.inert = false;
		level.scrollTop = 0;
		stack.push( level );
		render();
		if ( animate ) {
			focusIn( level, keyboard );
		} else {
			requestAnimationFrame( () => {
				level.classList.remove( 'imm-now' );
				current.classList.remove( 'imm-now' );
			} );
		}
	};

	/** Esc y el botón «Atrás» de Android vuelven un nivel; en el primero, cierran el panel. */
	const up = ( e: Event ) => {
		if ( stack.length > 1 && rootLevel.inert ) {
			e.preventDefault();
			back();
		}
	};

	const back = () => {
		if ( stack.length < 2 ) return;
		const current = stack.pop() as Level;
		const previous = stack[ stack.length - 1 ];
		delete current.dataset.pos;
		current.inert = true;
		previous.dataset.pos = 'cur';
		previous.inert = false;
		render();
		current._from?.querySelector<HTMLElement>( 'summary' )?.focus( { preventScroll: true } );
	};

	const reset = () => {
		if ( ! rootLevel ) return;
		while ( stack.length > 1 ) {
			const l = stack.pop() as Level;
			l.classList.add( 'imm-now' );
			delete l.dataset.pos;
			l.inert = true;
			requestAnimationFrame( () => l.classList.remove( 'imm-now' ) );
		}
		rootLevel.dataset.pos = 'cur';
		rootLevel.inert = false;
		render();
	};

	/** Abre los submenús que llevan a un elemento (página actual o nivel recordado). */
	const reveal = ( target: Element | null ) => {
		if ( ! target ) return;
		const chain: HTMLDetailsElement[] = [];
		let node: Element | null = target;
		while ( node && node !== d ) {
			if ( node instanceof HTMLUListElement && ( node as Level )._from ) node = ( node as Level )._from as Element;
			if ( node instanceof HTMLDetailsElement && node !== target ) chain.unshift( node );
			node = node.parentElement;
		}
		for ( const details of chain ) {
			if ( slide ) forward( details, false );
			else details.open = true;
		}
	};

	d.addEventListener( 'click', ( e ) => {
		const t = e.target as Element;
		if ( t.closest( '[data-imm-back]' ) ) {
			back();
			return;
		}
		const summary = t.closest( 'summary' );
		if ( summary && slide ) {
			e.preventDefault();
			// detail 0: «clic» generado con Enter o Espacio (teclado).
			forward( summary.parentElement as HTMLDetailsElement, true, ! ( e as MouseEvent ).detail );
		}
	} );

	d.addEventListener( 'toggle', ( e ) => {
		const t = e.target as HTMLElement;
		if ( t instanceof HTMLDetailsElement && t.open ) {
			const level = qs( ':scope > .imm-level', t );
			fill( t, level );
			loadImages( level );
		}
	}, true );

	d.addEventListener( 'keydown', ( e ) => {
		const t = e.target as HTMLElement;
		if ( ! slide ) return;
		if ( e.key === 'Escape' ) up( e );
		else if ( e.key === 'ArrowRight' && t.matches( 'summary' ) ) {
			e.preventDefault();
			forward( t.parentElement as HTMLDetailsElement, true, true );
		} else if ( e.key === 'ArrowLeft' && stack.length > 1 ) {
			e.preventDefault();
			back();
		}
	} );

	d.addEventListener( 'cancel', up );
	d.addEventListener( 'close', onClose );
	d.addEventListener( 'toggle', ( e ) => {
		if ( e.target === d && ( e as ToggleEvent ).newState === 'closed' ) onClose();
	} );

	function onClose() {
		if ( ! shown ) return; // 'close' y 'toggle' pueden llegar los dos.
		shown = false;
		setExpanded( 'imm-drawer', false );
		afterHide();
		if ( d.dataset.recall === '1' ) {
			try {
				const last = stack[ stack.length - 1 ];
				sessionStorage.setItem( LEVEL_KEY, last._from ? last._from.id : '' );
			} catch {}
		}
		opener?.focus( { preventScroll: true } );
		opener = null;
		doc.dispatchEvent( new CustomEvent( 'imm:close' ) );
	}

	open = ( from?: HTMLElement | null ) => {
		const was = isOpen( d ); // Abierto antes de que llegara el JS: se adopta sin moverlo.
		opener = from || ( doc.activeElement as HTMLElement );
		// Con la primera apertura, bajo demanda: gestos (deslizar para cerrar o volver) y el horario de WhatsApp.
		if ( first ) {
			first = false;
			if ( d.dataset.swipe === '1' ) lazy( 'gestures' ).then( ( m ) => m.start( d, { back, depth: () => stack.length - 1, hide: () => hide( d ) } ) ).catch( () => {} );
			if ( qs( '[data-imm-hours]', d ) ) lazy( 'hours' ).then( ( m ) => m.start( d ) ).catch( () => {} );
		}
		reset();
		loadImages( rootLevel || qs( '.imm-tp-r:checked + .imm-tp-pane', d ) );
		show( d );
		// El foco va al panel (no al primer enlace): sin anillo de foco suelto al abrir con el dedo;
		// el lector de pantalla anuncia el menú y Tab lleva al primer ítem.
		d.tabIndex = -1;
		d.focus( { preventScroll: true } );
		shown = true;
		setExpanded( 'imm-drawer', true );
		let target: Element | null = null;
		if ( d.dataset.recall === '1' && ! was ) {
			try {
				const id = sessionStorage.getItem( LEVEL_KEY );
				if ( id ) target = qs( '#' + CSS.escape( id ), d );
			} catch {}
			if ( target instanceof HTMLDetailsElement ) {
				reveal( target );
				if ( slide ) forward( target, false );
				target = null;
			}
		}
		if ( d.dataset.active === '1' && ! was && ! target && stack.length === 1 ) {
			reveal( findCurrent( d ) );
		}
		doc.dispatchEvent( new CustomEvent( 'imm:open' ) );
		track( 'open' );
	};

	goTo = ( id: string ) => {
		const details = qs( '#imm-s-' + CSS.escape( id ), d );
		if ( ! isOpen( d ) ) open( null );
		reset();
		if ( details instanceof HTMLDetailsElement ) {
			reveal( details );
			if ( slide ) forward( details, false );
			else details.open = true;
		}
		qs<HTMLElement>( '#imm-tp-' + CSS.escape( id ), d )?.click(); // Dos columnas: su pestaña.
	};

	// Botón del menú del tema: se intercepta antes que su propio JS (fase de captura).
	const themeSelector = d.dataset.trigger;
	if ( themeSelector ) {
		// Si el tema no imprime su botón en esta página (cabeceras de Elementor, plantillas sin menú…),
		// se muestra el botón flotante de respaldo para que el panel siempre se pueda abrir.
		const fallback = qs<HTMLElement>( 'button.imm-fab[data-imm-fallback]' );
		if ( fallback ) {
			// Fuera del camino crítico: medir obliga a calcular el layout.
			const check = () => {
				let found = false;
				try {
					found = qsa<HTMLElement>( themeSelector ).some( ( el ) => ! el.closest( OWN ) && el.getClientRects().length > 0 );
				} catch {}
				fallback.hidden = found;
			};
			setTimeout( check, 300 );
		}
		addEventListener( 'click', ( e ) => {
			let match: Element | null = null;
			try {
				match = e.target instanceof Element ? e.target.closest( themeSelector ) : null;
			} catch {}
			// Nunca se capturan los botones propios (barra inferior, buscador, botón flotante).
			if ( match && ! d.contains( match ) && ! match.closest( OWN ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
				open( match as HTMLElement );
			}
		}, true );
	}

	// Saludo por nombre en páginas en caché (cookie opcional imm_un).
	const account = qs<HTMLElement>( '.imm-account[data-hello]', d );
	const name = cookie( 'imm_un' );
	if ( account && name ) {
		const small = qs( 'small', account );
		const strong = qs( 'strong', account );
		if ( small ) small.textContent = ( account.dataset.hello || '%s' ).replace( '%s', () => name.slice( 0, 40 ) );
		if ( strong ) strong.textContent = account.dataset.cta || '';
	}

	if ( isOpen( d ) ) open();
}

/** Dos columnas: marca la pestaña activa y carga las imágenes del panel visible. */
function initTwoPane( d: HTMLElement, tp: HTMLElement ): void {
	const select = ( radio: HTMLInputElement ) => {
		for ( const l of qsa( '.imm-tp-tab.imm-on', tp ) ) l.classList.remove( 'imm-on' );
		qs( `label[for="${ radio.id }"]`, tp )?.classList.add( 'imm-on' );
		const pane = radio.nextElementSibling as HTMLElement | null;
		fill( pane );
		loadImages( pane );
		if ( pane ) pane.scrollTop = 0;
	};
	tp.addEventListener( 'change', ( e ) => {
		const t = e.target as HTMLInputElement;
		if ( t.matches( '.imm-tp-r' ) ) select( t );
	} );
	// Abrir en la categoría de la página actual.
	const radio = d.dataset.active === '1' && ( findCurrent( tp )?.closest( '.imm-tp-pane' )?.previousElementSibling as HTMLInputElement | null );
	if ( radio && radio.matches( '.imm-tp-r' ) ) {
		radio.checked = true;
		select( radio );
	}
}

let open: ( from?: HTMLElement | null ) => void = () => {};
let goTo: ( id: string ) => void = () => {};

// ── Buscador ────────────────────────────────────────────────────────────────────────────────────

function initSearch( s: HTMLDialogElement ): void {
	lightDismiss( s );
	// Con Imagina Search el campo es el de su widget (Integrations\SmartSearch).
	const input = qs<HTMLInputElement>( '.imm-s-input,.wss-search-input', s );
	const form = qs<HTMLFormElement>( 'form', s );
	form?.addEventListener( 'submit', () => track( 'search' ) );

	openSearch = ( from?: HTMLElement | null ) => {
		searchOpener = from || null;
		// Búsquedas recientes y resultados mientras se escribe: módulos bajo demanda.
		for ( const m of [ 'recent', 'live' ] as const ) if ( s.dataset[ m ] ) lazy( m ).then( ( x ) => x.open( s, track ) ).catch( () => {} );
		show( s );
		input?.focus();
	};

	const closed = () => {
		afterHide();
		// Imagina Search cierra sus resultados (y libera el scroll de la página) con Escape.
		input?.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
	};
	s.addEventListener( 'close', () => {
		closed();
		searchOpener?.focus( { preventScroll: true } );
	} );
	s.addEventListener( 'toggle', ( e ) => {
		if ( e.target === s && ( e as ToggleEvent ).newState === 'closed' ) closed();
	} );
}

let openSearch: ( from?: HTMLElement | null ) => void = () => {};
let searchOpener: HTMLElement | null = null;

// ── Barra inferior, botón flotante y carrito ────────────────────────────────────────────────────

function cookie( name: string ): string {
	const m = doc.cookie.match( new RegExp( '(?:^|; )' + name + '=([^;]*)' ) );
	if ( ! m ) return '';
	try {
		return decodeURIComponent( m[ 1 ] );
	} catch {
		return ''; // Una cookie malformada no puede romper el menú.
	}
}

/** Contadores del carrito (imm_cc) y de favoritos (imm_wl): cookies propias, sin peticiones. */
function updateCart(): void {
	for ( const el of qsa<HTMLElement>( '[data-imm-count]' ) ) {
		const n = parseInt( cookie( el.dataset.immCount === 'wishlist' ? 'imm_wl' : 'imm_cc' ), 10 ) || 0;
		el.textContent = n > 99 ? '99+' : String( n );
		el.hidden = n < 1;
	}
}

function initHideOnScroll(): void {
	const els = qsa<HTMLElement>( '.imm-bbar[data-hide-scroll],.imm-fab.imm-hide-scroll,.imm-appbar[data-hide-scroll]' );
	if ( ! els.length ) return;
	let last = scrollY;
	let ticking = false;
	addEventListener( 'scroll', () => {
		if ( ticking ) return;
		ticking = true;
		requestAnimationFrame( () => {
			const y = scrollY;
			if ( Math.abs( y - last ) > 8 ) {
				const down = y > last && y > 80;
				for ( const el of els ) el.classList.toggle( 'imm-hidden', down );
				last = y;
			}
			ticking = false;
		} );
	}, { passive: true } );
}

/** Con el teclado virtual abierto la barra estorba: se oculta. */
function initKeyboardWatch(): void {
	const bar = qs<HTMLElement>( '.imm-bbar' );
	const vv = window.visualViewport;
	if ( ! bar || ! vv ) return;
	vv.addEventListener( 'resize', () => {
		// Por la escala: al ampliar la página con los dedos también baja el alto visible.
		bar.style.display = vv.height * vv.scale < innerHeight * 0.72 ? 'none' : '';
	}, { passive: true } );
}

// ── Delegación global ───────────────────────────────────────────────────────────────────────────

/** Abre el panel: en la categoría que diga el botón, o en el primer nivel. */
const openAt = ( btn: HTMLElement ) => ( btn.dataset.immOpen ? goTo( btn.dataset.immOpen ) : open( btn ) );

doc.addEventListener( 'click', ( e ) => {
	if ( ! ( e.target instanceof Element ) ) return;
	const t = e.target;
	const tracked = t.closest<HTMLElement>( '[data-imm-id]' );
	if ( tracked ) track( tracked.closest( '.imm-bbar' ) ? 'bbar' : 'click', tracked.dataset.immId, ( tracked.textContent as string ).trim().slice( 0, 60 ) );
	// Enlace a una sección de esta misma página: se cierra el panel para verla.
	const link = t.closest<HTMLAnchorElement>( '.imm-drawer a' );
	if ( link?.hash && drawer && link.href.split( '#' )[ 0 ] === location.href.split( '#' )[ 0 ] ) hide( drawer );
	const btn = t.closest<HTMLElement>( '[popovertarget]' );
	if ( btn ) {
		const id = btn.getAttribute( 'popovertarget' );
		const action = btn.getAttribute( 'popovertargetaction' );
		// Se resuelve contra los nodos propios (no por id: el contenido podría repetirlo).
		const target = id === 'imm-drawer' ? drawer : id === 'imm-search' ? search : null;
		// Solo se intercepta si el JS de ese diálogo está listo; si no, actúa el popover nativo.
		if ( target && ( target === drawer ? drawerReady : searchReady ) ) {
			e.preventDefault();
			if ( action === 'hide' || ( action !== 'show' && isOpen( target ) ) ) {
				hide( target );
			} else if ( target === drawer ) {
				openAt( btn );
			} else {
				if ( drawer && isOpen( drawer ) ) hide( drawer );
				openSearch( btn );
			}
			return;
		}
	}
	const custom = t.closest<HTMLElement>( '[data-imm-open]:not([popovertarget])' );
	if ( custom ) {
		e.preventDefault();
		openAt( custom );
		return;
	}
	// Volver arriba, compartir y mini-carrito: módulo bajo demanda; si falla, el enlace de siempre.
	const act = t.closest<HTMLAnchorElement>( 'a[data-imm-do]' );
	if ( act ) {
		e.preventDefault();
		lazy( 'actions' ).then( ( m ) => m.run( act ) ).catch( () => ( location.href = act.href ) );
	}
} );

// Prefetch (solo en sitios sin el de WordPress 6.8+ ni Imagina Turbo): módulo bajo demanda.
if ( cfg.pf ) {
	doc.addEventListener( 'pointerdown', ( e ) => {
		lazy( 'prefetch' ).then( ( m: { start: ( e: PointerEvent ) => void } ) => m.start( e ) ).catch( () => {} );
	}, { passive: true, once: true } );
}

// Al volver con el botón atrás (bfcache) el panel no debe quedar abierto.
addEventListener( 'pageshow', ( e ) => {
	if ( e.persisted ) {
		if ( drawer ) hide( drawer );
		if ( search ) hide( search );
		root.classList.remove( 'imm-lock', 'imm-gut' );
	}
	updateCart();
} );

// El carrito de bloques cambia cantidades sin avisar: se escucha la propia cookie.
( window as unknown as { cookieStore?: EventTarget } ).cookieStore?.addEventListener( 'change', updateCart );

doc.addEventListener( 'visibilitychange', () => {
	if ( ! doc.hidden ) updateCart();
} );

for ( const ev of [ 'wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart' ] ) {
	doc.body.addEventListener( ev, () => setTimeout( updateCart, 300 ) );
}

// WooCommerce clásico dispara sus eventos con jQuery. Si un optimizador retrasa jQuery, se vuelve a
// intentar al cargar la página y con la primera interacción (sin cargar jQuery nunca).
let jqBound = false;
const bindJq = () => {
	const jq = ( window as unknown as { jQuery?: ( el: unknown ) => { on: ( ev: string, fn: () => void ) => void } } ).jQuery;
	if ( jqBound || typeof jq !== 'function' ) return;
	jqBound = true;
	// Carrito de WooCommerce y favoritos de YITH / TI Wishlist.
	jq( doc.body ).on( 'added_to_cart removed_from_cart updated_cart_totals wc_fragments_refreshed added_to_wishlist removed_from_wishlist tinvwl_wishlist_ajax_response', () => setTimeout( updateCart, 50 ) );
};
bindJq();
addEventListener( 'load', bindJq, { once: true } );
addEventListener( 'pointerdown', bindJq, { once: true, passive: true } );

/**
 * Cada parte arranca por separado: un fallo en una no deja sin funcionar a las demás.
 * La vista previa en vivo la vuelve a llamar tras cambiar los nodos (immMenu.r): solo se inician
 * los diálogos nuevos (los ya iniciados llevan .imm-js o closedby).
 */
let drawerReady = false;
let searchReady = false;
function boot(): void {
	drawer = own( DRAWER );
	search = own( SEARCH );
	for ( const fn of [
		() => drawer && ! drawer.classList.contains( 'imm-js' ) && ( initDrawer( drawer ), ( drawerReady = true ) ),
		() => search && ! search.hasAttribute( 'closedby' ) && ( initSearch( search ), ( searchReady = true ) ),
		updateCart,
		initHideOnScroll,
		initKeyboardWatch,
		// Ficha de producto (barra de compra o cabecera sobre las fotos), listado y franja de anuncio.
		() => {
			for ( const [ sel, name ] of [ [ 'product],[data-imm-ph', 'product' ], [ 'listing', 'listing' ], [ 'ann', 'announce' ], [ 'do=share', 'actions' ], [ 'spy', 'spy' ] ] as const )
				if ( qs( `[data-imm-${ sel }]` ) ) lazy( name ).then( ( m ) => m.start() ).catch( () => {} );
		},
	] ) {
		try {
			fn();
		} catch ( err ) {
			console.error( err );
		}
	}
}
boot();

( window as unknown as { immMenu: unknown } ).immMenu = {
	open: () => open( null ),
	close: () => drawer && hide( drawer ),
	goTo: ( id: string ) => goTo( id ),
	search: () => openSearch( null ),
	r: boot,
};
