import { AlertTriangle, ArrowRight, CheckCircle2, Circle, ExternalLink, Gauge, KeyRound, Puzzle, RefreshCw } from 'lucide-react';
import type { ReactNode } from 'react';
import { SiteStart } from '@/components/SiteStart';
import { PageHeader, StatusDot } from '@/components/common';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';
import { type Route, useRouter } from '@/lib/router';
import { isUnpublished, useActiveProfile, useStore } from '@/lib/store';
import type { CompileState, Health } from '@/lib/types';
import { cn, formatBytes, formatDate } from '@/lib/utils';
import { countItems } from './builder/tree';

/** Presupuesto (docs/03): CSS crítico inline ≤ 1,7 KB gzip (≈ 5,5 KB sin comprimir con los tokens); CSS completo ≤ ~20 KB sin comprimir (≈ 6 KB gzip). */

export function Panel() {
	const compile = useStore( ( s ) => s.compile );
	const env = useStore( ( s ) => s.env );
	const unpublished = useStore( isUnpublished );
	const health = useStore( ( s ) => s.health );
	const menus = useStore( ( s ) => s.menus );
	const profile = useActiveProfile();
	const go = useRouter( ( s ) => s.go );
	const menu = menus.find( ( m ) => m.id === profile?.drawer.menu_id );
	const sizes = compile.sizes;

	const steps: { done: boolean; label: string; route: Route; param?: string }[] = [
		{ done: !! menu && menu.items.length > 0, label: __( 'Arma el menú con tus categorías y páginas' ), route: 'constructor' },
		{ done: profile?.trigger.mode !== 'floating' || !! profile?.hide_theme_selector, label: __( 'Decide cómo se abre (botón del tema o flotante)' ), route: 'panel-lateral', param: 'abrir' },
		{ done: !! profile?.bottom_bar.enabled, label: __( 'Activa la barra inferior tipo app' ), route: 'barra' },
		{ done: profile?.design.preset !== 'marketplace' || ! [ '#f97316', '#c2410c' ].includes( String( profile?.design.tokens.accent ) ), label: __( 'Ajusta el diseño a tu marca' ), route: 'diseno' },
		{ done: ! unpublished && !! compile.ok, label: __( 'Publica los cambios' ), route: 'panel' },
	];

	return (
		<>
			<PageHeader
				title={ __( 'Panel' ) }
				description={ __( 'Navegación móvil tipo app, rápida y amigable con el SEO.' ) }
				actions={
					<Button variant="outline" asChild>
						<a href={ config.homeUrl } target="_blank" rel="noopener">
							<ExternalLink aria-hidden />
							{ __( 'Ver el sitio' ) }
						</a>
					</Button>
				}
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				<HealthNotice />
				{ compile.error && ! health && <Notice level="error">{ compile.error }</Notice> }
				{ ! env?.writable && <Notice level="warning">{ __( 'wp-content no es escribible: el menú no puede guardar su configuración compilada.' ) }</Notice> }
				{ compile.warnings?.map( ( w ) => (
					<Notice key={ w } level="warning">
						<Linked text={ w } />
					</Notice>
				) ) }

				<SiteStart />

				<div className="imm:grid imm:gap-4 imm:md:grid-cols-2">
					<Card title={ __( 'Estado' ) } icon={ <StatusDot tone={ compile.error || health ? 'red' : unpublished ? 'amber' : 'green' } /> }>
						<dl className="imm:flex imm:flex-col imm:gap-2 imm:text-[13px]">
							<Line label={ __( 'Última publicación' ) }>{ compile.time ? formatDate( compile.time, config.locale ) : '—' }</Line>
							<Line label={ __( 'Perfil en el sitio' ) }>{ profile?.title ?? '—' }</Line>
							<Line label={ __( 'Ítems del menú' ) }>{ sizes?.items ?? ( menu ? countItems( menu.items ) : 0 ) }</Line>
							<Line label={ __( 'Cambios sin publicar' ) }>{ unpublished ? <Badge tone="amber">{ __( 'Sí' ) }</Badge> : <Badge tone="green">{ __( 'No' ) }</Badge> }</Line>
						</dl>
					</Card>
					<Card title={ __( 'Peso en cada página' ) } icon={ <Gauge className="imm:size-4 imm:text-zinc-500" aria-hidden /> }>
						<Weight sizes={ sizes } />
					</Card>
				</div>

				<Card title={ __( 'Primeros pasos' ) }>
					<ul className="imm:flex imm:flex-col imm:divide-y imm:divide-zinc-100">
						{ steps.map( ( s ) => (
							<li key={ s.label }>
								<button type="button" onClick={ () => go( s.route, s.param ) } className="imm:group imm:flex imm:w-full imm:items-center imm:gap-3 imm:py-2.5 imm:text-left">
									{ s.done ? <CheckCircle2 className="imm:size-4 imm:text-emerald-600" aria-hidden /> : <Circle className="imm:size-4 imm:text-zinc-300" aria-hidden /> }
									<span className={ cn( 'imm:flex-1 imm:text-[13px]', s.done ? 'imm:text-zinc-500 imm:line-through' : 'imm:font-medium imm:text-zinc-800' ) }>{ s.label }</span>
									<ArrowRight className="imm:size-4 imm:text-zinc-300 imm:transition-transform imm:group-hover:translate-x-0.5 imm:group-hover:text-zinc-600" aria-hidden />
								</button>
							</li>
						) ) }
					</ul>
				</Card>

				<div className="imm:grid imm:gap-4 imm:md:grid-cols-2">
					<Card title={ __( 'Integraciones' ) } icon={ <Puzzle className="imm:size-4 imm:text-zinc-500" aria-hidden /> }>
						<dl className="imm:flex imm:flex-col imm:gap-2 imm:text-[13px]">
							<Line label="WooCommerce">{ env?.woo ? <Badge tone="green">{ __( 'Detectado' ) }</Badge> : <Badge>{ __( 'No' ) }</Badge> }</Line>
							<Line label="Imagina Turbo">{ env?.imagina_turbo ? <Badge tone="green">{ __( 'Activo' ) }</Badge> : <Badge>{ __( 'No' ) }</Badge> }</Line>
							<Line label="Imagina Search">{ env?.imagina_search ? <Badge tone="green">{ __( 'Activo' ) }{ typeof env.imagina_search === 'string' ? ` · v${ env.imagina_search }` : '' }</Badge> : <Badge>{ __( 'No' ) }</Badge> }</Line>
							<Line label={ __( 'Tema' ) }>{ env?.theme.name }</Line>
							{ compile.purged && compile.purged.length > 0 && <Line label={ __( 'Caché purgada al publicar' ) }>{ compile.purged.join( ', ' ) }</Line> }
						</dl>
					</Card>
					<Card title={ __( 'Licencia' ) } icon={ <KeyRound className="imm:size-4 imm:text-zinc-500" aria-hidden /> }>
						<License />
					</Card>
				</div>

				{ env && env.optimizers.length > 0 && (
					<Card title={ __( 'Plugins de optimización detectados' ) } icon={ <AlertTriangle className="imm:size-4 imm:text-amber-500" aria-hidden /> }>
						<ul className="imm:flex imm:flex-col imm:gap-3">
							{ env.optimizers.map( ( o ) => (
								<li key={ o.name } className="imm:text-[13px]">
									<span className="imm:font-semibold imm:text-zinc-900">{ o.name }: </span>
									<span className="imm:text-zinc-600">{ o.advice }</span>
								</li>
							) ) }
						</ul>
					</Card>
				) }
			</div>
		</>
	);
}

