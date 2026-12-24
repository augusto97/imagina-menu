import { ArrowRight, BookOpen, Briefcase, Building2, Check, FileText, Loader2, Stethoscope, Utensils, type LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { LabeledInput, Section } from '@/components/common';
import { Notice } from '@/components/ui/feedback';
import { api, errorText } from '@/lib/api';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';
import { type Route, useRouter } from '@/lib/router';
import { setProfile, useActiveProfile, useStore } from '@/lib/store';
import { isPersonalized, withPresetDesign } from '@/lib/style';
import { toast } from '@/lib/toast';
import type { Env, Preset, Profile, SiteType, SiteTypeId } from '@/lib/types';
import { cn } from '@/lib/utils';

const TYPES: { id: SiteTypeId; name: string; hint: string; icon: LucideIcon }[] = [
	{ id: 'services', name: __( 'Empresa de servicios' ), hint: __( '«Cotizar» y llamar en cada servicio.' ), icon: Briefcase },
	{ id: 'clinic', name: __( 'Consultorio o citas' ), hint: __( '«Agendar cita» siempre a la mano.' ), icon: Stethoscope },
	{ id: 'restaurant', name: __( 'Restaurante o café' ), hint: __( 'La carta, pedir por WhatsApp y cómo llegar.' ), icon: Utensils },
	{ id: 'projects', name: __( 'Inmobiliaria o proyectos' ), hint: __( 'Proyectos por sector y «Me interesa».' ), icon: Building2 },
	{ id: 'blog', name: __( 'Blog o revista' ), hint: __( 'Temas a un toque, buscar y compartir.' ), icon: BookOpen },
	{ id: 'onepage', name: __( 'Página única' ), hint: __( 'El menú marca la sección que se ve.' ), icon: FileText },
];

type Tree = Record<string, unknown>;
const isTree = ( v: unknown ): v is Tree => typeof v === 'object' && v !== null && ! Array.isArray( v );

/** Mezcla los cambios en el perfil: las listas (botones, secciones…) se reemplazan enteras. */
export function merge<T>( base: T, patch: Tree ): T {
	const out: Tree = { ...( base as Tree ) };
	for ( const [ key, value ] of Object.entries( patch ) ) {
		out[ key ] = isTree( value ) && isTree( out[ key ] ) ? merge( out[ key ], value ) : value;
	}
	return out as T;
}

/** El perfil con un tipo de sitio aplicado. El diseño solo cambia si nadie lo había tocado. */
export function withSiteType( profile: Profile, type: SiteType, presets: Record<string, Preset>, env: Env | null ): Profile {
	const preset = presets[ type.preset ];
	let next = profile;
	if ( preset && ! isPersonalized( profile, presets[ profile.design.preset ] ) ) {
		next = withPresetDesign( next, type.preset, preset );
		next = { ...next, bottom_bar: { ...next.bottom_bar, ...( preset.structure.bottom_bar ?? {} ) } };
	}
	next = merge( next, type.patch );
	// Los directorios que ya están tienen su página: se conservan, y solo se suma el de un contenido nuevo.
	const before = profile.directory.items;
	const items = [ ...before, ...next.directory.items.filter( ( d ) => ! before.some( ( x ) => x.type === d.type ) ) ].slice( 0, 6 );
	next = { ...next, directory: { enabled: items.length > 0, items } };
	// Dos cabeceras no: la de un tema conocido se oculta en celulares (como al encender la barra superior).
	if ( ! next.app_bar.hide_header && env?.theme.header_known && env.can_edit_css !== false ) {
		next = { ...next, app_bar: { ...next.app_bar, hide_header: ( env.theme.header ?? [] ).join( ', ' ) } };
	}
	return next;
}

/** Inicio por tipo de sitio: un toque deja listos el panel, las barras y los botones. */
export function SiteStart() {
	const profile = useActiveProfile();
	const [ types, setTypes ] = useState<SiteType[]>( [] );
	const [ error, setError ] = useState( '' );
	const [ done, setDone ] = useState<SiteTypeId | ''>( '' );
	const pristine = ! profile?.bottom_bar.enabled && ! profile?.app_bar.enabled;
	const [ fold ] = useState<'open' | 'closed'>( ! config.woo && pristine ? 'open' : 'closed' );

	useEffect( () => {
		const abort = new AbortController();
		api<{ types: SiteType[] }>( 'site-types', 'GET', undefined, undefined, abort.signal )
			.then( ( r ) => setTypes( r.types ) )
			.catch( ( e: unknown ) => ! abort.signal.aborted && setError( errorText( e ) ) );
		return () => abort.abort();
	}, [] );

	if ( ! profile ) {
		return null;
	}
	const d = profile.drawer;
	const apply = ( id: SiteTypeId ) => {
		const type = types.find( ( t ) => t.id === id );
		if ( ! type ) {
			return;
		}
		const { presets, env, updateProfile } = useStore.getState();
		const before = profile;
		updateProfile( ( p ) => withSiteType( p, type, presets, env ) );
		setDone( id );
		toast( __( 'Listo: míralo en la vista previa. Los visitantes no ven nada hasta que publiques.' ), 'green', { label: __( 'Deshacer' ), run: () => {
			// Vuelve todo como estaba, menos los números escritos mientras tanto.
			updateProfile( ( p ) => merge( before, { drawer: { whatsapp: { number: p.drawer.whatsapp.number }, call: { number: p.drawer.call.number } } } ) );
			setDone( '' );
		} } );
	};
	const uses = types.find( ( t ) => t.id === done )?.uses ?? [];
	const directory = profile.directory.items[ 0 ];
	return (
		<Section
			fold={ fold }
			title={ __( 'Empieza por tu tipo de sitio' ) }
			summary={ __( 'Servicios, citas, restaurante, inmobiliaria, blog o página única: un toque deja listos el panel, las barras y los botones.' ) }
			description={ __( 'Un toque deja listos el panel, las barras y los botones con las páginas que ya tienes. Después cambias lo que quieras, y se deshace con Ctrl+Z.' ) }
		>
			<div className="imm:grid imm:gap-3 imm:px-5 imm:py-4 imm:sm:grid-cols-2">
				<LabeledInput label={ __( 'Tu WhatsApp, con código de país' ) } value={ d.whatsapp.number } placeholder="573001234567" onChange={ ( v ) => setProfile( [ 'drawer', 'whatsapp', 'number' ], v ) } />
				<LabeledInput label={ __( 'Tu teléfono' ) } value={ d.call.number } placeholder="+576068800000" onChange={ ( v ) => setProfile( [ 'drawer', 'call', 'number' ], v ) } />
			</div>
			<div className="imm:grid imm:grid-cols-[repeat(auto-fill,minmax(200px,1fr))] imm:gap-3 imm:px-5 imm:py-4">
				{ TYPES.map( ( { id, name, hint, icon: Icon } ) => (
					<button
						key={ id }
						type="button"
						aria-pressed={ done === id }
						disabled={ ! types.length }
						onClick={ () => apply( id ) }
						className={ cn( 'imm:flex imm:items-start imm:gap-3 imm:rounded-xl imm:border imm:p-3 imm:text-left imm:transition imm:disabled:opacity-60', done === id ? 'imm:border-zinc-900 imm:ring-2 imm:ring-zinc-900/10' : 'imm:border-zinc-200 imm:hover:border-zinc-400' ) }
					>
						<span className="imm:flex imm:size-9 imm:shrink-0 imm:items-center imm:justify-center imm:rounded-lg imm:bg-zinc-100 imm:text-zinc-700">
							{ done === id ? <Check className="imm:size-4" aria-hidden /> : <Icon className="imm:size-4" aria-hidden /> }
						</span>
						<span>
							<span className="imm:block imm:text-[13px] imm:font-medium imm:text-zinc-800">{ name }</span>
							<span className="imm:block imm:text-[11.5px] imm:leading-snug imm:text-zinc-500">{ hint }</span>
						</span>
					</button>
				) ) }
				{ ! types.length && ! error && (
					<p role="status" className="imm:flex imm:items-center imm:gap-2 imm:text-xs imm:text-zinc-500">
						<Loader2 className="imm:size-3.5 imm:animate-spin" aria-hidden />
						{ __( 'Mirando qué páginas tienes…' ) }
					</p>
				) }
			</div>
			{ error && (
				<div className="imm:px-5 imm:py-4">
					<Notice level="error">{ error }</Notice>
				</div>
			) }
			{ done && (
				<div className="imm:flex imm:flex-col imm:gap-2 imm:px-5 imm:py-4" role="status">
					{ uses.length > 0 && <p className="imm:text-[13px] imm:text-zinc-600">{ `${ __( 'Usa lo que ya tienes:' ) } ${ uses.join( ', ' ) }.` }</p> }
					<p className="imm:text-[13px] imm:font-medium imm:text-zinc-800">{ __( 'Para terminar:' ) }</p>
					<ul className="imm:flex imm:flex-col imm:gap-1.5">
						{ d.whatsapp.enabled && ! d.whatsapp.number && <li className="imm:text-[13px] imm:text-amber-700">{ __( 'Escribe tu WhatsApp arriba: sin número, esos botones no salen.' ) }</li> }
						{ directory && ! useStore.getState().env?.directory_pages?.[ directory.id ] && <Todo route="directorios">{ `${ __( 'Crea la página' ) } «${ directory.title }»` }</Todo> }
						{ done !== 'blog' && ! d.places.enabled && (
							<Todo route="panel-lateral" param="sedes">
								{ __( 'Añade tu dirección y horario' ) }
							</Todo>
						) }
						<Todo route="diseno">{ __( 'Pon los colores de tu marca' ) }</Todo>
					</ul>
				</div>
			) }
		</Section>
	);
}

function Todo( { route, param, children }: { route: Route; param?: string; children: string } ) {
	const go = useRouter( ( s ) => s.go );
	return (
		<li>
			<button type="button" onClick={ () => go( route, param ) } className="imm:inline-flex imm:items-center imm:gap-1.5 imm:text-[13px] imm:font-medium imm:text-zinc-900 imm:underline imm:underline-offset-2">
				{ children }
				<ArrowRight className="imm:size-3.5" aria-hidden />
			</button>
		</li>
	);
}
