import { ChevronLeft, Database, FileSearch, FileText, Heading, Link, ListPlus, Minus, MousePointerClick, Plus, ShoppingBag, Tags } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Empty, PageHeader } from '@/components/common';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Select } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { __ } from '@/lib/i18n';
import { useRouter } from '@/lib/router';
import { makeItem, newId, useActiveMenu, useStore } from '@/lib/store';
import { toast } from '@/lib/toast';
import type { MenuItem, SearchResult } from '@/lib/types';
import { cn } from '@/lib/utils';
import { ItemEditor } from './builder/ItemEditor';
import { ObjectSearch } from './builder/ObjectSearch';
import { itemTitle, Tree, type TreeActions } from './builder/Tree';
import { cloneWithIds, countItems, findItem, flatten, indent, insertAfter, moveItem, outdent, removeItem, shift, updateItem } from './builder/tree';

export function Builder() {
	const menus = useStore( ( s ) => s.menus );
	const profiles = useStore( ( s ) => s.profiles );
	const env = useStore( ( s ) => s.env );
	const selected = useStore( ( s ) => s.selectedItemId );
	const menu = useActiveMenu();
	const go = useRouter( ( s ) => s.go );
	const [ adding, setAdding ] = useState( false );
	const [ searching, setSearching ] = useState( false );
	const editor = useRef<HTMLElement>( null );
	const selectedItem = menu && selected ? findItem( menu.items, selected ) : undefined;
	const editing = !! selectedItem;

	// Sin espacio para dos columnas, el editor reemplaza a la lista: se muestra desde arriba.
	useEffect( () => {
		const el = editor.current;
		if ( editing && el && el.getBoundingClientRect().top < 100 && window.getComputedStyle( el ).position !== 'sticky' ) {
			el.scrollIntoView( { block: 'start' } );
		}
		// La lista quedó oculta con el botón que tenía el foco.
		if ( editing && document.activeElement === document.body ) {
			el?.querySelector<HTMLElement>( 'button' )?.focus( { preventScroll: true } );
		}
	}, [ editing, selected ] );

	if ( ! menu ) {
		return (
			<>
				<PageHeader title={ __( 'Constructor' ) } />
				<Empty icon={ <ListPlus /> } title={ __( 'No hay menús todavía' ) }>
					<Button className="imm:mt-3" onClick={ () => go( 'menus' ) }>
						{ __( 'Crear un menú' ) }
					</Button>
				</Empty>
			</>
		);
	}

	const update = ( fn: ( items: MenuItem[] ) => MenuItem[] ) => useStore.getState().updateMenu( menu.id, ( m ) => ( { ...m, items: fn( m.items ) } ) );
	const select = ( id: string ) => useStore.getState().selectItem( id );
	const add = ( item: MenuItem ) => {
		update( ( items ) => insertAfter( items, selected, item ) );
		select( item.id );
		setAdding( false );
	};
	const usedBy = profiles.filter( ( p ) => p.drawer.menu_id === menu.id );

	const actions: TreeActions = {
		onMove: ( a, o, p ) => update( ( items ) => moveItem( items, a, o, p ) ),
		onIndent: ( id ) => update( ( items ) => indent( items, id ) ),
		onOutdent: ( id ) => update( ( items ) => outdent( items, id ) ),
		onShift: ( id, d ) => update( ( items ) => shift( items, id, d ) ),
		onDuplicate: ( id ) => {
			const original = findItem( menu.items, id );
			if ( original ) {
				const copy = cloneWithIds( original, () => newId() );
				update( ( items ) => insertAfter( items, id, copy ) );
				select( copy.id );
			}
		},
		onRemove: ( id ) => {
			const item = findItem( menu.items, id );
			const list = flatten( menu.items );
			const at = list.findIndex( ( f ) => f.id === id );
			const inside = item ? countItems( item.children ) : 0;
			const next = list[ at + 1 + inside ] ?? list[ at - 1 ];
			update( ( items ) => removeItem( items, id ) );
			if ( item && ( selected === id || findItem( item.children, selected ) ) ) {
				select( '' );
			}
			// El botón que tenía el foco ya no existe: sigue en el ítem vecino.
			window.setTimeout( () => document.querySelector<HTMLElement>( `[data-imm-item="${ next?.id ?? '' }"]` )?.focus(), 50 );
			if ( item ) {
				toast( `«${ itemTitle( item ) }» ${ inside ? `${ __( 'y su submenú' ) } (${ inside }) ` : '' }${ __( 'fuera del menú.' ) }`, 'green', { label: __( 'Deshacer' ), run: () => useStore.getState().undo() } );
			}
		},
		onSelect: select,
	};

	const addOptions = [
		{ icon: Link, label: __( 'Enlace personalizado' ), hint: __( 'Una URL cualquiera' ), run: () => add( makeItem( { label: __( 'Enlace nuevo' ) } ) ) },
		{
			icon: FileSearch,
			label: __( 'Página, producto o categoría' ),
			hint: __( 'Se actualiza si cambia su enlace' ),
			run: () => {
				setAdding( false );
				setSearching( true );
			},
		},
		{ icon: Heading, label: __( 'Encabezado de sección' ), hint: __( 'Título con ítems debajo' ), run: () => add( makeItem( { type: 'heading', label: __( 'Sección' ) } ) ) },
		{ icon: Minus, label: __( 'Divisor' ), hint: __( 'Línea separadora' ), run: () => add( makeItem( { type: 'divider' } ) ) },
		...( env?.woo
			? [
					{
						icon: ShoppingBag,
						label: __( 'Categorías de WooCommerce' ),
						hint: __( 'Dinámico, con imágenes' ),
						run: () => add( makeItem( { type: 'source', source: { ...makeItem().source, kind: 'woo_categories', depth: 3, with_images: true } } ) ),
					},
			  ]
			: [] ),
		{
			icon: Tags,
			label: __( 'Categorías o etiquetas' ),
			hint: __( 'Del blog o de cualquier contenido' ),
			run: () => add( makeItem( { type: 'source', source: { ...makeItem().source, kind: 'taxonomy', taxonomy: 'category', depth: 2, with_images: false } } ) ),
		},
		{
			icon: FileText,
			label: __( 'Entradas, páginas o contenido' ),
			hint: __( 'Las últimas entradas, páginas hijas…' ),
			run: () => add( makeItem( { type: 'source', source: { ...makeItem().source, kind: 'posts', post_type: 'post', orderby: 'date', limit: 8, depth: 1, with_images: false } } ) ),
		},
		{
			icon: Database,
			label: __( 'Menú de WordPress' ),
			hint: __( 'Sincronizado con Apariencia → Menús' ),
			run: () => add( makeItem( { type: 'source', source: { ...makeItem().source, kind: 'wp_menu', menu_id: env?.wp_menus[ 0 ]?.id ?? 0, depth: 3 } } ) ),
		},
	];

	return (
		<>
			<PageHeader
				title={ __( 'Constructor' ) }
				description={ __( 'Toca un ítem para editarlo. Arrástralo para ordenarlo, o hacia la derecha para meterlo en el de arriba; en «⋯» están las mismas acciones. Todo se guarda como borrador y se ve al instante en la vista previa.' ) }
			/>
			<div className="imm:mb-4 imm:flex imm:flex-wrap imm:items-center imm:gap-2">
				<Select value={ menu.id } onChange={ ( e ) => {
						const id = Number( e.target.value );
						useStore.getState().setActiveMenu( id );
						// La vista previa sigue al menú: si lo usa otro perfil, se pasa a ese.
						const users = profiles.filter( ( p ) => p.drawer.menu_id === id );
						if ( users[ 0 ] && ! users.some( ( p ) => p.id === useStore.getState().activeProfileId ) ) {
							useStore.getState().setActiveProfile( users[ 0 ].id );
						}
					} } className="imm:w-60" aria-label={ __( 'Menú' ) }>
					{ menus.map( ( m ) => (
						<option key={ m.id } value={ m.id }>
							{ m.title }
						</option>
					) ) }
				</Select>
				<span className="imm:text-xs imm:text-zinc-500">
					{ countItems( menu.items ) } { __( 'ítems' ) }
				</span>
				{ usedBy.length ? (
					usedBy.map( ( p ) => (
						<Badge key={ p.id } tone="green">
							{ __( 'Usado por' ) } { p.title }
						</Badge>
					) )
				) : (
					<Badge tone="amber">{ __( 'Ningún perfil lo usa' ) }</Badge>
				) }
				<span className="imm:flex-1" />
				<Popover open={ adding } onOpenChange={ setAdding }>
					<PopoverTrigger asChild>
						<Button>
							<Plus aria-hidden />
							{ __( 'Añadir' ) }
						</Button>
					</PopoverTrigger>
					<PopoverContent align="end" className="imm:w-72 imm:p-1.5">
						{ addOptions.map( ( o ) => (
							<button key={ o.label } type="button" onClick={ o.run } className="imm:flex imm:w-full imm:items-center imm:gap-3 imm:rounded-md imm:px-2.5 imm:py-2 imm:text-left imm:hover:bg-zinc-100">
								<span className="imm:flex imm:size-8 imm:items-center imm:justify-center imm:rounded-md imm:bg-zinc-100 imm:text-zinc-700">
									<o.icon className="imm:size-4" aria-hidden />
								</span>
								<span>
									<span className="imm:block imm:text-[13px] imm:font-medium imm:text-zinc-900">{ o.label }</span>
									<span className="imm:block imm:text-[11px] imm:text-zinc-500">{ o.hint }</span>
								</span>
							</button>
						) ) }
					</PopoverContent>
				</Popover>
			</div>

			<div className="imm:grid imm:gap-5 imm:@[530px]:grid-cols-[minmax(0,1fr)_264px] imm:@[680px]:grid-cols-[minmax(0,1fr)_300px]">
				<div className={ cn( editing && 'imm:hidden imm:@[530px]:block' ) }>
					{ menu.items.length ? (
						<Tree items={ menu.items } selected={ selected } actions={ actions } />
					) : (
						<Empty icon={ <ListPlus /> } title={ __( 'El menú está vacío' ) }>
							{ __( 'Usa «Añadir» para crear el primer ítem, o agrega las categorías de WooCommerce de un clic.' ) }
						</Empty>
					) }
				</div>
				<aside ref={ editor } aria-label={ __( 'Editar el ítem' ) } className={ cn( ! editing && 'imm:hidden imm:@[530px]:block', 'imm:scroll-mt-40 imm:self-start imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:p-4 imm:shadow-xs imm:@[530px]:sticky imm:@[530px]:top-[92px] imm:@[530px]:max-h-[calc(100vh-120px)] imm:@[530px]:overflow-y-auto' ) }>
					{ editing && (
						<Button
							size="sm"
							variant="outline"
							className="imm:mb-4 imm:@[530px]:hidden"
							onClick={ () => {
								select( '' );
								window.setTimeout( () => {
									const row = document.querySelector<HTMLElement>( `[data-imm-item="${ selected }"]` );
									row?.scrollIntoView( { block: 'center' } );
									row?.focus( { preventScroll: true } );
								}, 0 );
							} }
						>
							<ChevronLeft aria-hidden />
							{ __( 'Volver a la lista' ) }
						</Button>
					) }
					{ selectedItem ? (
						<ItemEditor
							key={ selectedItem.id }
							item={ selectedItem }
							onChange={ ( next ) => update( ( items ) => updateItem( items, next.id, () => next ) ) }
							onReplace={ ( generated ) => {
								update( ( items ) => {
									let out = items;
									let ref = selectedItem.id;
									for ( const g of generated ) {
										out = insertAfter( out, ref, g );
										ref = g.id;
									}
									return removeItem( out, selectedItem.id );
								} );
								select( generated[ 0 ]?.id ?? '' );
							} }
						/>
					) : (
						<div className="imm:flex imm:flex-col imm:items-center imm:gap-2 imm:py-10 imm:text-center imm:text-zinc-500">
							<MousePointerClick className="imm:size-6 imm:text-zinc-300" aria-hidden />
							<p className="imm:text-[13px]">{ __( 'Selecciona un ítem para editarlo.' ) }</p>
						</div>
					) }
				</aside>
			</div>

			<ObjectSearch
				open={ searching }
				onOpenChange={ setSearching }
				onPick={ ( r: SearchResult ) =>
					add(
						makeItem( {
							label: r.label,
							url: r.url,
							object: { kind: r.kind, id: r.id, type: r.type },
							image: r.image ? { id: r.image_id ?? 0, url: r.image } : { id: 0, url: '' },
						} )
					)
				}
			/>
		</>
	);
}
