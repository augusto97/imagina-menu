import { create } from 'zustand';
import { api, ApiError, errorText } from './api';
import { __ } from './i18n';
import type { Env, Menu, Preset, Profile, Settings, State, CompileState, MenuItem, BottomItem, PublishResult, Health } from './types';
import { fillStyle } from './style';
import { toast } from './toast';

interface Snapshot {
	menus: Menu[];
	profiles: Profile[];
}

const HISTORY_CAP = 100;
const COALESCE_MS = 500;

/** Rellena los campos nuevos si el servidor todavía no los envía (compatibilidad hacia atrás). */
function withProfileDefaults( p: Profile, presets?: Record<string, Preset> ): Profile {
	return {
		...p,
		design: {
			...p.design,
			// Sin design.style (servidor anterior): el del preset y, si no, los valores de respaldo.
			style: fillStyle( p.design?.style, presets?.[ p.design?.preset ]?.style ),
		},
		rules: {
			match: p.rules?.match === 'any' ? 'any' : 'all',
			conditions: Array.isArray( p.rules?.conditions ) ? p.rules.conditions.map( ( c ) => ( { type: c.type, not: !! c.not, value: c.value ?? '', ids: Array.isArray( c.ids ) ? c.ids : [] } ) ) : [],
		},
		drawer: {
			...p.drawer,
			// PHP serializa un arreglo asociativo vacío como []: se normaliza a objeto.
			menu_by_lang: p.drawer.menu_by_lang && ! Array.isArray( p.drawer.menu_by_lang ) ? p.drawer.menu_by_lang : {},
			language_switcher: p.drawer.language_switcher ?? true,
		},
	};
}

function withSettingsDefaults( s: Settings ): Settings {
	return {
		...s,
		html_depth: s.html_depth ?? 'auto',
		prefetch: s.prefetch ?? true,
		analytics: Object.assign( { enabled: false, server: true, ga4: true, terms: true, sample: 100, retention: 180 }, s.analytics as Partial<Settings[ 'analytics' ]> | undefined ),
		exclude: Object.assign( { ids: [], urls: '', blank: true, iframes: true }, s.exclude as Partial<Settings[ 'exclude' ]> | undefined ),
	};
}

/** Otra persona (u otra pestaña) guardó el mismo documento: su versión, para que el usuario elija. */
export interface Conflict {
	doc: Menu | Profile;
	rev: string;
}

/**
 * Copias de trabajo del admin. Cada cambio local marca su documento como pendiente; useAutosave
 * los guarda como borrador (PUT) con un retardo y recarga la vista previa. «Publicar» guarda lo
 * pendiente y compila.
 *
 * Las respuestas del servidor no reemplazan lo que el usuario está escribiendo (el servidor recorta
 * espacios y eso borraría el espacio que acabas de teclear): solo se hidrata al cargar, publicar o
 * descartar, y al publicar se respeta lo que se editó mientras tanto.
 *
 * Cada documento lleva la huella (rev) con la que se cargó. Si al guardar ya no coincide, el servidor
 * responde 409 y aquí queda como conflicto: no se guarda ni se publica hasta que el usuario decida.
 */
interface Store {
	loaded: boolean;
	settings: Settings | null;
	menus: Menu[];
	profiles: Profile[];
	presets: Record<string, Preset>;
	defaults: State[ 'defaults' ] | null;
	env: Env | null;
	compile: CompileState;
	serverDrafts: number;
	/** Cambios ya guardados sin borrador (ajustes, orden, un borrado) que el sitio aún no muestra. */
	sitePending: boolean;
	/** Por qué el sitio no muestra lo publicado ('' si todo está bien). */
	health: Health;
	busy: '' | 'publish' | 'discard' | 'recompile';
	activeProfileId: number;
	activeMenuId: number;
	selectedItemId: string;
	pending: Record<string, true>;
	saving: boolean;
	saveError: string;
	/** El último error no se arregla reintentando solo (sesión, permisos, datos): espera al usuario. */
	halted: boolean;
	/** Intentos fallidos seguidos: cada uno espera más que el anterior. */
	failures: number;
	revs: Record<string, string>;
	conflicts: Record<string, Conflict>;
	previewNonce: number;
	past: Snapshot[];
	future: Snapshot[];
	lastEdit: { key: string; at: number };

