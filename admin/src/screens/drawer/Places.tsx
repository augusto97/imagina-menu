import { ArrowRight, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { RowActions } from '@/components/RowActions';
import { LabeledInput, Row, Section, Segmented, ToggleRow } from '@/components/common';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { newId, setProfile } from '@/lib/store';
import type { Place, Profile } from '@/lib/types';
import { cn } from '@/lib/utils';

const DAYS: [ number, string, string ][] = [
	[ 1, __( 'Lu' ), __( 'Lunes' ) ],
	[ 2, __( 'Ma' ), __( 'Martes' ) ],
	[ 3, __( 'Mi' ), __( 'Miércoles' ) ],
	[ 4, __( 'Ju' ), __( 'Jueves' ) ],
	[ 5, __( 'Vi' ), __( 'Viernes' ) ],
	[ 6, __( 'Sá' ), __( 'Sábado' ) ],
	[ 0, __( 'Do' ), __( 'Domingo' ) ],
];

const makePlace = ( from?: Place ): Place => ( { id: newId( 'place_' ), name: '', address: '', map: '', phone: '', whatsapp: '', hours: from?.hours ?? [ { days: [ 1, 2, 3, 4, 5 ], from: '08:00', to: '18:00' } ] } );

/** Sedes y horario en el panel: dirección, «Cómo llegar», llamar, WhatsApp y «Abierto ahora». */
export function PlacesSection( { profile }: { profile: Profile } ) {
	const p = profile.drawer.places;
	const set = ( key: keyof typeof p, value: unknown ) => setProfile( [ 'drawer', 'places', key ], value );
	const [ open, setOpen ] = useState( p.items.length === 1 ? p.items[ 0 ]!.id : '' );
	const add = () => {
		// La nueva copia el horario de la anterior: casi siempre es el mismo.
		const place = makePlace( p.items[ p.items.length - 1 ] );
		set( 'items', [ ...p.items, place ] );
		setOpen( place.id );
	};
	const patch = ( i: number, v: Partial<Place> ) => set( 'items', p.items.map( ( x, j ) => ( j === i ? { ...x, ...v } : x ) ) );
	const named = p.items.filter( ( x ) => x.name.trim() || x.address.trim() );
	return (
		<Section
			id="sedes"
			fold="closed"
			title={ __( 'Sedes y horario' ) }
			summary={ p.enabled && named.length ? named.map( ( x ) => x.name || x.address ).join( ', ' ) : __( 'Dirección, «Cómo llegar», llamar y si está abierto ahora.' ) }
			description={ __( 'Dirección, «Cómo llegar», llamar, WhatsApp y «Abierto ahora» dentro del panel. El mapa solo se abre al tocarlo: no carga nada de Google.' ) }
		>
			<ToggleRow
				label={ __( 'Mostrar las sedes' ) }
				checked={ p.enabled }
				onChange={ ( v ) => {
					set( 'enabled', v );
					if ( v && ! p.items.length ) {
						add();
					}
				} }
			/>
			{ p.enabled && (
				<>
					<Row label={ __( 'Título' ) }>
						<Input value={ p.title } maxLength={ 60 } onChange={ ( e ) => set( 'title', e.target.value ) } className="imm:w-56" />
					</Row>
					<Row label={ __( 'Posición' ) }>
						<Segmented value={ p.place } onChange={ ( v ) => set( 'place', v ) } options={ [ { value: 'bottom', label: __( 'Antes del pie' ) }, { value: 'top', label: __( 'Arriba' ) } ] } />
					</Row>
					{ p.items.map( ( place, i ) => (
						<div key={ place.id } className="imm:px-5 imm:py-3">
							<div className="imm:flex imm:items-center imm:gap-3">
								<button type="button" aria-expanded={ open === place.id } onClick={ () => setOpen( open === place.id ? '' : place.id ) } className="imm:min-w-0 imm:flex-1 imm:text-left">
									<span className="imm:block imm:truncate imm:text-[13px] imm:font-medium imm:text-zinc-800">{ place.name || place.address || __( 'Sede nueva' ) }</span>
									<span className={ cn( 'imm:block imm:truncate imm:text-xs', place.name || place.address ? 'imm:text-zinc-500' : 'imm:text-amber-700' ) }>{ place.name || place.address ? ( place.name ? place.address || __( 'Sin dirección' ) : '' ) : __( 'Escribe su nombre o su dirección: si no, no sale.' ) }</span>
								</button>
								<RowActions list={ p.items } at={ i } name={ place.name || __( 'sede' ) } onChange={ ( list ) => set( 'items', list ) } />
							</div>
							{ open === place.id && (
								<div className="imm:mt-3 imm:grid imm:gap-3 imm:rounded-lg imm:border imm:border-zinc-200 imm:bg-zinc-50/60 imm:p-3 imm:sm:grid-cols-2">
									<LabeledInput label={ __( 'Nombre' ) } value={ place.name } placeholder={ __( 'Sede Centro' ) } onChange={ ( name ) => patch( i, { name } ) } />
									<LabeledInput label={ __( 'Dirección' ) } value={ place.address } placeholder="Cra. 23 # 25-32, Manizales" onChange={ ( address ) => patch( i, { address } ) } />
									<LabeledInput label={ __( 'Teléfono' ) } value={ place.phone } placeholder="+576068800000" onChange={ ( phone ) => patch( i, { phone } ) } />
									<LabeledInput label="WhatsApp" value={ place.whatsapp } placeholder="573001234567" onChange={ ( whatsapp ) => patch( i, { whatsapp } ) } />
									<LabeledInput className="imm:sm:col-span-2" label={ __( 'Enlace del mapa (opcional)' ) } value={ place.map } placeholder={ __( 'Vacío: se busca la dirección' ) } onChange={ ( map ) => patch( i, { map } ) } />
									<HoursEditor value={ place.hours } onChange={ ( hours ) => patch( i, { hours } ) } />
								</div>
							) }
						</div>
					) ) }
					<div className="imm:px-5 imm:py-3">
						<Button size="sm" variant="outline" disabled={ p.items.length >= 12 } onClick={ add }>
							<Plus aria-hidden />
							{ __( 'Añadir sede' ) }
						</Button>
					</div>
				</>
			) }
		</Section>
	);
}

/** Horario en hasta cuatro tramos (mañana y tarde, o distinto el sábado). */
function HoursEditor( { value, onChange }: { value: Place[ 'hours' ]; onChange: ( v: Place[ 'hours' ] ) => void } ) {
	const patch = ( i: number, v: Partial<Place[ 'hours' ][ number ]> ) => onChange( value.map( ( h, j ) => ( j === i ? { ...h, ...v } : h ) ) );
	const time = 'imm:h-8 imm:rounded-md imm:border imm:border-zinc-200 imm:bg-white imm:px-2 imm:text-[13px]';
	return (
		<div role="group" aria-label={ __( 'Horario' ) } className="imm:flex imm:flex-col imm:gap-2 imm:sm:col-span-2">
			<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Horario (hora del sitio)' ) }</span>
			{ value.map( ( h, i ) => (
				<div key={ i } className="imm:flex imm:flex-wrap imm:items-center imm:gap-2">
					<div role="group" aria-label={ __( 'Días' ) } className="imm:flex imm:gap-1">
						{ DAYS.map( ( [ day, label, full ] ) => {
							const on = h.days.includes( day );
							return (
								<button
									key={ day }
									type="button"
									aria-pressed={ on }
									aria-label={ full }
									onClick={ () => patch( i, { days: on ? h.days.filter( ( x ) => x !== day ) : [ ...h.days, day ].sort() } ) }
									className={ cn( 'imm:h-8 imm:w-8 imm:rounded-md imm:border imm:text-xs imm:font-medium', on ? 'imm:border-zinc-900 imm:bg-zinc-900 imm:text-white' : 'imm:border-zinc-200 imm:bg-white imm:text-zinc-600 imm:hover:bg-zinc-50' ) }
								>
									{ label }
								</button>
							);
						} ) }
					</div>
					<span className="imm:flex imm:items-center imm:gap-1.5">
						<input type="time" value={ h.from } onChange={ ( e ) => patch( i, { from: e.target.value } ) } className={ time } aria-label={ __( 'Abre' ) } />
						<ArrowRight className="imm:size-3.5 imm:text-zinc-400" aria-hidden />
						<input type="time" value={ h.to } onChange={ ( e ) => patch( i, { to: e.target.value } ) } className={ time } aria-label={ __( 'Cierra' ) } />
						<Button size="icon" variant="ghost" className="imm:size-7 imm:p-0" aria-label={ __( 'Quitar este horario' ) } onClick={ () => onChange( value.filter( ( _, j ) => j !== i ) ) }>
							<Trash2 aria-hidden />
						</Button>
					</span>
				</div>
			) ) }
			<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-3">
				<Button size="sm" variant="outline" disabled={ value.length >= 4 } onClick={ () => onChange( [ ...value, { days: value.length ? [ 6 ] : [ 1, 2, 3, 4, 5 ], from: '09:00', to: '13:00' } ] ) }>
					<Plus aria-hidden />
					{ __( 'Otro horario' ) }
				</Button>
				<span className="imm:text-[11px] imm:text-zinc-500">{ __( 'Para mañana y tarde, o si el sábado es distinto. Si cierra después de medianoche, escribe la hora de cierre (02:00). 00:00 a 00:00: todo el día.' ) }</span>
			</div>
		</div>
	);
}
