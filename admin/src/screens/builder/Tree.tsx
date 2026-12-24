import {
	closestCenter,
	DndContext,
	DragOverlay,
	KeyboardSensor,
	MeasuringStrategy,
	PointerSensor,
	useSensor,
	useSensors,
	type DragEndEvent,
	type DragMoveEvent,
	type DragOverEvent,
	type DragStartEvent,
} from '@dnd-kit/core';
import { SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { ArrowDown, ArrowUp, ChevronRight, Copy, Database, GripVertical, IndentDecrease, IndentIncrease, Minus, MoreHorizontal, Trash2, Type } from 'lucide-react';
import { useMemo, useState, type KeyboardEvent } from 'react';
import { createPortal } from 'react-dom';
import { IconView } from '@/components/IconView';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { dndAccessibility } from '@/lib/dnd';
import { __ } from '@/lib/i18n';
import { useStore } from '@/lib/store';
import { toast } from '@/lib/toast';
import type { MenuItem } from '@/lib/types';
import { cn } from '@/lib/utils';
import { canIndent, findItem, flatten, INDENT, project, withoutDescendants, type FlatItem } from './tree';

export interface TreeActions {
	onMove: ( activeId: string, overId: string, projection: { depth: number; parentId: string | null } ) => void;
	onIndent: ( id: string ) => void;
	onOutdent: ( id: string ) => void;
	onShift: ( id: string, delta: -1 | 1 ) => void;
	onDuplicate: ( id: string ) => void;
	onRemove: ( id: string ) => void;
	onSelect: ( id: string ) => void;
}

const SOURCE_LABEL: Record<string, string> = {
	woo_categories: __( 'Categorías de WooCommerce' ),
	wp_menu: __( 'Menú de WordPress' ),
	taxonomy: __( 'Categorías o etiquetas' ),
	posts: __( 'Contenido' ),
};

export function itemTitle( item: MenuItem ): string {
	if ( item.type === 'divider' ) {
		return __( 'Divisor' );
	}
	if ( item.type === 'source' ) {
		const base = SOURCE_LABEL[ item.source.kind ] ?? __( 'Fuente dinámica' );
		// Con el nombre de la taxonomía, del contenido o del menú, para distinguir varias fuentes del mismo tipo.
		const { kind } = item.source;
		const env = useStore.getState().env;
		const detail =
			kind === 'taxonomy'
				? env?.taxonomies?.find( ( x ) => x.slug === item.source.taxonomy )?.label ?? item.source.taxonomy
				: kind === 'posts'
				? env?.post_types?.find( ( x ) => x.slug === item.source.post_type )?.label ?? item.source.post_type
				: kind === 'wp_menu'
				? env?.wp_menus.find( ( x ) => x.id === item.source.menu_id )?.name ?? ''
				: '';
		return detail ? `${ base } · ${ detail }` : base;
	}
	return item.label || __( '(sin etiqueta)' );
}

/** «/producto/camiseta/» de un enlace, o el nombre del contenido vinculado si ya no tiene dirección. */
export function linkText( item: MenuItem ): string {
	const path = item.url.replace( /^https?:\/\/[^/]+/, '' );
	if ( path || ! item.object.kind ) {
		return path;
	}
	const env = useStore.getState().env;
	const type = item.object.kind === 'term' ? env?.taxonomies?.find( ( x ) => x.slug === item.object.type )?.label : env?.post_types?.find( ( x ) => x.slug === item.object.type )?.label;
	return ( type ? type + ': ' : '' ) + __( 'ya no existe o no es público' );
}

export function Tree( { items, selected, actions }: { items: MenuItem[]; selected: string; actions: TreeActions } ) {
	const [ collapsed, setCollapsed ] = useState<Set<string>>( new Set() );
	const [ activeId, setActiveId ] = useState<string | null>( null );
	const [ overId, setOverId ] = useState<string | null>( null );
	const [ offsetX, setOffsetX ] = useState( 0 );

	const flat = useMemo( () => {
		const all = flatten( items, null, 0, collapsed );
		return activeId ? withoutDescendants( all, activeId ) : all;
	}, [ items, collapsed, activeId ] );

	const projection = activeId && overId ? project( flat, activeId, overId, offsetX ) : null;
	const sensors = useSensors( useSensor( PointerSensor, { activationConstraint: { distance: 4 } } ), useSensor( KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates } ) );
	const active = activeId ? flat.find( ( f ) => f.id === activeId ) : null;
	const nameOf = ( id: string | number ) => {
		const item = findItem( items, String( id ) );
		return item ? `«${ itemTitle( item ) }»` : '';
	};

	const reset = () => {
		setActiveId( null );
		setOverId( null );
		setOffsetX( 0 );
	};

	return (
		<DndContext
			sensors={ sensors }
			accessibility={ dndAccessibility( nameOf ) }
			collisionDetection={ closestCenter }
			measuring={ { droppable: { strategy: MeasuringStrategy.Always } } }
			onDragStart={ ( e: DragStartEvent ) => {
				setActiveId( String( e.active.id ) );
				setOverId( String( e.active.id ) );
			} }
			onDragMove={ ( e: DragMoveEvent ) => setOffsetX( e.delta.x ) }
			onDragOver={ ( e: DragOverEvent ) => setOverId( e.over ? String( e.over.id ) : null ) }
			onDragEnd={ ( e: DragEndEvent ) => {
				if ( projection && e.over ) {
					actions.onMove( String( e.active.id ), String( e.over.id ), projection );
				} else if ( e.over && e.over.id !== e.active.id ) {
					toast( `${ nameOf( e.active.id ) } ${ __( 'no cabe ahí con sus submenús: un menú admite hasta 6 niveles.' ) }`, 'amber' );
				}
				reset();
			} }
			onDragCancel={ reset }
		>
			<SortableContext items={ flat.map( ( f ) => f.id ) } strategy={ verticalListSortingStrategy }>
				<ul className="imm:flex imm:flex-col imm:gap-1" aria-label={ __( 'Ítems del menú' ) }>
					{ flat.map( ( f ) => (
						<Row
							key={ f.id }
							entry={ f }
							items={ items }
							depth={ f.id === activeId && projection ? projection.depth : f.depth }
							selected={ selected === f.id }
							collapsed={ collapsed.has( f.id ) }
							onToggle={ () =>
								setCollapsed( ( prev ) => {
									const next = new Set( prev );
									if ( next.has( f.id ) ) {
										next.delete( f.id );
									} else {
										next.add( f.id );
									}
									return next;
								} )
							}
							actions={ actions }
						/>
					) ) }
				</ul>
			</SortableContext>
			{ createPortal(
				<DragOverlay dropAnimation={ null }>
					{ active ? (
						<div className="imm-root">
							<RowBody entry={ active } overlay />
						</div>
					) : null }
				</DragOverlay>,
				document.body
			) }
		</DndContext>
	);
}

