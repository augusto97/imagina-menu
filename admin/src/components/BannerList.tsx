import { Plus, Trash2 } from 'lucide-react';
import { DateRange, LabeledInput } from '@/components/common';
import { MediaField } from '@/components/MediaField';
import { Button } from '@/components/ui/button';
import { Select } from '@/components/ui/input';
import { __ } from '@/lib/i18n';

interface Banner {
	image: { id: number; url: string };
	url: string;
	alt: string;
	from: string;
	to: string;
	term?: number;
}

/** Lista de banners (imagen, enlace, texto alternativo y fechas). Con `places`, cada uno elige dónde sale. */
export function BannerList<T extends Banner>( { list, max, size, hint, places, onChange }: { list: T[]; max: number; size: 'medium' | 'medium_large'; hint: string; places?: { value: number; label: string }[]; onChange: ( list: T[] ) => void } ) {
	const patch = ( i: number, value: Partial<Banner> ) => onChange( list.map( ( b, j ) => ( j === i ? { ...b, ...value } : b ) ) );
	const empty: Banner = { image: { id: 0, url: '' }, url: '', alt: '', from: '', to: '', ...( places ? { term: 0 } : {} ) };
	return (
		<div className="imm:flex imm:flex-col imm:gap-3 imm:px-5 imm:py-4">
			{ list.map( ( b, i ) => (
				<div key={ i } className="imm:flex imm:flex-col imm:gap-3 imm:rounded-lg imm:border imm:border-zinc-200 imm:p-3">
					<div className="imm:flex imm:items-start imm:gap-3">
						<MediaField value={ b.image } wide size={ size } onChange={ ( v ) => patch( i, { image: v } ) } />
						<div className="imm:flex imm:flex-1 imm:flex-col imm:gap-2">
							{ places && (
								<label className="imm:flex imm:flex-col imm:gap-1.5">
									<span className="imm:text-xs imm:font-medium imm:text-zinc-700">{ __( 'Dónde' ) }</span>
									<Select value={ b.term ?? 0 } onChange={ ( e ) => patch( i, { term: Number( e.target.value ) } ) }>
										{ places.map( ( p ) => (
											<option key={ p.value } value={ p.value }>{ p.label }</option>
										) ) }
										{ ! places.some( ( p ) => p.value === ( b.term ?? 0 ) ) && <option value={ b.term }>{ __( 'Una categoría que ya no está' ) }</option> }
									</Select>
								</label>
							) }
							<LabeledInput label={ __( 'Enlace' ) } value={ b.url } placeholder="/ofertas/" onChange={ ( v ) => patch( i, { url: v } ) } />
							<LabeledInput label={ __( 'Texto alternativo' ) } value={ b.alt } placeholder={ __( 'Hasta 50 % en tecnología' ) } onChange={ ( v ) => patch( i, { alt: v } ) } />
						</div>
						<Button size="icon" variant="ghost" aria-label={ __( 'Quitar banner' ) } onClick={ () => onChange( list.filter( ( _, j ) => j !== i ) ) }>
							<Trash2 aria-hidden />
						</Button>
					</div>
					<DateRange from={ b.from } to={ b.to } onChange={ ( w ) => patch( i, w ) } />
				</div>
			) ) }
			<div className="imm:flex imm:items-center imm:gap-3">
				<Button variant="outline" size="sm" disabled={ list.length >= max } onClick={ () => onChange( [ ...list, empty as T ] ) }>
					<Plus aria-hidden />
					{ __( 'Añadir banner' ) }
				</Button>
				<span className="imm:text-xs imm:text-zinc-500">{ hint }</span>
			</div>
		</div>
	);
}