	hydrate: ( state: State, since?: number ) => void;
	setActiveProfile: ( id: number ) => void;
	setActiveMenu: ( id: number ) => void;
	selectItem: ( id: string ) => void;
	updateProfile: ( fn: ( profile: Profile ) => Profile ) => void;
	updateProfileById: ( id: number, fn: ( profile: Profile ) => Profile ) => void;
	reorderProfiles: ( ids: number[] ) => Promise<void>;
	undo: () => void;
	redo: () => void;
	updateMenu: ( id: number, fn: ( menu: Menu ) => Menu ) => void;
	updateSettings: ( fn: ( settings: Settings ) => Settings ) => void;
	addMenu: ( menu: Menu, rev?: string ) => void;
	removeMenu: ( id: number ) => void;
	addProfile: ( profile: Profile, rev?: string ) => void;
	removeProfile: ( id: number ) => void;
	/** Una pasada de guardado (la usa el autoguardado). */
	save: () => Promise<boolean>;
	/** Guarda todo lo pendiente, incluido lo que se escriba mientras tanto. false si algo no se guardó. */
	flush: () => Promise<boolean>;
	retry: () => void;
	/** Conflicto: quedarse con lo mío (se vuelve a guardar) o cargar lo que guardó la otra persona. */
	resolve: ( key: string, mine: boolean ) => void;
	publish: () => Promise<void>;
	/** Vuelve a generar los archivos de lo publicado, sin tocar los borradores. */
	recompile: () => Promise<void>;
	discard: () => Promise<void>;
	reloadPreview: () => void;
}

/** Lo que se está enviando ahora, cuándo se editó cada documento y la pasada de guardado en curso. */
const sending = new Set<string>();
const touched = new Map<string, number>();
let clock = 0;
let pass: Promise<boolean> | null = null;

/** Texto estable de un documento (sin importar el orden de las claves) para comparar versiones. */
const canon = ( value: unknown ): string =>
	JSON.stringify( value, ( _, v: unknown ) => ( v && typeof v === 'object' && ! Array.isArray( v ) ? Object.fromEntries( Object.keys( v ).sort().map( ( k ) => [ k, ( v as Record<string, unknown> )[ k ] ] ) ) : v ) );

const omit = <T,>( map: Record<string, T>, key: string ): Record<string, T> => Object.fromEntries( Object.entries( map ).filter( ( [ k ] ) => k !== key ) );

