import { __ } from './i18n';
import { useStore } from './store';
import type { Env, Profile } from './types';

/** Tipos de contenido del sitio que se pueden elegir (los productos tienen su propia pantalla). */
export function useContentTypes(): NonNullable<Env[ 'post_types' ]> {
	const types = useStore( ( s ) => s.env?.post_types );
	return ( types ?? [] ).filter( ( t ) => t.slug !== 'product' );
}

export const typeLabel = ( env: Env | null, slug: string ): string => env?.post_types?.find( ( t ) => t.slug === slug )?.label ?? slug;

/** Número que usa un botón de WhatsApp o de llamar que no tiene el suyo: el del panel. */
export const panelNumber = ( profile: Profile | null | undefined, action: string ): string =>
	( action === 'whatsapp' ? profile?.drawer.whatsapp.number : action === 'phone' ? profile?.drawer.call.number : '' ) ?? '';

/** Taxonomías de un tipo de contenido. */
export const taxonomiesOf = ( env: Env | null, slug: string ): NonNullable<Env[ 'taxonomies' ]> => ( env?.taxonomies ?? [] ).filter( ( t ) => t.for?.includes( slug ) );

/** Cómo se puede agrupar un tipo: por sus taxonomías o por lo que tiene dentro (contenido jerárquico). */
export function groupings( env: Env | null, slug: string ): { value: string; label: string }[] {
	const nested = env?.post_types?.find( ( t ) => t.slug === slug )?.hierarchical;
	return [
		...( slug === 'page' ? [] : taxonomiesOf( env, slug ).map( ( t ) => ( { value: t.slug, label: t.label } ) ) ),
		...( nested ? [ { value: '', label: slug === 'page' ? __( 'Páginas hijas' ) : __( 'Lo que tiene cada uno dentro' ) } ] : [] ),
	];
}
