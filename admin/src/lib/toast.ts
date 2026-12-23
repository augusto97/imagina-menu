import { create } from 'zustand';

export interface Toast {
	id: number;
	tone: 'green' | 'red' | 'amber';
	text: string;
	action?: { label: string; run: () => void };
}

let last = 0;

/** Avisos breves del admin (publicado, error al crear…). Los lee el lector de pantalla (Toaster). */
export const useToasts = create<{ list: Toast[] }>( () => ( { list: [] } ) );

export function dismiss( id: number ): void {
	useToasts.setState( ( s ) => ( { list: s.list.filter( ( t ) => t.id !== id ) } ) );
}

export function toast( text: string, tone: Toast[ 'tone' ] = 'green', action?: Toast[ 'action' ] ): void {
	const id = ++last;
	// El mismo aviso no se apila: se muestra de nuevo.
	useToasts.setState( ( s ) => ( { list: [ ...s.list.filter( ( t ) => t.text !== text ), { id, tone, text, action } ].slice( -3 ) } ) );
	// Los errores se quedan hasta cerrarlos: hay que alcanzar a leerlos.
	if ( tone !== 'red' ) {
		window.setTimeout( () => dismiss( id ), action ? 9000 : 6000 );
	}
}