export const useStore = create<Store>( ( set, get ) => ( {
	loaded: false,
	settings: null,
	menus: [],
	profiles: [],
	presets: {},
	defaults: null,
	env: null,
	compile: {},
	serverDrafts: 0,
	sitePending: false,
	health: '',
	busy: '',
	activeProfileId: 0,
	activeMenuId: 0,
	selectedItemId: '',
	pending: {},
	saving: false,
	saveError: '',
	halted: false,
	failures: 0,
	revs: {},
	conflicts: {},
	previewNonce: 0,
	past: [],
	future: [],
	lastEdit: { key: '', at: 0 },

	hydrate: ( raw, since ) => {
		const presets = raw.presets ?? {};
		const state: State = { ...raw, settings: withSettingsDefaults( raw.settings ), profiles: raw.profiles.map( ( p ) => withProfileDefaults( p, presets ) ) };
		if ( state.defaults?.profile ) {
			state.defaults = { ...state.defaults, profile: withProfileDefaults( state.defaults.profile, presets ) };
		}
		const current = get();
		// Al publicar se conserva lo que se editó después de guardar (`since`): eso no está en la respuesta.
		const local = ( key: string ) => since !== undefined && ( key in current.pending || key in current.conflicts || sending.has( key ) || ( touched.get( key ) ?? 0 ) > since );
		const swapped = new Map<unknown, unknown>();
		const merge = <T extends Menu | Profile>( kind: string, next: T[], mine: T[] ): T[] =>
			next.map( ( doc ) => {
				const own = mine.find( ( x ) => x.id === doc.id );
				if ( own && local( `${ kind }:${ doc.id }` ) ) {
					return own;
				}
				if ( own ) {
					swapped.set( own, doc );
				}
				return doc;
			} );
		state.menus = merge( 'menu', state.menus, current.menus );
		state.profiles = merge( 'profile', state.profiles, current.profiles );
		if ( current.settings && local( 'settings' ) ) {
			state.settings = current.settings;
		}
		const swap = <T,>( doc: T ): T => ( swapped.get( doc ) as T | undefined ) ?? doc;
		// Deshacer sigue funcionando después de publicar: el historial apunta a los documentos nuevos.
		const history = ( list: Snapshot[] ): Snapshot[] => ( since === undefined ? [] : list.map( ( s ) => ( { menus: s.menus.map( swap ), profiles: s.profiles.map( swap ) } ) ) );
		const revs: Record<string, string> = { ...( raw.revs ?? {} ) };
		for ( const key of Object.keys( current.revs ) ) {
			if ( key in revs && local( key ) ) {
				revs[ key ] = current.revs[ key ]!;
			}
		}
		const pending = since === undefined ? {} : current.pending;
		const profileId = state.profiles.some( ( p ) => p.id === current.activeProfileId ) ? current.activeProfileId : state.profiles[ 0 ]?.id ?? 0;
		const profile = state.profiles.find( ( p ) => p.id === profileId );
		const menuId = state.menus.some( ( m ) => m.id === current.activeMenuId )
			? current.activeMenuId
			: state.menus.find( ( m ) => m.id === profile?.drawer.menu_id )?.id ?? state.menus[ 0 ]?.id ?? 0;
		set( {
			loaded: true,
			settings: state.settings,
			menus: state.menus,
			profiles: state.profiles,
			presets: state.presets,
			defaults: state.defaults,
			env: state.env,
			compile: state.compile,
			serverDrafts: Math.max( state.drafts, since !== undefined && [ ...state.menus.map( ( m ) => `menu:${ m.id }` ), ...state.profiles.map( ( p ) => `profile:${ p.id }` ) ].some( local ) ? 1 : 0 ),
			sitePending: !! state.pending,
			health: state.health ?? '',
			activeProfileId: profileId,
			activeMenuId: menuId,
			revs,
			pending,
			conflicts: since === undefined ? {} : current.conflicts,
			...( Object.keys( pending ).length ? {} : { saveError: '', halted: false, failures: 0 } ),
			previewNonce: current.previewNonce + 1,
			past: history( current.past ),
			future: history( current.future ),
			lastEdit: { key: '', at: 0 },
		} );
	},

	setActiveProfile: ( id ) => set( { activeProfileId: id } ),
	setActiveMenu: ( id ) => set( { activeMenuId: id, selectedItemId: '' } ),
	selectItem: ( id ) => set( { selectedItemId: id } ),

	updateProfile: ( fn ) => get().updateProfileById( get().activeProfileId, fn ),

	updateProfileById: ( id, fn ) =>
		set( ( s ) => ( {
			...record( s, `profile:${ id }` ),
			profiles: s.profiles.map( ( p ) => ( p.id === id ? fn( p ) : p ) ),
			...touch( s, [ `profile:${ id }` ] ),
		} ) ),

	updateMenu: ( id, fn ) =>
		set( ( s ) => ( {
			...record( s, `menu:${ id }` ),
			menus: s.menus.map( ( m ) => ( m.id === id ? fn( m ) : m ) ),
			...touch( s, [ `menu:${ id }` ] ),
		} ) ),

	reorderProfiles: async ( ids ) => {
		const before = get().profiles;
		const byId = new Map( before.map( ( p ) => [ p.id, p ] ) );
		const ordered = ids.map( ( id ) => byId.get( id ) ).filter( ( p ): p is Profile => !! p );
		set( { profiles: [ ...ordered, ...before.filter( ( p ) => ! ids.includes( p.id ) ) ] } );
		try {
			await api( 'profiles/order', 'PUT', { ids } );
			set( ( s ) => ( { sitePending: true, previewNonce: s.previewNonce + 1 } ) );
		} catch ( error ) {
			// Solo se deshace el orden: lo editado mientras tanto se conserva.
			set( ( s ) => ( { profiles: [ ...s.profiles ].sort( ( a, b ) => before.findIndex( ( p ) => p.id === a.id ) - before.findIndex( ( p ) => p.id === b.id ) ) } ) );
			toast( __( 'No se pudo cambiar el orden:' ) + ' ' + errorText( error ), 'red' );
		}
	},

	undo: () => set( ( s ) => travel( s, 'undo' ) ),
	redo: () => set( ( s ) => travel( s, 'redo' ) ),

	updateSettings: ( fn ) =>
		set( ( s ) => ( {
			settings: s.settings ? fn( s.settings ) : s.settings,
			...touch( s, [ 'settings' ] ),
		} ) ),

	addMenu: ( menu, rev = '' ) => set( ( s ) => ( { menus: [ ...s.menus, menu ], revs: { ...s.revs, [ `menu:${ menu.id }` ]: rev }, activeMenuId: menu.id, selectedItemId: '' } ) ),
	removeMenu: ( id ) =>
		set( ( s ) => {
			const menus = s.menus.filter( ( m ) => m.id !== id );
			return { menus, ...forget( s, `menu:${ id }` ), activeMenuId: s.activeMenuId === id ? menus[ 0 ]?.id ?? 0 : s.activeMenuId };
		} ),
	addProfile: ( profile, rev = '' ) =>
		set( ( s ) => ( { profiles: [ ...s.profiles, withProfileDefaults( profile, s.presets ) ], revs: { ...s.revs, [ `profile:${ profile.id }` ]: rev }, activeProfileId: profile.id, sitePending: true } ) ),
	removeProfile: ( id ) =>
		set( ( s ) => {
			const profiles = s.profiles.filter( ( p ) => p.id !== id );
			return { profiles, ...forget( s, `profile:${ id }` ), activeProfileId: s.activeProfileId === id ? profiles[ 0 ]?.id ?? 0 : s.activeProfileId };
		} ),

	save: () => {
		pass ??= savePass().finally( () => {
			pass = null;
		} );
		return pass;
	},

	flush: async () => {
		// Lo que se escribe durante una pasada queda para la siguiente. El tope evita quedarse aquí
		// si alguien no para de escribir.
		for ( let i = 0; i < 20; i++ ) {
			if ( pass ) {
				if ( ! ( await pass ) ) {
					return false;
				}
			} else if ( Object.keys( get().pending ).length ) {
				if ( ! ( await get().save() ) ) {
					return false;
				}
			} else {
				return ! Object.keys( get().conflicts ).length;
			}
		}
		return false;
	},

	retry: () => {
		set( { halted: false, failures: 0, saveError: '' } );
		void get().save();
	},

	resolve: ( key, mine ) =>
		set( ( s ) => {
			const conflict = s.conflicts[ key ];
			if ( ! conflict ) {
				return {};
			}
			const conflicts = omit( s.conflicts, key );
			const revs = { ...s.revs, [ key ]: conflict.rev };
			if ( mine ) {
				return { conflicts, revs, ...touch( s, [ key ] ) };
			}
			touched.delete( key );
			return {
				conflicts,
				revs,
				pending: omit( s.pending, key ),
				serverDrafts: Math.max( 1, s.serverDrafts ),
				previewNonce: s.previewNonce + 1,
				...( key.startsWith( 'menu:' )
					? { menus: s.menus.map( ( m ) => ( `menu:${ m.id }` === key ? ( conflict.doc as Menu ) : m ) ) }
					: { profiles: s.profiles.map( ( p ) => ( `profile:${ p.id }` === key ? ( conflict.doc as Profile ) : p ) ) } ),
				// El historial mezcla versiones de las dos personas: deshacer devolvería lo descartado.
				past: [],
				future: [],
			};
		} ),

	publish: async () => {
		if ( get().busy ) {
			return;
		}
		set( { busy: 'publish' } );
		try {
			if ( ! ( await get().flush() ) ) {
				toast( Object.keys( get().conflicts ).length ? __( 'No se publicó: primero elige qué versión conservar.' ) : __( 'No se publicó: tus últimos cambios todavía no se pudieron guardar.' ), 'red' );
				return;
			}
			await compileAndSync( 'publish' );
		} finally {
			set( { busy: '' } );
		}
	},

	recompile: async () => {
		if ( get().busy ) {
			return;
		}
		set( { busy: 'recompile' } );
		try {
			await compileAndSync( 'recompile' );
		} finally {
			set( { busy: '' } );
		}
	},

	discard: async () => {
		if ( get().busy ) {
			return;
		}
		set( { busy: 'discard' } );
		try {
			await pass;
			const state = await api<State>( 'discard', 'POST' );
			get().hydrate( state );
			toast( __( 'Cambios descartados: volviste a lo publicado.' ) );
		} catch ( error ) {
			toast( __( 'No se pudo descartar:' ) + ' ' + errorText( error ), 'red' );
		} finally {
			set( { busy: '' } );
		}
	},

	reloadPreview: () => set( ( s ) => ( { previewNonce: s.previewNonce + 1 } ) ),
} ) );

