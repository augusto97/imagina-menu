import { Plus } from 'lucide-react';
import { useState, type CSSProperties } from 'react';
import { ColorField } from '@/components/ColorField';
import { IconPicker } from '@/components/IconPicker';
import { IconView } from '@/components/IconView';
import { PagePicker } from '@/components/PagePicker';
import { RowActions } from '@/components/RowActions';
import { Empty, Gallery, LabeledInput, MockPage, PageHeader, Row, Section, Segmented, StartWith, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { Input, Select, Textarea } from '@/components/ui/input';
import { typeLabel, useContentTypes } from '@/lib/content';
import { __ } from '@/lib/i18n';
import { useRouter } from '@/lib/router';
import { newId, setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { ActionBar, ActionButton, ActionButtonType, Profile } from '@/lib/types';
import { cn } from '@/lib/utils';
import { ObjectSearch } from './builder/ObjectSearch';
import { ContrastRow } from './Design';

type Bar = Profile[ 'action_bar' ];
type Look = { shape: Bar[ 'shape' ]; name: boolean; buttons: Partial<ActionButton>[] };

const ACTIONS: { value: ActionButtonType; label: string; icon: string; hint: string }[] = [
	{ value: 'whatsapp', label: 'WhatsApp', icon: 'si-whatsapp', hint: __( 'Abre un chat con el nombre y el enlace de lo que está viendo.' ) },
	{ value: 'link', label: __( 'Enlace' ), icon: 'arrow-right', hint: __( 'Lleva a una página: cotizar, agendar, reservar.' ) },
	{ value: 'phone', label: __( 'Llamar' ), icon: 'phone', hint: __( 'Marca el número.' ) },
	{ value: 'map', label: __( 'Cómo llegar' ), icon: 'map-pin', hint: __( 'Abre el mapa del celular con la dirección.' ) },
	{ value: 'email', label: __( 'Correo' ), icon: 'mail', hint: __( 'Escribe un correo.' ) },
	{ value: 'share', label: __( 'Compartir' ), icon: 'share-2', hint: __( 'El menú de compartir del celular.' ) },
];

const MESSAGE = __( 'Hola, me interesa {titulo} {url}' );
const wa: Partial<ActionButton> = { action: 'whatsapp', style: 'main', label: __( 'Cotizar' ), message: MESSAGE };
const waIcon: Partial<ActionButton> = { action: 'whatsapp', style: 'icon', message: MESSAGE };
const call: Partial<ActionButton> = { action: 'phone', style: 'icon' };

/** Plantillas: qué botones lleva y su forma. */
const TEMPLATES: { id: string; name: string; hint: string; d: Look }[] = [
	{ id: 'quote', name: __( 'Cotizar y llamar' ), hint: __( 'El nombre, un botón grande y el teléfono.' ), d: { shape: 'bar', name: true, buttons: [ wa, call ] } },
	{ id: 'book', name: __( 'Agendar cita' ), hint: __( 'Lleva a tu página de citas; WhatsApp al lado.' ), d: { shape: 'bar', name: true, buttons: [ { action: 'link', style: 'main', label: __( 'Agendar cita' ), icon: 'calendar' }, waIcon ] } },
	{ id: 'two', name: __( 'Dos botones' ), hint: __( 'WhatsApp y llamar, sin el nombre.' ), d: { shape: 'bar', name: false, buttons: [ wa, { action: 'phone', style: 'alt', label: __( 'Llamar' ), icon: 'phone' } ] } },
	{ id: 'place', name: __( 'Sede o local' ), hint: __( 'Cómo llegar, llamar y WhatsApp.' ), d: { shape: 'bar', name: false, buttons: [ { action: 'map', style: 'main', label: __( 'Cómo llegar' ), icon: 'map-pin' }, call, waIcon ] } },
	{ id: 'island', name: __( 'Isla flotante' ), hint: __( 'Separada de los bordes.' ), d: { shape: 'floating', name: true, buttons: [ wa, call ] } },
	{ id: 'simple', name: __( 'Un botón' ), hint: __( 'Lo más claro: una sola acción.' ), d: { shape: 'bar', name: false, buttons: [ wa ] } },
];

const makeButton = ( b: Partial<ActionButton> ): ActionButton => ( { id: newId( 'ac_' ), action: 'link', style: 'main', label: '', icon: '', value: '', message: '', ...b } );

/** Barra de acción en cada servicio, proyecto, sede o página (celulares). */
export function ActionBarScreen() {
	const profile = useActiveProfile();
	const types = useContentTypes();
	const env = useStore( ( s ) => s.env );
	const go = useRouter( ( s ) => s.go );
	if ( ! profile ) {
		return null;
	}
	const a = profile.action_bar;
	const set = ( key: keyof Bar, value: unknown ) => setProfile( [ 'action_bar', key ], value );
	const free = types.find( ( t ) => ! [ 'post', 'page' ].includes( t.slug ) && ! a.items.some( ( b ) => b.types.includes( t.slug ) ) );
	const makeBar = ( d: Look ): ActionBar => ( { id: newId( 'ab_' ), types: free ? [ free.slug ] : [], pages: [], name: d.name, buttons: d.buttons.map( makeButton ) } );
	const start = ( d: Look ) => {
		set( 'shape', d.shape );
		// Si ya hay barras, el diseño cambia los botones de la primera y conserva dónde sale.
		set( 'items', a.items.length ? a.items.map( ( b, i ) => ( i ? b : { ...b, name: d.name, buttons: d.buttons.map( makeButton ) } ) ) : [ makeBar( d ) ] );
		set( 'enabled', true );
	};
	return (
		<>
			<PageHeader
				title={ __( 'Barra de acción' ) }
				description={ __( 'En cada servicio, proyecto, sede o página, en celulares: una barra con «Cotizar», «Agendar», llamar o WhatsApp con el nombre de lo que se está viendo. Es la barra de compra de los sitios que no son tienda.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				<Section title={ __( 'Barra de acción' ) }>
					<ToggleRow label={ __( 'Activar' ) } hint={ __( 'Solo en celulares y solo en lo que elijas abajo. En las demás páginas no carga nada.' ) } checked={ a.enabled } onChange={ ( v ) => ( v && ! a.items.length ? start( TEMPLATES[ 0 ]!.d ) : set( 'enabled', v ) ) } />
				</Section>
				{ ! a.enabled ? (
					<StartWith>
						<Gallery items={ TEMPLATES } isOn={ () => false } onPick={ ( tpl ) => start( tpl.d ) } art={ ( tpl ) => <ActionMock profile={ profile } look={ tpl.d } /> } />
					</StartWith>
				) : (
					<>
						{ a.items.map( ( bar, i ) => (
							<BarEditor key={ bar.id } profile={ profile } bar={ bar } at={ i } />
						) ) }
						{ a.items.length === 0 && <Empty title={ __( 'Aún no hay ninguna barra.' ) }>{ __( 'Añade una y elige dónde sale.' ) }</Empty> }
						<div className="imm:flex imm:items-center imm:gap-3">
							<Button size="sm" variant="outline" disabled={ a.items.length >= 5 } onClick={ () => set( 'items', [ ...a.items, makeBar( TEMPLATES[ 0 ]!.d ) ] ) }>
								<Plus aria-hidden />
								{ __( 'Añadir otra barra' ) }
							</Button>
							<span className="imm:text-xs imm:text-zinc-500">{ __( 'Por ejemplo, «Cotizar» en los servicios y «Cómo llegar» en las sedes. En cada página sale la primera que le toca.' ) }</span>
						</div>
						<Section title={ __( 'Diseño' ) }>
							<Row label={ __( 'Cuándo se ve' ) } hint={ a.bar === 'scroll' ? __( 'Arriba se ve la barra inferior; al bajar se cambia por esta y al subir vuelve. Sin barra inferior, queda fija.' ) : __( 'Reemplaza a la barra inferior en esas páginas, siempre visible.' ) }>
								<Segmented value={ a.bar } onChange={ ( v ) => set( 'bar', v ) } options={ [ { value: 'scroll', label: __( 'Al bajar' ) }, { value: 'always', label: __( 'Siempre' ) } ] } />
							</Row>
							<Row label={ __( 'Forma' ) }>
								<Segmented value={ a.shape } onChange={ ( v ) => set( 'shape', v ) } options={ [ { value: 'bar', label: __( 'Barra' ) }, { value: 'floating', label: __( 'Isla flotante' ) } ] } />
							</Row>
						</Section>
						<Section title={ __( 'Cabecera con volver y compartir' ) } description={ __( 'En esas mismas páginas, la barra superior se cambia por una con flecha para volver, el nombre de lo que se ve y compartir.' ) }>
							<Row label={ __( 'Cabecera' ) } hint={ a.header === 'transparent' ? __( 'Transparente sobre la foto de arriba, con los botones en círculos; al bajar se pone sólida. Úsala si cada página empieza con una foto grande.' ) : undefined }>
								<Segmented
									value={ profile.app_bar.enabled ? a.header : 'normal' }
									onChange={ ( v ) => set( 'header', v ) }
									options={ [
										{ value: 'normal', label: __( 'La de siempre' ) },
										{ value: 'solid', label: __( 'Con volver' ) },
										{ value: 'transparent', label: __( 'Sobre la foto' ) },
									] }
								/>
							</Row>
							{ ! profile.app_bar.enabled ? (
								<div className="imm:flex imm:flex-col imm:items-start imm:gap-2 imm:px-5 imm:py-4">
									<Notice level="info">{ __( 'Necesita la barra superior activa: la reemplaza en esas páginas.' ) }</Notice>
									<Button size="sm" variant="outline" onClick={ () => go( 'barra-superior' ) }>
										{ __( 'Ir a Barra superior' ) }
									</Button>
								</div>
							) : (
								a.header !== 'normal' && (
									<>
										<ToggleRow label={ __( 'Nombre de lo que se ve' ) } checked={ a.title } onChange={ ( v ) => set( 'title', v ) } />
										<ToggleRow label={ __( 'Botón compartir' ) } checked={ a.share } onChange={ ( v ) => set( 'share', v ) } />
									</>
								)
							) }
						</Section>
						<Colors profile={ profile } />
						{ ! env?.woo && a.items.some( ( b ) => b.types.includes( 'post' ) ) && (
							<Notice level="info">{ __( 'En las entradas del blog, una barra fija puede estorbar la lectura: compartir en la barra inferior suele funcionar mejor.' ) }</Notice>
						) }
					</>
				) }
			</div>
		</>
	);
}

/** Una barra: dónde sale y sus botones. */
function BarEditor( { profile, bar, at }: { profile: Profile; bar: ActionBar; at: number } ) {
	const env = useStore( ( s ) => s.env );
	const types = useContentTypes();
	const list = profile.action_bar.items;
	const [ open, setOpen ] = useState( '' );
	const patch = ( p: Partial<ActionBar> ) => setProfile( [ 'action_bar', 'items', at ], { ...bar, ...p } );
	const patchButton = ( i: number, p: Partial<ActionButton> ) => patch( { buttons: bar.buttons.map( ( b, j ) => ( j === i ? { ...b, ...p } : b ) ) } );
	const where = bar.types.map( ( t ) => typeLabel( env, t ) );
	const title = where.length || bar.pages.length ? [ ...where, ...( bar.pages.length ? [ `${ bar.pages.length } ${ bar.pages.length === 1 ? __( 'página' ) : __( 'páginas' ) }` ] : [] ) ].join( ', ' ) : __( 'Elige dónde sale' );
	const big = bar.buttons.filter( ( b ) => b.style !== 'icon' ).length;
	const icons = bar.buttons.length - big;
	return (
		<section className="imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:shadow-xs">
			<header className="imm:flex imm:items-center imm:justify-between imm:gap-3 imm:border-b imm:border-zinc-100 imm:px-5 imm:py-3">
				<h2 className="imm:min-w-0 imm:truncate imm:text-sm imm:font-semibold imm:text-zinc-900">{ title }</h2>
				<RowActions list={ list } at={ at } name={ `${ __( 'barra' ) }: ${ title }` } onChange={ ( next ) => setProfile( [ 'action_bar', 'items' ], next ) } />
			</header>
			<div className="imm:divide-y imm:divide-zinc-100">
				<Row label={ __( 'En todo el contenido de' ) } hint={ __( 'Cada página de estos tipos.' ) } stacked>
					<div className="imm:flex imm:flex-wrap imm:gap-2">
						{ types.map( ( t ) => {
							const on = bar.types.includes( t.slug );
							return (
								<button
									key={ t.slug }
									type="button"
									aria-pressed={ on }
									onClick={ () => patch( { types: on ? bar.types.filter( ( x ) => x !== t.slug ) : [ ...bar.types, t.slug ] } ) }
									className={ cn( 'imm:rounded-full imm:border imm:px-3 imm:py-1 imm:text-xs imm:font-medium', on ? 'imm:border-zinc-900 imm:bg-zinc-900 imm:text-white' : 'imm:border-zinc-200 imm:bg-white imm:text-zinc-700 imm:hover:bg-zinc-50' ) }
								>
									{ t.label }
								</button>
							);
						} ) }
					</div>
				</Row>
				<Row label={ __( 'O solo en estas páginas' ) } hint={ __( 'Con todo lo que tengan dentro: elige «Servicios» y sale en cada servicio.' ) } stacked>
					<PagePicker value={ bar.pages } onChange={ ( pages ) => patch( { pages } ) } />
				</Row>
				{ ! bar.types.length && ! bar.pages.length && (
					<div className="imm:px-5 imm:py-3">
						<Notice level="warning">{ __( 'Sin elegir dónde, esta barra no sale en ninguna parte.' ) }</Notice>
					</div>
				) }
				<ToggleRow label={ __( 'Nombre de lo que se ve' ) } hint={ __( 'A la izquierda de los botones, para que quede claro qué se cotiza.' ) } checked={ bar.name } onChange={ ( name ) => patch( { name } ) } />
				{ bar.buttons.map( ( b, i ) => (
					<ButtonRow key={ b.id } profile={ profile } button={ b } list={ bar.buttons } at={ i } open={ open === b.id } onToggle={ () => setOpen( open === b.id ? '' : b.id ) } onChange={ ( p ) => patchButton( i, p ) } onList={ ( buttons ) => patch( { buttons } ) } />
				) ) }
				<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-3 imm:px-5 imm:py-3">
					<Button
						size="sm"
						variant="outline"
						disabled={ big >= 2 }
						onClick={ () => {
							const b = makeButton( { action: 'link', style: big ? 'alt' : 'main', label: __( 'Más información' ) } );
							patch( { buttons: [ ...bar.buttons, b ] } );
							setOpen( b.id );
						} }
					>
						<Plus aria-hidden />
						{ __( 'Botón' ) }
					</Button>
					<Button
						size="sm"
						variant="outline"
						disabled={ icons >= 2 }
						onClick={ () => {
							const b = makeButton( bar.buttons.some( ( x ) => x.action === 'phone' ) ? waIcon : call );
							patch( { buttons: [ ...bar.buttons, b ] } );
							setOpen( b.id );
						} }
					>
						<Plus aria-hidden />
						{ __( 'Icono' ) }
					</Button>
					<span className="imm:text-xs imm:text-zinc-500">{ __( 'Hasta dos botones y dos iconos.' ) }</span>
				</div>
				{ bar.name && big > 1 && icons > 0 && (
					<div className="imm:px-5 imm:py-3">
						<Notice level="warning">{ __( 'Muchos elementos para un celular pequeño: quita el nombre, un icono o el segundo botón.' ) }</Notice>
					</div>
				) }
			</div>
		</section>
	);
}

const VALUE: Record<Exclude<ActionButtonType, 'share'>, { label: string; placeholder: string; hint: string }> = {
	link: { label: __( 'Enlace' ), placeholder: '/cotizar/?servicio={titulo}', hint: __( 'Una página o una dirección completa.' ) },
	whatsapp: { label: __( 'Número' ), placeholder: '573001234567', hint: __( 'Vacío: el de WhatsApp del panel.' ) },
	phone: { label: __( 'Número' ), placeholder: '573001234567', hint: __( 'Vacío: el de «Llamar» del panel.' ) },
	map: { label: __( 'Dirección o enlace del mapa' ), placeholder: '{campo:direccion}', hint: __( 'La dirección escrita o el enlace de Google Maps.' ) },
	email: { label: __( 'Correo' ), placeholder: 'hola@ejemplo.com', hint: '' },
};

function ButtonRow( {
	profile,
	button: b,
	list,
	at,
	open,
	onToggle,
	onChange,
	onList,
}: {
	profile: Profile;
	button: ActionButton;
	list: ActionButton[];
	at: number;
	open: boolean;
	onToggle: () => void;
	onChange: ( p: Partial<ActionButton> ) => void;
	onList: ( list: ActionButton[] ) => void;
} ) {
	const [ searching, setSearching ] = useState( false );
	const info = ACTIONS.find( ( x ) => x.value === b.action ) ?? ACTIONS[ 0 ]!;
	const icon = b.style === 'icon';
	const name = b.label.trim() || info.label;
	const fallback = b.action === 'whatsapp' ? profile.drawer.whatsapp.number : b.action === 'phone' ? profile.drawer.call.number : '';
	const missing = b.action !== 'share' && ! b.value.trim() && ! fallback;
	const field = b.action === 'share' ? null : VALUE[ b.action ];
	return (
		<div className="imm:px-5 imm:py-3">
			<div className="imm:flex imm:items-center imm:gap-3">
				<button type="button" onClick={ onToggle } aria-expanded={ open } className="imm:flex imm:min-w-0 imm:flex-1 imm:items-center imm:gap-3 imm:text-left">
					{ icon ? (
						<span className="imm:flex imm:size-8 imm:shrink-0 imm:items-center imm:justify-center imm:rounded-full imm:bg-zinc-100 imm:text-zinc-800">
							<IconView name={ b.icon || info.icon } className="imm:size-4" />
						</span>
					) : (
						<span className={ cn( 'imm:inline-flex imm:h-8 imm:max-w-40 imm:shrink-0 imm:items-center imm:gap-1.5 imm:rounded-lg imm:px-3 imm:text-xs imm:font-semibold', b.style === 'main' ? 'imm:bg-zinc-900 imm:text-white' : 'imm:border imm:border-zinc-300 imm:text-zinc-800' ) }>
							{ b.icon && <IconView name={ b.icon } className="imm:size-3.5" /> }
							<span className="imm:truncate">{ name }</span>
						</span>
					) }
					<span className="imm:min-w-0">
						<span className="imm:block imm:truncate imm:text-[13px] imm:font-medium imm:text-zinc-800">{ info.label }</span>
						<span className={ cn( 'imm:block imm:truncate imm:text-xs', missing ? 'imm:text-amber-700' : 'imm:text-zinc-500' ) }>
							{ missing ? ( b.action === 'link' || b.action === 'map' ? __( 'Falta a dónde lleva: no se muestra.' ) : __( 'Falta el dato: no se muestra.' ) ) : icon ? __( 'Icono' ) : b.style === 'main' ? __( 'Botón principal' ) : __( 'Segundo botón' ) }
						</span>
					</span>
				</button>
				<RowActions list={ list } at={ at } name={ name } onChange={ onList } />
			</div>
			{ open && (
				<div className="imm:mt-3 imm:grid imm:gap-3 imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-zinc-50/60 imm:p-3 imm:sm:grid-cols-2">
					<label className="imm:flex imm:flex-col imm:gap-1.5">
						<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Acción' ) }</span>
						<Select
							value={ b.action }
							onChange={ ( e ) => {
								const action = e.target.value as ActionButtonType;
								const phones = [ 'whatsapp', 'phone' ];
								onChange( {
									action,
									icon: '',
									style: action === 'share' ? 'icon' : b.style,
									value: phones.includes( action ) && phones.includes( b.action ) ? b.value : '',
									message: action === 'whatsapp' || action === 'email' ? b.message || MESSAGE : '',
								} );
							} }
						>
							{ ACTIONS.map( ( x ) => (
								<option key={ x.value } value={ x.value } disabled={ x.value === 'share' && ! icon && list.filter( ( y ) => y.style === 'icon' ).length >= 2 }>
									{ x.label }
								</option>
							) ) }
						</Select>
						<span className="imm:text-[11px] imm:leading-snug imm:text-zinc-500">{ info.hint }</span>
					</label>
					{ ! icon && (
						<LabeledInput label={ __( 'Texto' ) } value={ b.label } placeholder={ info.label } onChange={ ( label ) => onChange( { label } ) } />
					) }
					<div className="imm:flex imm:flex-col imm:gap-1.5">
						<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Icono' ) }</span>
						<IconPicker value={ b.icon || ( icon ? info.icon : '' ) } allowEmpty={ ! icon } onChange={ ( v ) => onChange( { icon: v } ) } />
					</div>
					{ field && (
						<label className="imm:flex imm:flex-col imm:gap-1.5 imm:sm:col-span-2">
							<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ field.label }</span>
							<div className="imm:flex imm:gap-2">
								<Input value={ b.value } placeholder={ fallback || field.placeholder } className="imm:font-mono imm:text-xs" onChange={ ( e ) => onChange( { value: e.target.value } ) } />
								{ b.action === 'link' && (
									<Button type="button" variant="outline" onClick={ () => setSearching( true ) }>
										{ __( 'Buscar página' ) }
									</Button>
								) }
							</div>
							<span className="imm:text-[11px] imm:leading-snug imm:text-zinc-500">
								{ field.hint } { __( 'Si cada página tiene su propio dato en un campo personalizado (ACF, JetEngine), escribe {campo:nombre}; donde esté vacío, el botón no sale.' ) }
							</span>
							{ b.action === 'link' && <ObjectSearch open={ searching } onOpenChange={ setSearching } onPick={ ( r ) => onChange( { value: r.url } ) } /> }
						</label>
					) }
					{ ( b.action === 'whatsapp' || b.action === 'email' ) && (
						<label className="imm:flex imm:flex-col imm:gap-1.5 imm:sm:col-span-2">
							<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Mensaje' ) }</span>
							<Textarea rows={ 2 } value={ b.message } onChange={ ( e ) => onChange( { message: e.target.value } ) } />
							<span className="imm:text-[11px] imm:leading-snug imm:text-zinc-500">{ __( '{titulo} y {url} se cambian por el nombre y el enlace de lo que se está viendo.' ) }</span>
						</label>
					) }
				</div>
			) }
		</div>
	);
}

/** Colores de los botones: por defecto, el acento y el color del texto del panel. */
function Colors( { profile }: { profile: Profile } ) {
	const a = profile.action_bar;
	const t = profile.design.tokens;
	const set = ( key: keyof Bar[ 'colors' ], value: string ) => setProfile( [ 'action_bar', 'colors', key ], value );
	const enable = ( on: boolean ) => {
		if ( on ) {
			setProfile( [ 'action_bar', 'colors' ], { main_bg: String( t.accent ?? a.colors.main_bg ), main_fg: String( t.accent_fg ?? a.colors.main_fg ), alt_bg: String( t.fg ?? a.colors.alt_bg ), alt_fg: String( t.bg ?? a.colors.alt_fg ) } );
		}
		setProfile( [ 'action_bar', 'custom_colors' ], on );
	};
	return (
		<Section fold="closed" summary={ a.custom_colors ? __( 'Colores propios.' ) : undefined } title={ __( 'Colores de los botones' ) } description={ __( 'Por defecto, el principal con el color de acento y el segundo con el del texto (WhatsApp, en verde).' ) }>
			<ToggleRow label={ __( 'Colores propios' ) } checked={ a.custom_colors } onChange={ enable } />
			{ a.custom_colors && (
				<div className="imm:flex imm:flex-col imm:gap-4 imm:px-5 imm:py-4">
					<div className="imm:grid imm:gap-3 imm:sm:grid-cols-2">
						<ColorField label={ __( 'Botón principal: fondo' ) } value={ a.colors.main_bg } onChange={ ( v ) => set( 'main_bg', v ) } />
						<ColorField label={ __( 'Botón principal: texto' ) } value={ a.colors.main_fg } onChange={ ( v ) => set( 'main_fg', v ) } />
						<ColorField label={ __( 'Segundo botón: fondo' ) } value={ a.colors.alt_bg } onChange={ ( v ) => set( 'alt_bg', v ) } />
						<ColorField label={ __( 'Segundo botón: texto' ) } value={ a.colors.alt_fg } onChange={ ( v ) => set( 'alt_fg', v ) } />
					</div>
					<div className="imm:flex imm:flex-col imm:gap-2 imm:rounded-lg imm:border imm:border-zinc-200 imm:p-3">
						<p className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Contraste (WCAG AA pide 4,5:1)' ) }</p>
						<ContrastRow label={ __( 'Botón principal' ) } fg={ a.colors.main_fg } bg={ a.colors.main_bg } onFix={ ( v ) => set( 'main_fg', v ) } />
						<ContrastRow label={ __( 'Segundo botón' ) } fg={ a.colors.alt_fg } bg={ a.colors.alt_bg } onFix={ ( v ) => set( 'alt_fg', v ) } />
					</div>
				</div>
			) }
		</Section>
	);
}

/** Miniatura de la barra con un diseño y los colores actuales. */
function ActionMock( { profile, look }: { profile: Profile; look: Look } ) {
	const a = profile.action_bar;
	const t = profile.design.tokens;
	const col = ( k: string, f: string ) => String( t[ k ] ?? f );
	const styles: Record<'main' | 'alt', CSSProperties> = {
		main: a.custom_colors ? { background: a.colors.main_bg, color: a.colors.main_fg } : { background: col( 'accent', '#2563eb' ), color: col( 'accent_fg', '#ffffff' ) },
		alt: a.custom_colors ? { background: a.colors.alt_bg, color: a.colors.alt_fg } : { background: col( 'fg', '#18181b' ), color: col( 'bg', '#ffffff' ) },
	};
	const floating = look.shape === 'floating';
	const at = floating ? 5 : 0;
	return (
		<MockPage>
			<span
				className="imm:absolute imm:flex imm:items-center imm:gap-1.5 imm:px-1.5"
				style={ {
					left: at,
					right: at,
					bottom: at,
					height: 30,
					borderRadius: floating ? 10 : 0,
					background: col( 'bbar_bg', '#ffffff' ),
					borderTop: floating ? undefined : `1px solid ${ col( 'border', '#e5e7eb' ) }`,
					boxShadow: floating ? '0 6px 14px -6px rgba(0,0,0,.3)' : '0 -3px 10px rgba(0,0,0,.06)',
					color: col( 'fg', '#18181b' ),
				} }
			>
				{ look.buttons.filter( ( b ) => b.style === 'icon' ).map( ( b, i ) => (
					<IconView key={ i } name={ ACTIONS.find( ( x ) => x.value === b.action )?.icon ?? 'star' } className="imm:size-3 imm:shrink-0" />
				) ) }
				{ look.name && <span className="imm:min-w-0 imm:flex-1 imm:truncate imm:text-[7px] imm:font-semibold">{ __( 'Asesoría legal' ) }</span> }
				{ look.buttons.filter( ( b ) => b.style !== 'icon' ).map( ( b, i ) => (
					<span key={ i } className="imm:block imm:h-5 imm:min-w-0 imm:flex-1 imm:truncate imm:rounded imm:px-1 imm:text-center imm:text-[7px] imm:leading-5 imm:font-bold" style={ styles[ b.style === 'alt' ? 'alt' : 'main' ] }>
						{ b.label }
					</span>
				) ) }
			</span>
		</MockPage>
	);
}
