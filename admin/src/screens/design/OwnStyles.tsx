import { BookmarkPlus, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { ConfirmDialog } from '@/components/ui/dialog';
import { Notice } from '@/components/ui/feedback';
import { Input } from '@/components/ui/input';
import { api, errorText } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { useStore } from '@/lib/store';
import { fillStyle } from '@/lib/style';
import { toast } from '@/lib/toast';
import type { OwnStyle, Profile } from '@/lib/types';
import { PresetCard } from './PresetGallery';

/** Lo que forma un estilo, para saber si el perfil lo tiene puesto (el orden de las claves no importa). */
const print = ( style: Pick<OwnStyle, 'design' | 'structure'> ): string => {
	const sorted = ( v: unknown ): unknown => ( v && typeof v === 'object' ? Object.entries( v ).sort( ( [ a ], [ b ] ) => a.localeCompare( b ) ).map( ( [ k, x ] ) => [ k, sorted( x ) ] ) : String( v ?? '' ).toLowerCase() );
	return JSON.stringify( sorted( [ style.design, style.structure ] ) );
};
const ofProfile = ( p: Profile, like: OwnStyle ): Pick<OwnStyle, 'design' | 'structure'> => {
	const { custom_css: _css, ...design } = p.design;
	const only = <T extends object>( from: T, keys: object ) => Object.fromEntries( Object.keys( keys ).map( ( k ) => [ k, from[ k as keyof T ] ] ) );
	return { design, structure: { drawer: only( p.drawer, like.structure.drawer ?? {} ), bottom_bar: only( p.bottom_bar, like.structure.bottom_bar ?? {} ) } };
};

/** «Tus estilos»: el diseño actual guardado con un nombre, para usarlo en otro perfil u otro sitio. */
export function OwnStyles( { profile }: { profile: Profile } ) {
	const styles = useStore( ( s ) => s.env?.own_styles ) ?? {};
	const updateProfile = useStore( ( s ) => s.updateProfile );
	const [ name, setName ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ asking, setAsking ] = useState<{ id: string; what: 'delete' | 'update' } | null>( null );
	const keep = ( own_styles: Record<string, OwnStyle> ) => useStore.setState( ( s ) => ( { env: s.env ? { ...s.env, own_styles } : s.env } ) );
	const asked = asking ? styles[ asking.id ] : undefined;

	const call = async ( run: () => Promise<{ styles: Record<string, OwnStyle> }>, done: string ) => {
		setBusy( true );
		setError( '' );
		try {
			keep( ( await run() ).styles );
			setName( '' );
			toast( done, 'green' );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};
	const send = ( id = '', label = name.trim() ) =>
		call( () => api( 'styles', 'POST', { id, name: label, profile: { design: profile.design, drawer: profile.drawer, bottom_bar: profile.bottom_bar } } ), id ? __( 'Estilo actualizado.' ) : __( 'Estilo guardado.' ) );

	const apply = ( style: OwnStyle ) => {
		updateProfile( ( p ) => ( {
			...p,
			design: { ...p.design, ...style.design, style: fillStyle( style.design.style ) },
			drawer: { ...p.drawer, ...( style.structure.drawer ?? {} ) },
			bottom_bar: { ...p.bottom_bar, ...( style.structure.bottom_bar ?? {} ) },
		} ) );
		toast( `${ __( 'Estilo aplicado:' ) } ${ style.name }. ${ __( 'Con Ctrl+Z vuelve el anterior.' ) }`, 'green' );
	};

	return (
		<section aria-label={ __( 'Tus estilos' ) } className="imm:flex imm:flex-col imm:gap-3 imm:rounded-xl imm:border imm:border-zinc-200 imm:bg-white imm:p-4 imm:shadow-xs">
			<div className="imm:flex imm:flex-wrap imm:items-end imm:justify-between imm:gap-3">
				<div className="imm:min-w-0">
					<h3 className="imm:text-[13px] imm:font-semibold imm:text-zinc-900">{ __( 'Tus estilos' ) }</h3>
					<p className="imm:mt-0.5 imm:text-xs imm:text-zinc-500">{ __( 'Guarda el diseño actual con un nombre para usarlo en otro perfil. También viajan al exportar la configuración a otro sitio.' ) }</p>
				</div>
				<form
					className="imm:flex imm:items-center imm:gap-2"
					onSubmit={ ( e ) => {
						e.preventDefault();
						if ( name.trim() ) {
							void send();
						}
					} }
				>
					<Input value={ name } maxLength={ 40 } placeholder={ __( 'Nombre del estilo' ) } aria-label={ __( 'Nombre del estilo' ) } className="imm:w-44" onChange={ ( e ) => setName( e.target.value ) } />
					<Button type="submit" size="sm" variant="outline" disabled={ busy || ! name.trim() }>
						<BookmarkPlus aria-hidden />
						{ __( 'Guardar' ) }
					</Button>
				</form>
			</div>
			{ error && <Notice level="error">{ error }</Notice> }
			{ Object.keys( styles ).length > 0 && (
				<div className="imm:grid imm:gap-3" style={ { gridTemplateColumns: 'repeat(auto-fill, minmax(168px, 1fr))' } }>
					{ Object.entries( styles ).map( ( [ id, style ] ) => {
						const active = print( ofProfile( profile, style ) ) === print( style );
						return (
							<div key={ id } className="imm:flex imm:flex-col imm:gap-1">
								<PresetCard preset={ { label: style.name, hint: '', tokens: style.design.tokens, style: style.design.style, structure: style.structure } } active={ active } onChoose={ () => ! active && apply( style ) } />
								<div className="imm:flex imm:justify-end imm:gap-0.5">
									<Button size="sm" variant="ghost" disabled={ busy || active } onClick={ () => setAsking( { id, what: 'update' } ) } aria-label={ `${ __( 'Actualizar con el diseño actual' ) }: ${ style.name }` } title={ __( 'Actualizar con el diseño actual' ) }>
										<RefreshCw aria-hidden />
									</Button>
									<Button size="sm" variant="ghost" className="imm:text-red-600 imm:hover:bg-red-50" disabled={ busy } onClick={ () => setAsking( { id, what: 'delete' } ) } aria-label={ `${ __( 'Eliminar' ) }: ${ style.name }` } title={ __( 'Eliminar' ) }>
										<Trash2 aria-hidden />
									</Button>
								</div>
							</div>
						);
					} ) }
				</div>
			) }
			<ConfirmDialog
				open={ !! asked }
				onOpenChange={ ( open ) => ! open && setAsking( null ) }
				destructive={ asking?.what === 'delete' }
				title={ ( asking?.what === 'delete' ? __( '¿Eliminar «%s»?' ) : __( '¿Cambiar «%s» por el diseño actual?' ) ).replace( '%s', asked?.name ?? '' ) }
				description={ asking?.what === 'delete' ? __( 'Los perfiles que lo usan conservan su diseño: solo se quita de esta lista.' ) : __( 'El estilo guardado se reemplaza por el diseño de este perfil. Los perfiles donde ya lo aplicaste no cambian.' ) }
				confirmLabel={ asking?.what === 'delete' ? __( 'Eliminar' ) : __( 'Actualizar' ) }
				onConfirm={ () => {
					if ( asking && asked ) {
						void ( asking.what === 'delete' ? call( () => api( `styles/${ asking.id }`, 'DELETE' ), __( 'Estilo eliminado.' ) ) : send( asking.id, asked.name ) );
					}
					setAsking( null );
				} }
			/>
		</section>
	);
}
