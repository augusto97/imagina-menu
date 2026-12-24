import { useEffect, useMemo, useState } from 'react';
import { Select } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { useStore } from '@/lib/store';
import type { MenuItem, SourcePreviewItem } from '@/lib/types';

export interface PickedItem {
	id: string;
	label: string;
	depth: number;
}

/** Ids de las fuentes dinámicas del menú (categorías de la tienda, un menú de WordPress…). */
const sources = ( list: MenuItem[] ): MenuItem[] => list.flatMap( ( i ) => ( i.type === 'source' ? [ i ] : sources( i.children ) ) );

/**
 * Ítem del menú del perfil que tiene submenú. Las fuentes dinámicas se consultan al sitio: sus
 * categorías no están en el menú guardado.
 */
export function MenuItemSelect( { menuId, value, onChange, label }: { menuId: number; value: string; onChange: ( item: PickedItem | null, before: PickedItem | null ) => void; label: string } ) {
	const menu = useStore( ( s ) => s.menus.find( ( m ) => m.id === menuId ) );
	const [ found, setFound ] = useState<Record<string, SourcePreviewItem[]> | null>( null );
	const wanted = useMemo( () => sources( menu?.items ?? [] ), [ menu ] );
	const key = JSON.stringify( wanted.map( ( i ) => i.source ) );

	useEffect( () => {
		const abort = new AbortController();
		setFound( null );
		Promise.all( wanted.map( ( i ) => api<{ items: SourcePreviewItem[] }>( 'source-preview', 'POST', { source: i.source }, undefined, abort.signal ).then( ( r ) => [ i.id, r.items ] as const, () => [ i.id, [] ] as const ) ) ).then( ( all ) => {
			if ( ! abort.signal.aborted ) {
				setFound( Object.fromEntries( all ) );
			}
		} );
		return () => abort.abort();
		// La consulta depende de las fuentes, no del resto del menú.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ key ] );

	const options = useMemo( () => {
		const out: PickedItem[] = [];
		const fromSource = ( list: SourcePreviewItem[], depth: number ) => {
			for ( const i of list ) {
				if ( ! i.hidden && i.children.some( ( c ) => ! c.hidden ) ) {
					out.push( { id: i.id, label: i.label, depth } );
					fromSource( i.children, depth + 1 );
				}
			}
		};
		const walk = ( list: MenuItem[], depth: number ) => {
			for ( const i of list ) {
				if ( i.type === 'source' ) {
					fromSource( found?.[ i.id ] ?? [], depth );
				} else if ( i.type === 'heading' ) {
					walk( i.children, depth );
				} else if ( i.type === 'link' && i.children.length ) {
					out.push( { id: i.id, label: i.label || __( 'Sin nombre' ), depth } );
					walk( i.children, depth + 1 );
				}
			}
		};
		walk( menu?.items ?? [], 0 );
		return out;
	}, [ menu, found ] );

	const loading = wanted.length > 0 && ! found;
	const known = options.some( ( o ) => o.id === value );
	return (
		<>
			<Select value={ value } aria-label={ label } className="imm:w-52" onChange={ ( e ) => onChange( options.find( ( o ) => o.id === e.target.value ) ?? null, options.find( ( o ) => o.id === value ) ?? null ) }>
				<option value="">{ loading ? __( 'Cargando…' ) : __( 'Elige…' ) }</option>
				{ value && ! known && <option value={ value }>{ loading ? __( 'Cargando…' ) : __( 'Ya no está en el menú' ) }</option> }
				{ options.map( ( o ) => (
					<option key={ o.id } value={ o.id }>
						{ '\u00a0\u00a0\u00a0'.repeat( o.depth ) + o.label }
					</option>
				) ) }
			</Select>
			{ ! loading && ( ( value && ! known ) || ! options.length ) && (
				<p className="imm:mt-1 imm:max-w-52 imm:text-[12px] imm:text-amber-700">
					{ options.length ? __( 'Ese ítem ya no está en el menú (o no tiene submenú): el botón no se muestra o lleva a su página.' ) : __( 'El menú de este perfil no tiene ítems con submenú.' ) }
				</p>
			) }
		</>
	);
}
