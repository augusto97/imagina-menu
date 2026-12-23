import { Check, ChevronDown, CloudUpload, Loader2, Plus, Redo2, RotateCcw, Smartphone, Trash2, Undo2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { ConfirmDialog } from './ui/dialog';
import { Input } from './ui/input';
import { Popover, PopoverContent, PopoverTrigger } from './ui/popover';
import { createProfile, deleteProfile } from '@/lib/actions';
import { __ } from '@/lib/i18n';
import { isUnpublished, useActiveProfile, useStore } from '@/lib/store';
import type { Profile } from '@/lib/types';
import { useRouter } from '@/lib/router';
import { cn } from '@/lib/utils';

const isMac = /Mac|iPhone|iPad/.test( navigator.platform );

/** Atajos de deshacer/rehacer. Dentro de un campo de texto se respeta el deshacer del navegador. */
function useUndoShortcuts() {
	useEffect( () => {
		const handler = ( event: KeyboardEvent ) => {
			const mod = isMac ? event.metaKey : event.ctrlKey;
			if ( ! mod || event.altKey ) {
				return;
			}
			const el = document.activeElement as HTMLElement | null;
			if ( el && ( el.matches( 'input, textarea, select, [contenteditable=""], [contenteditable="true"]' ) || el.isContentEditable ) ) {
				return;
			}
			const key = event.key.toLowerCase();
			if ( key === 'z' && ! event.shiftKey ) {
				event.preventDefault();
				useStore.getState().undo();
			} else if ( ( key === 'z' && event.shiftKey ) || ( key === 'y' && ! isMac ) ) {
				event.preventDefault();
				useStore.getState().redo();
			}
		};
		window.addEventListener( 'keydown', handler );
		return () => window.removeEventListener( 'keydown', handler );
	}, [] );
}

export function TopBar( { preview }: { preview?: { open: boolean; toggle: () => void } } ) {
	useUndoShortcuts();
	const canUndo = useStore( ( s ) => s.past.length > 0 );
	const canRedo = useStore( ( s ) => s.future.length > 0 );
	const profiles = useStore( ( s ) => s.profiles );
	const active = useActiveProfile();
	const busy = useStore( ( s ) => s.busy );
	const unpublished = useStore( isUnpublished );
	const compileError = useStore( ( s ) => !! s.compile.error );
	const [ confirmDiscard, setConfirmDiscard ] = useState( false );

	return (
		<div className="imm:sticky imm:top-0 imm:z-20 imm:border-b imm:border-zinc-200 imm:bg-white/95 imm:backdrop-blur imm:min-[601px]:top-[46px] imm:min-[783px]:top-8">
			<div className="imm:@container imm:px-3 imm:py-2.5 imm:md:px-5">
			<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-x-1.5 imm:gap-y-2 imm:@[700px]:gap-x-3">
				<ProfileSwitcher profiles={ profiles } active={ active } />
				<div className="imm:flex imm:flex-1 imm:justify-end">
					<SaveState />
				</div>
				{ /* En pantallas angostas, una segunda fila con todo a la mano: solo iconos, y «Publicar» con texto. */ }
				<div className="imm:flex imm:w-full imm:items-center imm:gap-1.5 imm:@[560px]:w-auto imm:@[700px]:gap-3">
				<div className="imm:flex imm:items-center">
					<Button size="icon" variant="ghost" disabled={ ! canUndo } onClick={ () => useStore.getState().undo() } title={ __( 'Deshacer' ) + ( isMac ? ' (⌘Z)' : ' (Ctrl+Z)' ) } aria-label={ __( 'Deshacer' ) }>
						<Undo2 aria-hidden />
					</Button>
					<Button size="icon" variant="ghost" disabled={ ! canRedo } onClick={ () => useStore.getState().redo() } title={ __( 'Rehacer' ) + ( isMac ? ' (⇧⌘Z)' : ' (Ctrl+Y)' ) } aria-label={ __( 'Rehacer' ) }>
						<Redo2 aria-hidden />
					</Button>
				</div>
				{ preview && (
					<Button size="sm" variant="outline" aria-label={ __( 'Vista previa' ) } title={ __( 'Vista previa' ) } aria-pressed={ preview.open } onClick={ preview.toggle } className={ cn( preview.open && 'imm:bg-zinc-100' ) }>
						<Smartphone aria-hidden />
						<span className="imm:hidden imm:@[900px]:inline">{ __( 'Vista previa' ) }</span>
					</Button>
				) }
				<Button size="sm" variant="ghost" aria-label={ __( 'Descartar los cambios sin publicar' ) } title={ __( 'Descartar los cambios sin publicar' ) } disabled={ ! unpublished || !! busy } onClick={ () => setConfirmDiscard( true ) }>
					<RotateCcw aria-hidden />
					<span className="imm:hidden imm:@[900px]:inline">{ __( 'Descartar' ) }</span>
				</Button>
				<Button size="sm" className="imm:ml-auto imm:@[560px]:ml-0" disabled={ !! busy || ( ! unpublished && ! compileError ) } onClick={ () => void useStore.getState().publish() }>
					{ busy === 'publish' ? <Loader2 className="imm:animate-spin" aria-hidden /> : <CloudUpload aria-hidden /> }
					{ busy === 'publish' ? __( 'Publicando…' ) : __( 'Publicar' ) }
				</Button>
				</div>
			</div>
			</div>
			<SaveProblems />
			<ConfirmDialog
				open={ confirmDiscard }
				onOpenChange={ setConfirmDiscard }
				title={ __( '¿Descartar los cambios sin publicar?' ) }
				description={ __( 'Se borran los borradores de todos los menús y perfiles y se vuelve a lo publicado. Los ajustes globales, el orden de los perfiles y lo que hayas eliminado no se revierten.' ) }
				confirmLabel={ __( 'Descartar cambios' ) }
				destructive
				pending={ busy === 'discard' }
				onConfirm={ async () => {
					await useStore.getState().discard();
					setConfirmDiscard( false );
				} }
			/>
		</div>
	);
}

/** Estado del guardado. El texto visible cambia mucho; al lector de pantalla solo le llega lo que importa. */
function SaveState() {
	const saving = useStore( ( s ) => s.saving );
	const pending = useStore( ( s ) => Object.keys( s.pending ).length > 0 );
	const unpublished = useStore( isUnpublished );
	const health = useStore( ( s ) => s.health );
	const problem = useStore( ( s ) => !! s.saveError || Object.keys( s.conflicts ).length > 0 );
	const working = saving || pending;
	const wasWorking = useRef( false );
	const [ said, setSaid ] = useState( '' );
	useEffect( () => {
		if ( wasWorking.current && ! working ) {
			setSaid( __( 'Borrador guardado' ) );
		} else if ( working ) {
			setSaid( '' );
		}
		wasWorking.current = working;
	}, [ working ] );

	return (
		<>
			<span className="imm:sr-only" role="status">
				{ said }
			</span>
			{ problem ? (
				<Badge tone="red">{ __( 'Sin guardar' ) }</Badge>
			) : working ? (
				<span className="imm:flex imm:items-center imm:gap-1.5 imm:text-xs imm:text-zinc-600">
					<Loader2 className="imm:size-3.5 imm:animate-spin" aria-hidden />
					{ __( 'Guardando borrador…' ) }
				</span>
			) : health ? (
				<Badge tone="red">{ __( 'El sitio no está al día' ) }</Badge>
			) : unpublished ? (
				<Badge tone="amber">{ __( 'Cambios sin publicar' ) }</Badge>
			) : (
				<span className="imm:flex imm:items-center imm:gap-1 imm:text-xs imm:text-zinc-600">
					<Check className="imm:size-3.5 imm:text-emerald-600" aria-hidden />
					{ __( 'Todo publicado' ) }
				</span>
			) }
		</>
	);
}

/** Lo que impide guardar: un error (con «Reintentar») o un documento que otra persona cambió. */
function SaveProblems() {
	const error = useStore( ( s ) => s.saveError );
	const halted = useStore( ( s ) => s.halted );
	const saving = useStore( ( s ) => s.saving );
	const conflicts = useStore( ( s ) => s.conflicts );
	const menus = useStore( ( s ) => s.menus );
	const profiles = useStore( ( s ) => s.profiles );
	const strip = 'imm:flex imm:flex-wrap imm:items-center imm:gap-x-3 imm:gap-y-2 imm:border-t imm:px-5 imm:py-2.5 imm:text-[13px]';
	return (
		<>
			{ error && (
				<div role="alert" className={ cn( strip, 'imm:border-red-200 imm:bg-red-50 imm:text-red-800' ) }>
					<span className="imm:min-w-0 imm:flex-1 imm:basis-64">
						<strong className="imm:font-semibold">{ __( 'No se pudo guardar.' ) }</strong> { error } { ! halted && __( 'Se vuelve a intentar solo.' ) }
					</span>
					<Button size="sm" variant="outline" disabled={ saving } onClick={ () => useStore.getState().retry() }>
						{ __( 'Reintentar' ) }
					</Button>
				</div>
			) }
			{ Object.keys( conflicts ).map( ( key ) => {
				const [ kind, id ] = key.split( ':' );
				const title = ( kind === 'menu' ? menus : profiles ).find( ( d ) => d.id === Number( id ) )?.title ?? '';
				return (
					<div key={ key } role="alert" className={ cn( strip, 'imm:border-amber-200 imm:bg-amber-50 imm:text-amber-900' ) }>
						<span className="imm:min-w-0 imm:flex-1 imm:basis-64">
							<strong className="imm:font-semibold">
								{ kind === 'menu' ? __( 'El menú' ) : __( 'El perfil' ) } «{ title }» { __( 'cambió mientras lo editabas.' ) }
							</strong>{ ' ' }
							{ __( 'Lo guardó otra persona o tú mismo en otra pestaña. ¿Qué versión conservas?' ) }
						</span>
						<Button size="sm" variant="outline" onClick={ () => useStore.getState().resolve( key, false ) }>
							{ __( 'Cargar la otra' ) }
						</Button>
						<Button size="sm" onClick={ () => useStore.getState().resolve( key, true ) }>
							{ __( 'Conservar la mía' ) }
						</Button>
					</div>
				);
			} ) }
		</>
	);
}

function ProfileSwitcher( { profiles, active }: { profiles: Profile[]; active?: Profile } ) {
	const [ open, setOpen ] = useState( false );
	const [ title, setTitle ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ remove, setRemove ] = useState< Profile | null >( null );
	const general = profiles.find( ( p ) => p.enabled && ! p.rules.conditions.length );
	const go = useRouter( ( s ) => s.go );
	const tag = ( p: Profile ) => ( ! p.enabled ? __( 'apagado' ) : p.rules.conditions.length ? __( 'con reglas' ) : p.id === general?.id ? __( 'general' ) : __( 'sin uso' ) );

	const create = async () => {
		setBusy( true );
		if ( await createProfile( title ) ) {
			setTitle( '' );
			setOpen( false );
		}
		setBusy( false );
	};

	return (
		<>
			<Popover open={ open } onOpenChange={ setOpen }>
				<PopoverTrigger asChild>
					<button type="button" className="imm:flex imm:items-center imm:gap-2 imm:rounded-md imm:px-2 imm:py-1.5 imm:text-left imm:hover:bg-zinc-100">
						<span className="imm:text-[11px] imm:font-medium imm:tracking-wide imm:text-zinc-500 imm:uppercase">{ __( 'Perfil' ) }</span>
						<span className="imm:text-[13px] imm:font-semibold imm:text-zinc-900">{ active?.title ?? '—' }</span>
						{ active && active.enabled && ( active.rules.conditions.length ? <Badge tone="blue">{ __( 'Con reglas' ) }</Badge> : active.id === general?.id ? <Badge tone="green">{ __( 'General' ) }</Badge> : null ) }
						<ChevronDown className="imm:size-3.5 imm:text-zinc-500" aria-hidden />
					</button>
				</PopoverTrigger>
				<PopoverContent className="imm:w-72 imm:p-1.5">
					<ul className="imm:flex imm:flex-col imm:gap-0.5">
						{ profiles.map( ( p ) => (
							<li key={ p.id } className="imm:group imm:flex imm:items-center">
								<button
									type="button"
									onClick={ () => {
										useStore.getState().setActiveProfile( p.id );
										setOpen( false );
									} }
									aria-current={ p.id === active?.id ? 'true' : undefined }
									className={ cn( 'imm:flex imm:flex-1 imm:items-center imm:gap-2 imm:rounded-md imm:px-2.5 imm:py-2 imm:text-left imm:text-[13px] imm:hover:bg-zinc-100', p.id === active?.id && 'imm:bg-zinc-100 imm:font-medium' ) }
								>
									<span className={ cn( 'imm:size-1.5 imm:rounded-full', p.enabled ? 'imm:bg-emerald-500' : 'imm:bg-zinc-300' ) } aria-hidden />
									<span className="imm:flex-1 imm:truncate">{ p.title }</span>
									<span className="imm:text-[11px] imm:text-zinc-500">{ tag( p ) }</span>
								</button>
								{ profiles.length > 1 && (
									<button type="button" aria-label={ __( 'Eliminar el perfil' ) + ' ' + p.title } onClick={ () => setRemove( p ) } className="imm:rounded-md imm:p-1.5 imm:text-zinc-500 imm:hover:bg-red-50 imm:hover:text-red-600">
										<Trash2 className="imm:size-3.5" aria-hidden />
									</button>
								) }
							</li>
						) ) }
					</ul>
					<div className="imm:mt-1.5 imm:flex imm:gap-1.5 imm:border-t imm:border-zinc-100 imm:p-1.5 imm:pt-2">
						<Input value={ title } onChange={ ( e ) => setTitle( e.target.value ) } aria-label={ __( 'Nombre del perfil nuevo' ) } placeholder={ __( 'Nombre del perfil nuevo' ) } className="imm:h-8 imm:text-xs" onKeyDown={ ( e ) => e.key === 'Enter' && title && void create() } />
						<Button size="sm" variant="outline" disabled={ ! title || busy } onClick={ create } aria-label={ __( 'Crear perfil' ) }>
							<Plus aria-hidden />
						</Button>
					</div>
					<button
						type="button"
						onClick={ () => {
							setOpen( false );
							go( 'perfiles' );
						} }
						className="imm:w-full imm:rounded-md imm:px-2.5 imm:pt-1 imm:pb-1.5 imm:text-left imm:text-[11px] imm:leading-snug imm:text-zinc-500 imm:hover:text-zinc-900"
					>
						{ __( 'Cada perfil puede tener reglas (qué páginas, qué usuarios). Ordénalos y edita sus reglas en Perfiles →' ) }
					</button>
				</PopoverContent>
			</Popover>
			<ConfirmDialog
				open={ !! remove }
				onOpenChange={ ( o ) => ! o && setRemove( null ) }
				title={ __( '¿Eliminar el perfil?' ) }
				description={ remove ? `«${ remove.title }» ${ __( 'se elimina de inmediato (no se puede deshacer).' ) }` : '' }
				confirmLabel={ __( 'Eliminar' ) }
				destructive
				onConfirm={ async () => {
					if ( remove ) {
						await deleteProfile( remove );
					}
					setRemove( null );
				} }
			/>
		</>
	);
}
