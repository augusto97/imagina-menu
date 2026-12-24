import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { useStore } from '@/lib/store';
import type { SearchResult } from '@/lib/types';
import { ObjectSearch } from '@/screens/builder/ObjectSearch';

/** Nombre y ruta de una página recién elegida: el perfil solo guarda su id. */
function remember( r: SearchResult ): void {
	const path = r.url.replace( /^https?:\/\/[^/]+/, '' ) || '/';
	useStore.setState( ( s ) =>
		s.env
			? { env: { ...s.env, rule_labels: { ...s.env.rule_labels, [ 'post:' + r.id ]: r.label }, samples: { ...s.env.samples, [ 'post:' + r.id ]: { single: path } } } }
			: {}
	);
}

/** Lista de páginas elegidas por nombre. */
export function PagePicker( { value, onChange, max = 20, add }: { value: number[]; onChange: ( ids: number[] ) => void; max?: number; add?: string } ) {
	const labels = useStore( ( s ) => s.env?.rule_labels );
	const [ open, setOpen ] = useState( false );
	return (
		<div className="imm:flex imm:flex-wrap imm:items-center imm:gap-1.5">
			{ value.map( ( id ) => {
				const name = labels?.[ 'post:' + id ] ?? '#' + id;
				return (
					<span key={ id } className="imm:inline-flex imm:max-w-full imm:items-center imm:gap-1 imm:rounded-full imm:border imm:border-zinc-200 imm:bg-zinc-50 imm:py-1 imm:pr-1 imm:pl-3 imm:text-xs imm:font-medium imm:text-zinc-800">
						<span className="imm:truncate">{ name }</span>
						<button type="button" aria-label={ `${ __( 'Quitar' ) } ${ name }` } onClick={ () => onChange( value.filter( ( x ) => x !== id ) ) } className="imm:rounded-full imm:p-1 imm:text-zinc-500 imm:hover:bg-zinc-200 imm:hover:text-zinc-900">
							<X className="imm:size-3" aria-hidden />
						</button>
					</span>
				);
			} ) }
			{ value.length < max && (
				<Button type="button" size="sm" variant="outline" onClick={ () => setOpen( true ) }>
					<Plus aria-hidden />
					{ add ?? __( 'Elegir página' ) }
				</Button>
			) }
			<ObjectSearch
				open={ open }
				onOpenChange={ setOpen }
				kind="post"
				type="page"
				title={ __( 'Elegir página' ) }
				placeholder={ __( 'Buscar una página…' ) }
				onPick={ ( r ) => {
					remember( r );
					if ( ! value.includes( r.id ) ) {
						onChange( max === 1 ? [ r.id ] : [ ...value, r.id ] );
					}
				} }
			/>
		</div>
	);
}