function Row( { entry, items, depth, selected, collapsed, onToggle, actions }: { entry: FlatItem; items: MenuItem[]; depth: number; selected: boolean; collapsed: boolean; onToggle: () => void; actions: TreeActions } ) {
	const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable( { id: entry.id } );
	return (
		<li
			ref={ setNodeRef }
			style={ { transform: CSS.Translate.toString( transform ), transition, paddingLeft: depth * INDENT } }
			className={ cn( 'imm:relative', isDragging && 'imm:opacity-40' ) }
		>
			<RowBody
				entry={ entry }
				items={ items }
				selected={ selected }
				collapsed={ collapsed }
				onToggle={ onToggle }
				actions={ actions }
				handle={
					<button
						type="button"
						ref={ setActivatorNodeRef }
						{ ...attributes }
						{ ...listeners }
						aria-label={ `${ __( 'Arrastrar' ) } «${ itemTitle( entry.item ) }»` }
						title={ __( 'Arrastrar para mover' ) }
						className="imm:flex imm:h-11 imm:w-7 imm:shrink-0 imm:cursor-grab imm:touch-none imm:items-center imm:justify-center imm:rounded imm:text-zinc-500 imm:hover:text-zinc-700 imm:active:cursor-grabbing"
					>
						<GripVertical className="imm:size-4" aria-hidden />
					</button>
				}
			/>
		</li>
	);
}

