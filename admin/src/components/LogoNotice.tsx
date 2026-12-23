import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/feedback';
import { contrast, isHex } from '@/lib/color';
import { __ } from '@/lib/i18n';
import { useRouter } from '@/lib/router';
import { useStore } from '@/lib/store';
import type { Profile } from '@/lib/types';
import { cn } from '@/lib/utils';

/** Colores del logo (los puntos que no son transparentes). Vacío: no se pudo leer (otro dominio, error). */
const samples = new Map<string, string[]>();

function read( url: string ): Promise<string[]> {
	return new Promise( ( done ) => {
		const img = new Image();
		img.onerror = () => done( [] );
		img.onload = () => {
			try {
				const w = 48;
				const h = Math.max( 1, Math.min( 48, Math.round( ( w * ( img.naturalHeight || 1 ) ) / ( img.naturalWidth || 1 ) ) ) );
				const canvas = document.createElement( 'canvas' );
				canvas.width = w;
				canvas.height = h;
				const ctx = canvas.getContext( '2d' );
				if ( ! ctx ) {
					return done( [] );
				}
				ctx.drawImage( img, 0, 0, w, h );
				const data = ctx.getImageData( 0, 0, w, h ).data;
				// Con fondo propio (JPG o PNG sin transparencia) el logo trae su contraste.
				if ( ( data[ 3 ] ?? 0 ) > 200 ) {
					return done( [] );
				}
				const out: string[] = [];
				for ( let i = 0; i < data.length; i += 4 ) {
					if ( ( data[ i + 3 ] ?? 0 ) > 160 ) {
						out.push( '#' + [ 0, 1, 2 ].map( ( k ) => ( data[ i + k ] ?? 0 ).toString( 16 ).padStart( 2, '0' ) ).join( '' ) );
					}
				}
				done( out );
			} catch {
				done( [] ); // Imagen de otro dominio (CDN): el navegador no deja leerla.
			}
		};
		img.src = url;
	} );
}

/** ¿Buena parte del logo se confunde con el fondo? 3:1 es el mínimo de WCAG para gráficos. */
const lost = ( colors: string[], bg: string ) => isHex( bg ) && colors.length > 0 && colors.filter( ( c ) => contrast( c, bg.slice( 0, 7 ) ) < 3 ).length / colors.length > 0.4;

function useLost( url: string, backgrounds: string[] ): string {
	const [ colors, setColors ] = useState<string[]>( () => samples.get( url ) ?? [] );
	useEffect( () => {
		let on = true;
		const known = samples.get( url );
		if ( known || ! url ) {
			setColors( known ?? [] );
			return;
		}
		void read( url ).then( ( c ) => {
			samples.set( url, c );
			if ( on ) {
				setColors( c );
			}
		} );
		return () => {
			on = false;
		};
	}, [ url ] );
	return backgrounds.find( ( bg ) => lost( colors, bg ) ) ?? '';
}

/** Fondo real detrás del logo en la cabecera del panel, en cada modo de color que se usa. */
function panelBackgrounds( profile: Profile ): string[] {
	const { color_mode: mode, tokens, dark_tokens: dark, style } = profile.design;
	const of = ( t: Record<string, unknown> ) => ( style.header === 'card' || style.header === 'minimal' ? [ t.bg ] : style.header === 'gradient' ? [ t.head_bg, t.head_bg2 || t.accent ] : [ t.head_bg ] );
	const list = [ ...( mode !== 'dark' ? of( tokens ) : [] ), ...( mode !== 'light' ? of( { ...tokens, ...dark } ) : [] ) ];
	return list.map( String );
}

/** Mezcla de la barra de vidrio (72 % de su color) con una página blanca. */
const glass = ( hex: string ) => ( isHex( hex ) && hex.length === 7 ? '#' + [ 1, 3, 5 ].map( ( i ) => Math.round( parseInt( hex.slice( i, i + 2 ), 16 ) * 0.72 + 255 * 0.28 ).toString( 16 ).padStart( 2, '0' ) ).join( '' ) : hex );

/**
 * Aviso: el logo casi no se lee sobre la cabecera del panel o la barra superior. Pasa al elegir un
 * estilo con cabecera de color. `link`: botón que lleva a donde se cambia la imagen.
 */
export function LogoNotice( { profile, where, link = false, className }: { profile: Profile; where: 'panel' | 'bar'; link?: boolean; className?: string } ) {
	const site = useStore( ( s ) => s.env?.logo ?? '' );
	const go = useRouter( ( s ) => s.go );
	const bar = profile.app_bar;
	const head = String( profile.design.tokens.head_bg ?? '' );
	const colors = bar.custom_colors ? [ bar.colors.bg, bar.colors.bg2 ].filter( Boolean ) : [ head ];
	const shown = where === 'panel' ? profile.drawer.enabled && profile.drawer.show_logo && profile.design.style.header !== 'image' : bar.enabled && bar.logo;
	const url = ( where === 'panel' ? profile.drawer.logo_image.url : bar.logo_image.url ) || site;
	const bg = useLost( shown ? url : '', where === 'panel' ? panelBackgrounds( profile ) : bar.glass ? colors.map( glass ) : colors );
	if ( ! shown || ! bg ) {
		return null;
	}
	const dark = contrast( '#ffffff', bg.slice( 0, 7 ) ) > 3;
	return (
		<div className={ cn( 'imm:flex imm:flex-col imm:items-start imm:gap-2', className ) }>
			<Notice level="warning">
				{ where === 'panel' ? __( 'Tu logo casi no se lee sobre la cabecera del panel.' ) : __( 'Tu logo casi no se lee sobre la barra superior.' ) }{ ' ' }
				{ dark ? __( 'Usa una versión en blanco o cambia el color del fondo.' ) : __( 'Usa una versión oscura o cambia el color del fondo.' ) }
			</Notice>
			{ link && (
				<Button variant="outline" onClick={ () => go( 'panel-lateral', 'cabecera' ) }>
					{ __( 'Elegir otra imagen del logo' ) }
				</Button>
			) }
		</div>
	);
}
