import { Eye, EyeOff, FolderTree, Loader2, Wand2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input, Select } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { api, errorText } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { makeItem, useStore } from '@/lib/store';
import type { ItemSource, MenuItem, SourcePreviewItem } from '@/lib/types';
import { cn } from '@/lib/utils';
import { Field } from './ItemEditor';
import { ObjectSearch } from './ObjectSearch';

/** Configuración de una fuente dinámica y su vista previa en vivo. */
export function SourceEditor( { item, onChange, onConvert }: { item: MenuItem; onChange: ( source: ItemSource ) => void; onConvert: ( items: MenuItem[] ) => void } ) {
	const env = useStore( ( s ) => s.env );
	const source = item.source;
	const [ preview, setPreview ] = useState<SourcePreviewItem[] | null>( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ parentLabel, setParentLabel ] = useState( '' );
	const [ picking, setPicking ] = useState( false );
	const set = <K extends keyof ItemSource>( key: K, value: ItemSource[ K ] ) => onChange( { ...source, [ key ]: value } );

	useEffect( () => {
		setLoading( true );
		const abort = new AbortController();
		const timer = window.setTimeout( () => {
			api<{ items: SourcePreviewItem[]; parent_label?: string }>( 'source-preview', 'POST', { source }, undefined, abort.signal )
				.then( ( r ) => {
					setPreview( r.items );
					setParentLabel( r.parent_label ?? '' );
					setError( '' );
					setLoading( false );
				} )
				.catch( ( e: unknown ) => {
					if ( ! abort.signal.aborted ) {
						setPreview( [] );
						setError( errorText( e ) );
						setLoading( false );
					}
				} );
		}, 400 );
		return () => {
			window.clearTimeout( timer );
			abort.abort();
		};
	}, [ source ] );

	const convert = () => {
		// Las ocultas no se convierten.
		const toItems = ( list: SourcePreviewItem[] ): MenuItem[] => list.filter( ( p ) => ! p.hidden ).map( ( p ) => makeItem( { label: p.label, url: p.url, image: { id: 0, url: p.image }, children: toItems( p.children ) } ) );
		onConvert( toItems( preview ?? [] ) );
	};

	const exclude = source.exclude ?? [];
	// Con ojo para ocultar: términos (categorías, taxonomías) y entradas.
	const terms = source.kind !== 'wp_menu';
	const isTerms = source.kind === 'woo_categories' || source.kind === 'taxonomy';
	const isPosts = source.kind === 'posts';
	const postType = env?.post_types?.find( ( t ) => t.slug === source.post_type );
	const hier = isPosts && ( postType?.hierarchical ?? source.post_type === 'page' );
	const taxonomies = env?.taxonomies ?? [];
	const toggle = ( id: number ) => set( 'exclude', exclude.includes( id ) ? exclude.filter( ( x ) => x !== id ) : [ ...exclude, id ] );

	return (
		<div className="imm:flex imm:flex-col imm:gap-4">
			<Field label={ __( 'Origen' ) }>
				<Select value={ source.kind } onChange={ ( e ) => set( 'kind', e.target.value as ItemSource[ 'kind' ] ) }>
					<option value="woo_categories" disabled={ ! env?.woo }>
						{ __( 'Categorías de WooCommerce' ) }
					</option>
					<option value="wp_menu">{ __( 'Menú de WordPress' ) }</option>
					<option value="taxonomy">{ __( 'Categorías o etiquetas' ) }</option>
					<option value="posts">{ __( 'Entradas, páginas o contenido' ) }</option>
				</Select>
			</Field>
			{ source.kind === 'wp_menu' && (
				<Field label={ __( 'Menú' ) } hint={ __( 'Cuando cambies este menú en Apariencia → Menús, Imagina Menu se actualiza solo.' ) }>
					<Select value={ source.menu_id } onChange={ ( e ) => set( 'menu_id', Number( e.target.value ) ) }>
						<option value={ 0 }>{ __( 'Elige un menú…' ) }</option>
						{ env?.wp_menus.map( ( m ) => (
							<option key={ m.id } value={ m.id }>
								{ m.name } ({ m.count })
							</option>
						) ) }
					</Select>
				</Field>
			) }
			{ source.kind === 'taxonomy' && (
				<Field label={ __( 'Categorías o etiquetas de' ) } hint={ __( 'De entradas, productos o de cualquier tipo de contenido.' ) }>
					<Select value={ source.taxonomy } onChange={ ( e ) => set( 'taxonomy', e.target.value ) }>
						{ ! taxonomies.some( ( t ) => t.slug === source.taxonomy ) && <option value={ source.taxonomy }>{ source.taxonomy || __( 'Elige una taxonomía…' ) }</option> }
						{ taxonomies.map( ( t ) => (
							<option key={ t.slug } value={ t.slug }>
								{ t.label }
								{ t.types?.length ? ` — ${ t.types.join( ', ' ) }` : '' }
							</option>
						) ) }
					</Select>
				</Field>
			) }
			{ isPosts && (
				<Field label={ __( 'Tipo de contenido' ) } hint={ hier ? __( 'Con páginas (o contenido jerárquico), las hijas salen como submenú.' ) : __( 'Entradas del blog o un tipo de contenido propio (servicios, proyectos…).' ) }>
					<Select value={ source.post_type } onChange={ ( e ) => set( 'post_type', e.target.value ) }>
						{ ! env?.post_types?.some( ( t ) => t.slug === source.post_type ) && <option value={ source.post_type }>{ source.post_type }</option> }
						{ ( env?.post_types ?? [] ).map( ( t ) => (
							<option key={ t.slug } value={ t.slug }>
								{ t.label }
							</option>
						) ) }
					</Select>
				</Field>
			) }
			<div className="imm:grid imm:grid-cols-2 imm:gap-3">
				{ ( ! isPosts || hier ) && (
				<Field label={ __( 'Niveles' ) }>
					<Select value={ source.depth } onChange={ ( e ) => set( 'depth', Number( e.target.value ) ) }>
						{ [ 1, 2, 3, 4 ].map( ( n ) => (
							<option key={ n } value={ n }>
								{ n }
							</option>
						) ) }
					</Select>
				</Field>
				) }
				{ source.kind !== 'wp_menu' && (
					<Field label={ isPosts && ! hier ? __( 'Cuántas' ) : __( 'Máximo por nivel' ) }>
						<Input type="number" min={ 1 } max={ 300 } value={ source.limit } onChange={ ( e ) => set( 'limit', Number( e.target.value ) ) } />
					</Field>
				) }
			</div>
			{ source.kind !== 'wp_menu' && (
				<>
					<Field label={ __( 'Orden' ) }>
						<Select value={ source.orderby } onChange={ ( e ) => set( 'orderby', e.target.value as ItemSource[ 'orderby' ] ) }>
							<option value="menu_order">{ isPosts ? __( 'Orden manual (atributo «Orden»)' ) : source.kind === 'woo_categories' ? __( 'El orden de WooCommerce' ) : __( 'Alfabético' ) }</option>
							<option value="name">{ __( 'Alfabético' ) }</option>
							{ isTerms && <option value="count">{ __( 'Más contenido primero' ) }</option> }
							{ isPosts && <option value="date">{ __( 'Más recientes primero' ) }</option> }
						</Select>
					</Field>
					{ ( isTerms || hier ) && (
						<Field label={ isPosts ? __( 'Solo las páginas dentro de' ) : __( 'Solo lo que hay dentro de' ) } hint={ __( 'Para mostrar una sola rama. Si no eliges nada, salen todas.' ) }>
							<div className="imm:flex imm:items-center imm:gap-1.5">
								<Button size="sm" variant="outline" className="imm:h-9 imm:min-w-0 imm:flex-1 imm:justify-start" onClick={ () => setPicking( true ) }>
									<FolderTree aria-hidden />
									<span className="imm:truncate">{ source.parent ? parentLabel || `${ __( 'Elegida' ) } (${ source.parent })` : __( 'Todas' ) }</span>
								</Button>
								{ source.parent > 0 && (
									<Button size="icon" variant="ghost" title={ __( 'Mostrar todas' ) } aria-label={ __( 'Mostrar todas' ) } onClick={ () => set( 'parent', 0 ) }>
										<X aria-hidden />
									</Button>
								) }
							</div>
							<ObjectSearch
								open={ picking }
								onOpenChange={ setPicking }
								kind={ isPosts ? 'post' : 'term' }
								type={ isPosts ? source.post_type : source.kind === 'woo_categories' ? 'product_cat' : source.taxonomy }
								title={ __( 'Elegir de dónde parte' ) }
								placeholder={ __( 'Buscar por nombre…' ) }
								onPick={ ( r ) => {
									setParentLabel( r.label );
									set( 'parent', r.id );
								} }
							/>
						</Field>
					) }
					{ isTerms && (
						<label className="imm:flex imm:items-center imm:justify-between imm:text-[13px] imm:text-zinc-700">
							{ __( 'Ocultar vacías' ) }
							<Switch checked={ source.hide_empty } onCheckedChange={ ( v ) => set( 'hide_empty', v ) } />
						</label>
					) }
					<label className="imm:flex imm:items-center imm:justify-between imm:text-[13px] imm:text-zinc-700">
						{ isPosts ? __( 'Con imagen destacada' ) : __( 'Con imágenes de categoría' ) }
						<Switch checked={ source.with_images } onCheckedChange={ ( v ) => set( 'with_images', v ) } />
					</label>
				</>
			) }
			<div className="imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-zinc-50">
				<div className="imm:flex imm:items-center imm:justify-between imm:border-b imm:border-zinc-200 imm:px-3 imm:py-2 imm:text-xs imm:font-medium imm:text-zinc-600">
					{ __( 'Así se verá' ) }
					<span className="imm:flex imm:items-center imm:gap-2">
						{ terms && exclude.length > 0 && <span className="imm:font-normal imm:text-zinc-500">{ exclude.length === 1 ? __( '1 oculta' ) : `${ exclude.length } ${ __( 'ocultas' ) }` }</span> }
						{ loading && <Loader2 className="imm:size-3.5 imm:animate-spin" aria-hidden /> }
					</span>
				</div>
				<div className="imm:max-h-72 imm:overflow-y-auto imm:p-2">
					{ preview && preview.length ? <PreviewList items={ preview } depth={ 0 } onToggle={ terms ? toggle : undefined } /> : ! loading && <p className={ cn( 'imm:p-2 imm:text-xs', error ? 'imm:text-red-700' : 'imm:text-zinc-500' ) }>{ error || __( 'No hay nada para mostrar: revisa el origen o «Ocultar vacías».' ) }</p> }
				</div>
			</div>
			{ terms && (
				<p className="imm:-mt-2 imm:text-xs imm:text-zinc-500">
					{ isPosts
						? __( 'Con el ojo ocultas una entrada o página del menú; las nuevas se siguen agregando solas al publicarlas.' )
						: __( 'Con el ojo ocultas una categoría (y sus subcategorías) del menú; las demás se siguen agregando solas. Útil para una categoría «Ofertas» que solo usas en una página.' ) }
				</p>
			) }
			<Button variant="outline" size="sm" disabled={ ! preview?.length } onClick={ convert }>
				<Wand2 aria-hidden />
				{ __( 'Convertir en ítems editables' ) }
			</Button>
			<p className="imm:-mt-2 imm:text-xs imm:text-zinc-500">{ __( 'Para añadir iconos o insignias a cada categoría. Ojo: los ítems convertidos ya no se actualizan solos.' ) }</p>
		</div>
	);
}