/** Marca documentos como editados: quedan pendientes y un error anterior deja de frenar el guardado. */
function touch( s: Store, keys: string[] ): Partial<Store> {
	for ( const key of keys ) {
		touched.set( key, ++clock );
	}
	return { pending: { ...s.pending, ...Object.fromEntries( keys.map( ( k ) => [ k, true as const ] ) ) }, halted: false };
}

/** Un documento eliminado ya no se guarda ni tiene conflictos. */
function forget( s: Store, key: string ): Partial<Store> {
	touched.delete( key );
	return { pending: omit( s.pending, key ), conflicts: omit( s.conflicts, key ), sitePending: true };
}

/** Guarda una vez cada documento pendiente. Lo que se edite mientras se envía queda pendiente de nuevo. */
async function savePass(): Promise<boolean> {
	const { getState: get, setState: set } = useStore;
	const keys = Object.keys( get().pending ).filter( ( key ) => ! ( key in get().conflicts ) );
	if ( ! keys.length ) {
		return ! Object.keys( get().conflicts ).length;
	}
	set( { saving: true } );
	let failed: unknown = null;
	let saved = false;
	for ( const key of keys ) {
		const s = get();
		const [ kind, rawId ] = key.split( ':' );
		const id = Number( rawId );
		const doc = kind === 'settings' ? s.settings : kind === 'menu' ? s.menus.find( ( m ) => m.id === id ) : s.profiles.find( ( p ) => p.id === id );
		set( { pending: omit( s.pending, key ) } );
		if ( ! doc ) {
			continue;
		}
		sending.add( key );
		try {
			if ( kind === 'settings' ) {
				await api( 'settings', 'PUT', { settings: doc } );
				set( { sitePending: true } );
			} else {
				const r = await api<{ rev: string; dropped?: number }>( `${ kind }s/${ id }`, 'PUT', { [ kind! ]: doc, rev: s.revs[ key ] ?? '' } );
				set( ( n ) => ( { revs: { ...n.revs, [ key ]: r.rev }, serverDrafts: Math.max( 1, n.serverDrafts ) } ) );
				if ( r.dropped ) {
					toast( `${ r.dropped } ${ __( 'ítems no caben y no se guardaron: un menú admite 6 niveles y 1.500 ítems. Súbelos de nivel o repártelos.' ) }`, 'red' );
				}
			}
			saved = true;
		} catch ( error ) {
			if ( error instanceof ApiError && error.code === 'imm_conflict' && error.data.doc ) {
				const theirs = kind === 'profile' ? withProfileDefaults( error.data.doc as Profile, get().presets ) : ( error.data.doc as Menu );
				const rev = String( error.data.rev ?? '' );
				if ( canon( theirs ) === canon( doc ) ) {
					// Era este mismo guardado: llegó, pero se perdió la respuesta.
					set( ( n ) => ( { revs: { ...n.revs, [ key ]: rev } } ) );
					saved = true;
				} else {
					set( ( n ) => ( { conflicts: { ...n.conflicts, [ key ]: { doc: theirs, rev } }, pending: { ...n.pending, [ key ]: true } } ) );
				}
			} else {
				failed = error;
				set( ( n ) => ( { pending: { ...n.pending, [ key ]: true } } ) ); // No se guardó: vuelve a quedar pendiente.
				if ( ! ( error instanceof ApiError ) || error.temporary || error.code === 'session' ) {
					sending.delete( key );
					break; // Sin conexión o sin sesión, los demás fallarían igual.
				}
			}
		}
		sending.delete( key );
	}
	set( ( s ) => ( {
		saving: false,
		previewNonce: s.previewNonce + ( saved ? 1 : 0 ),
		...( failed ? { saveError: errorText( failed ), failures: s.failures + 1, halted: failed instanceof ApiError && ! failed.temporary } : { saveError: '', failures: 0, halted: false } ),
	} ) );
	return ! failed && ! Object.keys( get().conflicts ).length;
}

