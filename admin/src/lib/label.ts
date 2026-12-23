import { createContext, useContext } from 'react';

/**
 * Nombre accesible de los controles de una fila (Row) o de un campo (Field): el control toma la
 * etiqueta y la ayuda que ya se ven, sin repetirlas en cada pantalla. Un aria-label propio manda.
 */
export const LabelContext = createContext< { label: string; hint?: string } | null >( null );

interface Named {
	id?: string;
	'aria-label'?: string;
	'aria-labelledby'?: string;
	'aria-describedby'?: string;
}

export function useLabel( props: Named ): Pick<Named, 'aria-labelledby' | 'aria-describedby'> {
	const row = useContext( LabelContext );
	if ( ! row ) {
		return {};
	}
	return {
		...( props[ 'aria-label' ] || props[ 'aria-labelledby' ] ? {} : { 'aria-labelledby': row.label } ),
		...( row.hint && ! props[ 'aria-describedby' ] ? { 'aria-describedby': row.hint } : {} ),
	};
}
