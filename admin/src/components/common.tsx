import { Input } from './ui/input';
import { ChevronDown, Clipboard } from 'lucide-react';
import { useContext, useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { Switch } from './ui/switch';
import { __ } from '@/lib/i18n';
import { LabelContext, useLabel } from '@/lib/label';
import { useRouter } from '@/lib/router';
import { cn } from '@/lib/utils';

export function PageHeader( { title, description, actions }: { title: string; description?: ReactNode; actions?: ReactNode } ) {
	return (
		<div className="imm:mb-6 imm:flex imm:flex-wrap imm:items-end imm:justify-between imm:gap-4">
			<div className="imm:min-w-0">
				<h1 className="imm:text-xl imm:font-semibold imm:tracking-tight imm:text-zinc-900">{ title }</h1>
				{ description && <p className="imm:mt-1 imm:max-w-2xl imm:text-sm imm:text-zinc-500">{ description }</p> }
			</div>
			{ actions && <div className="imm:flex imm:flex-wrap imm:gap-2">{ actions }</div> }
		</div>
	);
}

/** Secciones que se abrieron o cerraron en esta visita: al volver a la pantalla siguen igual. */
const folds = new Map<string, boolean>();

/**
 * Sección de ajustes. Con `fold` se puede plegar: así las opciones menos usadas no alargan la
 * pantalla; plegada muestra un resumen de lo elegido. `id`: se abre y se muestra con #/ruta/id.
 */
export function Section( { title, description, children, className, fold, summary, id }: { title: string; description?: ReactNode; children: ReactNode; className?: string; fold?: 'open' | 'closed'; summary?: ReactNode; id?: string } ) {
	const key = useRouter( ( s ) => s.route ) + '/' + ( id ?? title );
	const asked = useRouter( ( s ) => !! id && s.param === id );
	const [ open, setOpen ] = useState( () => folds.get( key ) ?? fold !== 'closed' );
	const root = useRef<HTMLElement>( null );
	const body = useId();
	useEffect( () => {
		if ( asked ) {
			setOpen( true );
			root.current?.scrollIntoView( { block: 'start' } );
		}
	}, [ asked ] );
	const visible = ! fold || open;
	const note = visible ? description : summary ?? description;
	return (
		<section ref={ root } className={ cn( 'imm:scroll-mt-32 imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:shadow-xs', className ) }>
			<header className={ cn( 'imm:relative imm:px-5 imm:py-3.5', visible && 'imm:border-b imm:border-zinc-100', fold && 'imm:pr-12 imm:rounded-xl imm:hover:bg-zinc-50' ) }>
				<h2 className="imm:text-sm imm:font-semibold imm:text-zinc-900">
					{ fold ? (
						<button
							type="button"
							aria-expanded={ open }
							aria-controls={ body }
							onClick={ () => {
								folds.set( key, ! open );
								setOpen( ! open );
							} }
							// El área del botón (after) cubre toda la cabecera.
							className="imm:p-0 imm:text-left imm:after:absolute imm:after:inset-0 imm:after:rounded-xl imm:after:content-[''] imm:focus-visible:outline-none imm:focus-visible:after:outline-2 imm:focus-visible:after:outline-zinc-900"
						>
							{ title }
						</button>
					) : (
						title
					) }
				</h2>
				{ note && <p className="imm:mt-0.5 imm:text-[13px] imm:text-zinc-500">{ note }</p> }
				{ fold && <ChevronDown className={ cn( 'imm:absolute imm:top-4 imm:right-5 imm:size-4 imm:text-zinc-500 imm:transition-transform', open && 'imm:rotate-180' ) } aria-hidden /> }
			</header>
			<div id={ body } hidden={ ! visible } className="imm:divide-y imm:divide-zinc-100">
				{ visible && children }
			</div>
		</section>
	);
}

/** Opciones menos usadas dentro de una sección. */
export function More( { label, children }: { label: string; children: ReactNode } ) {
	const key = useRouter( ( s ) => s.route ) + '/+' + label;
	const [ open, setOpen ] = useState( () => folds.get( key ) ?? false );
	return (
		<>
			<button
				type="button"
				aria-expanded={ open }
				onClick={ () => {
					folds.set( key, ! open );
					setOpen( ! open );
				} }
				className="imm:flex imm:w-full imm:items-center imm:gap-1.5 imm:px-5 imm:py-3 imm:text-left imm:text-[13px] imm:font-medium imm:text-zinc-700 imm:hover:bg-zinc-50 imm:hover:text-zinc-900 imm:focus-visible:-outline-offset-2"
			>
				<ChevronDown className={ cn( 'imm:size-4 imm:text-zinc-500 imm:transition-transform', ! open && 'imm:-rotate-90' ) } aria-hidden />
				{ label }
			</button>
			{ open && children }
		</>
	);
}

/** Galería de plantillas con miniaturas: un toque aplica el diseño. */
export function Gallery<T extends { id: string; name: string; hint: string }>( { items, isOn, onPick, art, flush = false }: { items: T[]; isOn: ( item: T ) => boolean; onPick: ( item: T ) => void; art: ( item: T ) => ReactNode; flush?: boolean } ) {
	return (
		<div className={ cn( 'imm:grid imm:grid-cols-[repeat(auto-fill,minmax(150px,1fr))] imm:gap-3', ! flush && 'imm:px-5 imm:py-4' ) }>
			{ items.map( ( item ) => {
				const on = isOn( item );
				return (
					<button
						key={ item.id }
						type="button"
						aria-pressed={ on }
						onClick={ () => onPick( item ) }
						className={ cn( 'imm:flex imm:flex-col imm:gap-2 imm:rounded-xl imm:border imm:p-2 imm:text-left imm:transition', on ? 'imm:border-zinc-900 imm:ring-2 imm:ring-zinc-900/10' : 'imm:border-zinc-200 imm:hover:border-zinc-400' ) }
					>
						{ art( item ) }
						<span className="imm:px-1">
							<span className="imm:block imm:text-[13px] imm:font-medium imm:text-zinc-800">{ item.name }</span>
							<span className="imm:block imm:text-[11px] imm:leading-snug imm:text-zinc-500">{ item.hint }</span>
						</span>
					</button>
				);
			} ) }
		</div>
	);
}

/** Módulo apagado: enseña cómo quedaría y elegir un diseño lo enciende. */
export function StartWith( { children }: { children: ReactNode } ) {
	return (
		<Section title={ __( 'Empieza con un diseño' ) } description={ __( 'Al tocar uno, se activa y lo ves en la vista previa. Los visitantes no ven nada hasta que publiques.' ) }>
			{ children }
		</Section>
	);
}

/** Fila de un ajuste: etiqueta + ayuda a la izquierda, control a la derecha. */
export function Row( { label, hint, children, stacked = false, htmlFor }: { label: ReactNode; hint?: ReactNode; children: ReactNode; stacked?: boolean; htmlFor?: string } ) {
	const id = useId();
	const Label = htmlFor ? 'label' : 'span';
	return (
		// En pantallas angostas, un control que no cabe al lado pasa debajo: la etiqueta conserva al menos 9rem.
		<div className={ cn( 'imm:flex imm:px-5 imm:py-3.5', stacked ? 'imm:flex-col imm:gap-2' : 'imm:flex-wrap imm:items-center imm:justify-between imm:gap-x-4 imm:gap-y-2' ) }>
			<div className={ cn( 'imm:min-w-0', ! stacked && 'imm:flex-[1_1_9rem]' ) }>
				<Label htmlFor={ htmlFor } id={ id } className={ cn( 'imm:block imm:text-[13px] imm:font-medium imm:text-zinc-800', htmlFor && 'imm:cursor-pointer' ) }>
					{ label }
				</Label>
				{ hint && (
					<p id={ id + 'h' } className="imm:mt-0.5 imm:text-xs imm:leading-relaxed imm:text-zinc-500">
						{ hint }
					</p>
				) }
			</div>
			<div className={ cn( stacked ? 'imm:w-full' : 'imm:max-w-full imm:shrink-0' ) }>
				<LabelContext.Provider value={ { label: id, hint: hint ? id + 'h' : undefined } }>{ children }</LabelContext.Provider>
			</div>
		</div>
	);
}

export function ToggleRow( { label, hint, checked, onChange }: { label: ReactNode; hint?: ReactNode; checked: boolean; onChange: ( value: boolean ) => void } ) {
	const id = useId();
	return (
		<Row label={ label } hint={ hint } htmlFor={ id }>
			<Switch id={ id } checked={ checked } onCheckedChange={ onChange } />
		</Row>
	);
}

/** Control segmentado (pocas opciones visibles a la vez). Con teclado: Tab entra y las flechas eligen. */
export function Segmented<T extends string>( { value, options, onChange, size = 'md' }: { value: T; options: { value: T; label: ReactNode; title?: string }[]; onChange: ( value: T ) => void; size?: 'sm' | 'md' } ) {
	const root = useRef<HTMLDivElement>( null );
	const at = options.findIndex( ( o ) => o.value === value );
	const onKeyDown = ( event: KeyboardEvent ) => {
		const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[ event.key ];
		if ( ! step ) {
			return;
		}
		event.preventDefault();
		const next = ( Math.max( at, 0 ) + step + options.length ) % options.length;
		onChange( options[ next ]!.value );
		( root.current?.children[ next ] as HTMLElement | undefined )?.focus();
	};
	return (
		<div ref={ root } role="radiogroup" onKeyDown={ onKeyDown } { ...useLabel( {} ) } className="imm:inline-flex imm:self-start imm:flex-wrap imm:gap-0.5 imm:rounded-lg imm:bg-zinc-100 imm:p-0.5">
			{ options.map( ( option, i ) => (
				<button
					key={ option.value }
					tabIndex={ i === Math.max( at, 0 ) ? 0 : -1 }
					type="button"
					role="radio"
					aria-checked={ value === option.value }
					title={ option.title }
					onClick={ () => onChange( option.value ) }
					className={ cn(
						'imm:inline-flex imm:items-center imm:gap-1.5 imm:rounded-md imm:font-medium imm:text-zinc-600 imm:transition-colors imm:hover:text-zinc-900 imm:[&_svg]:size-3.5',
						size === 'sm' ? 'imm:px-2 imm:py-1 imm:text-xs' : 'imm:px-3 imm:py-1.5 imm:text-[13px]',
						value === option.value && 'imm:bg-white imm:text-zinc-900 imm:shadow-sm'
					) }
				>
					{ option.label }
				</button>
			) ) }
		</div>
	);
}

export function Range( { value, min, max, step = 1, unit = '', onChange, id }: { value: number; min: number; max: number; step?: number; unit?: string; onChange: ( value: number ) => void; id?: string } ) {
	return (
		<div className="imm:flex imm:w-56 imm:items-center imm:gap-3">
			<input
				id={ id }
				{ ...useLabel( {} ) }
				aria-valuetext={ `${ value }${ unit }` }
				type="range"
				min={ min }
				max={ max }
				step={ step }
				value={ value }
				onChange={ ( e ) => onChange( Number( e.target.value ) ) }
				className="imm:h-1.5 imm:flex-1 imm:cursor-pointer imm:accent-zinc-900"
			/>
			<span className="imm:min-w-14 imm:text-right imm:font-mono imm:text-xs imm:whitespace-nowrap imm:tabular-nums imm:text-zinc-600">
				{ value }
				{ unit }
			</span>
		</div>
	);
}

export function KeyValue( { label, children }: { label: string; children: ReactNode } ) {
	return (
		<div className="imm:flex imm:items-baseline imm:justify-between imm:gap-4 imm:border-b imm:border-zinc-100 imm:py-2 imm:last:border-b-0">
			<dt className="imm:text-[13px] imm:text-zinc-500">{ label }</dt>
			<dd className="imm:m-0 imm:text-right imm:text-[13px] imm:font-medium imm:text-zinc-900">{ children }</dd>
		</div>
	);
}

export function StatusDot( { tone }: { tone: 'green' | 'amber' | 'red' | 'zinc' } ) {
	const map = { green: 'imm:bg-emerald-500', amber: 'imm:bg-amber-500', red: 'imm:bg-red-500', zinc: 'imm:bg-zinc-300' };
	return <span aria-hidden className={ cn( 'imm:inline-block imm:size-2 imm:rounded-full', map[ tone ] ) } />;
}

export function Empty( { icon, title, children }: { icon?: ReactNode; title: string; children?: ReactNode } ) {
	return (
		<div className="imm:flex imm:flex-col imm:items-center imm:justify-center imm:gap-2 imm:rounded-xl imm:border imm:border-dashed imm:border-zinc-300 imm:bg-white imm:px-6 imm:py-12 imm:text-center">
			{ icon && <div className="imm:text-zinc-500 imm:[&_svg]:size-6">{ icon }</div> }
			<p className="imm:text-sm imm:font-medium imm:text-zinc-800">{ title }</p>
			{ children && <div className="imm:max-w-sm imm:text-[13px] imm:text-zinc-500">{ children }</div> }
		</div>
	);
}

export function CopyCode( { code }: { code: string } ) {
	return (
		<div className="imm:flex imm:items-center imm:justify-between imm:gap-2 imm:rounded-md imm:bg-zinc-900 imm:px-3 imm:py-2 imm:font-mono imm:text-xs imm:text-zinc-100">
			<code>{ code }</code>
			<button type="button" onClick={ () => void navigator.clipboard?.writeText( code ) } aria-label={ __( 'Copiar' ) } className="imm:text-zinc-400 imm:hover:text-white">
				<Clipboard className="imm:size-3.5" aria-hidden />
			</button>
		</div>
	);
}

/**
 * Desde / hasta de una campaña (hora del sitio). Cualquiera de los dos puede quedar vacío:
 * sin «desde» empieza ya; sin «hasta» no termina.
 */
export function DateRange( { from, to, onChange }: { from: string; to: string; onChange: ( w: { from: string; to: string } ) => void } ) {
	const row = useContext( LabelContext );
	const field = 'imm:min-w-0 imm:flex-1 imm:h-8 imm:rounded-md imm:border imm:border-zinc-200 imm:bg-white imm:px-2 imm:text-[13px] imm:focus:border-zinc-400 imm:focus:outline-none';
	return (
		<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-2 imm:text-[13px] imm:text-zinc-600">
			<label className="imm:flex imm:max-w-full imm:min-w-0 imm:items-center imm:gap-1.5">
				{ __( 'Desde' ) }
				<input aria-describedby={ row?.label } type="datetime-local" value={ from } onChange={ ( e ) => onChange( { from: e.target.value, to } ) } className={ field } />
			</label>
			<label className="imm:flex imm:max-w-full imm:min-w-0 imm:items-center imm:gap-1.5">
				{ __( 'hasta' ) }
				<input aria-describedby={ row?.label } type="datetime-local" value={ to } min={ from || undefined } onChange={ ( e ) => onChange( { from, to: e.target.value } ) } className={ field } />
			</label>
		</div>
	);
}

/**
 * Página de ejemplo neutra (tarjetas y líneas grises) para las miniaturas de las barras y del botón
 * flotante: deja ver el efecto vidrio sin colores que distraigan.
 */
export function MockPage( { children, className }: { children?: ReactNode; className?: string } ) {
	return (
		<span className={ cn( 'imm:relative imm:block imm:h-24 imm:overflow-hidden imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-white', className ) } aria-hidden>
			<span className="imm:absolute imm:inset-x-2 imm:top-2 imm:grid imm:grid-cols-2 imm:gap-1.5">
				{ [ 0, 1, 2, 3 ].map( ( i ) => (
					<span key={ i } className="imm:flex imm:flex-col imm:gap-1">
						<span className="imm:h-9 imm:rounded imm:bg-zinc-200" />
						<span className="imm:h-1 imm:w-3/4 imm:rounded-full imm:bg-zinc-300" />
						<span className="imm:h-1 imm:w-1/2 imm:rounded-full imm:bg-zinc-200" />
					</span>
				) ) }
			</span>
			{ children }
		</span>
	);
}

/** Campo de texto con su nombre encima. */
export function LabeledInput( { label, value, onChange, placeholder, className }: { label: string; value: string; onChange: ( v: string ) => void; placeholder?: string; className?: string } ) {
	return (
		<label className={ cn( 'imm:flex imm:flex-col imm:gap-1.5', className ) }>
			<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ label }</span>
			<Input value={ value } placeholder={ placeholder } onChange={ ( e ) => onChange( e.target.value ) } />
		</label>
	);
}