/** Los avisos del compilador nombran la pantalla donde se arreglan: ese texto es un enlace. */
const PLACES: [ string, string ][] = [
	[ __( 'Barra superior → Cabecera del tema' ), '#/barra-superior/cabecera' ],
	[ __( 'botón del tema' ), '#/panel-lateral/abrir' ],
	[ __( 'barra inferior' ), '#/barra' ],
	[ __( 'su menú está vacío' ), '#/constructor' ],
];

function Linked( { text }: { text: string } ) {
	const place = PLACES.find( ( [ words ] ) => text.includes( words ) );
	if ( ! place ) {
		return text;
	}
	const at = text.indexOf( place[ 0 ] );
	return (
		<>
			{ text.slice( 0, at ) }
			<a href={ place[ 1 ] } className="imm:font-medium imm:underline imm:underline-offset-2">
				{ place[ 0 ] }
			</a>
			{ text.slice( at + place[ 0 ].length ) }
		</>
	);
}

const HEALTH: Record<Exclude<Health, ''>, string> = {
	missing: __( 'Faltan los archivos del menú (pasa al restaurar solo la base de datos o si el hosting limpió wp-content). Se vuelven a generar solos en la próxima visita; también puedes hacerlo ahora.' ),
	css: __( 'Falta la hoja de estilos del menú en uploads: el panel se ve sin diseño.' ),
	home: __( 'El dominio del sitio cambió desde la última publicación. Los enlaces ya se corrigen al vuelo; recompila para dejarlo listo.' ),
	version: __( 'El plugin se actualizó y el menú todavía es el de la versión anterior.' ),
};

