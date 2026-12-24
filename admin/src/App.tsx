import { Loader2 } from 'lucide-react';
import { lazy, Suspense, useEffect, type ComponentType } from 'react';
import { ErrorBoundary } from './components/ErrorBoundary';
import { Layout } from './components/Layout';
import { Notice } from './components/ui/feedback';
import { __ } from './lib/i18n';
import { useAutosave, useBootstrap } from './lib/queries';
import { useRouter, type Route } from './lib/router';
import { useStore } from './lib/store';
import { Panel } from './screens/Panel';

type Load = () => Promise<{ default: ComponentType }>;

/** Cada pantalla se descarga al abrirla (la primera carga pesa un tercio menos). */
const LOADERS: Record<Exclude<Route, 'panel'>, Load> = {
	menus: () => import( './screens/Menus' ).then( ( m ) => ( { default: m.Menus } ) ),
	constructor: () => import( './screens/Builder' ).then( ( m ) => ( { default: m.Builder } ) ),
	perfiles: () => import( './screens/Profiles' ).then( ( m ) => ( { default: m.ProfilesScreen } ) ),
	'panel-lateral': () => import( './screens/Drawer' ).then( ( m ) => ( { default: m.DrawerScreen } ) ),
	barra: () => import( './screens/BottomBar' ).then( ( m ) => ( { default: m.BottomBarScreen } ) ),
	producto: () => import( './screens/Product' ).then( ( m ) => ( { default: m.ProductScreen } ) ),
	categorias: () => import( './screens/Listing' ).then( ( m ) => ( { default: m.ListingScreen } ) ),
	'pagina-categorias': () => import( './screens/Catalog' ).then( ( m ) => ( { default: m.CatalogScreen } ) ),
	accion: () => import( './screens/ActionBar' ).then( ( m ) => ( { default: m.ActionBarScreen } ) ),
	secciones: () => import( './screens/Sections' ).then( ( m ) => ( { default: m.SectionsScreen } ) ),
	directorios: () => import( './screens/Directories' ).then( ( m ) => ( { default: m.DirectoriesScreen } ) ),
	buscador: () => import( './screens/Search' ).then( ( m ) => ( { default: m.SearchScreen } ) ),
	'barra-superior': () => import( './screens/AppBar' ).then( ( m ) => ( { default: m.AppBarScreen } ) ),
	anuncio: () => import( './screens/Announce' ).then( ( m ) => ( { default: m.AnnounceScreen } ) ),
	escritorio: () => import( './screens/Desktop' ).then( ( m ) => ( { default: m.DesktopScreen } ) ),
	diseno: () => import( './screens/Design' ).then( ( m ) => ( { default: m.Design } ) ),
	analitica: () => import( './screens/Analytics' ).then( ( m ) => ( { default: m.AnalyticsScreen } ) ),
	ajustes: () => import( './screens/Settings' ).then( ( m ) => ( { default: m.SettingsScreen } ) ),
};

const SCREENS = Object.fromEntries( Object.entries( LOADERS ).map( ( [ route, load ] ) => [ route, lazy( load ) ] ) ) as unknown as Record<keyof typeof LOADERS, ComponentType>;

/** Con la pantalla ya lista, el resto se descarga en segundo plano: pasar de una a otra es inmediato. */
function usePreload( ready: boolean ) {
	useEffect( () => {
		if ( ! ready ) {
			return;
		}
		const timer = window.setTimeout( () => {
			void Object.values( LOADERS ).reduce<Promise<unknown>>( ( before, load ) => before.then( load ).catch( () => undefined ), Promise.resolve() );
		}, 1500 );
		return () => window.clearTimeout( timer );
	}, [ ready ] );
}

export function App() {
	const query = useBootstrap();
	useAutosave();
	const loaded = useStore( ( s ) => s.loaded );
	const route = useRouter( ( s ) => s.route );
	const Screen = route === 'panel' ? null : SCREENS[ route ];
	usePreload( loaded );

	if ( query.error && ! loaded ) {
		return (
			<div className="imm:p-8">
				<Notice level="error">{ query.error.message }</Notice>
			</div>
		);
	}
	if ( ! loaded ) {
		return (
			<div className="imm:flex imm:h-[60vh] imm:items-center imm:justify-center imm:gap-2 imm:text-sm imm:text-zinc-500">
				<Loader2 className="imm:size-4 imm:animate-spin" aria-hidden />
				{ __( 'Cargando…' ) }
			</div>
		);
	}

	return (
		<Layout>
			<ErrorBoundary key={ route }>
				<Suspense
					fallback={
						<div role="status" className="imm:flex imm:items-center imm:gap-2 imm:py-10 imm:text-sm imm:text-zinc-500">
							<Loader2 className="imm:size-4 imm:animate-spin" aria-hidden />
							{ __( 'Cargando…' ) }
						</div>
					}
				>
					{ Screen ? <Screen /> : <Panel /> }
				</Suspense>
			</ErrorBoundary>
		</Layout>
	);
}
