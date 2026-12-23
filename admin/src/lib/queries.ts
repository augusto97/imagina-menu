import { useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';
import { api } from './api';
import { useStore } from './store';
import type { State } from './types';

/** Carga /state una vez y lo pasa al store. */
export function useBootstrap() {
	const hydrate = useStore( ( s ) => s.hydrate );
	const query = useQuery( { queryKey: [ 'state' ], queryFn: () => api<State>( 'state' ), refetchOnWindowFocus: false, staleTime: Infinity } );
	useEffect( () => {
		if ( query.data ) {
			hydrate( query.data );
		}
	}, [ query.data, hydrate ] );
	return query;
}

/**
 * Guarda los borradores ~800 ms después del último cambio. Si falla por la conexión o el servidor,
 * espera cada vez más (2, 4, 8… hasta 60 s); si el error no se arregla solo, espera al usuario.
 */
export function useAutosave() {
	const pending = useStore( ( s ) => s.pending );
	const saving = useStore( ( s ) => s.saving );
	const busy = useStore( ( s ) => s.busy );
	const halted = useStore( ( s ) => s.halted );
	const failures = useStore( ( s ) => s.failures );
	const conflicts = useStore( ( s ) => s.conflicts );
	const waiting = Object.keys( pending ).some( ( key ) => ! ( key in conflicts ) );
	useEffect( () => {
		if ( ! waiting || saving || busy || halted ) {
			return;
		}
		const timer = window.setTimeout( () => void useStore.getState().save(), failures ? Math.min( 60_000, 1000 * 2 ** failures ) : 800 );
		return () => window.clearTimeout( timer );
	}, [ pending, waiting, saving, busy, halted, failures ] );

	// Al recuperar la conexión no hace falta esperar el siguiente intento.
	useEffect( () => {
		const online = () => useStore.getState().failures && useStore.getState().retry();
		window.addEventListener( 'online', online );
		return () => window.removeEventListener( 'online', online );
	}, [] );

	// Evita perder cambios al cerrar la pestaña con algo sin guardar.
	useEffect( () => {
		const handler = ( event: BeforeUnloadEvent ) => {
			if ( Object.keys( useStore.getState().pending ).length || useStore.getState().saving ) {
				event.preventDefault();
			}
		};
		window.addEventListener( 'beforeunload', handler );
		return () => window.removeEventListener( 'beforeunload', handler );
	}, [] );
}
