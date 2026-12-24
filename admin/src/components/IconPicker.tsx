import { ImageOff, Loader2, Search, Trash2, Upload, X } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { IconView } from './IconView';
import { Button } from './ui/button';
import { Input } from './ui/input';
import { Popover, PopoverContent, PopoverTrigger } from './ui/popover';
import { Segmented } from './common';
import { api } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { emojiName, useIcons } from '@/lib/icons';
import { useLabel } from '@/lib/label';
import { useStore } from '@/lib/store';
import type { OwnIcon } from '@/lib/types';
import { cn } from '@/lib/utils';

// Atajos en español: el buscador también entiende estas palabras.
const SYNONYMS: Record<string, string> = {
	casa: 'house home',
	inicio: 'house home',
	carrito: 'cart shopping',
	compras: 'shopping bag cart',
	bolsa: 'bag',
	usuario: 'user',
	cuenta: 'user circle',
	buscar: 'search',
	menu: 'menu',
	categorias: 'grid layout',
	ofertas: 'flame percent tag',
	descuento: 'percent tag badge',
	regalo: 'gift',
	corazon: 'heart',
	favoritos: 'heart star',
	telefono: 'phone',
	celular: 'smartphone',
	correo: 'mail',
	envio: 'truck package',
	pedido: 'package',
	ayuda: 'help circle',
	ubicacion: 'map pin',
	tienda: 'store',
	ropa: 'shirt',
	zapatos: 'footprints',
	hogar: 'sofa lamp house',
	cocina: 'chef cooking utensils',
	deporte: 'dumbbell bike',
	belleza: 'sparkles',
	juguetes: 'toy puzzle',
	tecnologia: 'laptop cpu monitor',
	comida: 'utensils pizza',
	salud: 'heart pulse pill',
	calendario: 'calendar',
	estrella: 'star',
	noticias: 'newspaper',
	blog: 'newspaper pen',
};

// Los que más se usan en un menú, con las palabras para buscarlos.
const EMOJIS: [ string, string ][] = [
	[ '🔥', 'fuego ofertas hot' ], [ '⚡', 'rayo flash rapido' ], [ '🏷️', 'etiqueta oferta precio' ], [ '💥', 'explosion oferta' ], [ '🎁', 'regalo' ], [ '🛒', 'carrito compras' ], [ '🛍️', 'bolsas compras' ], [ '💸', 'dinero rebaja' ],
	[ '⭐', 'estrella favoritos' ], [ '✨', 'brillos nuevo' ], [ '🆕', 'nuevo' ], [ '❤️', 'corazon favoritos amor' ], [ '🎉', 'fiesta celebracion' ], [ '🎄', 'navidad arbol' ], [ '🎃', 'halloween' ], [ '💝', 'amor madre san valentin' ],
	[ '📱', 'celular telefono' ], [ '💻', 'computador portatil' ], [ '🖥️', 'pantalla escritorio' ], [ '🎧', 'audifonos musica' ], [ '📷', 'camara foto' ], [ '📺', 'televisor tv' ], [ '⌚', 'reloj' ], [ '🎮', 'videojuegos consola' ],
	[ '👕', 'camiseta ropa hombre' ], [ '👗', 'vestido ropa mujer' ], [ '👖', 'pantalon jean' ], [ '🧥', 'chaqueta abrigo' ], [ '👟', 'zapatos tenis' ], [ '👠', 'tacones zapatos mujer' ], [ '👜', 'bolso cartera' ], [ '🕶️', 'gafas lentes' ],
	[ '💄', 'maquillaje belleza' ], [ '💍', 'anillo joyas' ], [ '🧴', 'crema cuidado' ], [ '💊', 'medicina salud' ], [ '👶', 'bebe' ], [ '🧸', 'juguetes peluche' ], [ '🐶', 'perro mascotas' ], [ '🐱', 'gato mascotas' ],
	[ '🏠', 'casa hogar inicio' ], [ '🛋️', 'sofa muebles' ], [ '🛏️', 'cama dormitorio' ], [ '🍳', 'cocina' ], [ '🧹', 'aseo limpieza' ], [ '🔧', 'herramientas ferreteria' ], [ '💡', 'bombillo iluminacion idea' ], [ '🌱', 'planta jardin' ],
	[ '🍔', 'hamburguesa comida' ], [ '🍕', 'pizza comida' ], [ '🥗', 'ensalada saludable' ], [ '🍰', 'postre torta' ], [ '☕', 'cafe' ], [ '🍷', 'vino licores' ], [ '🍎', 'fruta mercado' ], [ '🥩', 'carne' ],
	[ '⚽', 'futbol deporte balon' ], [ '🏋️', 'gimnasio pesas' ], [ '🚲', 'bicicleta' ], [ '🚗', 'carro auto' ], [ '🏍️', 'moto' ], [ '✈️', 'avion viajes' ], [ '🏖️', 'playa vacaciones' ], [ '🏕️', 'camping' ],
	[ '📚', 'libros' ], [ '✏️', 'papeleria lapiz' ], [ '🎓', 'cursos educacion' ], [ '💼', 'trabajo empresas' ], [ '📅', 'calendario citas' ], [ '📍', 'ubicacion tienda' ], [ '📦', 'pedido paquete' ], [ '🚚', 'envio domicilio' ],
	[ '📞', 'telefono llamar' ], [ '💬', 'chat mensaje' ], [ '✉️', 'correo' ], [ '👤', 'cuenta usuario' ], [ '❓', 'ayuda preguntas' ], [ '🔒', 'seguro privado' ], [ '🌎', 'mundo idioma' ], [ '♻️', 'reciclar ecologico' ],
];

