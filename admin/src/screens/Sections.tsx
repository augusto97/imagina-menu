import { Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { PagePicker } from '@/components/PagePicker';
import { RowActions } from '@/components/RowActions';
import { CopyCode, Gallery, PageHeader, Row, Section, Segmented, StartWith, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { Select } from '@/components/ui/input';
import { groupings, typeLabel, useContentTypes } from '@/lib/content';
import { __ } from '@/lib/i18n';
import { newId, setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { ContentSection, Env, Profile } from '@/lib/types';

type Sections = Profile[ 'sections' ];

const STYLES: { id: Sections[ 'style' ]; name: string; hint: string }[] = [
	{ id: 'chips', name: __( 'Chips' ), hint: __( 'Solo el nombre: temas de un blog.' ) },
	{ id: 'chips_img', name: __( 'Chips con foto' ), hint: __( 'El nombre con una foto pequeña.' ) },
	{ id: 'circles', name: __( 'Círculos' ), hint: __( 'Foto redonda y nombre debajo.' ) },
	{ id: 'cards', name: __( 'Tarjetas' ), hint: __( 'Foto cuadrada en una tarjeta.' ) },
	{ id: 'tiles', name: __( 'Mosaico' ), hint: __( 'Foto grande con el nombre encima.' ) },
	{ id: 'rows', name: __( 'Dos filas' ), hint: __( 'Muchas secciones a la vista.' ) },
];

/** Tipos que se pueden dividir en secciones y aún no están en la lista. */
function available( env: Env | null, types: { slug: string }[], items: ContentSection[] ): string[] {
	return types.map( ( t ) => t.slug ).filter( ( slug ) => groupings( env, slug ).length > 0 && ( slug === 'page' || ! items.some( ( s ) => s.type === slug ) ) );
}

/** Secciones a un toque: temas del blog, sectores de proyectos o los servicios de un mismo grupo. */
export function SectionsScreen() {
	const profile = useActiveProfile();
	const env = useStore( ( s ) => s.env );
	const types = useContentTypes();
	if ( ! profile ) {
		return null;
	}
	const s = profile.sections;
	const set = ( key: keyof Sections, value: unknown ) => setProfile( [ 'sections', key ], value );
	const patch = ( i: number, p: Partial<ContentSection> ) => set( 'items', s.items.map( ( x, j ) => ( j === i ? { ...x, ...p } : x ) ) );
	const free = available( env, types, s.items );
	const add = ( type: string ): ContentSection => ( { id: newId( 'sec_' ), type, taxonomy: groupings( env, type )[ 0 ]?.value ?? '', pages: [] } );
	// Al activarla: los tipos con taxonomías o contenido anidado, sin las páginas (casi todos los sitios las tienen sueltas).
	const enable = () => {
		if ( ! s.items.length ) {
			set( 'items', free.filter( ( t ) => t !== 'page' ).slice( 0, 5 ).map( add ) );
		}
		set( 'enabled', true );
	};
	const single = s.items.some( ( x ) => ! x.taxonomy );
	return (
		<>
			<PageHeader
				title={ __( 'Secciones a un toque' ) }
				description={ __( 'Los temas del blog, los sectores de tus proyectos o los servicios de un mismo grupo en una fila que se desliza, para pasar de uno a otro sin abrir el menú.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				<Section title={ __( 'Secciones a un toque' ) }>
					<ToggleRow label={ __( 'Activar' ) } hint={ __( 'En los listados sale arriba; dentro de un servicio o una página, con lo que tiene dentro o lo de su mismo grupo.' ) } checked={ s.enabled } onChange={ ( v ) => ( v ? enable() : set( 'enabled', false ) ) } />
				</Section>
				{ ! s.enabled && (
					<StartWith>
						<Gallery
							items={ STYLES }
							isOn={ () => false }
							onPick={ ( x ) => {
								set( 'style', x.id );
								enable();
							} }
							art={ ( x ) => <SectionsMock profile={ profile } style={ x.id } /> }
						/>
					</StartWith>
				) }
				{ s.enabled && (
					<>
						<Section title={ __( 'De qué contenido' ) }>
							{ s.items.map( ( item, i ) => {
								const by = groupings( env, item.type );
								const name = typeLabel( env, item.type );
								return (
									<div key={ item.id } className="imm:flex imm:flex-col imm:gap-3 imm:px-5 imm:py-4">
										<div className="imm:flex imm:items-start imm:gap-3">
											<div className="imm:grid imm:flex-1 imm:gap-3 imm:sm:grid-cols-2">
												<label className="imm:flex imm:flex-col imm:gap-1.5">
													<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Contenido' ) }</span>
													<Select value={ item.type } onChange={ ( e ) => patch( i, { type: e.target.value, taxonomy: groupings( env, e.target.value )[ 0 ]?.value ?? '', pages: [] } ) }>
														{ [ ...new Set( [ item.type, ...free ] ) ].map( ( slug ) => (
															<option key={ slug } value={ slug }>
																{ typeLabel( env, slug ) }
															</option>
														) ) }
													</Select>
												</label>
												<label className="imm:flex imm:flex-col imm:gap-1.5">
													<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Sus secciones son' ) }</span>
													<Select value={ item.taxonomy } onChange={ ( e ) => patch( i, { taxonomy: e.target.value } ) }>
														{ by.map( ( g ) => (
															<option key={ g.value } value={ g.value }>
																{ g.label }
															</option>
														) ) }
														{ ! by.some( ( g ) => g.value === item.taxonomy ) && <option value={ item.taxonomy }>{ item.taxonomy || __( 'Ya no está' ) }</option> }
													</Select>
												</label>
											</div>
											<RowActions list={ s.items } at={ i } name={ name } onChange={ ( list ) => set( 'items', list ) } />
										</div>
										{ item.type === 'page' && (
											<div className="imm:flex imm:flex-col imm:gap-1.5">
												<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Solo dentro de' ) }</span>
												<PagePicker value={ item.pages } onChange={ ( pages ) => patch( i, { pages } ) } />
												<span className="imm:text-[11px] imm:text-zinc-500">{ __( 'Por ejemplo «Servicios». Vacío: en todas las páginas que tengan otras dentro.' ) }</span>
											</div>
										) }
									</div>
								);
							} ) }
							<div className="imm:flex imm:items-center imm:gap-3 imm:px-5 imm:py-3">
								<Button size="sm" variant="outline" disabled={ s.items.length >= 5 || ! free.length } onClick={ () => set( 'items', [ ...s.items, add( free[ 0 ]! ) ] ) }>
									<Plus aria-hidden />
									{ __( 'Añadir contenido' ) }
								</Button>
								{ s.items.length === 0 && <span className="imm:text-xs imm:text-amber-700">{ __( 'Sin contenido elegido no sale en ninguna parte.' ) }</span> }
							</div>
						</Section>
						<Section title={ __( 'Diseño' ) }>
							<Gallery items={ STYLES } isOn={ ( x ) => s.style === x.id } onPick={ ( x ) => set( 'style', x.id ) } art={ ( x ) => <SectionsMock profile={ profile } style={ x.id } /> } />
							{ s.style !== 'chips' && s.style !== 'chips_img' && (
								<Row label={ __( 'Tamaño' ) } hint={ __( 'La foto es la imagen destacada; en las categorías, la de su artículo más reciente.' ) }>
									<Segmented value={ s.size } onChange={ ( v ) => set( 'size', v ) } options={ [ { value: 'sm', label: __( 'Pequeño' ) }, { value: 'md', label: __( 'Mediano' ) }, { value: 'lg', label: __( 'Grande' ) } ] } />
								</Row>
							) }
							<ToggleRow label={ __( '«Todo» al principio' ) } hint={ __( 'Para volver al listado o al grupo completo.' ) } checked={ s.all } onChange={ ( v ) => set( 'all', v ) } />
							<ToggleRow label={ __( 'Sin nada dentro, lo de su mismo grupo' ) } hint={ __( 'En «Brackets» se ven los demás tratamientos de Ortodoncia, con el actual marcado.' ) } checked={ s.siblings } onChange={ ( v ) => set( 'siblings', v ) } />
							<ToggleRow label={ __( 'Ocultar las secciones vacías' ) } checked={ s.hide_empty } onChange={ ( v ) => set( 'hide_empty', v ) } />
							<ToggleRow label={ __( 'Cuántos hay en cada una' ) } checked={ s.count } onChange={ ( v ) => set( 'count', v ) } />
						</Section>
						<Section title={ __( 'Dónde se muestra' ) }>
							<Row label={ __( 'Lugar' ) } hint={ s.placement === 'auto' ? __( 'En los listados, antes del primer artículo. Si tu tema o constructor arma el listado a su manera y no sale, usa el shortcode.' ) : __( 'Solo donde pongas el shortcode, por ejemplo en una plantilla de Elementor o del editor de bloques.' ) }>
								<Segmented value={ s.placement } onChange={ ( v ) => set( 'placement', v ) } options={ [ { value: 'auto', label: __( 'Automático' ) }, { value: 'shortcode', label: __( 'Con shortcode' ) } ] } />
							</Row>
							{ s.placement === 'shortcode' ? (
								<div className="imm:px-5 imm:py-4">
									<CopyCode code="[imagina_menu_sections]" />
								</div>
							) : (
								single && (
									<Row label={ __( 'Dentro de una página o un servicio' ) }>
										<Segmented value={ s.single } onChange={ ( v ) => set( 'single', v ) } options={ [ { value: 'top', label: __( 'Antes del contenido' ) }, { value: 'bottom', label: __( 'Al final' ) } ] } />
									</Row>
								)
							) }
							<ToggleRow label={ __( 'También en escritorio' ) } checked={ s.desktop } onChange={ ( v ) => set( 'desktop', v ) } />
						</Section>
						{ s.items.some( ( x ) => x.taxonomy ) && <Notice level="info">{ __( 'Las categorías nuevas y los cambios de nombre se actualizan solos.' ) }</Notice> }
					</>
				) }
			</div>
		</>
	);
}

/** Miniatura de la fila encima de un listado. */
function SectionsMock( { profile, style }: { profile: Profile; style: Sections[ 'style' ] } ) {
	const accent = String( profile.design.tokens.accent ?? '#2563eb' );
	const names = [ __( 'Todo' ), __( 'Guías' ), __( 'Noticias' ), __( 'Casos' ), __( 'Ideas' ) ];
	const text = 'imm:block imm:max-w-full imm:truncate imm:text-[6px] imm:font-medium imm:text-zinc-600';
	const chip = ( name: string, i: number, photo: boolean ): ReactNode => (
		<span key={ name } className="imm:flex imm:h-4 imm:shrink-0 imm:items-center imm:gap-1 imm:rounded-full imm:border imm:border-zinc-200 imm:px-1.5 imm:text-[7px] imm:font-medium" style={ i === 0 ? { borderColor: accent, color: accent } : {} }>
			{ photo && <span className="imm:size-2 imm:rounded-full imm:bg-zinc-300" /> }
			{ name }
		</span>
	);
	const photo = ( name: string, i: number, box: string ): ReactNode => (
		<span key={ name } className="imm:flex imm:w-8 imm:shrink-0 imm:flex-col imm:items-center imm:gap-0.5">
			<span className={ box } style={ i === 0 ? { boxShadow: `0 0 0 1.5px ${ accent }` } : {} } />
			<span className={ text }>{ name }</span>
		</span>
	);
	const rows: Record<Sections[ 'style' ], ReactNode> = {
		chips: names.map( ( n, i ) => chip( n, i, false ) ),
		chips_img: names.map( ( n, i ) => chip( n, i, true ) ),
		circles: names.map( ( n, i ) => photo( n, i, 'imm:size-6 imm:rounded-full imm:bg-zinc-300' ) ),
		cards: names.map( ( n, i ) => photo( n, i, 'imm:size-6 imm:rounded imm:bg-zinc-300' ) ),
		tiles: names.map( ( n ) => (
			<span key={ n } className="imm:flex imm:h-8 imm:w-12 imm:shrink-0 imm:items-end imm:rounded imm:bg-zinc-400 imm:p-1 imm:text-[6px] imm:font-semibold imm:text-white">{ n }</span>
		) ),
		rows: (
			<span className="imm:grid imm:grid-flow-col imm:grid-rows-2 imm:gap-1">{ [ ...names, ...names.map( ( n ) => n + ' ' ) ].map( ( n, i ) => photo( n, i, 'imm:size-3.5 imm:rounded-full imm:bg-zinc-300' ) ) }</span>
		),
	};
	return (
		<span className="imm:relative imm:block imm:h-24 imm:overflow-hidden imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-white imm:p-2" aria-hidden>
			<span className="imm:flex imm:gap-1.5">{ rows[ style ] }</span>
			<span className="imm:mt-2 imm:flex imm:flex-col imm:gap-1">
				<span className="imm:h-1 imm:w-3/4 imm:rounded-full imm:bg-zinc-300" />
				<span className="imm:h-9 imm:rounded imm:bg-zinc-200" />
			</span>
		</span>
	);
}
