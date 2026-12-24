import type { CSSProperties, ReactNode } from 'react';
import { Gallery, PageHeader, Row, Section, Segmented, StartWith, ToggleRow } from '@/components/common';
import { Notice } from '@/components/ui/feedback';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { Profile } from '@/lib/types';
import { cn } from '@/lib/utils';

type Listing = Profile[ 'listing' ];
type Look = Pick<Listing, 'style' | 'bar'>;

/** Plantillas del listado: subcategorías + barra de Ordenar / Filtrar. */
const TEMPLATES: { id: string; name: string; hint: string; d: Look }[] = [
	{ id: 'circles', name: __( 'Círculos' ), hint: __( 'Fotos redondas y botones en píldora, como AliExpress.' ), d: { style: 'circles', bar: 'pills' } },
	{ id: 'cards', name: __( 'Tarjetas' ), hint: __( 'Fotos cuadradas en tarjetas, como Temu.' ), d: { style: 'cards', bar: 'pills' } },
	{ id: 'chips', name: __( 'Chips' ), hint: __( 'Solo texto y la barra partida en dos, como Mercado Libre.' ), d: { style: 'chips', bar: 'split' } },
	{ id: 'floating', name: __( 'Cápsula flotante' ), hint: __( 'Ordenar y Filtrar flotando abajo, como Shein.' ), d: { style: 'chips_img', bar: 'floating' } },
	{ id: 'tiles', name: __( 'Mosaico' ), hint: __( 'La foto de fondo con el nombre encima.' ), d: { style: 'tiles', bar: 'icons' } },
	{ id: 'rows', name: __( 'Dos filas' ), hint: __( 'Para categorías con muchas subcategorías.' ), d: { style: 'rows', bar: 'split' } },
];

const STYLES: { value: Listing[ 'style' ]; label: string }[] = [
	{ value: 'circles', label: __( 'Círculos' ) },
	{ value: 'cards', label: __( 'Tarjetas' ) },
	{ value: 'chips', label: __( 'Chips' ) },
	{ value: 'chips_img', label: __( 'Chips con foto' ) },
	{ value: 'rows', label: __( 'Dos filas' ) },
	{ value: 'tiles', label: __( 'Mosaico' ) },
];

const BARS: { value: Listing[ 'bar' ]; label: string }[] = [
	{ value: 'pills', label: __( 'Píldoras' ) },
	{ value: 'split', label: __( 'Partida' ) },
	{ value: 'floating', label: __( 'Flotante' ) },
	{ value: 'icons', label: __( 'Solo iconos' ) },
	{ value: 'none', label: __( 'No usar' ) },
];

/** Dónde suelen estar los filtros de la tienda (barra lateral del tema o bloques de WooCommerce). */
const FILTER_SELECTORS = [ '#secondary', '.widget-area', '.sidebar', '.wp-block-woocommerce-product-filters' ];

/**
 * Listado de una categoría (y la tienda), en celulares: subcategorías con foto arriba y una barra de
 * Ordenar / Filtrar que queda fija al bajar, como las apps de compras. Todo opcional.
 */
