import { CopyCode, Gallery, PageHeader, Range, Row, Section, Segmented, StartWith, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { Input, NumberInput } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { useRouter } from '@/lib/router';
import { setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { Profile } from '@/lib/types';
import { cn } from '@/lib/utils';

type Layout = Profile[ 'desktop' ][ 'layout' ];

const LAYOUTS: { value: Profile[ 'desktop' ][ 'layout' ]; title: string; brands: string; text: string }[] = [
	{ value: 'panel', title: __( 'Panel' ), brands: 'Amazon, Walmart', text: __( 'El mismo panel del celular, con su ancho de escritorio. Los submenús se deslizan con la flecha de regreso.' ) },
	{ value: 'cascade', title: __( 'Cascada' ), brands: 'Falabella, Mercado Libre', text: __( 'Las categorías quedan a la izquierda y, al pasar el mouse, sus subcategorías se abren en una columna ancha a la derecha, agrupadas.' ) },
];

/**
 * Escritorio: el mismo menú en computadores. Amazon y Walmart abren el mismo panel del celular con un
 * botón «☰ Todo» en la cabecera; Falabella y Mercado Libre muestran la lista de categorías y, al pasar
 * el mouse, sus subcategorías en una columna ancha a la derecha.
 */
export function DesktopScreen() {
	const profile = useActiveProfile();
	const env = useStore( ( s ) => s.env );
	const settings = useStore( ( s ) => s.settings );
	const go = useRouter( ( s ) => s.go );
	if ( ! profile ) {
		return null;
	}
	const k = profile.desktop;
	const set = ( path: string[], value: unknown ) => setProfile( [ 'desktop', ...path ], value );
	const mode = profile.drawer.submenu_mode;
	const columns = mode === 'two_pane' || mode === 'tabs';
	const cascadeOk = mode === 'slide' || mode === 'grid';
	const bp = settings?.breakpoint ?? 1024;

	return (
		<>
			<PageHeader
				title={ __( 'Escritorio' ) }
				description={ __( 'El mismo menú también en computadores, con un botón como el «☰ Todo» de Amazon o el «Menú» de Falabella.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				<Section title={ __( 'Menú en escritorio' ) }>
					<ToggleRow
						label={ __( 'Usar el menú también en escritorio' ) }
						hint={ `${ __( 'Escritorio = pantallas de más de' ) } ${ bp } px (${ __( 'se cambia en Ajustes' ) }). ${ __( 'Sin activar, el panel se abre en escritorio solo con el bloque o el shortcode, con el ancho del celular.' ) }` }
						checked={ k.enabled }
						onChange={ ( v ) => set( [ 'enabled' ], v ) }
					/>
					{ k.enabled && ! k.floating && ! k.selector && ! ( k.bar.enabled && k.bar.button ) && (
						<div className="imm:flex imm:flex-col imm:items-start imm:gap-2 imm:px-5 imm:py-4">
							<Notice level="warning">
								{ __( 'Falta el botón que lo abre: en escritorio no aparece solo. Si ya pusiste el bloque, el shortcode o el widget de Elementor en tu cabecera, todo está listo; si no, usa el botón flotante, la barra horizontal o mira las opciones en «Botón para abrirlo».' ) }
							</Notice>
							<Button variant="outline" onClick={ () => set( [ 'floating' ], true ) }>
								{ __( 'Usar el botón flotante' ) }
							</Button>
						</div>
					) }
				</Section>

				{ ! k.enabled && (
					<StartWith>
						<div className="imm:grid imm:gap-3 imm:px-5 imm:py-4 imm:sm:grid-cols-2">
							{ LAYOUTS.map( ( l ) => (
								<LayoutCard
									key={ l.value }
									{ ...l }
									disabled={ l.value === 'cascade' && ! cascadeOk }
									onPick={ ( v ) => {
										set( [ 'layout' ], v );
										set( [ 'enabled' ], true );
									} }
								/>
							) ) }
						</div>
					</StartWith>
				) }
				{ k.enabled && (
					<>
						<Section title={ __( 'Estilo' ) } description={ __( 'Cómo se ve el panel en pantallas grandes. En el celular no cambia nada.' ) }>
							<div className="imm:grid imm:gap-3 imm:px-5 imm:py-4 imm:sm:grid-cols-2">
								{ LAYOUTS.map( ( l ) => (
									<LayoutCard key={ l.value } { ...l } current={ k.layout } onPick={ ( v ) => set( [ 'layout' ], v ) } disabled={ l.value === 'cascade' && ! cascadeOk } />
								) ) }
							</div>
							{ columns && (
								<div className="imm:px-5 imm:pb-4">
									<Notice level="info">{ __( 'Tu panel usa «dos columnas»: en escritorio ya se ve como Falabella o Temu (categorías a la izquierda y subcategorías con fotos a la derecha). Dale un ancho de 640 px o más.' ) }</Notice>
								</div>
							) }
							{ ! cascadeOk && ! columns && (
								<div className="imm:px-5 imm:pb-4">
									<Notice level="info">{ __( 'La cascada necesita el modo de submenús «deslizante» o «rejilla» (Panel lateral → Submenús).' ) }</Notice>
								</div>
							) }
							<Row label={ __( 'Ancho del panel' ) } hint={ columns ? __( 'Con dos columnas: 640 px o más.' ) : __( 'Amazon usa unos 365 px.' ) }>
								<Range value={ k.width } min={ 280 } max={ 640 } step={ 10 } unit="px" onChange={ ( v ) => set( [ 'width' ], v ) } />
							</Row>
							{ k.layout === 'cascade' && cascadeOk && (
								<Row label={ __( 'Ancho de la columna de subcategorías' ) } hint={ __( 'Con 600 px o más las subcategorías se reparten en varias columnas.' ) }>
									<Range value={ k.flyout } min={ 320 } max={ 1000 } step={ 20 } unit="px" onChange={ ( v ) => set( [ 'flyout' ], v ) } />
								</Row>
							) }
							{ ( ( k.layout === 'cascade' && cascadeOk ) || columns ) && (
								<ToggleRow label={ __( 'Abrir al pasar el mouse' ) } hint={ __( 'Como Falabella. Con clic o con el teclado (flecha derecha) también se abre.' ) } checked={ k.hover } onChange={ ( v ) => set( [ 'hover' ], v ) } />
							) }
						</Section>

						{ k.layout === 'cascade' && cascadeOk && <CascadeDesign profile={ profile } /> }

						<Section title={ __( 'Botón para abrirlo' ) } description={ __( 'En escritorio el botón va en la cabecera de tu sitio, junto al logo o al menú, como en Amazon.' ) }>
							<div className="imm:flex imm:flex-col imm:gap-2 imm:px-5 imm:py-4">
								<p className="imm:text-[13px] imm:text-zinc-600">
									{ __( 'Opción 1 (recomendada): el bloque «Botón de Imagina Menu» en la plantilla de la cabecera (en «Mostrar en» elige «Solo escritorio»), o este shortcode en Elementor, Greenshift o tu constructor de cabeceras:' ) }
								</p>
								<CopyCode code={ '[imagina_menu_toggle label="Todo" only="desktop"]' } />
								<CopyCode code={ '[imagina_menu_toggle label="Categorías" style="solid" only="desktop"]' } />
								<p className="imm:text-xs imm:text-zinc-500">{ __( 'style: vacío (toma el color de tu cabecera), "solid" (relleno) u "outline" (con borde). only: "desktop" o "mobile".' ) }</p>
							</div>
							<Row
								label={ __( 'Opción 2: un elemento de tu tema' ) }
								hint={ __( 'Por ejemplo el ítem «Categorías» de tu menú principal: en Apariencia → Menús dale la clase CSS imm-open y escribe aquí .imm-open > a. Al hacer clic se abre este panel.' ) }
								stacked
							>
								<Input value={ k.selector } disabled={ env?.can_edit_css === false } onChange={ ( e ) => set( [ 'selector' ], e.target.value ) } placeholder=".imm-open > a" className="imm:font-mono imm:text-xs" />
								{ env?.can_edit_css === false && <p className="imm:text-[12px] imm:text-amber-700">{ __( 'Solo un administrador puede cambiar esto: afecta a todo el sitio, igual que el «CSS adicional» de WordPress.' ) }</p> }
							</Row>
							<ToggleRow label={ __( 'Opción 3: botón flotante también en escritorio' ) } hint={ __( 'El mismo del celular (Panel lateral → Botón). Útil si no puedes editar la cabecera.' ) } checked={ k.floating } onChange={ ( v ) => set( [ 'floating' ], v ) } />
						</Section>

						<HeaderBar profile={ profile } />

						<Section title={ __( 'Barra inferior' ) }>
							<ToggleRow label={ __( 'Mostrarla también en escritorio' ) } hint={ __( 'Las apps no la usan en pantallas grandes; normalmente se deja apagada.' ) } checked={ k.bottom_bar } onChange={ ( v ) => set( [ 'bottom_bar' ], v ) } />
						</Section>

						<p className="imm:text-xs imm:text-zinc-500">
							{ __( 'Mira el resultado en la vista previa con «Escritorio».' ) }{ ' ' }
							<button type="button" className="imm:underline" onClick={ () => go( 'ajustes' ) }>
								{ __( 'Cambiar el ancho de corte' ) }
							</button>
						</p>
					</>
				) }
			</div>
		</>
	);
}

function LayoutCard( { value, current, title, brands, text, onPick, disabled = false }: { value: Layout; current?: Layout; title: string; brands: string; text: string; onPick: ( v: Layout ) => void; disabled?: boolean } ) {
	const on = value === current;
	return (
		<button
			type="button"
			disabled={ disabled }
			aria-pressed={ on }
			onClick={ () => onPick( value ) }
			className={ cn(
				'imm:flex imm:flex-col imm:gap-3 imm:rounded-lg imm:border imm:p-3 imm:text-left imm:transition',
				on ? 'imm:border-zinc-900 imm:ring-1 imm:ring-zinc-900' : 'imm:border-zinc-200 imm:hover:border-zinc-300',
				disabled && 'imm:cursor-not-allowed imm:opacity-50'
			) }
		>
			<Sketch kind={ value } />
			<span>
				<span className="imm:block imm:text-[13px] imm:font-semibold imm:text-zinc-900">
					{ title } <span className="imm:font-normal imm:text-zinc-500">· { brands }</span>
				</span>
				<span className="imm:mt-1 imm:block imm:text-xs imm:leading-relaxed imm:text-zinc-600">{ text }</span>
			</span>
		</button>
	);
}

/** Boceto de una pantalla de escritorio con el panel abierto. */
function Sketch( { kind }: { kind: Layout } ) {
	const rows = [ 0, 1, 2, 3, 4, 5 ];
	return (
		<svg viewBox="0 0 240 120" className="imm:w-full imm:rounded-md imm:bg-zinc-100" aria-hidden>
			<rect x="0" y="0" width="240" height="14" fill="#18181b" />
			<rect x="8" y="4" width="22" height="6" rx="2" fill="#fafafa" />
			<rect x="0" y="14" width="240" height="106" fill="#d4d4d8" opacity=".6" />
			<rect x="0" y="0" width="70" height="120" fill="#fff" />
			<rect x="8" y="8" width="40" height="8" rx="2" fill="#18181b" />
			{ rows.map( ( i ) => (
				<g key={ i }>
					<rect x="8" y={ 26 + i * 14 } width={ 44 - ( i % 3 ) * 6 } height="5" rx="2" fill={ kind === 'cascade' && i === 1 ? '#f97316' : '#a1a1aa' } />
					<rect x="60" y={ 26 + i * 14 } width="4" height="5" rx="1" fill="#d4d4d8" />
				</g>
			) ) }
			{ kind === 'cascade' && (
				<g>
					<rect x="70" y="0" width="120" height="120" fill="#fff" />
					<rect x="70" y="0" width="1" height="120" fill="#e4e4e7" />
					<rect x="80" y="10" width="50" height="7" rx="2" fill="#18181b" />
					{ [ 0, 1 ].map( ( c ) =>
						[ 0, 1, 2, 3, 4 ].map( ( i ) => (
							<rect key={ `${ c }-${ i }` } x={ 80 + c * 55 } y={ 28 + i * 16 } width={ i === 0 ? 34 : 42 - ( i % 2 ) * 10 } height="5" rx="2" fill={ i === 0 ? '#3f3f46' : '#a1a1aa' } />
						) )
					) }
				</g>
			) }
		</svg>
	);
}

type BarStyle = Profile[ 'desktop' ][ 'bar' ][ 'style' ];

const BAR_STYLES: { id: BarStyle; name: string; hint: string }[] = [
	{ id: 'plain', name: __( 'Como la página' ), hint: __( 'Sin fondo propio, con una línea debajo.' ) },
	{ id: 'header', name: __( 'Como la cabecera del panel' ), hint: __( 'Con los colores de Diseño → Cabecera, como Amazon.' ) },
	{ id: 'accent', name: __( 'De tu color' ), hint: __( 'Con el color principal de tu marca.' ) },
];

/** Barra horizontal bajo la cabecera del tema: «☰ Todo» y las categorías del primer nivel como enlaces. */
function HeaderBar( { profile }: { profile: Profile } ) {
	const env = useStore( ( s ) => s.env );
	const b = profile.desktop.bar;
	const set = ( key: keyof typeof b, value: unknown ) => setProfile( [ 'desktop', 'bar', key ], value );
	const known = env?.theme.hbar !== false;
	return (
		<Section title={ __( 'Barra horizontal de categorías' ) } description={ __( 'Una fila debajo de la cabecera con «☰ Todo» y las categorías de tu menú, como Amazon o Falabella. Solo en escritorio.' ) }>
			<ToggleRow label={ __( 'Mostrar la barra' ) } hint={ __( 'Usa los ítems del primer nivel del mismo menú: no hay que armar otro.' ) } checked={ b.enabled } onChange={ ( v ) => set( 'enabled', v ) } />
			{ b.enabled && (
				<>
					{ b.place === 'auto' && ! known && (
						<div className="imm:px-5 imm:py-4">
							<Notice level="warning">{ `${ __( 'No sabemos dónde termina la cabecera de tu tema' ) } (${ env?.theme.name ?? '' }). ${ __( 'Elige «Con un shortcode» y ponlo debajo de la cabecera.' ) }` }</Notice>
						</div>
					) }
					<Gallery items={ BAR_STYLES } isOn={ ( s ) => s.id === b.style } onPick={ ( s ) => set( 'style', s.id ) } art={ ( s ) => <BarMock profile={ profile } kind={ s.id } /> } />
					<ToggleRow label={ __( 'Botón «☰ Todo» al inicio' ) } hint={ __( 'Abre el panel completo.' ) } checked={ b.button } onChange={ ( v ) => set( 'button', v ) } />
					{ b.button && (
						<Row label={ __( 'Texto del botón' ) }>
							<Input value={ b.label } maxLength={ 30 } aria-label={ __( 'Texto del botón' ) } onChange={ ( e ) => set( 'label', e.target.value ) } placeholder={ __( 'Todo' ) } />
						</Row>
					) }
					<ToggleRow label={ __( 'Subcategorías en un desplegable' ) } hint={ __( 'Al pasar el mouse, con un clic en la flecha o con el teclado.' ) } checked={ b.dropdown } onChange={ ( v ) => set( 'dropdown', v ) } />
					<Row label={ __( 'Alineación' ) }>
						<Segmented value={ b.align } onChange={ ( v ) => set( 'align', v ) } options={ [ { value: 'start', label: __( 'Al inicio' ) }, { value: 'center', label: __( 'Centrada' ) } ] } />
					</Row>
					<Row label={ __( 'Ancho del contenido' ) } hint={ __( '0 = el ancho de tu sitio (1280 px si el tema no lo dice).' ) }>
						<NumberInput value={ b.width } min={ 0 } max={ 2400 } onChange={ ( v ) => set( 'width', v ) } aria-label={ __( 'Ancho del contenido' ) } />
					</Row>
					<Row label={ __( 'Dónde va' ) } hint={ b.place === 'auto' ? __( 'Justo debajo de la cabecera de tu tema.' ) : __( 'Pon este shortcode debajo de la cabecera, en tu constructor o en la plantilla:' ) }>
						<Segmented value={ b.place } onChange={ ( v ) => set( 'place', v ) } options={ [ { value: 'auto', label: __( 'Automático' ) }, { value: 'shortcode', label: __( 'Con un shortcode' ) } ] } />
					</Row>
					{ b.place === 'shortcode' && (
						<div className="imm:px-5 imm:pb-4">
							<CopyCode code="[imagina_menu_bar]" />
						</div>
					) }
					<Row label={ __( 'Ocultar el menú de tu tema en escritorio' ) } hint={ __( 'Opcional: el selector CSS de tu menú principal, para no ver dos. Por ejemplo .main-navigation' ) } stacked>
						<Input value={ b.hide } disabled={ env?.can_edit_css === false } aria-label={ __( 'Selector del menú de tu tema' ) } onChange={ ( e ) => set( 'hide', e.target.value ) } placeholder=".main-navigation" className="imm:font-mono imm:text-xs" />
						{ env?.can_edit_css === false && <p className="imm:text-[12px] imm:text-amber-700">{ __( 'Solo un administrador puede cambiar esto: afecta a todo el sitio, igual que el «CSS adicional» de WordPress.' ) }</p> }
					</Row>
				</>
			) }
		</Section>
	);
}

/** Miniatura: la cabecera del sitio y, debajo, la barra con sus colores. */
function BarMock( { profile, kind }: { profile: Profile; kind: BarStyle } ) {
	const c = ( key: string, f: string ) => String( profile.design.tokens[ key ] ?? f );
	const bg = kind === 'header' ? c( 'head_bg', '#18181b' ) : kind === 'accent' ? c( 'accent', '#f97316' ) : '#ffffff';
	const fg = kind === 'header' ? c( 'head_fg', '#ffffff' ) : kind === 'accent' ? c( 'accent_fg', '#18181b' ) : '#3f3f46';
	return (
		<span className="imm:block imm:h-20 imm:overflow-hidden imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-zinc-50" aria-hidden>
			<span className="imm:flex imm:h-7 imm:items-center imm:justify-between imm:bg-white imm:px-3">
				<span className="imm:block imm:h-2 imm:w-10 imm:rounded-full imm:bg-zinc-800" />
				<span className="imm:block imm:h-2 imm:w-16 imm:rounded-full imm:bg-zinc-200" />
			</span>
			<span className="imm:flex imm:h-6 imm:items-center imm:gap-2 imm:px-3" style={ { background: bg, color: fg, borderBottom: kind === 'plain' ? '1px solid #e4e4e7' : undefined } }>
				<span className="imm:flex imm:flex-col imm:gap-[2px]">
					{ [ 0, 1, 2 ].map( ( i ) => (
						<span key={ i } className="imm:block imm:h-px imm:w-2.5" style={ { background: 'currentColor' } } />
					) ) }
				</span>
				{ [ 18, 24, 16, 22 ].map( ( w, i ) => (
					<span key={ i } className="imm:block imm:h-1 imm:rounded-full" style={ { width: w, background: 'currentColor', opacity: i ? 0.65 : 1 } } />
				) ) }
			</span>
		</span>
	);
}

type CascadeLook = Pick<Profile[ 'desktop' ], 'columns' | 'headings' | 'groups' | 'active' | 'images' | 'view_all'>;

/** Plantillas de la cascada: columnas, títulos de grupo, tarjetas, categoría abierta, imágenes y «Ver todo». */
const CASCADE_TEMPLATES: { id: string; name: string; hint: string; d: CascadeLook }[] = [
	{ id: 'classic', name: __( 'Clásico' ), hint: __( 'Títulos en negrita y enlaces debajo.' ), d: { columns: 'auto', headings: 'bold', groups: 'plain', active: 'tint', images: false, view_all: 'top' } },
	{ id: 'departments', name: __( 'Departamentos' ), hint: __( 'Tres columnas, títulos de color y una barra en la categoría.' ), d: { columns: '3', headings: 'accent', groups: 'plain', active: 'bar', images: false, view_all: 'top' } },
	{ id: 'cards', name: __( 'Tarjetas' ), hint: __( 'Cada grupo en una tarjeta suave.' ), d: { columns: 'auto', headings: 'bold', groups: 'cards', active: 'tint', images: false, view_all: 'top' } },
	{ id: 'compact', name: __( 'Compacto' ), hint: __( 'Cuatro columnas, títulos en mayúsculas.' ), d: { columns: '4', headings: 'caps', groups: 'plain', active: 'bar', images: false, view_all: 'top' } },
	{ id: 'images', name: __( 'Con imágenes' ), hint: __( 'La imagen de cada subcategoría junto a su título.' ), d: { columns: 'auto', headings: 'bold', groups: 'plain', active: 'tint', images: true, view_all: 'top' } },
	{ id: 'featured', name: __( 'Destacado' ), hint: __( 'Categoría abierta rellena y grupos en tarjetas.' ), d: { columns: 'auto', headings: 'accent', groups: 'cards', active: 'solid', images: false, view_all: 'bottom' } },
];

const sameLook = ( a: CascadeLook, b: CascadeLook ) => ( Object.keys( b ) as ( keyof CascadeLook )[] ).every( ( key ) => a[ key ] === b[ key ] );

/** Diseño de la cascada: galería de plantillas y ajustes sueltos. */
function CascadeDesign( { profile }: { profile: Profile } ) {
	const k = profile.desktop;
	const set = ( key: keyof CascadeLook, value: unknown ) => setProfile( [ 'desktop', key ], value );
	const apply = ( d: CascadeLook ) => {
		for ( const [ key, value ] of Object.entries( d ) ) {
			setProfile( [ 'desktop', key ], value );
		}
	};
	return (
		<Section title={ __( 'Diseño de la cascada' ) } description={ __( 'La columna de subcategorías: un mega menú con el nombre de la categoría, «Ver todo» y los grupos con sus enlaces. Se ven con tus colores.' ) }>
			<Gallery
				items={ CASCADE_TEMPLATES }
				isOn={ ( tpl ) => sameLook( k, tpl.d ) }
				onPick={ ( tpl ) => apply( tpl.d ) }
				art={ ( tpl ) => <CascadeMock profile={ profile } look={ tpl.d } /> }
			/>
			<Row label={ __( 'Columnas' ) } hint={ __( 'Automáticas: tantas como quepan en el ancho de la columna.' ) }>
				<Segmented value={ k.columns } onChange={ ( v ) => set( 'columns', v ) } options={ [ { value: 'auto', label: __( 'Automáticas' ) }, { value: '2', label: '2' }, { value: '3', label: '3' }, { value: '4', label: '4' } ] } />
			</Row>
			<Row label={ __( 'Títulos de grupo' ) } hint={ __( 'Las subcategorías que tienen hijas, con sus enlaces debajo.' ) }>
				<Segmented value={ k.headings } onChange={ ( v ) => set( 'headings', v ) } options={ [ { value: 'bold', label: __( 'Negrita' ) }, { value: 'accent', label: __( 'De color' ) }, { value: 'caps', label: __( 'Mayúsculas' ) } ] } />
			</Row>
			<Row label={ __( 'Grupos' ) }>
				<Segmented value={ k.groups } onChange={ ( v ) => set( 'groups', v ) } options={ [ { value: 'plain', label: __( 'Simples' ) }, { value: 'cards', label: __( 'En tarjetas' ) } ] } />
			</Row>
			<Row label={ __( 'Categoría abierta' ) } hint={ __( 'Cómo se marca en la lista de la izquierda la categoría cuya columna se ve.' ) }>
				<Segmented value={ k.active } onChange={ ( v ) => set( 'active', v ) } options={ [ { value: 'tint', label: __( 'Fondo suave' ) }, { value: 'bar', label: __( 'Barra' ) }, { value: 'solid', label: __( 'Rellena' ) } ] } />
			</Row>
			<Row label={ __( '«Ver todo»' ) }>
				<Segmented value={ k.view_all } onChange={ ( v ) => set( 'view_all', v ) } options={ [ { value: 'top', label: __( 'Debajo del título' ) }, { value: 'bottom', label: __( 'Al final' ) } ] } />
			</Row>
			<ToggleRow label={ __( 'Imágenes de las subcategorías' ) } hint={ __( 'La imagen de cada subcategoría junto a su título (si tiene).' ) } checked={ k.images } onChange={ ( v ) => set( 'images', v ) } />
		</Section>
	);
}

/** Miniatura de la cascada: la lista a la izquierda y la columna de subcategorías, con los colores del diseño. */
function CascadeMock( { profile, look }: { profile: Profile; look: CascadeLook } ) {
	const tk = profile.design.tokens;
	const c = ( key: string, f: string ) => String( tk[ key ] ?? f );
	const fg = c( 'fg', '#18181b' );
	const muted = `color-mix(in srgb, ${ fg } 30%, ${ c( 'bg', '#ffffff' ) })`;
	const accent = c( 'accent', '#f97316' );
	const cols = look.columns === 'auto' ? 3 : Number( look.columns );
	const headColor = look.headings === 'accent' ? accent : fg;
	const viewAll = <span className="imm:block imm:h-1 imm:w-10 imm:rounded-full" style={ { background: accent } } />;
	return (
		<span className="imm:flex imm:h-28 imm:overflow-hidden imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-white" aria-hidden>
			<span className="imm:flex imm:w-[32%] imm:flex-col imm:gap-1 imm:border-r imm:border-zinc-200 imm:py-2">
				{ [ 0, 1, 2, 3, 4, 5 ].map( ( i ) => {
					const on = i === 1;
					const bg = on ? ( look.active === 'solid' ? accent : c( 'hover_bg', '#f4f5f7' ) ) : undefined;
					return (
						<span key={ i } className="imm:flex imm:h-3 imm:items-center imm:px-2" style={ { background: bg, boxShadow: on && look.active === 'bar' ? `inset 2px 0 0 ${ accent }` : undefined } }>
							<span className="imm:h-1 imm:rounded-full" style={ { width: `${ 60 - ( i % 3 ) * 12 }%`, background: on ? ( look.active === 'solid' ? c( 'accent_fg', '#18181b' ) : accent ) : muted } } />
						</span>
					);
				} ) }
			</span>
			<span className="imm:flex imm:flex-1 imm:flex-col imm:gap-1.5 imm:p-2">
				<span className="imm:block imm:h-1.5 imm:w-14 imm:rounded-full" style={ { background: fg } } />
				{ look.view_all === 'top' && viewAll }
				<span className="imm:block imm:h-px imm:bg-zinc-200" />
				<span className="imm:grid imm:gap-1" style={ { gridTemplateColumns: `repeat(${ cols }, minmax(0, 1fr))` } }>
					{ Array.from( { length: cols } ).map( ( _, g ) => (
						<span key={ g } className="imm:flex imm:flex-col imm:gap-[3px] imm:rounded" style={ { background: look.groups === 'cards' ? c( 'hover_bg', '#f4f5f7' ) : undefined, padding: look.groups === 'cards' ? 3 : 0 } }>
							<span className="imm:flex imm:items-center imm:gap-0.5">
								{ look.images && <span className="imm:size-2 imm:shrink-0 imm:rounded-full" style={ { background: muted } } /> }
								<span className="imm:block imm:rounded-full" style={ { height: look.headings === 'caps' ? 3 : 4, width: look.headings === 'caps' ? '70%' : '60%', background: headColor } } />
							</span>
							{ [ 0, 1, 2 ].map( ( i ) => (
								<span key={ i } className="imm:block imm:h-[3px] imm:rounded-full" style={ { width: `${ 80 - i * 15 }%`, background: muted } } />
							) ) }
						</span>
					) ) }
				</span>
				{ look.view_all === 'bottom' && (
					<>
						<span className="imm:mt-auto imm:block imm:h-px imm:bg-zinc-200" />
						{ viewAll }
					</>
				) }
			</span>
		</span>
	);
}
