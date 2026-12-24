import { useEffect, useState } from 'react';
import { config } from './config';

export interface IconLibrary {
	lucide: Record<string, string>;
	brands: Record<string, string>;
	tags: Record<string, string>;
}

let promise: Promise<IconLibrary> | null = null;
let loaded: IconLibrary | null = null;

/** La librería (~80 KB gzip) se descarga una sola vez, cuando hace falta el primer icono. */
export function loadIcons(): Promise<IconLibrary> {
	if ( ! promise ) {
		promise = Promise.all( [
			fetch( config.iconsUrl ).then( ( r ) => r.json() as Promise<{ lucide: Record<string, string>; brands: Record<string, string> }> ),
			fetch( config.tagsUrl )
				.then( ( r ) => r.json() as Promise<Record<string, string>> )
				.catch( () => ( {} ) ),
		] ).then( ( [ icons, tags ] ) => {
			loaded = { lucide: icons.lucide ?? {}, brands: icons.brands ?? {}, tags };
			return loaded;
		} );
		promise.catch( () => {
			promise = null;
		} );
	}
	return promise;
}

export function useIcons(): IconLibrary | null {
	const [ lib, setLib ] = useState<IconLibrary | null>( loaded );
	useEffect( () => {
		if ( ! lib ) {
			loadIcons().then( setLib, () => undefined );
		}
	}, [ lib ] );
	return lib;
}

/** «emoji-1f525» → «🔥». */
export function emojiOf( name: string ): string {
	if ( ! name.startsWith( 'emoji-' ) ) {
		return '';
	}
	const codes = name.slice( 6 ).split( '-' ).map( ( c ) => parseInt( c, 16 ) );
	return codes.every( ( c ) => c > 0 && c <= 0x10ffff ) ? String.fromCodePoint( ...codes ) : '';
}

/** «🔥» → «emoji-1f525»; vacío si el texto no es un único emoji. */
export function emojiName( text: string ): string {
	const value = text.trim();
	if ( ! /\p{Extended_Pictographic}|\p{Regional_Indicator}|\u20e3/u.test( value ) || /[\p{L}\s]/u.test( value ) || [ ...value ].length > 10 ) {
		return '';
	}
	// Varios emojis seguidos no caben en un icono: se toma el primero.
	const first = 'Segmenter' in Intl ? [ ...new Intl.Segmenter().segment( value ) ][ 0 ]?.segment ?? value : value;
	return 'emoji-' + [ ...first ].map( ( c ) => c.codePointAt( 0 )!.toString( 16 ) ).join( '-' );
}

export function iconBody( lib: IconLibrary | null, name: string ): { body: string; brand: boolean } | null {
	if ( ! lib || ! name ) {
		return null;
	}
	if ( name.startsWith( 'si-' ) ) {
		const body = lib.brands[ name.slice( 3 ) ];
		return body ? { body, brand: true } : null;
	}
	const body = lib.lucide[ name ];
	return body ? { body, brand: false } : null;
}
