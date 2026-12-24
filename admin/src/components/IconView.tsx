import { emojiOf, iconBody, useIcons } from '@/lib/icons';
import { useStore } from '@/lib/store';
import { cn } from '@/lib/utils';

/** Pinta un icono: de la librería (Lucide o marca «si-»), propio del sitio («own-») o un emoji («emoji-»). */
export function IconView( { name, className }: { name: string; className?: string } ) {
	const lib = useIcons();
	const own = useStore( ( s ) => ( name.startsWith( 'own-' ) ? s.env?.own_icons?.[ name.slice( 4 ) ] : undefined ) );
	const box = cn( 'imm:size-4 imm:shrink-0', className );
	const emoji = emojiOf( name );
	if ( emoji ) {
		// En un <svg>, como en el menú: el emoji toma el tamaño del icono y no el de la letra.
		return (
			<svg aria-hidden viewBox="0 0 24 24" className={ box }>
				<text x="12" y="19.5" fontSize="20" textAnchor="middle">
					{ emoji }
				</text>
			</svg>
		);
	}
	if ( own ) {
		return <svg aria-hidden viewBox={ own.vb } stroke="none" className={ box } dangerouslySetInnerHTML={ { __html: own.body } } />;
	}
	const icon = iconBody( lib, name );
	if ( ! icon ) {
		return <span aria-hidden className={ cn( 'imm:inline-block', box ) } />;
	}
	return icon.brand ? (
		<svg aria-hidden viewBox="0 0 24 24" fill="currentColor" className={ box } dangerouslySetInnerHTML={ { __html: icon.body } } />
	) : (
		<svg aria-hidden viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={ 2 } strokeLinecap="round" strokeLinejoin="round" className={ box } dangerouslySetInnerHTML={ { __html: icon.body } } />
	);
}
