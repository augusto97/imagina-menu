import { BarChart3, Layers, LayoutList, MousePointerClick, Tags, LayoutDashboard, LayoutGrid, LayoutPanelLeft, ListTree, Megaphone, Menu as MenuIcon, Monitor, Palette, PanelBottom, PanelLeft, PanelTop, Search, Settings2, ShoppingBag } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Preview } from './Preview';
import { TopBar } from './TopBar';
import { Toaster } from './ui/toaster';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';
import { useMedia } from '@/lib/media';
import { type Route, useRouter } from '@/lib/router';
import { cn } from '@/lib/utils';

const items: { route: Route; label: string; icon: typeof MenuIcon; group?: string; shop?: boolean }[] = [
	{ route: 'panel', label: __( 'Panel' ), icon: LayoutDashboard },
	{ route: 'menus', label: __( 'Menús' ), icon: MenuIcon, group: __( 'Contenido' ) },
	{ route: 'constructor', label: __( 'Constructor' ), icon: ListTree },
	{ route: 'perfiles', label: __( 'Perfiles' ), icon: Layers, group: __( 'Perfil' ) },
	{ route: 'panel-lateral', label: __( 'Panel lateral' ), icon: PanelLeft },
	{ route: 'barra-superior', label: __( 'Barra superior' ), icon: PanelTop },
	{ route: 'anuncio', label: __( 'Franja de anuncio' ), icon: Megaphone },
	{ route: 'barra', label: __( 'Barra inferior' ), icon: PanelBottom },
	{ route: 'buscador', label: __( 'Buscador' ), icon: Search },
	{ route: 'escritorio', label: __( 'Escritorio' ), icon: Monitor },
	{ route: 'diseno', label: __( 'Diseño' ), icon: Palette },
	{ route: 'accion', label: __( 'Barra de acción' ), icon: MousePointerClick, group: __( 'Páginas y contenido' ) },
	{ route: 'secciones', label: __( 'Secciones a un toque' ), icon: Tags },
	{ route: 'directorios', label: __( 'Directorios' ), icon: LayoutList },
	{ route: 'producto', label: __( 'Ficha de producto' ), icon: ShoppingBag, group: __( 'Tienda' ), shop: true },
	{ route: 'categorias', label: __( 'Listado de categorías' ), icon: LayoutGrid, shop: true },
	{ route: 'pagina-categorias', label: __( 'Página de categorías' ), icon: LayoutPanelLeft, shop: true },
	{ route: 'analitica', label: __( 'Analítica' ), icon: BarChart3, group: __( 'Sitio' ) },
	{ route: 'ajustes', label: __( 'Ajustes' ), icon: Settings2 },
];

const WITH_PREVIEW: Route[] = [ 'panel', 'constructor', 'panel-lateral', 'barra', 'barra-superior', 'anuncio', 'buscador', 'producto', 'categorias', 'pagina-categorias', 'accion', 'secciones', 'directorios', 'escritorio', 'diseno' ];

const PREVIEW_KEY = 'imm-preview';

/** Abierta por defecto si cabe al lado; después se recuerda lo que eligió cada quien. */
function usePreview() {
	const docked = useMedia( '(min-width: 1100px)' );
	const [ choice, setChoice ] = useState( () => {
		try {
			return window.localStorage.getItem( PREVIEW_KEY );
		} catch {
			return null; // Almacenamiento bloqueado: funciona, pero no se recuerda.
		}
	} );
	// En pantallas pequeñas tapa la edición: solo se abre cuando se pide en esta visita.
	const [ over, setOver ] = useState( false );
	const open = docked ? choice !== '0' : over;
	const toggle = () => {
		if ( ! docked ) {
			setOver( ! over );
			return;
		}
		const next = open ? '0' : '1';
		setChoice( next );
		try {
			window.localStorage.setItem( PREVIEW_KEY, next );
		} catch {
			// Ídem.
		}
	};
	return { docked, open, toggle };
}