/** Publica (o recompila) y trae el estado real del sitio, también si algo falló a mitad de camino. */
async function compileAndSync( action: 'publish' | 'recompile' ): Promise<void> {
	const since = clock;
	let error = '';
	let result: PublishResult | null = null;
	try {
		result = await api<PublishResult>( action, 'POST' );
	} catch ( e ) {
		error = errorText( e );
	}
	try {
		useStore.getState().hydrate( await api<State>( 'state' ), since );
	} catch ( e ) {
		error ||= errorText( e );
	}
	if ( error ) {
		toast( ( action === 'publish' ? __( 'No se pudo publicar:' ) : __( 'No se pudo recompilar:' ) ) + ' ' + error, 'red' );
	} else if ( result?.compile.queued ) {
		toast( __( 'Guardado. Otra publicación estaba en curso: la tuya saldrá en menos de un minuto.' ), 'amber' );
	} else {
		const purged = result?.compile.purged?.length ? ' · ' + __( 'Caché purgada:' ) + ' ' + result.compile.purged.join( ', ' ) : '';
		toast( ( action === 'publish' ? __( 'Publicado.' ) : __( 'Menú recompilado: el sitio ya muestra lo publicado.' ) ) + purged );
	}
}

/** ¿Hay algo guardado o por guardar que los visitantes todavía no ven? */
export const isUnpublished = ( s: Store ): boolean => s.serverDrafts > 0 || s.sitePending || s.health !== '' || Object.keys( s.pending ).length > 0;

