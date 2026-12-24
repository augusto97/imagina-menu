import { ExternalLink, Loader2, Plus } from 'lucide-react';
import { useState } from 'react';
import { PagePicker } from '@/components/PagePicker';
import { RowActions } from '@/components/RowActions';
import { CopyCode, Empty, Gallery, PageHeader, Row, Section, Segmented, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { Input, Select } from '@/components/ui/input';
import { api, errorText } from '@/lib/api';
import { groupings, typeLabel, useContentTypes } from '@/lib/content';
import { __ } from '@/lib/i18n';
import { makeBottomItem, newId, setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { CatalogPage, Directory, Profile } from '@/lib/types';
import { CatalogMock } from './Catalog';

const LAYOUTS: { id: Directory[ 'layout' ]; name: string; hint: string }[] = [
	{ id: 'cards', name: __( 'Tarjetas con texto' ), hint: __( 'Foto, nombre y un texto corto: servicios.' ) },
	{ id: 'tiles', name: __( 'Mosaico' ), hint: __( 'Fotos grandes: proyectos, inmuebles.' ) },
	{ id: 'circles', name: __( 'Círculos' ), hint: __( 'Foto redonda y nombre.' ) },
	{ id: 'chips', name: __( 'Chips arriba' ), hint: __( 'Los grupos en chips: la carta de un restaurante.' ) },
	{ id: 'rail', name: __( 'Columna y rejilla' ), hint: __( 'Los grupos a la izquierda.' ) },
	{ id: 'list', name: __( 'Lista desplegable' ), hint: __( 'Cada grupo se abre: temas de un blog.' ) },
];

/** Páginas de directorio: todos los servicios, los proyectos por sector, las sedes o los temas del blog. */
export function DirectoriesScreen() {
	const profile = useActiveProfile();
	const env = useStore( ( s ) => s.env );
	const types = useContentTypes();
	if ( ! profile ) {
		return null;
	}
	const list = profile.directory.items;
	const save = ( items: Directory[] ) => {
		setProfile( [ 'directory', 'items' ], items );
		setProfile( [ 'directory', 'enabled' ], items.length > 0 );
	};
	const add = ( slug: string ) => {
		const taxonomy = groupings( env, slug )[ 0 ]?.value ?? '';
		save( [
			...list,
			{
				id: newId( 'dir_' ),
				title: slug === 'post' ? __( 'Temas del blog' ) : slug === 'page' ? __( 'Servicios' ) : typeLabel( env, slug ),
				type: slug,
				taxonomy,
				posts: true,
				parent: 0,
				orderby: slug === 'post' ? 'date' : 'menu_order',
				layout: slug === 'post' ? 'list' : 'cards',
				groups: true,
				images: true,
				excerpt: true,
				hide_empty: true,
				view_all: true,
				search: false,
			},
		] );
	};
	const adders = list.length < 6 ? types : [];
	return (
		<>
			<PageHeader
				title={ __( 'Directorios' ) }
				description={ __( 'Una página con todos tus servicios, los proyectos por sector, las sedes o los temas del blog, con foto y buscador, como la pestaña «Categorías» de una app. Se actualiza sola al publicar contenido.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				{ list.length === 0 && <Empty title={ __( 'Aún no hay ningún directorio.' ) }>{ __( 'Elige abajo el contenido y créale su página.' ) }</Empty> }
				{ list.map( ( d, i ) => (
					<DirectoryEditor key={ d.id } profile={ profile } dir={ d } at={ i } onList={ save } />
				) ) }
				<Section title={ __( 'Nuevo directorio' ) } description={ __( '¿De qué contenido?' ) }>
					<div className="imm:flex imm:flex-wrap imm:gap-2 imm:px-5 imm:py-4">
						{ adders.map( ( t ) => (
							<Button key={ t.slug } size="sm" variant="outline" onClick={ () => add( t.slug ) }>
								<Plus aria-hidden />
								{ t.label }
							</Button>
						) ) }
						{ ! adders.length && <span className="imm:text-xs imm:text-zinc-500">{ __( 'Máximo 6 directorios.' ) }</span> }
					</div>
				</Section>
			</div>
		</>
	);
}

function DirectoryEditor( { profile, dir: d, at, onList }: { profile: Profile; dir: Directory; at: number; onList: ( list: Directory[] ) => void } ) {
	const env = useStore( ( s ) => s.env );
	const page = env?.directory_pages?.[ d.id ];
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const set = ( key: keyof Directory, value: unknown ) => setProfile( [ 'directory', 'items', at, key ], value );
	const by = [ ...groupings( env, d.type ) ];
	const flat = d.layout === 'circles' || d.layout === 'tiles' || d.layout === 'cards';
	const name = d.title.trim() || typeLabel( env, d.type );

	const bar = profile.bottom_bar.items;
	const inBar = !! page && bar.some( ( i ) => i.action === 'link' && ( i.url === page.path || i.url === page.url ) );
	const useInBar = () => {
		if ( page ) {
			// Después del primero, que suele ser «Inicio»; seis accesos como máximo.
			setProfile( [ 'bottom_bar', 'items' ], [ ...bar.slice( 0, 1 ), makeBottomItem( { action: 'link', label: name.slice( 0, 24 ), icon: 'layout-grid', url: page.path } ), ...bar.slice( 1 ) ] );
			if ( ! profile.bottom_bar.enabled ) {
				setProfile( [ 'bottom_bar', 'enabled' ], true );
			}
		}
	};

	const create = async () => {
		setBusy( true );
		setError( '' );
		try {
			const created = await api<CatalogPage>( 'directory-page', 'POST', { id: d.id, title: name } );
			useStore.setState( ( s ) => ( s.env ? { env: { ...s.env, directory_pages: { ...s.env.directory_pages, [ d.id ]: created } } } : {} ) );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<section className="imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:shadow-xs">
			<header className="imm:flex imm:items-center imm:justify-between imm:gap-3 imm:border-b imm:border-zinc-100 imm:px-5 imm:py-3">
				<h2 className="imm:min-w-0 imm:truncate imm:text-sm imm:font-semibold imm:text-zinc-900">{ name }</h2>
				<RowActions list={ profile.directory.items } at={ at } name={ name } onChange={ onList } />
			</header>
			<div className="imm:divide-y imm:divide-zinc-100">
				<div className="imm:flex imm:flex-col imm:gap-3 imm:px-5 imm:py-4">
					{ page ? (
						<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-2 imm:text-[13px] imm:text-zinc-700">
							<span>{ __( 'Página:' ) }</span>
							<a href={ page.url } target="_blank" rel="noreferrer" className="imm:inline-flex imm:items-center imm:gap-1 imm:font-medium imm:text-zinc-900 imm:underline">
								{ page.title || page.path }
								<ExternalLink className="imm:size-3.5" aria-hidden />
							</a>
							<a href={ page.edit_url } target="_blank" rel="noreferrer" className="imm:text-zinc-500 imm:underline">
								{ __( 'Editar' ) }
							</a>
						</div>
					) : (
						<>
							<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-3">
								<Button size="sm" onClick={ create } disabled={ busy }>
									{ busy && <Loader2 className="imm:size-4 imm:animate-spin" aria-hidden /> }
									{ `${ __( 'Crear la página' ) } «${ name }»` }
								</Button>
								<span className="imm:text-xs imm:text-zinc-500">{ __( 'Queda publicada en tu sitio; el directorio se ve en ella cuando publiques el menú. O pon el shortcode en una página que ya tengas:' ) }</span>
							</div>
							<CopyCode code={ `[imagina_menu_directory id="${ d.id }"]` } />
						</>
					) }
					{ page && ( inBar ? (
						<p className="imm:text-xs imm:text-zinc-500">{ __( 'La barra inferior ya tiene un botón que lleva a esta página.' ) }</p>
					) : (
						<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-3">
							<Button size="sm" variant="outline" onClick={ useInBar } disabled={ bar.length >= 6 }>
								{ __( 'Poner en la barra inferior' ) }
							</Button>
							{ bar.length >= 6 && <span className="imm:text-xs imm:text-zinc-500">{ __( 'La barra inferior ya tiene seis accesos: quita uno primero.' ) }</span> }
						</div>
					) ) }
					{ error && <Notice level="error">{ error }</Notice> }
				</div>
				<Row label={ __( 'Nombre' ) } hint={ __( 'El de este directorio aquí y el de la página que se crea.' ) }>
					<Input value={ d.title } maxLength={ 60 } onChange={ ( e ) => set( 'title', e.target.value ) } className="imm:w-56" />
				</Row>
				{ d.type === 'page' ? (
					<Row label={ __( 'Lo que está dentro de' ) } hint={ __( 'Por ejemplo «Servicios». Vacío: todas las páginas.' ) } stacked>
						<PagePicker value={ d.parent ? [ d.parent ] : [] } max={ 1 } onChange={ ( ids ) => set( 'parent', ids[ 0 ] ?? 0 ) } />
					</Row>
				) : (
					by.length > 0 && (
						<Row label={ __( 'Agrupado por' ) } hint={ typeLabel( env, d.type ) }>
							<Select value={ d.taxonomy } onChange={ ( e ) => set( 'taxonomy', e.target.value ) } className="imm:w-56">
								{ by.map( ( g ) => (
									<option key={ g.value } value={ g.value }>
										{ g.label }
									</option>
								) ) }
								{ ! by.some( ( g ) => g.value === '' ) && <option value="">{ __( 'Sin agrupar' ) }</option> }
							</Select>
						</Row>
					)
				) }
				<Gallery items={ LAYOUTS } isOn={ ( l ) => d.layout === l.id } onPick={ ( l ) => set( 'layout', l.id ) } art={ ( l ) => <CatalogMock profile={ profile } layout={ l.id } /> } />
				<ToggleRow label={ __( 'Buscador arriba' ) } hint={ profile.app_bar.enabled && profile.app_bar.search ? __( 'La barra superior ya tiene un buscador: serían dos.' ) : undefined } checked={ d.search } onChange={ ( v ) => set( 'search', v ) } />
				<ToggleRow label={ __( 'Fotos' ) } hint={ __( 'La imagen destacada. Sin foto, su inicial.' ) } checked={ d.images } onChange={ ( v ) => set( 'images', v ) } />
				{ d.layout === 'cards' && <ToggleRow label={ __( 'Texto corto' ) } hint={ __( 'El extracto de cada uno.' ) } checked={ d.excerpt } onChange={ ( v ) => set( 'excerpt', v ) } /> }
				{ d.taxonomy !== '' && <ToggleRow label={ __( 'El contenido dentro de cada grupo' ) } hint={ __( 'Apagado: solo los grupos, con enlace a cada uno.' ) } checked={ d.posts } onChange={ ( v ) => set( 'posts', v ) } /> }
				<ToggleRow label={ __( 'Títulos de cada grupo' ) } checked={ d.groups } onChange={ ( v ) => set( 'groups', v ) } />
				{ ! flat && <ToggleRow label={ __( '«Ver todo» arriba de cada grupo' ) } checked={ d.view_all } onChange={ ( v ) => set( 'view_all', v ) } /> }
				{ d.taxonomy !== '' && <ToggleRow label={ __( 'Ocultar los grupos vacíos' ) } checked={ d.hide_empty } onChange={ ( v ) => set( 'hide_empty', v ) } /> }
				<Row label={ __( 'Orden' ) }>
					<Segmented value={ d.orderby } onChange={ ( v ) => set( 'orderby', v ) } options={ [ { value: 'menu_order', label: __( 'El del sitio' ) }, { value: 'name', label: __( 'Alfabético' ) }, { value: 'date', label: __( 'Lo más nuevo' ) } ] } />
				</Row>
			</div>
		</section>
	);
}