function RowBody( {
	entry,
	items,
	selected = false,
	collapsed = false,
	onToggle,
	actions,
	handle,
	overlay = false,
}: {
	entry: FlatItem;
	items?: MenuItem[];
	selected?: boolean;
	collapsed?: boolean;
	onToggle?: () => void;
	actions?: TreeActions;
	handle?: React.ReactNode;
	overlay?: boolean;
} ) {
	const { item } = entry;
	const hasChildren = item.children.length > 0;
	const heading = item.type === 'heading';
	const source = item.type === 'source';
	const divider = item.type === 'divider';

	/** Alt + flechas: subir, bajar, sangrar y quitar sangría sin arrastrar. */
	const onKeyDown = ( event: KeyboardEvent ) => {
		if ( ! event.altKey || ! actions || ! items ) {
			return;
		}
		const run: Record<string, () => void> = {
			ArrowUp: () => actions.onShift( item.id, -1 ),
			ArrowDown: () => actions.onShift( item.id, 1 ),
			ArrowLeft: () => entry.depth > 0 && actions.onOutdent( item.id ),
			ArrowRight: () => canIndent( items, entry ) === 'ok' && actions.onIndent( item.id ),
		};
		if ( run[ event.key ] ) {
			event.preventDefault();
			run[ event.key ]!();
			const el = event.currentTarget as HTMLElement;
			window.setTimeout( () => el.focus(), 0 ); // Mover la fila en la lista le quita el foco.
		}
	};

	return (
		<div
			className={ cn(
				'imm:relative imm:flex imm:min-h-11 imm:cursor-pointer imm:items-center imm:gap-1.5 imm:rounded-lg imm:border imm:bg-white imm:pr-1.5 imm:pl-1 imm:transition-colors',
				selected ? 'imm:border-zinc-900 imm:ring-1 imm:ring-zinc-900' : 'imm:border-zinc-200 imm:hover:border-zinc-300',
				heading && ! selected && 'imm:bg-zinc-50',
				source && ! selected && 'imm:border-dashed imm:border-violet-300 imm:bg-violet-50/50',
				overlay && 'imm:shadow-xl imm:ring-1 imm:ring-zinc-900'
			) }
		>
			{ handle ?? <span className="imm:w-7" /> }
			{ hasChildren ? (
				<button
					type="button"
					onClick={ onToggle }
					aria-label={ `${ __( 'Submenú de' ) } «${ itemTitle( item ) }»` }
					aria-expanded={ ! collapsed }
					className="imm:relative imm:z-10 imm:flex imm:h-9 imm:w-6 imm:shrink-0 imm:items-center imm:justify-center imm:rounded imm:text-zinc-500 imm:hover:bg-zinc-100"
				>
					<ChevronRight className={ cn( 'imm:size-3.5 imm:transition-transform', ! collapsed && 'imm:rotate-90' ) } aria-hidden />
				</button>
			) : (
				// El hueco de la flecha solo si algún ítem la tiene: así los nombres quedan alineados.
				items?.some( ( i ) => i.children.length > 0 ) && <span className="imm:w-6 imm:shrink-0" />
			) }
			<span className={ cn( 'imm:flex imm:size-7 imm:shrink-0 imm:items-center imm:justify-center imm:overflow-hidden imm:rounded-md', source ? 'imm:bg-violet-100 imm:text-violet-700' : 'imm:bg-zinc-100 imm:text-zinc-600' ) }>
				{ source ? (
					<Database className="imm:size-3.5" aria-hidden />
				) : divider ? (
					<Minus className="imm:size-3.5" aria-hidden />
				) : heading ? (
					<Type className="imm:size-3.5" aria-hidden />
				) : item.image.url ? (
					<img src={ item.image.url } alt="" className="imm:size-full imm:object-cover" />
				) : item.icon ? (
					<IconView name={ item.icon } className="imm:size-3.5" />
				) : (
					<span className="imm:size-1.5 imm:rounded-full imm:bg-zinc-400" />
				) }
			</span>
			{ /* Botón real: se abre con Enter. Su área (after) cubre toda la fila, así que el clic vale en cualquier parte. */ }
			<button
				type="button"
				disabled={ ! actions }
				data-imm-item={ item.id }
				aria-pressed={ selected }
				onClick={ () => actions?.onSelect( item.id ) }
				onKeyDown={ onKeyDown }
				className="imm:min-w-0 imm:flex-1 imm:px-0 imm:py-1.5 imm:text-left imm:after:absolute imm:after:inset-0 imm:after:rounded-lg imm:after:content-[''] imm:focus-visible:outline-none imm:focus-visible:after:outline-2 imm:focus-visible:after:outline-offset-1 imm:focus-visible:after:outline-zinc-900"
			>
				<span className={ cn( 'imm:block imm:truncate imm:text-[13px]', heading ? 'imm:text-[11px] imm:font-semibold imm:tracking-wide imm:text-zinc-500 imm:uppercase' : 'imm:font-medium imm:text-zinc-900', divider && 'imm:text-zinc-500' ) }>
					{ itemTitle( item ) }
				</span>
				{ ! heading && ! divider && (
					<span className={ cn( 'imm:block imm:truncate imm:text-[11px]', ! source && item.object.kind && ! item.url ? 'imm:font-medium imm:text-amber-700' : 'imm:text-zinc-500' ) }>
						{ source
							? item.source.kind === 'wp_menu'
								? __( 'Se sincroniza con el menú elegido' )
								: `${ item.source.depth === 1 ? __( '1 nivel' ) : `${ item.source.depth } ${ __( 'niveles' ) }` } · ${ item.source.with_images ? __( 'con imágenes' ) : __( 'sin imágenes' ) }`
							: linkText( item ) || ( hasChildren ? __( 'Abre su submenú' ) : __( 'Sin enlace' ) ) }
					</span>
				) }
			</button>
			{ item.badge.text && <span className="imm:rounded-full imm:bg-rose-500 imm:px-1.5 imm:py-0.5 imm:text-[10px] imm:font-semibold imm:text-white">{ item.badge.text }</span> }
			{ item.highlight && <span className="imm:size-1.5 imm:rounded-full imm:bg-orange-500" title={ __( 'Destacado' ) } /> }
			{ item.visibility !== 'any' && <span className="imm:rounded imm:bg-sky-50 imm:px-1.5 imm:py-0.5 imm:text-[10px] imm:font-medium imm:text-sky-700">{ item.roles.length ? __( 'Por rol' ) : item.visibility === 'logged_in' ? __( 'Conectados' ) : __( 'Visitantes' ) }</span> }
			{ hasChildren && <span className="imm:text-[11px] imm:text-zinc-500 imm:tabular-nums" title={ __( 'Ítems en su submenú' ) }>{ item.children.length }</span> }
			{ actions && items && <RowMenu entry={ entry } items={ items } actions={ actions } /> }
		</div>
	);
}