/** Por qué el sitio no muestra lo publicado, y el botón para arreglarlo. */
function HealthNotice() {
	const health = useStore( ( s ) => s.health );
	const busy = useStore( ( s ) => s.busy );
	const error = useStore( ( s ) => s.compile.error );
	if ( ! health ) {
		return null;
	}
	return (
		<Notice level="error">
			<p>{ HEALTH[ health ] }</p>
			{ error && <p className="imm:mt-1">{ error }</p> }
			<Button size="sm" className="imm:mt-2.5" disabled={ !! busy } onClick={ () => void useStore.getState().recompile() }>
				<RefreshCw className={ cn( busy === 'recompile' && 'imm:animate-spin' ) } aria-hidden />
				{ busy === 'recompile' ? __( 'Recompilando…' ) : __( 'Recompilar el menú' ) }
			</Button>
		</Notice>
	);
}

function License() {
	const license = useStore( ( s ) => s.env?.license );
	if ( ! license ) {
		return null;
	}
	if ( ! license.protected ) {
		return <p className="imm:text-[13px] imm:text-zinc-600">{ __( 'Copia de desarrollo: sin protección de licencia (Imagina Updater la añade al publicar la versión premium).' ) }</p>;
	}
	return (
		<dl className="imm:flex imm:flex-col imm:gap-2 imm:text-[13px]">
			<Line label={ __( 'Estado' ) }>{ license.licensed ? <Badge tone="green">{ __( 'Activa' ) }</Badge> : <Badge tone="red">{ __( 'Sin activar' ) }</Badge> }</Line>
			{ license.masked_key && <Line label={ __( 'Clave' ) }>{ license.masked_key }</Line> }
			{ license.license_page && (
				<a className="imm:text-[13px] imm:font-medium imm:text-zinc-900 imm:underline" href={ license.license_page }>
					{ __( 'Gestionar licencia' ) }
				</a>
			) }
		</dl>
	);
}

function Card( { title, icon, children }: { title: string; icon?: ReactNode; children: ReactNode } ) {
	return (
		<section className="imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:p-5 imm:shadow-xs">
			<h2 className="imm:mb-3 imm:flex imm:items-center imm:gap-2 imm:text-sm imm:font-semibold">
				{ icon }
				{ title }
			</h2>
			{ children }
		</section>
	);
}

function Line( { label, children }: { label: string; children: ReactNode } ) {
	return (
		<div className="imm:flex imm:items-center imm:justify-between imm:gap-3">
			<dt className="imm:text-zinc-500">{ label }</dt>
			<dd className="imm:m-0 imm:text-right imm:font-medium imm:text-zinc-900">{ children }</dd>
		</div>
	);
}

/** Lo que suma el menú a cada página, comprimido (como viaja al celular), con una referencia que cualquiera entiende. */
function Weight( { sizes }: { sizes: CompileState[ 'sizes' ] } ) {
	const css = sizes?.css_gz ?? 0;
	const html = sizes?.html_gz ?? 0;
	const total = css + html + 4096;
	const kb = ( n: number ) => ( n ? formatBytes( n, config.locale ) : '—' );
	const heavy = html > 40 * 1024;
	return (
		<>
			<dl className="imm:flex imm:flex-col imm:gap-2 imm:text-[13px]">
				<Line label={ __( 'Enlaces del menú' ) }>{ kb( html ) }</Line>
				<Line label={ __( 'Estilos' ) }>{ kb( css ) }</Line>
				<Line label={ __( 'Código' ) }>~4 KB</Line>
			</dl>
			{ css > 0 && html > 0 && (
				<p className="imm:mt-3 imm:border-t imm:border-zinc-100 imm:pt-3 imm:text-xs imm:text-zinc-500">
					{ heavy
						? __( 'El menú tiene muchísimos enlaces y hace más pesada cada página. En las fuentes automáticas baja los niveles o el máximo de ítems.' )
						: `${ __( 'En total' ) } ${ kb( total ) }: ${ __( 'menos que una sola foto de producto. No bloquea la carga de la página.' ) }` }
				</p>
			) }
		</>
	);
}