function PreviewList( { items, depth, onToggle, parentHidden = false }: { items: SourcePreviewItem[]; depth: number; onToggle?: ( id: number ) => void; parentHidden?: boolean } ) {
	return (
		<ul className="imm:flex imm:flex-col">
			{ items.map( ( p, i ) => {
				const off = p.hidden || parentHidden;
				return (
					<li key={ p.label + i }>
						<div className={ cn( 'imm:group imm:flex imm:items-center imm:gap-2 imm:rounded imm:py-1 imm:pr-1 imm:text-[13px] imm:hover:bg-white', off ? 'imm:text-zinc-500' : 'imm:text-zinc-700' ) } style={ { paddingLeft: depth * 14 } }>
							{ p.image ? <img src={ p.image } alt="" className={ cn( 'imm:size-5 imm:rounded imm:object-cover', off && 'imm:opacity-40' ) } /> : <span className="imm:size-1 imm:rounded-full imm:bg-zinc-400" /> }
							<span className={ cn( 'imm:min-w-0 imm:flex-1 imm:truncate', off && 'imm:line-through' ) }>{ p.label }</span>
							{ p.hidden && <span className="imm:rounded imm:bg-zinc-200 imm:px-1.5 imm:text-[10px] imm:font-medium imm:text-zinc-600 imm:no-underline">{ __( 'Oculta' ) }</span> }
							{ p.children.length > 0 && <span className="imm:text-[11px] imm:text-zinc-500">{ p.children.length }</span> }
							{ onToggle && p.term_id > 0 && ! parentHidden && (
								<button
									type="button"
									onClick={ () => onToggle( p.term_id ) }
									title={ p.hidden ? __( 'Mostrar en el menú' ) : __( 'Ocultar del menú' ) }
									aria-label={ ( p.hidden ? __( 'Mostrar en el menú' ) : __( 'Ocultar del menú' ) ) + ': ' + p.label }
									aria-pressed={ p.hidden }
									className={ cn( 'imm:flex imm:size-6 imm:items-center imm:justify-center imm:rounded imm:text-zinc-500 imm:hover:bg-zinc-200 imm:hover:text-zinc-900 imm:focus-visible:opacity-100', ! p.hidden && 'imm:text-zinc-400 imm:group-hover:text-zinc-700' ) }
								>
									{ p.hidden ? <EyeOff className="imm:size-3.5" aria-hidden /> : <Eye className="imm:size-3.5" aria-hidden /> }
								</button>
							) }
						</div>
						{ p.children.length > 0 && <PreviewList items={ p.children } depth={ depth + 1 } onToggle={ onToggle } parentHidden={ off } /> }
					</li>
				);
			} ) }
		</ul>
	);
}