/** Acciones de un ítem: siempre a la vista (también en tableta y con teclado), con su nombre escrito. */
function RowMenu( { entry, items, actions }: { entry: FlatItem; items: MenuItem[]; actions: TreeActions } ) {
	const [ open, setOpen ] = useState( false );
	const { item } = entry;
	const siblings = entry.parentId ? findItem( items, entry.parentId )?.children ?? [] : items;
	const previous = siblings[ entry.index - 1 ];
	const indentable = canIndent( items, entry );
	const act = ( fn: () => void, close = true ) => () => {
		fn();
		if ( close ) {
			setOpen( false );
		}
	};
	return (
		<Popover open={ open } onOpenChange={ setOpen }>
			<PopoverTrigger asChild>
				<button type="button" aria-label={ `${ __( 'Acciones de' ) } «${ itemTitle( item ) }»` } title={ __( 'Mover, duplicar o eliminar' ) } className="imm:relative imm:z-10 imm:flex imm:size-9 imm:shrink-0 imm:items-center imm:justify-center imm:rounded-md imm:text-zinc-500 imm:hover:bg-zinc-100 imm:hover:text-zinc-900 imm:aria-expanded:bg-zinc-100 imm:aria-expanded:text-zinc-900">
					<MoreHorizontal className="imm:size-4" aria-hidden />
				</button>
			</PopoverTrigger>
			<PopoverContent align="end" className="imm:w-64 imm:p-1.5" aria-label={ `${ __( 'Acciones de' ) } «${ itemTitle( item ) }»` }>
				<MenuButton icon={ ArrowUp } label={ __( 'Subir' ) } keys="Alt ↑" disabled={ entry.index === 0 } onClick={ act( () => actions.onShift( item.id, -1 ), false ) } />
				<MenuButton icon={ ArrowDown } label={ __( 'Bajar' ) } keys="Alt ↓" disabled={ entry.index >= siblings.length - 1 } onClick={ act( () => actions.onShift( item.id, 1 ), false ) } />
				<MenuButton
					icon={ IndentIncrease }
					label={ previous && indentable !== 'parent' ? `${ __( 'Meter en' ) } «${ itemTitle( previous ) }»` : __( 'Meter en el ítem anterior' ) }
					keys="Alt →"
					disabled={ indentable !== 'ok' }
					hint={ indentable === 'depth' ? __( 'Ya no cabe: un menú admite 6 niveles.' ) : indentable === 'parent' ? __( 'El ítem anterior no admite submenú.' ) : undefined }
					onClick={ act( () => actions.onIndent( item.id ) ) }
				/>
				<MenuButton icon={ IndentDecrease } label={ __( 'Sacar de su submenú' ) } keys="Alt ←" disabled={ entry.depth === 0 } onClick={ act( () => actions.onOutdent( item.id ) ) } />
				<div className="imm:my-1 imm:h-px imm:bg-zinc-100" />
				<MenuButton icon={ Copy } label={ __( 'Duplicar' ) } onClick={ act( () => actions.onDuplicate( item.id ) ) } />
				<MenuButton icon={ Trash2 } label={ item.children.length ? __( 'Eliminar con su submenú' ) : __( 'Eliminar' ) } danger onClick={ act( () => actions.onRemove( item.id ) ) } />
			</PopoverContent>
		</Popover>
	);
}

