import { api, errorText } from './api';
import { __ } from './i18n';
import { useStore } from './store';
import { toast } from './toast';
import type { Profile } from './types';

/** Crear y eliminar perfiles se hace desde dos sitios (barra superior y Perfiles): mismo resultado y mismos avisos. */
export async function createProfile( title: string ): Promise<boolean> {
	try {
		const { profile, rev } = await api<{ profile: Profile; rev: string }>( 'profiles', 'POST', { title } );
		useStore.getState().addProfile( profile, rev );
		toast( `${ __( 'Perfil creado:' ) } «${ profile.title }»` );
		return true;
	} catch ( e ) {
		toast( __( 'No se pudo crear el perfil:' ) + ' ' + errorText( e ), 'red' );
		return false;
	}
}

export async function deleteProfile( profile: Profile ): Promise<void> {
	try {
		await api( `profiles/${ profile.id }`, 'DELETE' );
		useStore.getState().removeProfile( profile.id );
		toast( `«${ profile.title }» ${ __( 'eliminado. Publica para quitarlo del sitio.' ) }` );
	} catch ( e ) {
		toast( __( 'No se pudo eliminar el perfil:' ) + ' ' + errorText( e ), 'red' );
	}
}
