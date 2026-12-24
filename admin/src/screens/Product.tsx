import type { CSSProperties } from 'react';
import { ColorField } from '@/components/ColorField';
import { IconView } from '@/components/IconView';
import { Gallery, MockPage, PageHeader, Row, Section, Segmented, StartWith, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { Input, Textarea } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { useRouter } from '@/lib/router';
import { setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { Profile, ProductIcon } from '@/lib/types';
import { cn } from '@/lib/utils';
import { ContrastRow } from './Design';

type Product = Profile[ 'product' ];
type BuyLook = Pick<Product, 'price' | 'second' | 'icons' | 'shape'>;

/** Plantillas de la barra de compra (Amazon, Mercado Libre, AliExpress, Temu y tiendas por chat). */
const TEMPLATES: { id: string; name: string; hint: string; d: BuyLook }[] = [
	{ id: 'price', name: __( 'Precio y botón' ), hint: __( 'El precio a la vista y un botón grande.' ), d: { price: true, second: 'none', icons: [], shape: 'bar' } },
	{ id: 'two', name: __( 'Dos botones' ), hint: __( '«Comprar ahora» y «Agregar al carrito».' ), d: { price: false, second: 'buy_now', icons: [], shape: 'bar' } },
	{ id: 'icons', name: __( 'Iconos y botón' ), hint: __( 'WhatsApp y carrito a la mano.' ), d: { price: false, second: 'none', icons: [ 'whatsapp', 'cart' ], shape: 'bar' } },
	{ id: 'whatsapp', name: __( 'WhatsApp y carrito' ), hint: __( 'Para tiendas que venden por chat.' ), d: { price: false, second: 'whatsapp', icons: [], shape: 'bar' } },
	{ id: 'full', name: __( 'Completa' ), hint: __( 'WhatsApp, precio y dos botones.' ), d: { price: true, second: 'buy_now', icons: [ 'whatsapp' ], shape: 'bar' } },
	{ id: 'island', name: __( 'Isla flotante' ), hint: __( 'Precio y botón, separada de los bordes.' ), d: { price: true, second: 'none', icons: [], shape: 'floating' } },
];

const ICONS: { value: ProductIcon; label: string; icon: string }[] = [
	{ value: 'whatsapp', label: 'WhatsApp', icon: 'si-whatsapp' },
	{ value: 'cart', label: __( 'Carrito' ), icon: 'shopping-cart' },
	{ value: 'wishlist', label: __( 'Favoritos' ), icon: 'heart' },
	{ value: 'share', label: __( 'Compartir' ), icon: 'share-2' },
	{ value: 'home', label: __( 'Inicio' ), icon: 'house' },
];

const BAR_HINTS: Record<Product[ 'bar' ], string> = {
	scroll: __( 'Como Amazon: arriba se ve la barra inferior; al bajar por la ficha se cambia por la de compra y al subir vuelve. Sin barra inferior en la ficha, la de compra queda fija.' ),
	button: __( 'Aparece cuando el botón de comprar de la ficha sale de la pantalla (y la barra inferior baja mientras tanto). Así nunca hay dos botones de comprar a la vista.' ),
	always: __( 'La barra de compra reemplaza a la barra inferior en la ficha, siempre visible.' ),
	none: __( 'Sin barra de compra (solo la cabecera sobre las fotos, si la activas).' ),
};

const same = ( a: BuyLook, b: BuyLook ) => a.price === b.price && a.second === b.second && a.shape === b.shape && a.icons.join() === b.icons.join();

/**
 * Ficha de producto (WooCommerce, celulares): barra de compra y cabecera sobre las fotos, como las
 * apps de compras. Todo opcional; en las demás páginas no carga nada.
 */
export function ProductScreen() {
	const profile = useActiveProfile();
	const env = useStore( ( s ) => s.env );
	const go = useRouter( ( s ) => s.go );
	if ( ! profile ) {
		return null;
	}
	const p = profile.product;
	const set = ( key: keyof Product, value: unknown ) => setProfile( [ 'product', key ], value );
	const waNeeded = p.second === 'whatsapp' || p.icons.includes( 'whatsapp' );
	const waNumber = p.whatsapp || profile.drawer.whatsapp.number;
	const crowded = ( p.price ? 1 : 0 ) + ( p.second !== 'none' ? 2 : 1 ) + p.icons.length > 3;
	const apply = ( d: BuyLook ) => {
		for ( const [ key, value ] of Object.entries( d ) ) {
			setProfile( [ 'product', key ], value );
		}
	};
	const toggleIcon = ( icon: ProductIcon ) => set( 'icons', p.icons.includes( icon ) ? p.icons.filter( ( x ) => x !== icon ) : [ ...p.icons, icon ].slice( -2 ) );

	return (
		<>
			<PageHeader
				title={ __( 'Ficha de producto' ) }
				description={ __( 'En la ficha de cada producto, en celulares: una barra de compra y una cabecera sobre las fotos, como Amazon, Mercado Libre, AliExpress o Temu. Todo opcional: en las demás páginas no carga nada.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				{ ! env?.woo && <Notice level="info">{ __( 'Necesita WooCommerce.' ) }</Notice> }
				<Section title={ __( 'Ficha de producto' ) }>
					<ToggleRow
						label={ __( 'Activar' ) }
						hint={ __( 'Solo en las fichas de producto y solo en celulares. En escritorio la ficha sigue igual. La vista previa muestra un producto de tu tienda.' ) }
						checked={ p.enabled }
						onChange={ ( v ) => set( 'enabled', v ) }
					/>
				</Section>
				{ ! p.enabled && (
					<StartWith>
						<Gallery
							items={ TEMPLATES }
							isOn={ () => false }
							onPick={ ( tpl ) => {
								apply( tpl.d );
								if ( p.bar === 'none' ) {
									set( 'bar', 'scroll' );
								}
								set( 'enabled', true );
							} }
							art={ ( tpl ) => <BuyMock profile={ profile } look={ tpl.d } /> }
						/>
					</StartWith>
				) }
				{ p.enabled && (
					<>
						<Section title={ __( 'Barra de compra' ) }>
							<Row label={ __( 'Cuándo se ve' ) } hint={ BAR_HINTS[ p.bar ] } stacked>
								<Segmented
									value={ p.bar }
									onChange={ ( v ) => set( 'bar', v ) }
									options={ [
										{ value: 'scroll', label: __( 'Al bajar (como Amazon)' ) },
										{ value: 'button', label: __( 'Al pasar el botón' ) },
										{ value: 'always', label: __( 'Siempre' ) },
										{ value: 'none', label: __( 'No usar' ) },
									] }
								/>
							</Row>
							{ p.bar !== 'none' && (
								<>
									<Gallery
										items={ TEMPLATES }
										isOn={ ( tpl ) => same( p, tpl.d ) }
										onPick={ ( tpl ) => apply( tpl.d ) }
										art={ ( tpl ) => <BuyMock profile={ profile } look={ tpl.d } /> }
									/>
									<ToggleRow label={ __( 'Precio' ) } hint={ __( 'Con el precio anterior tachado si está en oferta.' ) } checked={ p.price } onChange={ ( v ) => set( 'price', v ) } />
									<ToggleRow
										label={ __( 'Elegir talla y color sin salir de donde está' ) }
										hint={ p.sheet ? __( 'Al tocar «Agregar» se abre una hoja desde abajo con las opciones de tu ficha, la foto, el precio y la cantidad, como Temu o AliExpress.' ) : __( 'Apagado: el botón sube hasta el formulario de la ficha y lo resalta.' ) }
										checked={ p.sheet }
										onChange={ ( v ) => set( 'sheet', v ) }
									/>
									<ToggleRow
										label={ __( '«Quedan 3»' ) }
										hint={ __( 'Las unidades que quedan, solo si son pocas: desde el «umbral de pocas existencias» de WooCommerce (Ajustes → Productos → Inventario, o el del producto). Con caché de página puede tardar en cambiar.' ) }
										checked={ p.low_stock }
										onChange={ ( v ) => set( 'low_stock', v ) }
									/>
									<Row label={ __( 'Texto del botón' ) } hint={ __( 'Agotado: «Agotado», sin botón.' ) }>
										<Input value={ p.add_label } maxLength={ 30 } onChange={ ( e ) => set( 'add_label', e.target.value ) } className="imm:w-56" />
									</Row>
									<Row label={ __( 'Segundo botón' ) } hint={ p.second === 'buy_now' ? __( 'Agrega al carrito y lleva directo al pago.' ) : p.second === 'whatsapp' ? __( 'Abre WhatsApp con el nombre y el enlace del producto.' ) : undefined }>
										<Segmented value={ p.second } onChange={ ( v ) => set( 'second', v ) } options={ [ { value: 'none', label: __( 'Ninguno' ) }, { value: 'buy_now', label: __( 'Comprar ahora' ) }, { value: 'whatsapp', label: 'WhatsApp' } ] } />
									</Row>
									{ p.second === 'buy_now' && (
										<Row label={ __( 'Texto de «Comprar ahora»' ) }>
											<Input value={ p.buy_label } maxLength={ 30 } onChange={ ( e ) => set( 'buy_label', e.target.value ) } className="imm:w-56" />
										</Row>
									) }
									<Row label={ __( 'Iconos a la izquierda' ) } hint={ __( 'Hasta 2.' ) } stacked>
										<div className="imm:flex imm:flex-wrap imm:gap-2">
											{ ICONS.filter( ( i ) => i.value !== 'wishlist' || env?.wishlist ).map( ( i ) => {
												const on = p.icons.includes( i.value );
												return (
													<button
														key={ i.value }
														type="button"
														aria-pressed={ on }
														onClick={ () => toggleIcon( i.value ) }
														className={ cn( 'imm:inline-flex imm:items-center imm:gap-1.5 imm:rounded-full imm:border imm:px-3 imm:py-1 imm:text-xs imm:font-medium', on ? 'imm:border-zinc-900 imm:bg-zinc-900 imm:text-white' : 'imm:border-zinc-200 imm:bg-white imm:text-zinc-700 imm:hover:bg-zinc-50' ) }
													>
														<IconView name={ i.icon } className="imm:size-3.5" />
														{ i.label }
													</button>
												);
											} ) }
										</div>
									</Row>
									{ waNeeded && (
										<>
											<Row label={ __( 'Número de WhatsApp' ) } hint={ p.whatsapp ? __( 'Con código de país, solo números.' ) : __( 'Vacío: el de WhatsApp del panel.' ) + ( profile.drawer.whatsapp.number ? ` (${ profile.drawer.whatsapp.number })` : '' ) }>
												<Input value={ p.whatsapp } inputMode="tel" placeholder={ profile.drawer.whatsapp.number || '573001234567' } onChange={ ( e ) => set( 'whatsapp', e.target.value ) } className="imm:w-56 imm:font-mono imm:text-xs" />
											</Row>
											<Row label={ __( 'Mensaje' ) } hint={ __( '{titulo} y {url} se cambian por el nombre y el enlace del producto.' ) } stacked>
												<Textarea rows={ 2 } value={ p.message } onChange={ ( e ) => set( 'message', e.target.value ) } />
											</Row>
											{ ! waNumber && (
												<div className="imm:px-5 imm:pb-3">
													<Notice level="warning">{ __( 'Sin número de WhatsApp los botones de WhatsApp no se muestran.' ) }</Notice>
												</div>
											) }
										</>
									) }
									<Row label={ __( 'Forma' ) }>
										<Segmented value={ p.shape } onChange={ ( v ) => set( 'shape', v ) } options={ [ { value: 'bar', label: __( 'Barra' ) }, { value: 'floating', label: __( 'Isla flotante' ) } ] } />
									</Row>
									{ crowded && (
										<div className="imm:px-5 imm:pb-4">
											<Notice level="warning">{ __( 'Muchos elementos: en celulares pequeños los textos de los botones pasan a dos o tres líneas. Quita un icono o el precio.' ) }</Notice>
										</div>
									) }
								</>
							) }
						</Section>

						{ p.bar !== 'none' && <Colors profile={ profile } /> }

						<Section title={ __( 'Cabecera sobre las fotos' ) } description={ __( 'Como Mercado Libre, AliExpress o Temu: en la ficha, la barra superior se vuelve transparente sobre la galería, con los botones en círculos; al bajar se pone sólida con el nombre del producto.' ) }>
							<Row label={ __( 'Cabecera en la ficha' ) }>
								<Segmented
									value={ profile.app_bar.enabled ? p.header : 'normal' }
									onChange={ ( v ) => set( 'header', v ) }
									options={ [
										{ value: 'normal', label: __( 'La de siempre' ) },
										{ value: 'transparent', label: __( 'Transparente' ) },
									] }
								/>
							</Row>
							{ ! profile.app_bar.enabled ? (
								<div className="imm:flex imm:flex-col imm:gap-2 imm:px-5 imm:pb-4">
									<Notice level="info">{ __( 'Necesita la barra superior activa: la reemplaza en la ficha (la cabecera del tema ya queda oculta y la galería arriba).' ) }</Notice>
									<div>
										<Button size="sm" variant="outline" onClick={ () => go( 'barra-superior' ) }>
											{ __( 'Ir a Barra superior' ) }
										</Button>
									</div>
								</div>
							) : (
								p.header === 'transparent' && (
									<>
										<ToggleRow label={ __( 'Nombre del producto al bajar' ) } checked={ p.title } onChange={ ( v ) => set( 'title', v ) } />
										<ToggleRow label={ __( 'Botón compartir' ) } hint={ __( 'Abre el menú de compartir del celular (o copia el enlace).' ) } checked={ p.share } onChange={ ( v ) => set( 'share', v ) } />
										<ToggleRow
											label={ __( 'Ocultar las migas de pan en el celular' ) }
											hint={ __( 'Las de WooCommerce («Inicio / Categoría / Producto») quedarían debajo de los botones; la flecha de volver ya lleva a la categoría. En escritorio se siguen viendo.' ) }
											checked={ p.hide_crumbs }
											onChange={ ( v ) => set( 'hide_crumbs', v ) }
										/>
										<div className="imm:px-5 imm:pb-4">
											<Notice level="info">{ __( 'Se ve mejor si la galería es lo primero de la ficha. Si tu tema pone otra cosa arriba (sus propias migas de pan o el título), queda debajo de los botones: se puede ocultar en la ficha con CSS propio en Diseño, por ejemplo «.single-product .mis-migas{display:none}».' ) }</Notice>
										</div>
									</>
								)
							) }
						</Section>
					</>
				) }
			</div>
		</>
	);
}

/** Colores de los botones: por defecto el acento (botón principal) y el texto (segundo botón). */
function Colors( { profile }: { profile: Profile } ) {
	const p = profile.product;
	const t = profile.design.tokens;
	const c = p.colors;
	const set = ( key: keyof Product[ 'colors' ], value: string ) => setProfile( [ 'product', 'colors', key ], value );
	const enable = ( on: boolean ) => {
		if ( on ) {
			setProfile( [ 'product', 'colors' ], { add_bg: String( t.accent ?? c.add_bg ), add_fg: String( t.accent_fg ?? c.add_fg ), buy_bg: String( t.fg ?? c.buy_bg ), buy_fg: String( t.bg ?? c.buy_fg ) } );
		}
		setProfile( [ 'product', 'custom_colors' ], on );
	};
	return (
		<Section fold="closed" summary={ profile.product.custom_colors ? __( 'Colores propios.' ) : undefined } title={ __( 'Colores de los botones' ) } description={ __( 'Por defecto, el botón principal con el color de acento y «Comprar ahora» con el color del texto.' ) }>
			<ToggleRow label={ __( 'Colores propios' ) } checked={ p.custom_colors } onChange={ enable } />
			{ p.custom_colors && (
				<div className="imm:flex imm:flex-col imm:gap-4 imm:px-5 imm:py-4">
					<div className="imm:grid imm:gap-3 imm:sm:grid-cols-2">
						<ColorField label={ __( 'Botón principal: fondo' ) } value={ c.add_bg } onChange={ ( v ) => set( 'add_bg', v ) } />
						<ColorField label={ __( 'Botón principal: texto' ) } value={ c.add_fg } onChange={ ( v ) => set( 'add_fg', v ) } />
						{ p.second === 'buy_now' && (
							<>
								<ColorField label={ __( '«Comprar ahora»: fondo' ) } value={ c.buy_bg } onChange={ ( v ) => set( 'buy_bg', v ) } />
								<ColorField label={ __( '«Comprar ahora»: texto' ) } value={ c.buy_fg } onChange={ ( v ) => set( 'buy_fg', v ) } />
							</>
						) }
					</div>
					<div className="imm:flex imm:flex-col imm:gap-2 imm:rounded-lg imm:border imm:border-zinc-200 imm:p-3">
						<p className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Contraste (WCAG AA pide 4,5:1)' ) }</p>
						<ContrastRow label={ __( 'Botón principal' ) } fg={ c.add_fg } bg={ c.add_bg } onFix={ ( v ) => setProfile( [ 'product', 'colors', 'add_fg' ], v ) } />
						{ p.second === 'buy_now' && <ContrastRow label={ __( '«Comprar ahora»' ) } fg={ c.buy_fg } bg={ c.buy_bg } onFix={ ( v ) => setProfile( [ 'product', 'colors', 'buy_fg' ], v ) } /> }
					</div>
				</div>
			) }
		</Section>
	);
}

/** Miniatura de la barra de compra con un diseño y los colores actuales. */
function BuyMock( { profile, look }: { profile: Profile; look: BuyLook } ) {
	const p = profile.product;
	const t = profile.design.tokens;
	const col = ( k: string, f: string ) => String( t[ k ] ?? f );
	const add: CSSProperties = p.custom_colors ? { background: p.colors.add_bg, color: p.colors.add_fg } : { background: col( 'accent', '#f97316' ), color: col( 'accent_fg', '#18181b' ) };
	const buy: CSSProperties = p.custom_colors ? { background: p.colors.buy_bg, color: p.colors.buy_fg } : { background: col( 'fg', '#18181b' ), color: col( 'bg', '#ffffff' ) };
	const floating = look.shape === 'floating';
	const btn = 'imm:block imm:h-5 imm:min-w-0 imm:flex-1 imm:truncate imm:rounded imm:px-1 imm:text-center imm:text-[7px] imm:leading-5 imm:font-bold';
	return (
		<MockPage>
			<span
				className="imm:absolute imm:flex imm:items-center imm:gap-1 imm:px-1.5"
				style={ {
					left: floating ? 5 : 0,
					right: floating ? 5 : 0,
					bottom: floating ? 5 : 0,
					height: 30,
					borderRadius: floating ? 10 : 0,
					background: col( 'bbar_bg', '#ffffff' ),
					borderTop: floating ? undefined : `1px solid ${ col( 'border', '#e5e7eb' ) }`,
					boxShadow: floating ? '0 6px 14px -6px rgba(0,0,0,.3)' : '0 -3px 10px rgba(0,0,0,.06)',
					color: col( 'fg', '#18181b' ),
				} }
			>
				{ look.icons.map( ( i ) => (
					<IconView key={ i } name={ ICONS.find( ( x ) => x.value === i )?.icon ?? 'star' } className="imm:size-3 imm:shrink-0" />
				) ) }
				{ look.price && (
					<span className="imm:flex imm:shrink-0 imm:flex-col imm:leading-none">
						<span className="imm:text-[6px] imm:text-zinc-500 imm:line-through">$150.000</span>
						<span className="imm:text-[8px] imm:font-bold">$129.900</span>
					</span>
				) }
				{ look.second === 'whatsapp' && (
					<span className={ btn } style={ { background: '#0e7a55', color: '#fff' } }>
						WhatsApp
					</span>
				) }
				{ look.second === 'buy_now' && (
					<span className={ btn } style={ buy }>
						{ p.buy_label }
					</span>
				) }
				<span className={ btn } style={ add }>
					{ p.add_label }
				</span>
			</span>
		</MockPage>
	);
}
