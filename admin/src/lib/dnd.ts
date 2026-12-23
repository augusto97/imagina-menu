import type { Announcements, ScreenReaderInstructions, UniqueIdentifier } from '@dnd-kit/core';
import { __ } from './i18n';

/** Lo que oye quien arrastra con el teclado (dnd-kit lo trae en inglés y con los ids internos). */
export function dndAccessibility( name: ( id: UniqueIdentifier ) => string ): { announcements: Announcements; screenReaderInstructions: ScreenReaderInstructions } {
	return {
		screenReaderInstructions: { draggable: __( 'Pulsa Espacio para tomar el elemento, muévelo con las flechas, pulsa Espacio otra vez para soltarlo o Escape para cancelar.' ) },
		announcements: {
			onDragStart: ( { active } ) => `${ __( 'Tomaste' ) } ${ name( active.id ) }.`,
			onDragOver: ( { active, over } ) => ( over ? `${ name( active.id ) } ${ __( 'está sobre' ) } ${ name( over.id ) }.` : undefined ),
			onDragEnd: ( { active, over } ) => ( over ? `${ __( 'Soltaste' ) } ${ name( active.id ) }.` : `${ name( active.id ) } ${ __( 'volvió a su lugar.' ) }` ),
			onDragCancel: ( { active } ) => `${ __( 'Cancelado:' ) } ${ name( active.id ) } ${ __( 'volvió a su lugar.' ) }`,
		},
	};
}