export function ListingScreen() {
	const profile = useActiveProfile();
	const env = useStore( ( s ) => s.env );
	if ( ! profile ) {
		return null;
	}
	const l = profile.listing;
	const set = ( key: keyof Listing, value: unknown ) => setProfile( [ 'listing', key ], value );
	const apply = ( d: Look ) => {
		set( 'subcats', true );
		set( 'style', d.style );
		set( 'bar', d.bar );
	};
	const quick = ( key: 'sale' | 'stock', on: boolean ) => set( 'quick', ( [ 'sale', 'stock' ] as const ).filter( ( k ) => ( k === key ? on : l.quick.includes( k ) ) ) );
	const bar = l.bar !== 'none';
	const canCss = env?.can_edit_css !== false;

	return (
		<>
			<PageHeader
				title={ __( 'Listado de categorías' ) }
				description={ __( 'En la página de cada categoría (y en la tienda), en celulares: las subcategorías con foto arriba y una barra de Ordenar y Filtrar que queda fija al bajar, como Mercado Libre, AliExpress o Temu. Todo opcional: en las demás páginas no carga nada.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				{ ! env?.woo && <Notice level="info">{ __( 'Necesita WooCommerce.' ) }</Notice> }
				<Section title={ __( 'Listado de categorías' ) }>
					<ToggleRow
						label={ __( 'Activar' ) }
						hint={ __( 'Se muestra antes de los productos, en temas clásicos y de bloques. La vista previa muestra una categoría de tu tienda.' ) }
						checked={ l.enabled }
						onChange={ ( v ) => set( 'enabled', v ) }
					/>
					{ l.enabled && (
						<>
							<ToggleRow label={ __( 'También en la tienda' ) } hint={ __( 'En la página principal de la tienda, con las categorías principales.' ) } checked={ l.shop } onChange={ ( v ) => set( 'shop', v ) } />
							<Row
								label={ __( 'Dónde se muestra' ) }
								hint={
									l.placement === 'auto' ? (
										__( 'Antes de los productos (WooCommerce lo indica en los temas clásicos y en los de bloques).' )
									) : (
										<>
											{ __( 'Solo donde pongas el shortcode, por ejemplo en una plantilla de Elementor o del editor de bloques:' ) } <code className="imm:rounded imm:bg-zinc-100 imm:px-1 imm:font-mono imm:text-[11px]">[imagina_menu_subcats]</code>
										</>
									)
								}
							>
								<Segmented
									value={ l.placement }
									onChange={ ( v ) => set( 'placement', v ) }
									options={ [
										{ value: 'auto', label: __( 'Automático' ) },
										{ value: 'shortcode', label: __( 'Con shortcode' ) },
									] }
								/>
							</Row>
						</>
					) }
				</Section>
				{ ! l.enabled && (
					<StartWith>
						<Gallery
							items={ TEMPLATES }
							isOn={ () => false }
							onPick={ ( tpl ) => {
								apply( tpl.d );
								set( 'enabled', true );
							} }
							art={ ( tpl ) => <ListingMock profile={ profile } look={ tpl.d } /> }
						/>
					</StartWith>
				) }
				{ l.enabled && (
					<>
						<Section title={ __( 'Plantillas' ) } description={ __( 'Un diseño completo de un clic. Después puedes cambiar cada parte abajo.' ) }>
							<Gallery
								items={ TEMPLATES }
								isOn={ ( tpl ) => l.subcats && l.style === tpl.d.style && l.bar === tpl.d.bar }
								onPick={ ( tpl ) => apply( tpl.d ) }
								art={ ( tpl ) => <ListingMock profile={ profile } look={ tpl.d } /> }
							/>
						</Section>

						<Section title={ __( 'Subcategorías' ) } description={ __( 'Las de la categoría que se ve, con su foto (la que pusiste en Productos → Categorías). Se desplazan de lado.' ) }>
							<ToggleRow label={ __( 'Mostrar subcategorías' ) } checked={ l.subcats } onChange={ ( v ) => set( 'subcats', v ) } />
							{ l.subcats && (
								<>
									<Row label={ __( 'Diseño' ) } stacked>
										<Segmented value={ l.style } onChange={ ( v ) => set( 'style', v ) } options={ STYLES } />
									</Row>
									{ l.style !== 'chips' && l.style !== 'chips_img' && (
										<Row label={ __( 'Tamaño' ) }>
											<Segmented
												value={ l.size }
												onChange={ ( v ) => set( 'size', v ) }
												options={ [
													{ value: 'sm', label: __( 'Pequeño' ) },
													{ value: 'md', label: __( 'Mediano' ) },
													{ value: 'lg', label: __( 'Grande' ) },
												] }
											/>
										</Row>
									) }
									<ToggleRow label={ __( '«Todo» al principio' ) } hint={ __( 'Para volver a la categoría completa.' ) } checked={ l.all } onChange={ ( v ) => set( 'all', v ) } />
									<ToggleRow label={ __( 'Sin subcategorías, las de su mismo nivel' ) } hint={ __( 'En la última categoría del árbol (sin hijas) se ven sus hermanas, con la actual marcada, como Temu.' ) } checked={ l.siblings } onChange={ ( v ) => set( 'siblings', v ) } />
									<ToggleRow label={ __( 'Ocultar las categorías vacías' ) } checked={ l.hide_empty } onChange={ ( v ) => set( 'hide_empty', v ) } />
									<ToggleRow label={ __( 'Número de productos' ) } hint={ __( 'Se actualiza al publicar o al editar una categoría.' ) } checked={ l.count } onChange={ ( v ) => set( 'count', v ) } />
									<ToggleRow label={ __( 'También en escritorio' ) } hint={ __( 'La barra de Ordenar y Filtrar es solo del celular; en escritorio quedan los del tema.' ) } checked={ l.desktop } onChange={ ( v ) => set( 'desktop', v ) } />
								</>
							) }
						</Section>

						<Section title={ __( 'Accesos rápidos' ) } description={ __( 'Una fila de botones encima de los productos. Son enlaces normales: funcionan con cualquier tema y conservan el orden y los demás filtros.' ) }>
							<ToggleRow label={ __( '«En oferta»' ) } hint={ __( 'Solo los productos con descuento.' ) } checked={ l.quick.includes( 'sale' ) } onChange={ ( v ) => quick( 'sale', v ) } />
							<ToggleRow label={ __( '«Disponibles»' ) } hint={ __( 'Sin los agotados.' ) } checked={ l.quick.includes( 'stock' ) } onChange={ ( v ) => quick( 'stock', v ) } />
							<ToggleRow label={ __( 'Filtros activos con «×»' ) } hint={ __( 'Lo que el visitante filtró (color, precio, estrellas…), para quitarlo con un toque.' ) } checked={ l.chips } onChange={ ( v ) => set( 'chips', v ) } />
						</Section>

						<Section title={ __( 'Ordenar y filtrar' ) } description={ __( 'Los paneles se abren desde abajo. Ordenar usa los órdenes de WooCommerce con enlaces normales (funciona aunque el JavaScript no haya cargado).' ) }>
							<Row label={ __( 'Barra' ) } stacked>
								<Segmented value={ l.bar } onChange={ ( v ) => set( 'bar', v ) } options={ BARS } />
							</Row>
							{ bar && (
								<>
									<ToggleRow label={ __( 'Ordenar' ) } checked={ l.sort } onChange={ ( v ) => set( 'sort', v ) } />
									<Row
										label={ __( 'Filtrar' ) }
										hint={ l.filter === 'site' ? __( 'Lleva al panel los filtros que ya tiene la tienda (widgets o bloques de filtros de WooCommerce, o los de un plugin de filtros). Si no hay filtros en la página, el botón no aparece.' ) : undefined }
									>
										<Segmented
											value={ l.filter }
											onChange={ ( v ) => set( 'filter', v ) }
											options={ [
												{ value: 'site', label: __( 'Los de la tienda' ) },
												{ value: 'none', label: __( 'No usar' ) },
											] }
										/>
									</Row>
									{ l.filter === 'site' && (
										<Row
											label={ __( 'Dónde están los filtros (opcional)' ) }
											hint={ canCss ? __( 'Vacío: se buscan solos los filtros de WooCommerce. Escribe un selector si usas otro plugin de filtros o quieres llevar toda la barra lateral.' ) : __( 'Solo lo puede cambiar quien tiene permiso para editar el CSS del sitio.' ) }
											stacked
										>
											<Input value={ l.filter_selector } disabled={ ! canCss } onChange={ ( e ) => set( 'filter_selector', e.target.value ) } placeholder="#secondary" className="imm:font-mono imm:text-xs" />
											{ canCss && (
												<div className="imm:mt-2 imm:flex imm:flex-wrap imm:gap-1.5">
													{ FILTER_SELECTORS.map( ( v ) => (
														<button key={ v } type="button" onClick={ () => set( 'filter_selector', v ) } className="imm:rounded-md imm:border imm:border-zinc-200 imm:bg-zinc-50 imm:px-1.5 imm:py-0.5 imm:font-mono imm:text-[11px] imm:text-zinc-700 imm:hover:bg-zinc-100">
															{ v }
														</button>
													) ) }
												</div>
											) }
										</Row>
									) }
									{ l.bar !== 'split' && l.bar !== 'floating' && <ToggleRow label={ __( 'Número de resultados' ) } hint={ __( '«128 resultados», a la izquierda.' ) } checked={ l.results } onChange={ ( v ) => set( 'results', v ) } /> }
									{ l.bar !== 'floating' && <ToggleRow label={ __( 'Fija arriba al bajar' ) } hint={ __( 'Debajo de la barra superior mientras se ve.' ) } checked={ l.sticky } onChange={ ( v ) => set( 'sticky', v ) } /> }
									<ToggleRow label={ __( 'Ocultar el orden y el contador del tema en el celular' ) } hint={ __( 'Para no tener dos selectores de orden. En escritorio se siguen viendo.' ) } checked={ l.hide_theme } onChange={ ( v ) => set( 'hide_theme', v ) } />
									{ l.bar !== 'floating' && (
										<ToggleRow
											label={ __( 'Botón para ver una o dos columnas' ) }
											hint={ __( 'El visitante elige y se recuerda en su celular. Funciona con la rejilla de productos de WooCommerce y la de la mayoría de los temas.' ) }
											checked={ l.columns }
											onChange={ ( v ) => set( 'columns', v ) }
										/>
									) }
									{ ! l.sort && l.filter === 'none' && (
										<div className="imm:px-5 imm:pb-4">
											<Notice level="info">{ __( 'Sin Ordenar ni Filtrar la barra no se muestra.' ) }</Notice>
										</div>
									) }
								</>
							) }
						</Section>
					</>
				) }
			</div>
		</>
	);
}

/** Miniatura del listado: subcategorías, barra y dos productos, con los colores actuales. */
function ListingMock( { profile, look }: { profile: Profile; look: Look } ) {
	const t = profile.design.tokens;
	const col = ( k: string, f: string ) => String( t[ k ] ?? f );
	const accent = col( 'accent', '#7c3aed' );
	const fg = col( 'fg', '#18181b' );
	const bg = col( 'bg', '#ffffff' );
	const rows = look.style === 'rows';
	const subs: ReactNode[] = [ ...Array( rows ? 10 : 5 ).keys() ].map( ( i ) => {
		const on = i === 0;
		const ring: CSSProperties = on ? { boxShadow: `0 0 0 1.5px ${ accent }` } : {};
		switch ( look.style ) {
			case 'cards':
				return (
					<span key={ i } className="imm:flex imm:w-6 imm:shrink-0 imm:flex-col imm:items-center imm:gap-0.5 imm:rounded imm:bg-zinc-50 imm:p-0.5" style={ ring }>
						<span className="imm:h-4 imm:w-5 imm:rounded-sm imm:bg-zinc-300" />
						<span className="imm:h-0.5 imm:w-4 imm:rounded-full imm:bg-zinc-300" />
					</span>
				);
			case 'chips':
			case 'chips_img':
				return (
					<span key={ i } className="imm:flex imm:h-3 imm:shrink-0 imm:items-center imm:gap-0.5 imm:rounded-full imm:border imm:border-zinc-200 imm:px-1" style={ on ? { background: accent, borderColor: accent } : {} }>
						{ look.style === 'chips_img' && <span className="imm:size-2 imm:rounded-full imm:bg-zinc-300" /> }
						<span className="imm:h-0.5 imm:w-3 imm:rounded-full" style={ { background: on ? '#fff' : '#d4d4d8' } } />
					</span>
				);
			case 'tiles':
				return (
					<span key={ i } className="imm:relative imm:h-6 imm:w-10 imm:shrink-0 imm:overflow-hidden imm:rounded imm:bg-zinc-300" style={ ring }>
						<span className="imm:absolute imm:inset-x-1 imm:bottom-1 imm:h-0.5 imm:rounded-full imm:bg-white" />
					</span>
				);
			default:
				return (
					<span key={ i } className="imm:flex imm:shrink-0 imm:flex-col imm:items-center imm:gap-0.5">
						<span className="imm:size-4.5 imm:rounded-full imm:bg-zinc-300" style={ ring } />
						<span className="imm:h-0.5 imm:w-3.5 imm:rounded-full imm:bg-zinc-300" />
					</span>
				);
		}
	} );
	const pill = 'imm:flex imm:h-3.5 imm:items-center imm:gap-0.5 imm:rounded-full imm:border imm:border-zinc-200 imm:px-1.5 imm:text-[6px] imm:font-semibold';
	return (
		<span className="imm:relative imm:block imm:h-24 imm:overflow-hidden imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-white" aria-hidden style={ { color: fg } }>
			<span className={ cn( 'imm:absolute imm:inset-x-2 imm:top-2 imm:gap-1.5 imm:overflow-hidden', rows ? 'imm:grid imm:grid-flow-col imm:grid-rows-2 imm:justify-start' : 'imm:flex' ) }>
				{ subs }
			</span>
			{ look.bar !== 'none' && look.bar !== 'floating' && (
				<span className="imm:absolute imm:inset-x-2 imm:flex imm:items-center imm:gap-1" style={ { top: rows ? 58 : 34 } }>
					{ look.bar === 'split' ? (
						<span className="imm:flex imm:h-3.5 imm:flex-1 imm:items-center imm:border-y imm:border-zinc-200 imm:text-[6px] imm:font-semibold">
							<span className="imm:flex-1 imm:text-center">{ __( 'Ordenar' ) }</span>
							<span className="imm:flex-1 imm:border-l imm:border-zinc-200 imm:text-center">{ __( 'Filtrar' ) }</span>
						</span>
					) : (
						<>
							<span className="imm:h-0.5 imm:flex-1 imm:rounded-full imm:bg-zinc-200" />
							{ look.bar === 'icons' ? (
								<>
									<span className="imm:size-3.5 imm:rounded-full imm:border imm:border-zinc-200" />
									<span className="imm:size-3.5 imm:rounded-full imm:border imm:border-zinc-200" />
								</>
							) : (
								<>
									<span className={ pill }>{ __( 'Ordenar' ) }</span>
									<span className={ pill }>{ __( 'Filtrar' ) }</span>
								</>
							) }
						</>
					) }
				</span>
			) }
			<span className="imm:absolute imm:inset-x-2 imm:grid imm:grid-cols-2 imm:gap-1.5" style={ { top: rows ? 76 : 54 } }>
				<span className="imm:h-9 imm:rounded imm:bg-zinc-200" />
				<span className="imm:h-9 imm:rounded imm:bg-zinc-200" />
			</span>
			{ look.bar === 'floating' && (
				<span className="imm:absolute imm:bottom-1.5 imm:left-1/2 imm:flex imm:h-4 imm:-translate-x-1/2 imm:items-center imm:rounded-full imm:px-1 imm:text-[6px] imm:font-semibold" style={ { background: fg, color: bg, boxShadow: '0 4px 10px -4px rgba(0,0,0,.4)' } }>
					<span className="imm:px-1">{ __( 'Ordenar' ) }</span>
					<span className="imm:border-l imm:border-white/30 imm:px-1">{ __( 'Filtrar' ) }</span>
				</span>
			) }
		</span>
	);
}