type Tab = 'icons' | 'emoji' | 'own';

const plain = ( text: string ) => text.trim().toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );

export function IconPicker( { value, onChange, allowEmpty = true, brands = true }: { value: string; onChange: ( value: string ) => void; allowEmpty?: boolean; brands?: boolean } ) {
	const [ open, setOpen ] = useState( false );
	const [ query, setQuery ] = useState( '' );
	const [ tab, setTab ] = useState<Tab>( value.startsWith( 'emoji-' ) ? 'emoji' : value.startsWith( 'own-' ) ? 'own' : 'icons' );
	const lib = useIcons();
	const pick = ( name: string ) => {
		onChange( name );
		setOpen( false );
	};
	// Un emoji escrito o pegado en el buscador se puede usar aunque no esté en la lista.
	const typed = emojiName( query );
	const emojis = useMemo( () => {
		const q = plain( query );
		return EMOJIS.filter( ( [ e, words ] ) => ! q || e === query.trim() || q.split( /\s+/ ).every( ( w ) => words.includes( w ) ) );
	}, [ query ] );

	const results = useMemo( () => {
		if ( ! lib ) {
			return [];
		}
		const q = plain( query );
		const terms = q ? ( q + ' ' + ( SYNONYMS[ q ] ?? '' ) ).split( /\s+/ ).filter( Boolean ) : [];
		const all = [ ...( brands ? Object.keys( lib.brands ).map( ( b ) => 'si-' + b ) : [] ), ...Object.keys( lib.lucide ) ];
		const match = terms.length
			? all.filter( ( name ) => {
					const hay = name + ' ' + ( lib.tags[ name ] ?? '' );
					return terms.some( ( t ) => hay.includes( t ) );
			  } )
			: all;
		return match.slice( 0, 240 );
	}, [ lib, query, brands ] );

	return (
		<Popover open={ open } onOpenChange={ setOpen }>
			<PopoverTrigger asChild>
				<button
					type="button"
					{ ...useLabel( {} ) }
					title={ value || undefined }
					className="imm:flex imm:h-9 imm:w-full imm:items-center imm:gap-2 imm:rounded-md imm:border imm:border-zinc-200 imm:bg-white imm:px-3 imm:text-left imm:text-sm imm:shadow-xs imm:hover:bg-zinc-50"
				>
					{ value ? <IconView name={ value } className="imm:size-4 imm:text-zinc-800" /> : <ImageOff className="imm:size-4 imm:text-zinc-300" aria-hidden /> }
					<span className={ cn( 'imm:flex-1 imm:truncate', ! value && 'imm:text-zinc-500' ) }>{ value ? __( 'Cambiar' ) : __( 'Elegir' ) }</span>
				</button>
			</PopoverTrigger>
			<PopoverContent className="imm:w-80">
				<div className="imm:mb-2">
					<Segmented
						size="sm"
						value={ tab }
						onChange={ setTab }
						options={ [
							{ value: 'icons', label: __( 'Iconos' ) },
							{ value: 'emoji', label: __( 'Emojis' ) },
							{ value: 'own', label: __( 'Propios' ) },
						] }
					/>
				</div>
				{ tab !== 'own' && (
					<div className="imm:relative">
						<Search className="imm:pointer-events-none imm:absolute imm:top-2.5 imm:left-2.5 imm:size-4 imm:text-zinc-500" aria-hidden />
						<Input
							key={ tab }
							autoFocus
							aria-label={ tab === 'icons' ? __( 'Buscar icono' ) : __( 'Buscar o pegar un emoji' ) }
							value={ query }
							onChange={ ( e ) => setQuery( e.target.value ) }
							placeholder={ tab === 'icons' ? __( 'Buscar icono (carrito, casa, heart…)' ) : __( 'Buscar o pegar un emoji' ) }
							className="imm:pl-8"
						/>
					</div>
				) }
				{ tab === 'own' && <OwnIcons value={ value } onPick={ pick } onRemoved={ () => onChange( '' ) } /> }
				{ tab === 'emoji' && (
					<div className="imm:mt-2 imm:grid imm:max-h-64 imm:grid-cols-8 imm:gap-0.5 imm:overflow-y-auto">
						{ ( typed && ! emojis.length ? [ [ query.trim(), __( 'el que escribiste' ) ] as [ string, string ] ] : emojis ).map( ( [ emoji, words ] ) => (
							<Cell key={ emoji } name={ emojiName( emoji ) } label={ words } value={ value } onPick={ pick } />
						) ) }
						{ ! typed && ! emojis.length && <p className="imm:col-span-8 imm:py-6 imm:text-center imm:text-xs imm:text-zinc-500">{ __( 'Sin resultados. Puedes pegar cualquier emoji.' ) }</p> }
					</div>
				) }
				{ tab === 'icons' && (
					<div className="imm:mt-2 imm:grid imm:max-h-64 imm:grid-cols-8 imm:gap-0.5 imm:overflow-y-auto">
						{ ! lib && <p className="imm:col-span-8 imm:py-6 imm:text-center imm:text-xs imm:text-zinc-500">{ __( 'Cargando iconos…' ) }</p> }
						{ results.map( ( name ) => (
							<Cell key={ name } name={ name } label={ name } value={ value } onPick={ pick } />
						) ) }
						{ lib && ! results.length && <p className="imm:col-span-8 imm:py-6 imm:text-center imm:text-xs imm:text-zinc-500">{ __( 'Sin resultados.' ) }</p> }
					</div>
				) }
				{ allowEmpty && value && (
					<Button
						variant="ghost"
						size="sm"
						className="imm:mt-2 imm:w-full"
						onClick={ () => {
							onChange( '' );
							setOpen( false );
						} }
					>
						<X aria-hidden />
						{ __( 'Quitar icono' ) }
					</Button>
				) }
			</PopoverContent>
		</Popover>
	);
}

