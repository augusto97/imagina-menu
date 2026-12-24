import { useQuery } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { BarChart3, Check, Download, Loader2, MousePointerClick, PanelBottom, PanelLeftOpen, Plus, Search, Target } from 'lucide-react';
import { Empty, PageHeader, Segmented } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice, Skeleton } from '@/components/ui/feedback';
import { Select } from '@/components/ui/input';
import { api, ApiError } from '@/lib/api';
import { config } from '@/lib/config';
import { downloadCsv } from '@/lib/csv';
import { __ } from '@/lib/i18n';
import { useRouter } from '@/lib/router';
import { setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { SearchTerm, Stats, StatsDay } from '@/lib/types';
import { toast } from '@/lib/toast';
import { cn } from '@/lib/utils';

type Metric = 'open' | 'click' | 'search' | 'bbar';

const METRICS: { key: Metric; label: string; icon: typeof BarChart3; color: string; hint: string }[] = [
	{ key: 'open', label: __( 'Aperturas del panel' ), icon: PanelLeftOpen, color: 'imm:bg-zinc-300', hint: __( 'Veces que se abrió el menú.' ) },
	{ key: 'click', label: __( 'Clics en ítems' ), icon: MousePointerClick, color: 'imm:bg-zinc-900', hint: __( 'Toques en enlaces del panel.' ) },
	{ key: 'search', label: __( 'Búsquedas' ), icon: Search, color: 'imm:bg-orange-500', hint: __( 'Búsquedas enviadas desde el buscador.' ) },
	{ key: 'bbar', label: __( 'Barra inferior' ), icon: PanelBottom, color: 'imm:bg-sky-500', hint: __( 'Toques en la barra inferior.' ) },
];

export function AnalyticsScreen() {
	const settings = useStore( ( s ) => s.settings );
	const profiles = useStore( ( s ) => s.profiles );
	const smart = useStore( ( s ) => !! s.env?.imagina_search );
	const go = useRouter( ( s ) => s.go );
	const [ days, setDays ] = useState< '7' | '30' | '90' >( '30' );
	const [ profile, setProfile ] = useState( 0 );
	const enabled = !! settings?.analytics.enabled;

	const query = useQuery( {
		queryKey: [ 'stats', days, profile ],
		queryFn: () => api<Stats>( 'stats', 'GET', undefined, { days, profile: profile || undefined } ),
		enabled,
		retry: false,
	} );

	if ( ! settings ) {
		return null;
	}

	const enable = async () => {
		useStore.getState().updateSettings( ( s ) => ( { ...s, analytics: { ...s.analytics, enabled: true } } ) );
		await useStore.getState().flush();
	};

	const header = (
		<PageHeader
			title={ __( 'Analítica' ) }
			description={ __( 'Qué tocan tus visitantes en el menú: para quitar lo que nadie usa y destacar lo que convierte. Sin cookies ni datos personales: solo contadores diarios.' ) }
			actions={
				enabled ? (
					<>
						<Select value={ profile } onChange={ ( e ) => setProfile( Number( e.target.value ) ) } className="imm:h-8 imm:w-44 imm:text-xs" aria-label={ __( 'Perfil' ) }>
							<option value={ 0 }>{ __( 'Todos los perfiles' ) }</option>
							{ profiles.map( ( p ) => (
								<option key={ p.id } value={ p.id }>
									{ p.title }
								</option>
							) ) }
						</Select>
						<Segmented size="sm" value={ days } onChange={ setDays } options={ [ { value: '7', label: __( '7 días' ) }, { value: '30', label: __( '30 días' ) }, { value: '90', label: __( '90 días' ) } ] } />
					</>
				) : undefined
			}
		/>
	);

	if ( ! enabled ) {
		return (
			<>
				{ header }
				<Empty icon={ <BarChart3 aria-hidden /> } title={ __( 'La analítica está apagada' ) }>
					<p>{ __( 'Al activarla, el menú cuenta aperturas, clics por ítem, búsquedas y uso de la barra inferior. Los datos se envían con sendBeacon (no frenan la navegación) y se guardan como totales por día. También puede enviar eventos a Google Analytics 4.' ) }</p>
					<div className="imm:mt-4 imm:flex imm:justify-center imm:gap-2">
						<Button onClick={ enable }>{ __( 'Activar analítica' ) }</Button>
						<Button variant="outline" onClick={ () => go( 'ajustes' ) }>
							{ __( 'Ver opciones' ) }
						</Button>
					</div>
					<p className="imm:mt-3 imm:text-xs">{ __( 'Se aplica al publicar.' ) }</p>
				</Empty>
			</>
		);
	}

	const missing = query.error instanceof ApiError && query.error.status === 404;
	const data = query.data;

	return (
		<>
			{ header }
			<div className="imm:flex imm:flex-col imm:gap-5">
				{ query.isLoading && (
					<div className="imm:grid imm:gap-3 imm:sm:grid-cols-4">
						{ METRICS.map( ( m ) => (
							<Skeleton key={ m.key } className="imm:h-24" />
						) ) }
					</div>
				) }
				{ query.error && <Notice level={ missing ? 'info' : 'error' }>{ missing ? __( 'Las estadísticas aparecerán cuando el servidor tenga datos (publica tras activar la analítica).' ) : query.error.message }</Notice> }
				{ data && (
					<>
						<div className="imm:grid imm:grid-cols-2 imm:gap-3 imm:lg:grid-cols-5">
							<div className="imm:col-span-2 imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:p-4 imm:shadow-xs imm:lg:col-span-1">
								<div className="imm:flex imm:items-center imm:gap-2 imm:text-xs imm:text-zinc-500">
									<Target className="imm:size-3.5" aria-hidden />
									{ __( 'Aperturas que sirven' ) }
								</div>
								<div className="imm:mt-2 imm:text-2xl imm:font-semibold imm:tracking-tight imm:tabular-nums">{ data.useful === null ? '—' : `${ data.useful } %` }</div>
								<p className="imm:mt-1 imm:text-xs imm:text-zinc-500">{ data.useful === null ? __( 'Se calcula con las próximas visitas.' ) : __( 'Abren el panel y tocan un enlace.' ) }</p>
							</div>
							{ METRICS.map( ( m ) => (
								<div key={ m.key } className="imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:p-4 imm:shadow-xs" title={ m.hint }>
									<div className="imm:flex imm:items-center imm:gap-2 imm:text-xs imm:text-zinc-500">
										<m.icon className="imm:size-3.5" aria-hidden />
										{ m.label }
									</div>
									<div className="imm:mt-2 imm:text-2xl imm:font-semibold imm:tracking-tight imm:tabular-nums">{ fmt( data.totals[ m.key ] ?? 0 ) }</div>
									<Change now={ data.totals[ m.key ] ?? 0 } before={ data.prev?.[ m.key ] } days={ days } />
								</div>
							) ) }
						</div>

						<div className="imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:p-5 imm:shadow-xs">
							<div className="imm:mb-4 imm:flex imm:flex-wrap imm:items-center imm:justify-between imm:gap-3">
								<h2 className="imm:text-sm imm:font-semibold">{ __( 'Por día' ) }</h2>
								<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-3">
									{ METRICS.map( ( m ) => (
										<span key={ m.key } className="imm:flex imm:items-center imm:gap-1.5 imm:text-xs imm:text-zinc-600">
											<span className={ cn( 'imm:size-2 imm:rounded-sm', m.color ) } aria-hidden />
											{ m.label }
										</span>
									) ) }
									<CsvButton label={ __( 'Por día' ) } onClick={ () => downloadCsv( 'menu-por-dia', [ [ __( 'Día' ), ...METRICS.map( ( m ) => m.label ), __( 'Aperturas con toque' ) ], ...data.days.map( ( d ) => [ d.day, ...METRICS.map( ( m ) => d[ m.key ] ?? 0 ), d.tap ?? 0 ] ) ] ) } />
								</div>
							</div>
							<DayChart days={ data.days } />
						</div>

						<div className="imm:grid imm:gap-5 imm:lg:grid-cols-[3fr_2fr]">
							<Card title={ __( 'Ítems más tocados' ) } onCsv={ data.top.length ? () => downloadCsv( 'menu-items', [ [ __( 'Ítem' ), __( 'Toques' ) ], ...data.top.map( ( r ) => [ name( r ), r.count ] ), ...data.unused.map( ( r ) => [ name( r ), 0 ] ) ] ) : undefined }>
								{ data.top.length ? <TopItems rows={ data.top } /> : <None>{ __( 'Todavía no hay clics registrados en este periodo.' ) }</None> }
							</Card>
							<Card title={ __( 'Ítems sin clics' ) } hint={ __( 'Candidatos a quitar o mover: menos opciones, decisiones más rápidas.' ) }>
								{ data.unused.length ? (
									<ul className="imm:flex imm:max-h-80 imm:flex-wrap imm:gap-1.5 imm:overflow-y-auto imm:p-4">
										{ data.unused.map( ( row ) => (
											<li key={ row.id } className="imm:rounded-full imm:border imm:border-zinc-200 imm:bg-zinc-50 imm:px-2.5 imm:py-1 imm:text-xs imm:text-zinc-700">
												{ name( row ) }
											</li>
										) ) }
									</ul>
								) : (
									<None>{ __( 'Todos los ítems recibieron clics.' ) }</None>
								) }
							</Card>
						</div>

						{ smart ? (
							<Notice level="info">{ __( 'Imagina Search está activo y lleva su propia cuenta de lo que se busca y de lo que no aparece: WooCommerce → Smart Search → Analítica.' ) }</Notice>
						) : settings.analytics.terms ? (
							<div className="imm:grid imm:gap-5 imm:lg:grid-cols-2">
								<Card title={ __( 'Se busca y no aparece' ) } hint={ ( profile ? __( 'De todos los perfiles.' ) + ' ' : '' ) + __( 'Ventas que se pierden: agrega el producto, o esa palabra en el nombre de uno que ya tienes.' ) } onCsv={ data.missing.length ? () => termsCsv( 'busquedas-sin-resultados', data.missing ) : undefined }>
									{ data.missing.length ? <Terms rows={ data.missing } search={ data.search } missing /> : <None>{ data.terms.length ? __( 'Todo lo que se buscó tuvo resultados.' ) : __( 'Todavía no hay búsquedas en este periodo.' ) }</None> }
								</Card>
								<Card title={ __( 'Lo más buscado' ) } hint={ ( profile ? __( 'De todos los perfiles.' ) + ' ' : '' ) + __( 'Con «+» se añade a las búsquedas populares del perfil que editas.' ) } onCsv={ data.terms.length ? () => termsCsv( 'busquedas', data.terms ) : undefined }>
									{ data.terms.length ? <Terms rows={ data.terms } search={ data.search } /> : <None>{ __( 'Todavía no hay búsquedas en este periodo.' ) }</None> }
								</Card>
							</div>
						) : null }
					</>
				) }
				{ query.isFetching && ! query.isLoading && <Loader2 className="imm:size-4 imm:animate-spin imm:text-zinc-500" aria-label={ __( 'Actualizando…' ) } /> }

				<div className="imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:p-5 imm:text-[13px] imm:shadow-xs">
					<h2 className="imm:text-sm imm:font-semibold">Google Analytics 4</h2>
					<p className="imm:mt-1 imm:text-zinc-500">
						{ settings.analytics.ga4
							? __( 'Si tu sitio tiene GA4 o Google Tag Manager, el menú envía estos eventos a dataLayer:' )
							: __( 'El envío a GA4 está apagado (actívalo en Ajustes). Eventos disponibles:' ) }
					</p>
					<ul className="imm:mt-3 imm:grid imm:gap-2 imm:sm:grid-cols-2">
						{ [
							[ 'imm_menu_open', __( 'Se abrió el panel.' ) ],
							[ 'imm_menu_click', __( 'Clic en un ítem (imm_id, imm_label).' ) ],
							[ 'imm_search', __( 'Búsqueda enviada.' ) ],
							[ 'imm_search_term', __( 'Qué se buscó y si apareció algo (search_term, imm_found).' ) ],
							[ 'imm_bbar_click', __( 'Toque en la barra inferior.' ) ],
						].map( ( [ name, text ] ) => (
							<li key={ name } className="imm:flex imm:flex-col imm:rounded-lg imm:bg-zinc-50 imm:px-3 imm:py-2">
								<code className="imm:font-mono imm:text-xs imm:font-medium imm:text-zinc-900">{ name }</code>
								<span className="imm:text-xs imm:text-zinc-500">{ text }</span>
							</li>
						) ) }
					</ul>
					{ ! settings.analytics.server && <p className="imm:mt-3 imm:text-xs imm:text-zinc-500">{ __( 'La analítica del servidor está apagada: no se guarda nada en tu base de datos y los gráficos de arriba no se llenan; solo se envían los eventos a GA4.' ) }</p> }
				</div>
			</div>
		</>
	);
}

type Row = { id: string; label: string; count?: number };

/** Lo que ya no está en el menú no tiene nombre: solo queda su código. */
const name = ( r: Row ) => r.label || `${ __( 'Ya no está en el menú' ) } (${ r.id })`;

const termsCsv = ( file: string, rows: SearchTerm[] ) =>
	downloadCsv( file, [ [ __( 'Búsqueda' ), __( 'Veces' ), __( 'Sin resultados' ) ], ...rows.map( ( r ) => [ r.term, r.count, r.missing ] ) ] );

function CsvButton( { label, onClick }: { label: string; onClick: () => void } ) {
	return (
		<Button size="sm" variant="ghost" className="imm:h-7 imm:px-2" onClick={ onClick } aria-label={ `${ __( 'Descargar CSV' ) }: ${ label }` }>
			<Download aria-hidden />
			CSV
		</Button>
	);
}

function Card( { title, hint, onCsv, children }: { title: string; hint?: string; onCsv?: () => void; children: ReactNode } ) {
	return (
		<section className="imm:min-w-0 imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:shadow-xs">
			<div className="imm:flex imm:items-start imm:justify-between imm:gap-3 imm:border-b imm:border-zinc-100 imm:px-5 imm:py-3.5">
				<div>
					<h2 className="imm:text-sm imm:font-semibold">{ title }</h2>
					{ hint && <p className="imm:mt-0.5 imm:text-xs imm:text-zinc-500">{ hint }</p> }
				</div>
				{ onCsv && <CsvButton label={ title } onClick={ onCsv } /> }
			</div>
			{ children }
		</section>
	);
}

function None( { children }: { children: ReactNode } ) {
	return <p className="imm:px-5 imm:py-8 imm:text-center imm:text-[13px] imm:text-zinc-500">{ children }</p>;
}

/** Frente al periodo anterior, igual de largo. Sin color: más búsquedas no es mejor ni peor. */
function Change( { now, before, days }: { now: number; before?: number; days: string } ) {
	if ( before === undefined || before < 10 ) return null; // Con cifras muy bajas el porcentaje engaña.
	const pct = Math.round( ( ( now - before ) / before ) * 100 );
	return (
		<p className="imm:mt-1 imm:text-xs imm:text-zinc-500 imm:tabular-nums">
			{ pct > 0 ? '↑' : pct < 0 ? '↓' : '=' } { fmt( Math.abs( pct ) ) } % { __( 'frente a los' ) } { days } { __( 'días anteriores' ) }
		</p>
	);
}

function TopItems( { rows }: { rows: ( Row & { count: number } )[] } ) {
	const [ all, setAll ] = useState( false );
	const max = rows[ 0 ]?.count || 1;
	// El ranking mezcla ítems del panel y de la barra inferior: el porcentaje es sobre el total del ranking.
	const sum = rows.reduce( ( acc, r ) => acc + r.count, 0 ) || 1;
	return (
		<>
			<ol className="imm:divide-y imm:divide-zinc-100">
				{ ( all ? rows : rows.slice( 0, 15 ) ).map( ( row, i ) => (
					<li key={ row.id } className="imm:flex imm:items-center imm:gap-3 imm:px-5 imm:py-2.5">
						<span className="imm:w-5 imm:text-right imm:text-xs imm:text-zinc-500 imm:tabular-nums">{ i + 1 }</span>
						<div className="imm:min-w-0 imm:flex-1">
							<div className="imm:flex imm:items-baseline imm:justify-between imm:gap-3">
								<span className={ cn( 'imm:truncate imm:text-[13px]', row.label ? 'imm:font-medium' : 'imm:text-zinc-500' ) }>{ name( row ) }</span>
								<span className="imm:shrink-0 imm:text-xs imm:text-zinc-500 imm:tabular-nums">
									{ fmt( row.count ) } · { Math.round( ( row.count / sum ) * 100 ) }%
								</span>
							</div>
							<div className="imm:mt-1.5 imm:h-1.5 imm:overflow-hidden imm:rounded-full imm:bg-zinc-100">
								<div className="imm:h-full imm:rounded-full imm:bg-zinc-900" style={ { width: `${ Math.max( 2, ( row.count / max ) * 100 ) }%` } } />
							</div>
						</div>
					</li>
				) ) }
			</ol>
			<More total={ rows.length } shown={ 15 } all={ all } onChange={ setAll } />
		</>
	);
}

function More( { total, shown, all, onChange }: { total: number; shown: number; all: boolean; onChange: ( all: boolean ) => void } ) {
	return total > shown ? (
		<div className="imm:border-t imm:border-zinc-100 imm:p-2 imm:text-center">
			<Button size="sm" variant="ghost" onClick={ () => onChange( ! all ) }>
				{ all ? __( 'Ver menos' ) : `${ __( 'Ver todos' ) } (${ fmt( total ) })` }
			</Button>
		</div>
	) : null;
}

function Terms( { rows, search, missing = false }: { rows: SearchTerm[]; search: string; missing?: boolean } ) {
	const [ all, setAll ] = useState( false );
	const profile = useActiveProfile();
	const popular = profile?.search.popular ?? [];
	const has = ( term: string ) => popular.some( ( p ) => p.toLowerCase() === term );
	return (
		<>
			<ul className="imm:divide-y imm:divide-zinc-100">
				{ ( all ? rows : rows.slice( 0, 10 ) ).map( ( r ) => (
					<li key={ r.term } className="imm:flex imm:items-center imm:gap-3 imm:px-5 imm:py-2">
						<a href={ search.replace( '%s', encodeURIComponent( r.term ) ) } target="_blank" rel="noopener" title={ __( 'Buscarlo en tu sitio' ) } className="imm:min-w-0 imm:flex-1 imm:truncate imm:text-[13px] imm:font-medium imm:text-zinc-900 imm:underline-offset-2 imm:hover:underline">
							{ r.term }
							<span className="imm:sr-only"> { __( '(se abre en otra pestaña)' ) }</span>
						</a>
						<span className="imm:shrink-0 imm:text-xs imm:text-zinc-500 imm:tabular-nums">
							{ fmt( missing ? r.missing : r.count ) } { ( missing ? r.missing : r.count ) === 1 ? __( 'vez' ) : __( 'veces' ) }
						</span>
						{ ! missing && profile && (
							<Button
								size="icon"
								variant="ghost"
								className="imm:size-7"
								disabled={ has( r.term ) || popular.length >= 10 }
								aria-label={ `${ has( r.term ) ? __( 'Ya está en las populares' ) : __( 'Añadir a las populares' ) }: ${ r.term }` }
								onClick={ () => {
									setProfile( [ 'search', 'popular' ], [ ...popular, r.term.charAt( 0 ).toUpperCase() + r.term.slice( 1 ) ] );
									toast( `${ __( 'Añadida a las populares de' ) } «${ profile.title }»: ${ r.term }` );
								} }
							>
								{ has( r.term ) ? <Check aria-hidden /> : <Plus aria-hidden /> }
							</Button>
						) }
					</li>
				) ) }
			</ul>
			<More total={ rows.length } shown={ 10 } all={ all } onChange={ setAll } />
		</>
	);
}

function fmt( n: number ): string {
	return new Intl.NumberFormat( config.locale || 'es' ).format( n );
}

/** Columnas apiladas por día, en CSS (sin librería de gráficos). */
function DayChart( { days }: { days: StatsDay[] } ) {
	if ( ! days.length ) {
		return <p className="imm:py-8 imm:text-center imm:text-[13px] imm:text-zinc-500">{ __( 'Sin datos en este periodo.' ) }</p>;
	}
	const total = ( d: StatsDay ) => METRICS.reduce( ( sum, m ) => sum + ( d[ m.key ] ?? 0 ), 0 );
	const max = Math.max( 1, ...days.map( total ) );
	const label = ( day: string ) => new Intl.DateTimeFormat( config.locale || 'es', { day: 'numeric', month: 'short' } ).format( new Date( day + 'T12:00:00' ) );
	const every = Math.ceil( days.length / 10 );

	return (
		<div>
			<div className="imm:flex imm:h-44 imm:items-end imm:gap-[2px] imm:border-b imm:border-zinc-200" role="img" aria-label={ __( 'Actividad diaria del menú' ) }>
				{ days.map( ( d ) => (
					<div key={ d.day } className="imm:group imm:relative imm:flex imm:h-full imm:min-w-0 imm:flex-1 imm:flex-col imm:justify-end" title={ `${ label( d.day ) }: ` + METRICS.map( ( m ) => `${ m.label } ${ d[ m.key ] ?? 0 }` ).join( ' · ' ) }>
						<div className="imm:flex imm:flex-col-reverse imm:overflow-hidden imm:rounded-t-sm" style={ { height: `${ ( total( d ) / max ) * 100 }%` } }>
							{ METRICS.map( ( m ) => {
								const v = d[ m.key ] ?? 0;
								return v ? <div key={ m.key } className={ m.color } style={ { height: `${ ( v / total( d ) ) * 100 }%` } } /> : null;
							} ) }
						</div>
						<div className="imm:pointer-events-none imm:absolute imm:inset-0 imm:rounded-t-sm imm:group-hover:bg-zinc-900/5" />
					</div>
				) ) }
			</div>
			<div className="imm:mt-1.5 imm:flex imm:gap-[2px]">
				{ days.map( ( d, i ) => (
					<span key={ d.day } className="imm:min-w-0 imm:flex-1 imm:overflow-visible imm:text-center imm:text-[10px] imm:whitespace-nowrap imm:text-zinc-500">
						{ i % every === 0 ? label( d.day ) : '' }
					</span>
				) ) }
			</div>
		</div>
	);
}