/**
 * Historial para deshacer: guarda el estado anterior antes de cada cambio. Las ediciones seguidas
 * del mismo documento en menos de 500 ms (escribir en un campo) cuentan como una sola.
 */
function record( s: Store, key: string ): Partial<Store> {
	const now = Date.now();
	if ( s.lastEdit.key === key && now - s.lastEdit.at < COALESCE_MS ) {
		return { lastEdit: { key, at: now }, future: [] };
	}
	const past = [ ...s.past, { menus: s.menus, profiles: s.profiles } ].slice( -HISTORY_CAP );
	return { past, future: [], lastEdit: { key, at: now } };
}

/**
 * Restaura una instantánea documento por documento (por id): se conservan el orden actual de los
 * perfiles y los menús o perfiles creados o borrados después (eso ya está en el servidor). Los
 * documentos que cambian quedan pendientes para que el autoguardado los envíe.
 */
function travel( s: Store, direction: 'undo' | 'redo' ): Partial<Store> {
	const from = direction === 'undo' ? s.past : s.future;
	const target = from[ from.length - 1 ];
	if ( ! target ) {
		return {};
	}
	const current: Snapshot = { menus: s.menus, profiles: s.profiles };
	const changed: string[] = [];
	const menuMap = new Map( target.menus.map( ( m ) => [ m.id, m ] ) );
	const profileMap = new Map( target.profiles.map( ( p ) => [ p.id, p ] ) );
	const menus = s.menus.map( ( m ) => {
		const next = menuMap.get( m.id );
		if ( next && next !== m ) {
			changed.push( `menu:${ m.id }` );
			return next;
		}
		return m;
	} );
	const profiles = s.profiles.map( ( p ) => {
		const next = profileMap.get( p.id );
		if ( next && next !== p ) {
			changed.push( `profile:${ p.id }` );
			return next;
		}
		return p;
	} );
	const rest = from.slice( 0, -1 );
	const other = direction === 'undo' ? [ ...s.future, current ] : [ ...s.past, current ];
	return {
		menus,
		profiles,
		...touch( s, changed ),
		lastEdit: { key: '', at: 0 },
		...( direction === 'undo' ? { past: rest, future: other } : { future: rest, past: other } ),
	};
}