function Cell( { name, label, value, onPick }: { name: string; label: string; value: string; onPick: ( name: string ) => void } ) {
	return (
		<button
			type="button"
			title={ label }
			aria-label={ label }
			aria-pressed={ value === name }
			onClick={ () => onPick( name ) }
			className={ cn( 'imm:flex imm:aspect-square imm:items-center imm:justify-center imm:rounded-md imm:text-zinc-700 imm:hover:bg-zinc-100', value === name && 'imm:bg-zinc-900 imm:text-white imm:hover:bg-zinc-800' ) }
		>
			<IconView name={ name } className="imm:size-[18px]" />
		</button>
	);
}

/** Iconos del sitio, subidos como SVG: el servidor los limpia y solo guarda sus formas. */
function OwnIcons( { value, onPick, onRemoved }: { value: string; onPick: ( name: string ) => void; onRemoved: () => void } ) {
	const icons = useStore( ( s ) => s.env?.own_icons ) ?? {};
	const file = useRef<HTMLInputElement>( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ ask, setAsk ] = useState( '' );
	const keep = ( own_icons: Record<string, OwnIcon> ) => useStore.setState( ( s ) => ( { env: s.env ? { ...s.env, own_icons } : s.env } ) );
	const run = async ( fn: () => Promise<void> ) => {
		setBusy( true );
		setError( '' );
		try {
			await fn();
		} catch ( e ) {
			setError( e instanceof Error ? e.message : String( e ) );
		} finally {
			setBusy( false );
		}
	};
	const upload = ( picked: File ) =>
		run( async () => {
			if ( picked.size > 60000 ) {
				throw new Error( __( 'Ese archivo pesa demasiado para ser un icono (máximo 60 KB).' ) );
			}
			const res = await api<{ icon: string; icons: Record<string, OwnIcon> }>( 'icons', 'POST', { name: picked.name, svg: await picked.text() } );
			keep( res.icons );
			onPick( res.icon );
		} );
	const inUse = ( slug: string ) => {
		const { menus, profiles } = useStore.getState();
		return JSON.stringify( [ menus, profiles ] ).split( `"own-${ slug }"` ).length - 1;
	};
	const remove = ( slug: string ) =>
		run( async () => {
			const res = await api<{ icons: Record<string, OwnIcon> }>( `icons/${ slug }`, 'DELETE' );
			keep( res.icons );
			setAsk( '' );
			if ( value === 'own-' + slug ) {
				onRemoved();
			}
		} );
	const list = Object.entries( icons );
	return (
		<div className="imm:flex imm:flex-col imm:gap-2">
			<input
				ref={ file }
				type="file"
				accept=".svg,image/svg+xml"
				className="imm:sr-only"
				tabIndex={ -1 }
				aria-hidden
				onChange={ ( e ) => {
					const picked = e.target.files?.[ 0 ];
					e.target.value = '';
					if ( picked ) {
						void upload( picked );
					}
				} }
			/>
			<Button size="sm" variant="outline" disabled={ busy } onClick={ () => file.current?.click() }>
				{ busy ? <Loader2 className="imm:animate-spin" aria-hidden /> : <Upload aria-hidden /> }
				{ __( 'Subir un SVG' ) }
			</Button>
			{ error && <p role="alert" className="imm:text-xs imm:text-red-700">{ error }</p> }
			{ list.length > 0 ? (
				<ul className="imm:grid imm:max-h-56 imm:grid-cols-6 imm:gap-1 imm:overflow-y-auto">
					{ list.map( ( [ slug, icon ] ) => (
						<li key={ slug } className="imm:flex imm:flex-col imm:items-center">
							<Cell name={ 'own-' + slug } label={ icon.name } value={ value } onPick={ onPick } />
							<button
								type="button"
								onClick={ () => ( inUse( slug ) ? setAsk( slug ) : void remove( slug ) ) }
								aria-label={ `${ __( 'Eliminar' ) } «${ icon.name }»` }
								title={ __( 'Eliminar' ) }
								className="imm:flex imm:size-6 imm:items-center imm:justify-center imm:rounded imm:text-zinc-500 imm:hover:bg-red-50 imm:hover:text-red-600"
							>
								<Trash2 className="imm:size-3" aria-hidden />
							</button>
						</li>
					) ) }
				</ul>
			) : (
				<p className="imm:text-xs imm:leading-snug imm:text-zinc-500">{ __( 'Sube el icono de tu marca o de tus categorías. Si es de un solo color toma el del menú; si tiene varios, los conserva.' ) }</p>
			) }
			{ ask && (
				<div className="imm:rounded-md imm:border imm:border-amber-200 imm:bg-amber-50 imm:p-2 imm:text-xs imm:text-amber-900">
					<p>
						«{ icons[ ask ]?.name }» { __( 'está en uso' ) } ({ inUse( ask ) }). { __( 'Al eliminarlo, esos ítems quedan sin icono.' ) }
					</p>
					<div className="imm:mt-1.5 imm:flex imm:gap-1.5">
						<Button size="sm" variant="outline" onClick={ () => setAsk( '' ) }>
							{ __( 'Cancelar' ) }
						</Button>
						<Button size="sm" disabled={ busy } onClick={ () => void remove( ask ) }>
							{ __( 'Eliminar' ) }
						</Button>
					</div>
				</div>
			) }
		</div>
	);
}
