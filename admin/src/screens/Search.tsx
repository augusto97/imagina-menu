import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { IconView } from '@/components/IconView';
import { Gallery, MockPage, PageHeader, Row, Section, Segmented, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { setProfile, useActiveProfile, useStore } from '@/lib/store';
import type { Profile } from '@/lib/types';

export function SearchScreen() {
	const profile = useActiveProfile();
	const env = useStore( ( s ) => s.env );
	const [ term, setTerm ] = useState( '' );
	if ( ! profile ) {
		return null;
	}
	const s = profile.search;
	const addTerm = () => {
		const value = term.trim();
		if ( value && ! s.popular.includes( value ) && s.popular.length < 10 ) {
			setProfile( [ 'search', 'popular' ], [ ...s.popular, value ] );
		}
		setTerm( '' );
	};

	return (
		<>
			<PageHeader title={ __( 'Buscador' ) } description={ __( 'Pantalla completa, con el teclado listo al instante. Se abre desde el panel o desde la barra inferior.' ) } />
			<div className="imm:flex imm:flex-col imm:gap-5">
				<Section title={ __( 'Motor de búsqueda' ) } description={ __( 'Con Imagina Search los visitantes ven resultados al instante, con foto y precio, mientras escriben.' ) }>
					<Row label={ __( 'Usar' ) } hint={ s.provider === 'auto' ? __( 'Imagina Search si está activo; si no, el buscador propio (búsqueda de WordPress o de WooCommerce).' ) : __( 'Siempre el buscador propio, aunque Imagina Search esté activo.' ) }>
						<Segmented
							value={ s.provider }
							onChange={ ( v ) => setProfile( [ 'search', 'provider' ], v ) }
							options={ [
								{ value: 'auto', label: __( 'Imagina Search' ) },
								{ value: 'native', label: __( 'Buscador propio' ) },
							] }
						/>
					</Row>
					<div className="imm:px-5 imm:py-3">
						{ env?.imagina_search ? (
							<Notice level={ s.provider === 'auto' ? 'success' : 'info' }>
								{ s.provider === 'auto'
									? __( 'Imagina Search está activo: el buscador del panel y de la barra inferior muestra sus resultados instantáneos y su página de resultados. Su diseño se ajusta en Imagina Search.' )
									: __( 'Imagina Search está activo, pero este perfil usa el buscador propio.' ) }
								{ typeof env.imagina_search === 'string' && <span className="imm:ml-1 imm:text-zinc-500">(v{ env.imagina_search })</span> }
							</Notice>
						) : (
							<Notice level="info">{ __( 'Imagina Search no está activo: se usa el buscador propio, que también muestra resultados mientras se escribe (busca por nombre y referencia). Al activar Imagina Search, el menú lo usa solo: no hace falta volver a publicar.' ) }</Notice>
						) }
					</div>
				</Section>
				<SearchDesign profile={ profile } />
				<Section title={ __( 'Campo de búsqueda' ) }>
					<Row label={ __( 'Texto de ejemplo' ) }>
						<Input value={ s.placeholder } onChange={ ( e ) => setProfile( [ 'search', 'placeholder' ], e.target.value ) } className="imm:w-64" />
					</Row>
					<Row label={ __( 'Buscar en' ) } hint={ __( 'Automático: productos si hay WooCommerce; si no, todo el sitio.' ) }>
						<Segmented
							value={ s.post_type }
							onChange={ ( v ) => setProfile( [ 'search', 'post_type' ], v ) }
							options={ [
								{ value: 'auto', label: __( 'Automático' ) },
								{ value: 'product', label: __( 'Productos' ) },
								{ value: 'post', label: __( 'Entradas' ) },
								{ value: 'any', label: __( 'Todo' ) },
							] }
						/>
					</Row>
					<ToggleRow label={ __( 'Resultados mientras escribe' ) } hint={ __( 'Al instante, las categorías y páginas del menú que coinciden; después, los productos con foto y precio (o las páginas y entradas, si no hay tienda). Con Imagina Search, los muestra Imagina Search.' ) } checked={ s.live } onChange={ ( v ) => setProfile( [ 'search', 'live' ], v ) } />
					<ToggleRow label={ __( 'Búsquedas recientes' ) } hint={ __( 'Se guardan en el navegador del visitante (sin cookies ni servidor). Con Imagina Search, las muestra Imagina Search.' ) } checked={ s.recent } onChange={ ( v ) => setProfile( [ 'search', 'recent' ], v ) } />
				</Section>
				{ env?.woo && s.post_type !== 'post' && (
					<Section title={ __( 'En tiendas' ) }>
						<ToggleRow
							label={ __( 'Buscar por código (SKU)' ) }
							hint={ __( 'También en la página de resultados: WooCommerce no busca por código. Encuentra el producto aunque el código sea de una de sus variaciones. Con Imagina Search, lo resuelve Imagina Search.' ) }
							checked={ s.sku }
							onChange={ ( v ) => setProfile( [ 'search', 'sku' ], v ) }
						/>
						<ToggleRow label={ __( 'Categorías con foto antes de escribir' ) } hint={ __( 'Las principales de tu tienda, en círculos. Las fotos se descargan solo al abrir el buscador.' ) } checked={ s.cats } onChange={ ( v ) => setProfile( [ 'search', 'cats' ], v ) } />
					</Section>
				) }
				<Section title={ __( 'Búsquedas populares' ) } description={ __( 'Atajos que se muestran antes de escribir. Inspiran y llevan a tus productos estrella.' ) }>
					<div className="imm:flex imm:flex-col imm:gap-3 imm:px-5 imm:py-4">
						<div className="imm:flex imm:gap-2">
							<Input value={ term } maxLength={ 40 } onChange={ ( e ) => setTerm( e.target.value ) } onKeyDown={ ( e ) => e.key === 'Enter' && addTerm() } placeholder={ __( 'Ej.: audífonos inalámbricos' ) } className="imm:w-72" />
							<Button variant="outline" onClick={ addTerm } disabled={ ! term.trim() || s.popular.length >= 10 }>
								<Plus aria-hidden />
								{ __( 'Añadir' ) }
							</Button>
						</div>
						<div className="imm:flex imm:flex-wrap imm:gap-2">
							{ s.popular.map( ( p ) => (
								<span key={ p } className="imm:inline-flex imm:items-center imm:gap-1 imm:rounded-full imm:border imm:border-zinc-200 imm:bg-zinc-50 imm:py-0.5 imm:pr-1 imm:pl-3 imm:text-[13px] imm:leading-6">
									{ p }
									<button type="button" aria-label={ `${ __( 'Quitar' ) } «${ p }»` } onClick={ () => setProfile( [ 'search', 'popular' ], s.popular.filter( ( x ) => x !== p ) ) } className="imm:flex imm:size-6 imm:items-center imm:justify-center imm:rounded-full imm:text-zinc-500 imm:hover:bg-zinc-200 imm:hover:text-zinc-700">
										<X className="imm:size-3.5" aria-hidden />
									</button>
								</span>
							) ) }
							{ ! s.popular.length && <span className="imm:text-[13px] imm:text-zinc-500">{ __( 'Sin búsquedas populares.' ) }</span> }
						</div>
					</div>
				</Section>
			</div>
		</>
	);
}

type SearchLook = Pick<Profile[ 'search' ], 'header' | 'field' | 'list' | 'layout'>;

/** Plantillas del buscador: cabecera, campo, sugerencias y forma en escritorio. */
const SEARCH_TEMPLATES: { id: string; name: string; hint: string; d: SearchLook }[] = [
	{ id: 'classic', name: __( 'Clásico' ), hint: __( 'Cabecera clara, campo en píldora y etiquetas.' ), d: { header: 'plain', field: 'pill', list: 'chips', layout: 'full' } },
	{ id: 'app', name: __( 'App de compras' ), hint: __( 'Cabecera de color con el campo claro.' ), d: { header: 'color', field: 'rounded', list: 'chips', layout: 'full' } },
	{ id: 'list', name: __( 'Lista' ), hint: __( 'Sugerencias una por fila, fáciles de tocar.' ), d: { header: 'plain', field: 'pill', list: 'list', layout: 'full' } },
	{ id: 'minimal', name: __( 'Minimal' ), hint: __( 'Campo subrayado y lista.' ), d: { header: 'plain', field: 'underline', list: 'list', layout: 'full' } },
	{ id: 'color-list', name: __( 'Color con lista' ), hint: __( 'Cabecera de color y sugerencias en lista.' ), d: { header: 'color', field: 'pill', list: 'list', layout: 'full' } },
	{ id: 'card', name: __( 'Tarjeta en escritorio' ), hint: __( 'En computadores, una tarjeta centrada sobre la página.' ), d: { header: 'plain', field: 'rounded', list: 'chips', layout: 'sheet' } },
];

/** Diseño del buscador: galería y ajustes sueltos. */
function SearchDesign( { profile }: { profile: Profile } ) {
	const s = profile.search;
	const env = useStore( ( st ) => st.env );
	const set = ( key: keyof SearchLook, value: unknown ) => setProfile( [ 'search', key ], value );
	const apply = ( d: SearchLook ) => {
		for ( const [ key, value ] of Object.entries( d ) ) {
			setProfile( [ 'search', key ], value );
		}
	};
	const wss = !! env?.imagina_search && s.provider === 'auto';
	return (
		<Section title={ __( 'Diseño' ) } description={ __( 'Cómo se ve la pantalla del buscador. Se ve con tus colores.' ) }>
			<Gallery
				items={ SEARCH_TEMPLATES }
				isOn={ ( tpl ) => s.header === tpl.d.header && s.field === tpl.d.field && s.list === tpl.d.list && s.layout === tpl.d.layout }
				onPick={ ( tpl ) => apply( tpl.d ) }
				art={ ( tpl ) => <SearchMock profile={ profile } look={ tpl.d } /> }
			/>
			<Row label={ __( 'Cabecera' ) }>
				<Segmented value={ s.header } onChange={ ( v ) => set( 'header', v ) } options={ [ { value: 'plain', label: __( 'Clara' ) }, { value: 'color', label: __( 'De color' ) } ] } />
			</Row>
			<Row label={ __( 'Campo' ) } hint={ wss ? __( 'Con Imagina Search, el campo y los resultados usan el diseño de Imagina Search.' ) : undefined }>
				<Segmented value={ s.field } onChange={ ( v ) => set( 'field', v ) } options={ [ { value: 'pill', label: __( 'Píldora' ) }, { value: 'rounded', label: __( 'Redondeado' ) }, { value: 'underline', label: __( 'Subrayado' ) } ] } />
			</Row>
			<Row label={ __( 'Recientes y populares' ) }>
				<Segmented value={ s.list } onChange={ ( v ) => set( 'list', v ) } options={ [ { value: 'chips', label: __( 'Etiquetas' ) }, { value: 'list', label: __( 'Lista' ) } ] } />
			</Row>
			<Row label={ __( 'En escritorio' ) } hint={ __( 'En el celular siempre ocupa toda la pantalla.' ) }>
				<Segmented value={ s.layout } onChange={ ( v ) => set( 'layout', v ) } options={ [ { value: 'full', label: __( 'Pantalla completa' ) }, { value: 'sheet', label: __( 'Tarjeta centrada' ) } ] } />
			</Row>
		</Section>
	);
}

/** Miniatura de la pantalla del buscador con un diseño y los colores actuales. */
function SearchMock( { profile, look }: { profile: Profile; look: SearchLook } ) {
	const tk = profile.design.tokens;
	const c = ( k: string, f: string ) => String( tk[ k ] ?? f );
	const bg = c( 'bg', '#ffffff' );
	const fg = c( 'fg', '#18181b' );
	const color = look.header === 'color';
	const headFg = color ? c( 'head_fg', '#ffffff' ) : fg;
	const muted = `color-mix(in srgb, ${ fg } 30%, ${ bg })`;
	const terms = [ 0, 1, 2, 3 ];
	const screen = (
		<span className="imm:flex imm:h-full imm:flex-col imm:overflow-hidden" style={ { background: bg, color: fg } }>
			<span className="imm:flex imm:items-center imm:gap-1 imm:px-1.5 imm:py-1.5" style={ { background: color ? c( 'head_bg', '#0f172a' ) : bg, color: headFg, borderBottom: color ? undefined : `1px solid ${ c( 'border', '#e5e7eb' ) }` } }>
				<IconView name="arrow-left" className="imm:size-2.5 imm:shrink-0" />
				<span
					className="imm:flex imm:h-4 imm:flex-1 imm:items-center imm:px-1.5 imm:text-[7px]"
					style={ {
						borderRadius: look.field === 'pill' ? 999 : look.field === 'rounded' ? 4 : 0,
						background: look.field === 'underline' ? 'transparent' : color ? bg : c( 'hover_bg', '#f4f5f7' ),
						borderBottom: look.field === 'underline' ? `1.5px solid color-mix(in srgb, ${ headFg } 35%, transparent)` : undefined,
						color: look.field === 'underline' ? headFg : muted,
					} }
				>
					{ __( 'Buscar…' ) }
				</span>
				<span className="imm:flex imm:size-4 imm:shrink-0 imm:items-center imm:justify-center imm:rounded-full" style={ { background: c( 'accent', '#f97316' ), color: c( 'accent_fg', '#18181b' ) } }>
					<IconView name="search" className="imm:size-2" />
				</span>
			</span>
			<span className="imm:flex imm:flex-col imm:gap-1 imm:p-1.5">
				<span className="imm:h-[3px] imm:w-8 imm:rounded-full" style={ { background: muted } } />
				{ look.list === 'chips' ? (
					<span className="imm:flex imm:flex-wrap imm:gap-1">
						{ terms.map( ( i ) => (
							<span key={ i } className="imm:h-2.5 imm:rounded-full imm:border" style={ { width: 18 + ( i % 3 ) * 6, borderColor: c( 'border', '#e5e7eb' ) } } />
						) ) }
					</span>
				) : (
					terms.map( ( i ) => (
						<span key={ i } className="imm:flex imm:items-center imm:gap-1 imm:py-[3px]" style={ { borderBottom: `1px solid ${ c( 'border', '#e5e7eb' ) }` } }>
							<span className="imm:size-1.5 imm:rounded-full" style={ { background: muted } } />
							<span className="imm:h-[3px] imm:rounded-full" style={ { width: `${ 50 - i * 8 }%`, background: muted } } />
						</span>
					) )
				) }
			</span>
		</span>
	);
	if ( look.layout === 'sheet' ) {
		return (
			<MockPage>
				<span className="imm:absolute imm:inset-0" style={ { background: 'rgba(0,0,0,.35)' } } />
				<span className="imm:absolute imm:top-2 imm:right-6 imm:left-6 imm:h-[72px] imm:overflow-hidden imm:rounded-md imm:shadow-lg">{ screen }</span>
			</MockPage>
		);
	}
	return <span className="imm:block imm:h-24 imm:overflow-hidden imm:rounded-lg imm:border imm:border-zinc-200" aria-hidden>{ screen }</span>;
}
