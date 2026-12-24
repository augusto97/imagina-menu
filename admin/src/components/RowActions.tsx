import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Subir, bajar y quitar un elemento de una lista. */
export function RowActions<T>( { list, at, name, onChange }: { list: T[]; at: number; name: string; onChange: ( list: T[] ) => void } ) {
	const small = 'imm:size-7 imm:p-0';
	const move = ( step: number ) => {
		const next = [ ...list ];
		next.splice( at + step, 0, ...next.splice( at, 1 ) );
		onChange( next );
	};
	return (
		<div className="imm:flex imm:shrink-0 imm:items-center imm:gap-0.5">
			{ list.length > 1 && (
				<>
					<Button size="icon" variant="ghost" className={ small } disabled={ at === 0 } onClick={ () => move( -1 ) } aria-label={ `${ __( 'Subir' ) } ${ name }` }>
						<ArrowUp aria-hidden />
					</Button>
					<Button size="icon" variant="ghost" className={ small } disabled={ at === list.length - 1 } onClick={ () => move( 1 ) } aria-label={ `${ __( 'Bajar' ) } ${ name }` }>
						<ArrowDown aria-hidden />
					</Button>
				</>
			) }
			<Button size="icon" variant="ghost" className={ cn( small, 'imm:text-red-600 imm:hover:bg-red-50' ) } onClick={ () => onChange( list.filter( ( _, i ) => i !== at ) ) } aria-label={ `${ __( 'Quitar' ) } ${ name }` }>
				<Trash2 aria-hidden />
			</Button>
		</div>
	);
}