export function useActiveProfile(): Profile | undefined {
	return useStore( ( s ) => s.profiles.find( ( p ) => p.id === s.activeProfileId ) );
}

export function useActiveMenu(): Menu | undefined {
	return useStore( ( s ) => s.menus.find( ( m ) => m.id === s.activeMenuId ) );
}

export function newId( prefix = 'i_' ): string {
	const bytes = new Uint8Array( 4 );
	crypto.getRandomValues( bytes );
	return prefix + Array.from( bytes, ( b ) => b.toString( 16 ).padStart( 2, '0' ) ).join( '' );
}

export function makeItem( patch: Partial<MenuItem> = {} ): MenuItem {
	const base = useStore.getState().defaults?.item;
	const item = structuredClone( base ) as MenuItem;
	return { ...item, id: newId(), children: [], ...patch };
}

export function makeBottomItem( patch: Partial<BottomItem> = {} ): BottomItem {
	const base = useStore.getState().defaults?.bottom_item;
	return { ...( structuredClone( base ) as BottomItem ), id: newId( 'b_' ), ...patch };
}

/** Actualiza un valor anidado de forma inmutable: setIn(obj, ['drawer','side'], 'right'). */
export function setIn<T>( obj: T, path: ( string | number )[], value: unknown ): T {
	if ( ! path.length ) {
		return value as T;
	}
	const [ head, ...rest ] = path as [ string | number, ...( string | number )[] ];
	const source = obj as unknown as Record<string | number, unknown>;
	const copy = ( Array.isArray( obj ) ? [ ...( obj as unknown[] ) ] : { ...source } ) as Record<string | number, unknown>;
	copy[ head ] = setIn( source[ head ], rest, value );
	return copy as unknown as T;
}

/** Cambia un valor del perfil activo por ruta: setProfile(['drawer', 'side'], 'right'). */
export function setProfile( path: ( string | number )[], value: unknown ): void {
	useStore.getState().updateProfile( ( p ) => setIn( p, path, value ) );
}