export function Layout( { children }: { children: ReactNode } ) {
	const route = useRouter( ( s ) => s.route );
	const available = WITH_PREVIEW.includes( route );
	const preview = usePreview();
	const nav = useRef<HTMLElement>( null );
	const label = items.find( ( i ) => i.route === route )?.label ?? '';
	const visible = items.filter( ( i ) => ! i.shop || config.woo );

	useEffect( () => {
		document.title = `${ label } ‹ Imagina Menu`;
		// En celulares las secciones van en una fila que se desliza: que se vea la actual.
		const link = nav.current?.querySelector<HTMLElement>( '[aria-current]' );
		if ( nav.current && link && nav.current.scrollWidth > nav.current.clientWidth ) {
			nav.current.scrollLeft = link.offsetLeft - ( nav.current.clientWidth - link.offsetWidth ) / 2;
		}
	}, [ route, label ] );

	return (
		<div className="imm:flex imm:min-h-[calc(100vh-32px)] imm:flex-col imm:bg-zinc-50 imm:min-[783px]:flex-row">
			<aside className="imm:border-b imm:border-zinc-200 imm:bg-white imm:min-[783px]:sticky imm:min-[783px]:top-8 imm:min-[783px]:h-[calc(100vh-32px)] imm:min-[783px]:w-52 imm:min-[783px]:shrink-0 imm:min-[783px]:overflow-y-auto imm:min-[783px]:border-r imm:min-[783px]:border-b-0">
				<div className="imm:flex imm:items-center imm:gap-2.5 imm:px-4 imm:py-4">
					<span className="imm:flex imm:size-8 imm:items-center imm:justify-center imm:rounded-lg imm:bg-gradient-to-br imm:from-orange-500 imm:to-rose-500 imm:text-white imm:shadow-sm">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={ 2.2 } strokeLinecap="round" className="imm:size-4" aria-hidden>
							<rect x="6" y="2.5" width="12" height="19" rx="3" />
							<path d="M9.5 7.5h5M9.5 11h5M9.5 14.5h3" />
						</svg>
					</span>
					<div className="imm:leading-tight">
						<div className="imm:text-sm imm:font-semibold imm:tracking-tight">Imagina Menu</div>
						<div className="imm:text-[11px] imm:text-zinc-500">v{ config.version }</div>
					</div>
				</div>
				<nav ref={ nav } aria-label={ __( 'Secciones' ) } className="imm:relative imm:flex imm:gap-1 imm:overflow-x-auto imm:px-2 imm:pb-3 imm:min-[783px]:flex-col">
					{ visible.map( ( { route: target, label: name, icon: Icon, group } ) => (
						<div key={ target } className="imm:contents">
							{ group && <div className="imm:hidden imm:px-3 imm:pt-4 imm:pb-1 imm:text-[11px] imm:font-medium imm:tracking-wide imm:text-zinc-500 imm:uppercase imm:min-[783px]:block">{ group }</div> }
							{ /* Enlace real: la ruta cambia con el hash y Ctrl+clic la abre en otra pestaña. */ }
							<a
								href={ `#/${ target }` }
								aria-current={ route === target ? 'page' : undefined }
								className={ cn(
									'imm:flex imm:items-center imm:gap-2.5 imm:rounded-md imm:px-3 imm:py-2 imm:text-[13px] imm:font-medium imm:whitespace-nowrap imm:text-zinc-600 imm:transition-colors imm:hover:bg-zinc-100 imm:hover:text-zinc-900 imm:focus-visible:-outline-offset-2',
									route === target && 'imm:bg-zinc-900 imm:text-white imm:hover:bg-zinc-900 imm:hover:text-white imm:focus-visible:outline-white'
								) }
							>
								<Icon className="imm:size-4" aria-hidden />
								{ name }
							</a>
						</div>
					) ) }
				</nav>
			</aside>
			<div className="imm:flex imm:min-w-0 imm:flex-1 imm:flex-col">
				<TopBar preview={ available ? preview : undefined } />
				<div className="imm:flex imm:flex-1 imm:gap-5 imm:p-4 imm:sm:p-5 imm:xl:gap-6 imm:xl:p-6">
					{ /* div y no main: WordPress ya marca #wpbody-content como contenido principal. */ }
					<div data-imm-screen className="imm:@container imm:min-w-0 imm:flex-1">
						<div className="imm:mx-auto imm:max-w-4xl">{ children }</div>
					</div>
					{ available && preview.open && (
						<aside
							aria-label={ __( 'Vista previa' ) }
							className={
								preview.docked
									? 'imm:w-[290px] imm:shrink-0 imm:min-[1400px]:w-[340px] imm:2xl:w-[400px]'
									: 'imm:fixed imm:inset-y-0 imm:right-0 imm:z-[99998] imm:w-[min(380px,100vw)] imm:overflow-y-auto imm:border-l imm:border-zinc-200 imm:bg-zinc-50 imm:p-4 imm:pt-[62px] imm:shadow-2xl'
							}
						>
							<div className={ preview.docked ? 'imm:sticky imm:top-[92px] imm:h-[calc(100vh-120px)]' : 'imm:h-full' }>
								<Preview onClose={ preview.docked ? undefined : preview.toggle } />
							</div>
						</aside>
					) }
				</div>
			</div>
			<Toaster />
		</div>
	);
}
