import { useEffect, useState } from 'react';

/** true mientras se cumpla la media query. */
export function useMedia( query: string ): boolean {
	const [ match, setMatch ] = useState( () => window.matchMedia( query ).matches );
	useEffect( () => {
		const media = window.matchMedia( query );
		const update = () => setMatch( media.matches );
		update();
		media.addEventListener( 'change', update );
		return () => media.removeEventListener( 'change', update );
	}, [ query ] );
	return match;
}
