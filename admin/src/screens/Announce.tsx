import { ArrowDown, ArrowUp, Plus, Search, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { ColorField } from '@/components/ColorField';
import { IconPicker } from '@/components/IconPicker';
import { IconView } from '@/components/IconView';
import { DateRange, Gallery, MockPage, PageHeader, Row, Section, Segmented, StartWith, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { __ } from '@/lib/i18n';
import { useRouter } from '@/lib/router';
import { newId, setProfile, useActiveProfile } from '@/lib/store';
import type { Announcement, Profile } from '@/lib/types';
import { ObjectSearch } from './builder/ObjectSearch';
import { ContrastRow } from './Design';

type Announce = Profile[ 'announce' ];

const MAX = 10;

const blank = ( value: Partial<Announcement> = {} ): Announcement => ( { id: newId( 'a_' ), text: '', url: '', icon: '', countdown: false, from: '', to: '', ...value } );

/** Colores de un clic; en un módulo apagado traen además un mensaje de ejemplo. */
function templates( profile: Profile ): { id: string; name: string; hint: string; bg: string; fg: string; message: Partial<Announcement> }[] {
	const t = profile.design.tokens;
	const col = ( key: string, fallback: string ) => String( t[ key ] ?? fallback );
	return [
		{ id: 'dark', name: __( 'Oscura' ), hint: __( 'Discreta, combina con todo.' ), bg: '#111827', fg: '#ffffff', message: { text: __( 'Envío gratis en compras desde $150.000' ), icon: 'truck' } },
		{ id: 'accent', name: __( 'Tu color' ), hint: __( 'El de acento de Diseño.' ), bg: col( 'accent', '#7c3aed' ), fg: col( 'accent_fg', '#ffffff' ), message: { text: __( 'Paga en cuotas sin interés' ), icon: 'credit-card' } },
		{ id: 'sale', name: __( 'Oferta' ), hint: __( 'Roja, para una campaña.' ), bg: '#b91c1c', fg: '#ffffff', message: { text: __( 'Hasta 40 % de descuento esta semana' ), icon: 'tag' } },
		{ id: 'soft', name: __( 'Suave' ), hint: __( 'Clara, para avisos.' ), bg: '#fef3c7', fg: '#78350f', message: { text: __( 'Entregas en 24 horas en tu ciudad' ), icon: 'clock' } },
	];
}

/** Franja de anuncio al inicio de cada página: envío gratis, una campaña, un aviso. */
export function AnnounceScreen() {
	const profile = useActiveProfile();
	const go = useRouter( ( s ) => s.go );
	if ( ! profile ) {
		return null;
	}
	const a = profile.announce;
	const set = ( key: keyof Announce, value: unknown ) => setProfile( [ 'announce', key ], value );
	const list = templates( profile );
	const canAbove = profile.app_bar.enabled && profile.app_bar.shape !== 'floating';

	return (
		<>
			<PageHeader
				title={ __( 'Franja de anuncio' ) }
				description={ __( 'Una línea al inicio de cada página: envío gratis, una campaña con cuenta regresiva o un aviso. Se ve en el primer pintado y no mueve la página.' ) }
			/>
			<div className="imm:flex imm:flex-col imm:gap-5">
				<Section title={ __( 'Franja de anuncio' ) }>
					<ToggleRow label={ __( 'Activar' ) } hint={ __( 'Sin un mensaje vigente no se muestra nada.' ) } checked={ a.enabled } onChange={ ( v ) => set( 'enabled', v ) } />
				</Section>
				{ ! a.enabled && (
					<StartWith>
						<Gallery
							items={ list }
							isOn={ () => false }
							onPick={ ( tpl ) => {
								set( 'bg', tpl.bg );
								set( 'fg', tpl.fg );
								if ( ! a.items.some( ( m ) => m.text.trim() ) ) {
									set( 'items', [ blank( tpl.message ) ] );
								}
								set( 'enabled', true );
							} }
							art={ ( tpl ) => <StripMock bg={ tpl.bg } fg={ tpl.fg } icon={ tpl.message.icon } /> }
						/>
					</StartWith>
				) }
				{ a.enabled && (
					<>
						<Messages list={ a.items } onChange={ ( next ) => set( 'items', next ) } />
						<Section title={ __( 'Colores' ) }>
							<Gallery
								items={ list }
								isOn={ ( tpl ) => a.bg === tpl.bg && a.fg === tpl.fg }
								onPick={ ( tpl ) => {
									set( 'bg', tpl.bg );
									set( 'fg', tpl.fg );
								} }
								art={ ( tpl ) => <StripMock bg={ tpl.bg } fg={ tpl.fg } icon={ tpl.message.icon } /> }
							/>
							<Row label={ __( 'Fondo' ) }>
								<ColorField label={ __( 'Fondo' ) } value={ a.bg } onChange={ ( v ) => set( 'bg', v ) } />
							</Row>
							<Row label={ __( 'Texto' ) }>
								<ColorField label={ __( 'Texto' ) } value={ a.fg } onChange={ ( v ) => set( 'fg', v ) } />
							</Row>
							<div className="imm:px-5 imm:py-3">
								<ContrastRow label={ __( 'Texto sobre el fondo' ) } fg={ a.fg } bg={ a.bg } onFix={ ( v ) => set( 'fg', v ) } />
							</div>
						</Section>
						<Section title={ __( 'Dónde y cómo' ) }>
							<Row
								label={ __( 'Posición' ) }
								hint={ a.place === 'above' && canAbove ? __( 'Encima de la barra superior: siempre a la vista.' ) : profile.app_bar.enabled ? __( 'Debajo de la barra superior: se va al bajar.' ) : __( 'Al inicio de la página: se va al bajar.' ) }
							>
								<Segmented
									value={ a.place }
									onChange={ ( v ) => set( 'place', v ) }
									options={ [
										{ value: 'below', label: __( 'Se va al bajar' ) },
										{ value: 'above', label: __( 'Siempre a la vista' ) },
									] }
								/>
							</Row>
							{ a.place === 'above' && ! canAbove && (
								<div className="imm:flex imm:flex-col imm:items-start imm:gap-2 imm:px-5 imm:pb-4">
									<Notice level="info">
										{ profile.app_bar.enabled ? __( 'Con la barra superior en forma de isla flotante la franja se va al bajar.' ) : __( 'Para que quede siempre a la vista necesita la barra superior; mientras tanto se va al bajar.' ) }
									</Notice>
									<Button size="sm" variant="outline" onClick={ () => go( 'barra-superior' ) }>
										{ __( 'Ir a Barra superior' ) }
									</Button>
								</div>
							) }
							<ToggleRow label={ __( 'Se puede cerrar' ) } hint={ __( 'Con una «×». A quien la cierra no se le vuelve a mostrar hasta que cambie el mensaje.' ) } checked={ a.close } onChange={ ( v ) => set( 'close', v ) } />
							<ToggleRow label={ __( 'También en escritorio' ) } hint={ __( 'Arriba de la cabecera del tema.' ) } checked={ a.desktop } onChange={ ( v ) => set( 'desktop', v ) } />
						</Section>
					</>
				) }
			</div>
		</>
	);
}

/** Mensajes en orden: se ve el primero que esté en sus fechas. */
function Messages( { list, onChange }: { list: Announcement[]; onChange: ( next: Announcement[] ) => void } ) {
	const patch = ( i: number, value: Partial<Announcement> ) => onChange( list.map( ( m, j ) => ( j === i ? { ...m, ...value } : m ) ) );
	const move = ( i: number, by: number ) => {
		const next = [ ...list ];
		const [ item ] = next.splice( i, 1 );
		next.splice( i + by, 0, item! );
		onChange( next );
	};
	return (
		<Section
			title={ __( 'Mensajes' ) }
			description={ __( 'Se ve uno: el primero que esté en sus fechas. Deja arriba las campañas con fecha y al final el mensaje de siempre.' ) }
		>
			<div className="imm:flex imm:flex-col imm:gap-3 imm:px-5 imm:py-4">
				{ list.map( ( m, i ) => (
					<Message
						key={ m.id || i }
						item={ m }
						n={ i + 1 }
						onChange={ ( v ) => patch( i, v ) }
						onRemove={ () => onChange( list.filter( ( _, j ) => j !== i ) ) }
						onUp={ i > 0 ? () => move( i, -1 ) : undefined }
						onDown={ i < list.length - 1 ? () => move( i, 1 ) : undefined }
					/>
				) ) }
				{ ! list.length && <p className="imm:text-[13px] imm:text-zinc-500">{ __( 'Todavía no hay mensajes: la franja no se muestra.' ) }</p> }
				<div>
					<Button variant="outline" size="sm" disabled={ list.length >= MAX } onClick={ () => onChange( [ ...list, blank() ] ) }>
						<Plus aria-hidden />
						{ __( 'Añadir mensaje' ) }
					</Button>
				</div>
			</div>
		</Section>
	);
}

function Message( { item, n, onChange, onRemove, onUp, onDown }: { item: Announcement; n: number; onChange: ( v: Partial<Announcement> ) => void; onRemove: () => void; onUp?: () => void; onDown?: () => void } ) {
	const [ searching, setSearching ] = useState( false );
	const name = `${ __( 'mensaje' ) } ${ n }`;
	const small = 'imm:size-8';
	const field = 'imm:flex imm:min-w-0 imm:flex-col imm:gap-1.5';
	const label = 'imm:text-xs imm:font-medium imm:text-zinc-700';
	return (
		<div role="group" aria-label={ __( 'Mensaje' ) + ' ' + n } className="imm:flex imm:flex-col imm:gap-3 imm:rounded-lg imm:border imm:border-zinc-200 imm:p-3">
			<div className="imm:flex imm:items-end imm:gap-2">
				<label className={ field + ' imm:flex-1' }>
					<span className={ label }>{ __( 'Texto' ) }</span>
					<Input value={ item.text } maxLength={ 120 } placeholder={ __( 'Envío gratis en compras desde $150.000' ) } onChange={ ( e ) => onChange( { text: e.target.value } ) } />
				</label>
				<div className="imm:flex imm:shrink-0 imm:items-center">
					<Button size="icon" variant="ghost" className={ small } disabled={ ! onUp } onClick={ onUp } aria-label={ __( 'Subir' ) + ' ' + name }>
						<ArrowUp aria-hidden />
					</Button>
					<Button size="icon" variant="ghost" className={ small } disabled={ ! onDown } onClick={ onDown } aria-label={ __( 'Bajar' ) + ' ' + name }>
						<ArrowDown aria-hidden />
					</Button>
					<Button size="icon" variant="ghost" className={ small + ' imm:text-red-600 imm:hover:bg-red-50' } onClick={ onRemove } aria-label={ __( 'Quitar' ) + ' ' + name }>
						<Trash2 aria-hidden />
					</Button>
				</div>
			</div>
			{ item.text.length > 60 && <p className="imm:text-xs imm:text-zinc-500">{ __( 'Es largo: en celulares ocupa dos líneas y lo que no quepa se corta. Mejor menos de 60 letras.' ) }</p> }
			<div className="imm:grid imm:gap-3 imm:sm:grid-cols-[1fr_auto]">
				<label className={ field }>
					<span className={ label }>{ __( 'Enlace (opcional)' ) }</span>
					<span className="imm:flex imm:gap-2">
						<Input value={ item.url } placeholder="/ofertas/" className="imm:font-mono imm:text-xs" onChange={ ( e ) => onChange( { url: e.target.value } ) } />
						<Button type="button" variant="outline" onClick={ () => setSearching( true ) }>
							<Search aria-hidden />
							{ __( 'Buscar' ) }
						</Button>
					</span>
				</label>
				<div className={ field }>
					<span className={ label }>{ __( 'Icono (opcional)' ) }</span>
					<IconPicker value={ item.icon } onChange={ ( icon ) => onChange( { icon } ) } />
				</div>
			</div>
			<ObjectSearch open={ searching } onOpenChange={ setSearching } onPick={ ( r ) => onChange( { url: r.url } ) } />
			<DateRange from={ item.from } to={ item.to } onChange={ onChange } />
			<label className="imm:flex imm:items-center imm:gap-2.5 imm:text-[13px] imm:text-zinc-700">
				<Switch checked={ item.countdown } onCheckedChange={ ( v ) => onChange( { countdown: v } ) } />
				{ __( 'Cuenta regresiva hasta la fecha final' ) }
			</label>
			{ item.countdown && ! item.to && <Notice level="warning">{ __( 'Pon la fecha «hasta»: sin ella no hay cuenta regresiva.' ) }</Notice> }
		</div>
	);
}

/** Miniatura: la franja sobre una página. */
function StripMock( { bg, fg, icon }: { bg: string; fg: string; icon?: string } ) {
	return (
		<MockPage>
			<span className="imm:absolute imm:inset-x-0 imm:top-0 imm:flex imm:h-5 imm:items-center imm:justify-center imm:gap-1" style={ { background: bg, color: fg } }>
				{ icon && <IconView name={ icon } className="imm:size-2.5" /> }
				<span className="imm:h-1 imm:w-16 imm:rounded-full imm:bg-current" />
				<X className="imm:absolute imm:right-1 imm:size-2" aria-hidden />
			</span>
		</MockPage>
	);
}
