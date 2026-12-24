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

/** Copia apagada de un perfil, con lo último que se ve en pantalla (lo pendiente se guarda antes). */
export async function duplicateProfile( profile: Profile ): Promise<void> {
	try {
		await useStore.getState().flush();
		const { profile: copy, rev } = await api<{ profile: Profile; rev: string }>( `profiles/${ profile.id }/duplicate`, 'POST' );
		useStore.getState().addProfile( copy, rev );
		toast( `${ __( 'Copia creada, apagada:' ) } «${ copy.title }»` );
	} catch ( e ) {
		toast( __( 'No se pudo duplicar el perfil:' ) + ' ' + errorText( e ), 'red' );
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