function MenuButton( { icon: Icon, label, keys, hint, onClick, disabled, danger }: { icon: typeof ArrowUp; label: string; keys?: string; hint?: string; onClick: () => void; disabled?: boolean; danger?: boolean } ) {
	return (
		<button
			type="button"
			disabled={ disabled }
			onClick={ onClick }
			className={ cn(
				'imm:flex imm:min-h-9 imm:w-full imm:items-center imm:gap-2.5 imm:rounded-md imm:px-2.5 imm:py-1.5 imm:text-left imm:text-[13px] imm:text-zinc-800 imm:hover:bg-zinc-100 imm:disabled:cursor-default imm:disabled:text-zinc-400 imm:disabled:hover:bg-transparent imm:[&_svg]:size-4 imm:[&_svg]:shrink-0',
				danger && 'imm:text-red-700 imm:hover:bg-red-50'
			) }
		>
			<Icon aria-hidden />
			<span className="imm:min-w-0 imm:flex-1">
				<span className="imm:block imm:truncate">{ label }</span>
				{ hint && <span className="imm:block imm:text-[11px] imm:text-zinc-500">{ hint }</span> }
			</span>
			{ keys && <kbd className="imm:hidden imm:font-sans imm:text-[11px] imm:text-zinc-500 imm:sm:block">{ keys }</kbd> }
		</button>
	);
}
