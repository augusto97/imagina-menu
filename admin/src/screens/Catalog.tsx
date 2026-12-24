import { ExternalLink, Loader2 } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { BannerList } from '@/components/BannerList';
import { Gallery, PageHeader, Section, StartWith, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { api, errorText } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { makeBottomItem, setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { CatalogPage, Profile, SourcePreviewItem } from '@/lib/types';
import { cn } from '@/lib/utils';

type Catalog = Profile[ 'catalog' ];

const LAYOUTS: { id: Catalog[ 'layout' ]; name: string; hint: string }[] = [
	{ id: 'rail', name: __( 'Columna y rejilla' ), hint: __( 'Las categorías a la izquierda y sus subcategorías con foto, como AliExpress o Temu.' ) },
	{ id: 'chips', name: __( 'Chips arriba' ), hint: __( 'Las categorías en chips y su contenido debajo, como Shein.' ) },
	{ id: 'circles', name: __( 'Círculos' ), hint: __( 'Todas las categorías principales con su foto.' ) },
	{ id: 'list', name: __( 'Lista desplegable' ), hint: __( 'Cada categoría se abre con sus subcategorías.' ) },
	{ id: 'tiles', name: __( 'Mosaico' ), hint: __( 'Fotos grandes con el nombre encima.' ) },
];

/**
 * Página «Todas las categorías», como la pestaña «Categorías» de AliExpress o Temu: una página de
 * WordPress con [imagina_menu_categories] y el botón «Categorías» de la barra inferior apuntando a ella.
 */
export function CatalogScreen() {
	const profile = useActiveProfile();
	const env = useStore( ( s ) => s.env );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	if ( ! profile ) {
		return null;
	}
	const c = profile.catalog;
	const set = ( key: keyof Catalog, value: unknown ) => setProfile( [ 'catalog', key ], value );
	const page = env?.catalog_page ?? null;
	const items = profile.bottom_bar.items;
	const inBar = items.some( ( i ) => i.action === 'categories' );

	const create = async () => {
		setBusy( true );
		setError( '' );
		try {
			const created = await api<CatalogPage>( 'catalog-page', 'POST' );
			useStore.setState( ( s ) => ( { env: s.env ? { ...s.env, catalog_page: created } : s.env } ) );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};

	/** El botón «Categorías» (o el que abre el panel con ese icono) pasa a llevar a la página; si no hay, se agrega. */
	const useInBar = () => {
		const at = items.findIndex( ( i ) => /categor/i.test( i.label ) || ( i.action === 'drawer' && i.icon === 'layout-grid' ) );
		const next = at >= 0 ? items.map( ( i, j ) => ( j === at ? { ...i, action: 'categories' as const } : i ) ) : [ ...items, makeBottomItem( { action: 'categories', label: __( 'Categorías' ), icon: 'layout-grid' } ) ].slice( 0, 6 );
		setProfile( [ 'bottom_bar', 'items' ], next );
		if ( ! profile.bottom_bar.enabled ) {
			setProfile( [ 'bottom_bar', 'enabled' ], true );
		}
	};

	return (
		<>
			<PageHeader
				title={ __( 'Página de categorías' ) }
				description={ __( 'Una página con todas las categorías de la tienda, como la pestaña «Categorías» de AliExpress o Temu. Funciona sin JavaScript y sale de las categorías de WooCommerce con sus fotos.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				{ ! env?.woo && <Notice level="info">{ __( 'Necesita WooCommerce.' ) }</Notice> }
				<Section title={ __( 'Página de categorías' ) }>
					<ToggleRow label={ __( 'Activar' ) } hint={ __( 'Se muestra en la página que tenga el shortcode [imagina_menu_categories].' ) } checked={ c.enabled } onChange={ ( v ) => set( 'enabled', v ) } />
					<div className="imm:flex imm:flex-col imm:gap-3 imm:px-5 imm:py-4">
						{ page ? (
							<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-2 imm:text-[13px] imm:text-zinc-700">
								<span>{ __( 'Página:' ) }</span>
								<a href={ page.url } target="_blank" rel="noreferrer" className="imm:inline-flex imm:items-center imm:gap-1 imm:font-medium imm:text-zinc-900 imm:underline">
									{ page.title || page.path }
									<ExternalLink className="imm:size-3.5" />
								</a>
								<a href={ page.edit_url } target="_blank" rel="noreferrer" className="imm:text-zinc-500 imm:underline">
									{ __( 'Editar' ) }
								</a>
							</div>
						) : (
							<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-3">
								<Button size="sm" onClick={ create } disabled={ busy || ! env?.woo }>
									{ busy && <Loader2 className="imm:size-4 imm:animate-spin" /> }
									{ __( 'Crear la página «Categorías»' ) }
								</Button>
								<span className="imm:text-xs imm:text-zinc-500">{ __( 'O pon el shortcode en cualquier página.' ) }</span>
							</div>
						) }
						{ error && <Notice level="error">{ error }</Notice> }
						{ page && (
							<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-3">
								{ inBar ? (
									<span className="imm:text-xs imm:text-zinc-600">{ __( 'El botón «Categorías» de la barra inferior ya lleva a esta página.' ) }</span>
								) : (
									<>
										<Button size="sm" variant="outline" onClick={ useInBar }>
											{ __( 'Usar en la barra inferior' ) }
										</Button>
										<span className="imm:text-xs imm:text-zinc-500">{ __( 'El botón «Categorías» pasa a llevar a esta página (en lugar de abrir el panel).' ) }</span>
									</>
								) }
							</div>
						) }
					</div>
				</Section>
				{ ! c.enabled && (
					<StartWith>
						<Gallery
							items={ LAYOUTS }
							isOn={ () => false }
							onPick={ ( l ) => {
								set( 'layout', l.id );
								set( 'enabled', true );
							} }
							art={ ( l ) => <CatalogMock profile={ profile } layout={ l.id } /> }
						/>
					</StartWith>
				) }
				{ c.enabled && (
					<>
						<Section title={ __( 'Diseño' ) }>
							<Gallery
								items={ LAYOUTS }
								isOn={ ( l ) => c.layout === l.id }
								onPick={ ( l ) => set( 'layout', l.id ) }
								art={ ( l ) => <CatalogMock profile={ profile } layout={ l.id } /> }
							/>
						</Section>
						<Section title={ __( 'Contenido' ) }>
							<ToggleRow label={ __( 'Buscador arriba' ) } hint={ profile.app_bar.enabled && profile.app_bar.search ? __( 'La barra superior ya tiene un buscador: serían dos.' ) : __( 'Un campo que abre el buscador del menú, encima de las categorías.' ) } checked={ c.search } onChange={ ( v ) => set( 'search', v ) } />
							{ c.layout !== 'circles' && c.layout !== 'tiles' && (
								<>
									<ToggleRow label={ __( 'Agrupar por subcategoría' ) } hint={ __( 'Las subcategorías de tercer nivel bajo el título de la suya, como Temu.' ) } checked={ c.groups } onChange={ ( v ) => set( 'groups', v ) } />
									<ToggleRow label={ __( '«Ver todo» arriba' ) } hint={ __( 'Un enlace a la categoría completa encima de sus subcategorías.' ) } checked={ c.view_all } onChange={ ( v ) => set( 'view_all', v ) } />
								</>
							) }
							<ToggleRow label={ __( 'Fotos' ) } hint={ __( 'La imagen de cada categoría (Productos → Categorías). Sin foto, su inicial.' ) } checked={ c.images } onChange={ ( v ) => set( 'images', v ) } />
							<ToggleRow label={ __( 'Ocultar las categorías vacías' ) } checked={ c.hide_empty } onChange={ ( v ) => set( 'hide_empty', v ) } />
						</Section>
						<CategoryBanners catalog={ c } onChange={ ( v ) => set( 'banners', v ) } />
					</>
				) }
			</div>
		</>
	);
}

/** Banners de la página: arriba de todas las categorías o dentro de una (como la foto grande de Temu). */
function CategoryBanners( { catalog, onChange }: { catalog: Catalog; onChange: ( list: Catalog[ 'banners' ] ) => void } ) {
	const [ roots, setRoots ] = useState<SourcePreviewItem[]>( [] );
	const list = catalog.banners;
	// En círculos y mosaico las categorías son enlaces: no hay un «dentro».
	const flat = catalog.layout === 'circles' || catalog.layout === 'tiles';
	useEffect( () => {
		const abort = new AbortController();
		api<{ items: SourcePreviewItem[] }>( 'source-preview', 'POST', { source: { kind: 'woo_categories', depth: 1, limit: 100, hide_empty: catalog.hide_empty } }, undefined, abort.signal )
			.then( ( r ) => setRoots( r.items.filter( ( i ) => ! i.hidden ) ) )
			.catch( () => {} );
		return () => abort.abort();
	}, [ catalog.hide_empty ] );
	return (
		<Section
			fold="closed"
			title={ __( 'Banners' ) }
			summary={ list.length ? `${ list.length } ${ list.length === 1 ? __( 'banner' ) : __( 'banners' ) }` : __( 'Ninguno. Una imagen arriba de todas o dentro de cada categoría.' ) }
			description={ __( 'Imágenes con enlace, arriba de todas las categorías o dentro de una («Hasta 40 % en Moda»). Cada una puede tener fechas de campaña.' ) }
		>
			{ flat && list.some( ( b ) => b.term ) && (
				<div className="imm:px-5 imm:pt-4">
					<Notice level="info">{ __( 'En este diseño las categorías no se abren en la página: solo se ven los banners «Arriba de todas».' ) }</Notice>
				</div>
			) }
			<BannerList
				list={ list }
				max={ 30 }
				size="medium_large"
				hint={ __( 'Horizontal y ancho (por ejemplo 1000 × 400).' ) }
				places={ [ { value: 0, label: __( 'Arriba de todas' ) }, ...roots.map( ( r ) => ( { value: r.term_id, label: `${ __( 'Dentro de' ) } ${ r.label }` } ) ) ] }
				onChange={ onChange }
			/>
		</Section>
	);
}

/** Miniatura de cada diseño con el color de acento actual. */
export function CatalogMock( { profile, layout }: { profile: Profile; layout: Catalog[ 'layout' ] | 'cards' } ) {
	const accent = String( profile.design.tokens.accent ?? '#7c3aed' );
	const dot = ( k: number, size = 'imm:size-4' ) => <span key={ k } className={ cn( 'imm:shrink-0 imm:rounded-full imm:bg-zinc-300', size ) } />;
	const grid = ( n: number, size?: string ) => <span className="imm:grid imm:grid-cols-3 imm:justify-items-center imm:gap-1.5">{ [ ...Array( n ).keys() ].map( ( k ) => dot( k, size ) ) }</span>;
	let body: ReactNode;
	switch ( layout ) {
		case 'rail':
			body = (
				<span className="imm:flex imm:h-full">
					<span className="imm:flex imm:w-9 imm:flex-col imm:bg-zinc-100">
						{ [ 0, 1, 2, 3, 4 ].map( ( k ) => (
							<span key={ k } className="imm:flex imm:h-4 imm:items-center imm:px-1" style={ k === 0 ? { background: '#fff', borderLeft: `2px solid ${ accent }` } : {} }>
								<span className="imm:h-0.5 imm:w-5 imm:rounded-full imm:bg-zinc-300" />
							</span>
						) ) }
					</span>
					<span className="imm:flex-1 imm:p-1.5">{ grid( 6, 'imm:size-3.5' ) }</span>
				</span>
			);
			break;
		case 'chips':
			body = (
				<span className="imm:flex imm:flex-col imm:gap-2 imm:p-2">
					<span className="imm:flex imm:gap-1">
						{ [ 0, 1, 2, 3 ].map( ( k ) => (
							<span key={ k } className="imm:h-2.5 imm:w-6 imm:rounded-full imm:border imm:border-zinc-200" style={ k === 0 ? { background: accent, borderColor: accent } : {} } />
						) ) }
					</span>
					{ grid( 6, 'imm:size-3.5' ) }
				</span>
			);
			break;
		case 'circles':
			body = <span className="imm:block imm:p-2">{ grid( 6, 'imm:size-5' ) }</span>;
			break;
		case 'list':
			body = (
				<span className="imm:flex imm:flex-col imm:p-1.5">
					{ [ 0, 1, 2, 3 ].map( ( k ) => (
						<span key={ k } className="imm:flex imm:h-5 imm:items-center imm:gap-1.5 imm:border-b imm:border-zinc-100">
							<span className="imm:size-3 imm:rounded imm:bg-zinc-300" />
							<span className="imm:h-0.5 imm:w-10 imm:rounded-full imm:bg-zinc-300" />
							<span className="imm:ml-auto imm:text-[7px] imm:text-zinc-500">›</span>
						</span>
					) ) }
				</span>
			);
			break;
		case 'cards':
			body = (
				<span className="imm:flex imm:flex-col imm:gap-1.5 imm:p-2">
					{ [ 0, 1, 2 ].map( ( k ) => (
						<span key={ k } className="imm:flex imm:items-center imm:gap-1.5 imm:rounded imm:border imm:border-zinc-200 imm:p-1">
							<span className="imm:size-4 imm:shrink-0 imm:rounded imm:bg-zinc-300" />
							<span className="imm:flex imm:flex-1 imm:flex-col imm:gap-1">
								<span className="imm:h-1 imm:w-1/2 imm:rounded-full imm:bg-zinc-400" />
								<span className="imm:h-0.5 imm:w-5/6 imm:rounded-full imm:bg-zinc-200" />
							</span>
						</span>
					) ) }
				</span>
			);
			break;
		default:
			body = (
				<span className="imm:grid imm:grid-cols-2 imm:gap-1 imm:p-1.5">
					{ [ 0, 1, 2, 3 ].map( ( k ) => (
						<span key={ k } className="imm:relative imm:h-8 imm:rounded imm:bg-zinc-300">
							<span className="imm:absolute imm:bottom-1 imm:left-1 imm:h-0.5 imm:w-6 imm:rounded-full imm:bg-white" />
						</span>
					) ) }
				</span>
			);
	}
	return (
		<span className="imm:relative imm:block imm:h-24 imm:overflow-hidden imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-white" aria-hidden>
			{ body }
		</span>
	);
}
