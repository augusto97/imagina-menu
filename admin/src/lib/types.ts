// Espejo del modelo PHP (src/Model/Defaults.php, Normalizer.php). El servidor siempre normaliza:
// estos tipos solo ayudan a la edición.

export type Level = 'error' | 'warning' | 'info';

export interface Settings {
	breakpoint: number;
	mobile_only: boolean;
	load_js: 'eager' | 'interaction';
	cart_cookie: boolean;
	name_cookie: boolean;
	delete_on_uninstall: boolean;
	/** Niveles desde el 3.º dentro de <template> (catálogos enormes). auto = híbrido si hay > 150 ítems. */
	html_depth: 'auto' | 'full' | 'hybrid';
	/** Precarga el destino al tocar un enlace (se ignora con Imagina Turbo). */
	prefetch: boolean;
	analytics: AnalyticsSettings;
	exclude: ExcludeSettings;
}

/** Dónde no se carga nada del menú (se decide en el servidor por URL, o en el navegador para los iframes). */
export interface ExcludeSettings {
	ids: number[];
	/** Una ruta por línea: la ruta contiene el texto; * es comodín; «/» sola es la portada. */
	urls: string;
	blank: boolean;
	iframes: boolean;
}

export interface AnalyticsSettings {
	enabled: boolean;
	server: boolean;
	ga4: boolean;
	/** Guardar qué se busca y qué no aparece. */
	terms: boolean;
	sample: number;
	retention: number;
}

export type RuleType = 'front_page' | 'blog' | 'page' | 'post_type' | 'term' | 'woo' | 'url' | 'logged_in' | 'logged_out' | 'role' | 'language' | 'date' | 'search' | 'not_found' | 'archive';

/** Campaña: fechas en la hora del sitio, formato de <input type="datetime-local"> («2026-11-27T00:00»). */
export interface Window {
	from: string;
	to: string;
}

export interface RuleCondition {
	type: RuleType;
	not: boolean;
	value: string;
	ids: number[];
}

export interface ProfileRules {
	match: 'all' | 'any';
	conditions: RuleCondition[];
}

export type SubmenuMode = 'slide' | 'accordion' | 'two_pane' | 'tabs' | 'grid';

export type ItemType = 'link' | 'heading' | 'divider' | 'source';
export type BadgeStyle = 'new' | 'sale' | 'hot' | 'info';
export type SourceKind = 'wp_menu' | 'woo_categories' | 'taxonomy' | 'posts';

export interface ItemSource {
	kind: SourceKind;
	menu_id: number;
	taxonomy: string;
	/** Con «posts»: entradas, páginas o un tipo de contenido propio. */
	post_type: string;
	parent: number;
	depth: number;
	hide_empty: boolean;
	limit: number;
	orderby: 'menu_order' | 'name' | 'count' | 'date';
	with_images: boolean;
	/** Términos que no se muestran (con sus hijos). */
	exclude: number[];
}

export interface MenuItem {
	id: string;
	type: ItemType;
	label: string;
	url: string;
	object: { kind: '' | 'post' | 'term'; id: number; type: string };
	icon: string;
	image: { id: number; url: string };
	badge: { text: string; style: BadgeStyle };
	description: string;
	/** El ítem solo aparece entre estas fechas. */
	schedule: Window;
	highlight: boolean;
	view_all: boolean;
	target: '_self' | '_blank';
	rel: string;
	visibility: 'any' | 'logged_in' | 'logged_out';
	/** Con «logged_in»: solo estos roles (vacío: cualquiera con sesión). */
	roles: string[];
	css_class: string;
	source: ItemSource;
	children: MenuItem[];
}

export interface OwnIcon {
	name: string;
	vb: string;
	body: string;
}

export interface Menu {
	schema_version: number;
	id: number;
	title: string;
	items: MenuItem[];
}

export type BottomAction = 'link' | 'drawer' | 'search' | 'cart' | 'account' | 'wishlist' | 'whatsapp' | 'phone' | 'top' | 'categories' | 'submenu' | 'share';

export interface CatalogPage {
	id: number;
	url: string;
	path: string;
	title: string;
	edit_url: string;
	created: boolean;
}

export type ActionButtonType = 'link' | 'whatsapp' | 'phone' | 'email' | 'map' | 'share';

/** Botón de la barra de acción. En value y message: {titulo}, {url} y {campo:nombre}. */
export interface ActionButton {
	id: string;
	action: ActionButtonType;
	style: 'main' | 'alt' | 'icon';
	label: string;
	icon: string;
	value: string;
	message: string;
}

export interface ActionBar {
	id: string;
	/** Tipos de contenido donde sale. */
	types: string[];
	/** Páginas concretas, con todo lo que tienen dentro. */
	pages: number[];
	name: boolean;
	buttons: ActionButton[];
}

export interface ContentSection {
	id: string;
	type: string;
	/** Vacía: por páginas hijas. */
	taxonomy: string;
	pages: number[];
}

export interface Directory {
	id: string;
	title: string;
	type: string;
	taxonomy: string;
	posts: boolean;
	parent: number;
	orderby: 'menu_order' | 'name' | 'date';
	layout: 'cards' | 'rail' | 'chips' | 'circles' | 'list' | 'tiles';
	groups: boolean;
	images: boolean;
	excerpt: boolean;
	hide_empty: boolean;
	view_all: boolean;
	search: boolean;
}

export interface Place {
	id: string;
	name: string;
	address: string;
	map: string;
	phone: string;
	whatsapp: string;
	hours: { days: number[]; from: string; to: string }[];
}

export type SiteTypeId = 'services' | 'clinic' | 'restaurant' | 'projects' | 'blog' | 'onepage';

/** Lo que cambia en el perfil al elegir un tipo de sitio. */
export interface SiteType {
	id: SiteTypeId;
	preset: string;
	patch: Record<string, unknown>;
	/** Lo que se encontró en el sitio y usa (páginas y tipos de contenido). */
	uses: string[];
}

export type ProductIcon = 'whatsapp' | 'cart' | 'wishlist' | 'share' | 'home';

export type AppBarLayout = 'stacked' | 'inline';
export type AppBarShape = 'flat' | 'curved' | 'floating' | 'line';
export type AppBarField = 'pill' | 'rounded' | 'soft';

export type AppBarActionType = 'link' | 'search' | 'account' | 'cart' | 'wishlist' | 'whatsapp' | 'phone';

/** Botón de la derecha de la barra superior: un icono o un botón con texto («Cotizar»). */
export interface AppBarAction {
	id: string;
	action: AppBarActionType;
	style: 'icon' | 'button';
	/** Con «button» puede ir vacío (solo texto). */
	icon: string;
	/** Texto del botón; en los iconos, el nombre que lee el lector de pantalla (vacío = el de la acción). */
	label: string;
	/** Enlace, o número de WhatsApp o teléfono. */
	url: string;
}

export interface BottomItem {
	id: string;
	action: BottomAction;
	label: string;
	icon: string;
	url: string;
	/** Con «submenu»: id del ítem del menú que se abre. */
	target: string;
	badge: 'none' | 'cart' | 'wishlist' | 'custom';
	badge_text: string;
	prominent: boolean;
}

export type Tokens = Record<string, string | number>;

/** Estilo visual del panel (design.style). Los valores por defecto vienen del preset elegido. */
export interface DesignStyle {
	panel: 'flat' | 'rounded' | 'floating' | 'glass';
	header: 'solid' | 'gradient' | 'minimal' | 'card' | 'image';
	header_image: { id: number; url: string };
	items: 'list' | 'divided' | 'cards' | 'pills' | 'grouped';
	icons: 'plain' | 'soft' | 'tile' | 'color' | 'none';
	font: 'theme' | 'system' | 'rounded' | 'serif';
	weight: 'regular' | 'medium' | 'semibold';
	headings: 'caps' | 'bold' | 'accent';
	active: 'text' | 'bar' | 'pill';
	chevron: 'chevron' | 'arrow' | 'none';
	badge: 'solid' | 'soft' | 'outline';
	search: 'filled' | 'outline' | 'underline';
	overlay: 'dim' | 'blur';
	shadow: 'none' | 'soft' | 'strong';
	motion: 'smooth' | 'snappy' | 'spring';
	stagger: boolean;
}

/** Mensaje de la franja de anuncio. */
export interface Announcement extends Window {
	id: string;
	text: string;
	url: string;
	icon: string;
	countdown: boolean;
}

export interface Profile {
	schema_version: number;
	id: number;
	title: string;
	enabled: boolean;
	is_default: boolean;
	/** Sin condiciones = perfil general (se aplica en todo el sitio). */
	rules: ProfileRules;
	hide_theme_selector: string;
	trigger: {
		mode: 'floating' | 'theme_selector' | 'manual';
		selector: string;
		icon: 'menu' | 'align-left' | 'layout-grid' | 'grip';
		label: string;
		position: 'bottom-left' | 'bottom-right' | 'top-left' | 'top-right';
		offset: number;
		size: number;
		/** circle | rounded (cuadrado suave). */
		shape: 'circle' | 'rounded';
		/** solid (colores del botón en Diseño) | light (claro con borde) | glass (translúcido). */
		style: 'solid' | 'light' | 'glass';
		hide_on_scroll: boolean;
	};
	drawer: {
		enabled: boolean;
		menu_id: number;
		side: 'left' | 'right' | 'bottom';
		width: number;
		max_width: number;
		submenu_mode: SubmenuMode;
		/** Menú por idioma (código → id de menú). 0 o ausente = drawer.menu_id. */
		menu_by_lang: Record<string, number>;
		language_switcher: boolean;
		/** Selector de moneda en el pie (WOOCS o CURCY). */
		currency: boolean;
		close_position: 'outside' | 'inside' | 'none';
		show_logo: boolean;
		/** Otra imagen solo para el panel (vacía = el logo del sitio). */
		logo_image: { id: number; url: string };
		title: string;
		account: boolean;
		/** La página que no está en el menú marca su sección («Blog», «Proyectos»). */
		mark_section: boolean;
		places: { enabled: boolean; title: string; place: 'top' | 'bottom'; items: Place[] };
		/** Con la sesión abierta: «Mis pedidos» y «Salir». */
		account_links: boolean;
		search: boolean;
		back_label: string;
		view_all_label: string;
		/** «Ver todo …» al final (recomendado) o al inicio de cada submenú. */
		view_all_position: 'bottom' | 'top';
		show_level_title: boolean;
		open_active: boolean;
		remember_level: boolean;
		/** Acordeón: uno abierto a la vez. */
		single_open: boolean;
		swipe_close: boolean;
		whatsapp: {
			enabled: boolean;
			number: string;
			message: string;
			label: string;
			hours: { enabled: boolean; days: number[]; from: string; to: string; off_label: string };
		};
		banners: ( { image: { id: number; url: string }; url: string; alt: string } & Window )[];
		banners_position: 'top' | 'bottom';
		call: { enabled: boolean; number: string; label: string };
		/** Texto libre: HTML sencillo y shortcodes. */
		block: { enabled: boolean; place: 'bottom' | 'top'; content: string };
		cta: { enabled: boolean; label: string; url: string };
		footer_links: { label: string; url: string; icon: string }[];
		social: { network: string; url: string }[];
	};
	bottom_bar: {
		enabled: boolean;
		items: BottomItem[];
		style: 'labels' | 'icons' | 'active_label';
		indicator: 'pill' | 'line' | 'dot' | 'color';
		shape: 'bar' | 'floating' | 'rounded';
		hide_on_scroll: boolean;
		hide_on: string[];
		/** Barra inferior del tema que se oculta en celulares cuando esta se muestra (selector CSS). */
		hide_theme: string;
		blur: boolean;
		/** Contadores con colores propios (apagado: los de las insignias en Diseño). */
		badge_custom: boolean;
		badge_bg: string;
		badge_fg: string;
	};
	/** El carrito de las barras se abre en una hoja, sin salir de la página. */
	cart: { mini: boolean };
	search: {
		placeholder: string;
		post_type: 'auto' | 'any' | 'product' | 'post';
		popular: string[];
		recent: boolean;
		/** Resultados mientras se escribe (buscador propio). */
		live: boolean;
		/** La página de resultados también busca por código (SKU). */
		sku: boolean;
		/** Categorías principales con foto antes de escribir. */
		cats: boolean;
		/** auto: Imagina Search si está activo; native: el buscador propio. */
		provider: 'auto' | 'native';
		/** Diseño: cabecera, campo, sugerencias y forma en escritorio. */
		header: 'plain' | 'color';
		field: 'pill' | 'rounded' | 'underline';
		list: 'chips' | 'list';
		layout: 'full' | 'sheet';
	};
	/** Franja de anuncio al inicio de la página: el primer mensaje vigente. */
	announce: {
		enabled: boolean;
		place: 'below' | 'above';
		desktop: boolean;
		close: boolean;
		bg: string;
		fg: string;
		items: Announcement[];
	};
	/** Ficha de producto (WooCommerce, celulares): barra de compra y cabecera sobre las fotos. */
	product: {
		enabled: boolean;
		bar: 'scroll' | 'button' | 'always' | 'none';
		price: boolean;
		/** Talla, color y cantidad en una hoja desde abajo. */
		sheet: boolean;
		/** «Quedan 3» en la barra de compra. */
		low_stock: boolean;
		add_label: string;
		second: 'none' | 'buy_now' | 'whatsapp';
		buy_label: string;
		icons: ProductIcon[];
		whatsapp: string;
		message: string;
		shape: 'bar' | 'floating';
		custom_colors: boolean;
		colors: { add_bg: string; add_fg: string; buy_bg: string; buy_fg: string };
		header: 'normal' | 'transparent';
		title: boolean;
		share: boolean;
		hide_crumbs: boolean;
	};
	listing: {
		enabled: boolean;
		shop: boolean;
		placement: 'auto' | 'shortcode';
		subcats: boolean;
		style: 'circles' | 'cards' | 'chips' | 'chips_img' | 'rows' | 'tiles';
		size: 'sm' | 'md' | 'lg';
		all: boolean;
		siblings: boolean;
		hide_empty: boolean;
		count: boolean;
		desktop: boolean;
		bar: 'pills' | 'split' | 'floating' | 'icons' | 'none';
		sort: boolean;
		filter: 'site' | 'none';
		filter_selector: string;
		results: boolean;
		sticky: boolean;
		/** Accesos rápidos: En oferta, Disponibles. */
		quick: ( 'sale' | 'stock' )[];
		/** Filtros activos con ×. */
		chips: boolean;
		/** Botón para ver una o dos columnas. */
		columns: boolean;
		hide_theme: boolean;
	};
	catalog: {
		enabled: boolean;
		layout: 'rail' | 'chips' | 'circles' | 'list' | 'tiles';
		groups: boolean;
		images: boolean;
		hide_empty: boolean;
		view_all: boolean;
		/** Campo que abre el buscador, encima de las categorías. */
		search: boolean;
		/** term 0: arriba de todas; si no, dentro de esa categoría. */
		banners: ( { image: { id: number; url: string }; url: string; alt: string; term: number } & Window )[];
	};
	action_bar: {
		enabled: boolean;
		items: ActionBar[];
		bar: 'scroll' | 'always';
		shape: 'bar' | 'floating';
		custom_colors: boolean;
		colors: { main_bg: string; main_fg: string; alt_bg: string; alt_fg: string };
		/** Cabecera con volver y compartir (necesita la barra superior). */
		header: 'normal' | 'solid' | 'transparent';
		title: boolean;
		share: boolean;
	};
	sections: {
		enabled: boolean;
		items: ContentSection[];
		placement: 'auto' | 'shortcode';
		single: 'top' | 'bottom';
		style: 'circles' | 'cards' | 'chips' | 'chips_img' | 'rows' | 'tiles';
		size: 'sm' | 'md' | 'lg';
		all: boolean;
		siblings: boolean;
		hide_empty: boolean;
		count: boolean;
		desktop: boolean;
	};
	directory: { enabled: boolean; items: Directory[] };
	app_bar: {
		enabled: boolean;
		logo: boolean;
		/** Otra imagen solo para la barra (url vacía = el logo del sitio). */
		logo_image: { id: number; url: string };
		logo_height: number;
		logo_width: number;
		logo_align: 'left' | 'center';
		/** Diseño: buscador debajo o todo en una fila. */
		layout: AppBarLayout;
		shape: AppBarShape;
		field: AppBarField;
		/** Alto del campo: debajo 36/42/48 px; en una fila 32/38/44 px. */
		field_size: 'sm' | 'md' | 'lg';
		/** Fondo translúcido con desenfoque. */
		glass: boolean;
		/** Selector de la cabecera del tema que se oculta en celulares (requiere edit_css). */
		hide_header: string;
		/** Botones de la derecha (hasta 3). */
		actions: AppBarAction[];
		search: boolean;
		hide_on_scroll: 'none' | 'top' | 'all';
		/** Apagado: los colores de la cabecera del panel (Diseño). */
		custom_colors: boolean;
		colors: { bg: string; bg2: string; fg: string; search_bg: string; search_fg: string; badge_bg: string; badge_fg: string; cta_bg: string; cta_fg: string };
	};
	desktop: {
		enabled: boolean;
		floating: boolean;
		selector: string;
		width: number;
		layout: 'panel' | 'cascade';
		flyout: number;
		hover: boolean;
		bottom_bar: boolean;
		/** Barra horizontal bajo la cabecera: «☰ Todo» y las categorías del primer nivel. */
		bar: {
			enabled: boolean;
			button: boolean;
			label: string;
			dropdown: boolean;
			style: 'plain' | 'header' | 'accent';
			align: 'start' | 'center';
			width: number;
			place: 'auto' | 'shortcode';
			hide: string;
		};
		/** Diseño de la cascada. */
		columns: 'auto' | '2' | '3' | '4';
		headings: 'bold' | 'accent' | 'caps';
		groups: 'plain' | 'cards';
		active: 'tint' | 'bar' | 'solid';
		images: boolean;
		view_all: 'top' | 'bottom';
	};
	design: {
		preset: string;
		color_mode: 'light' | 'dark' | 'auto';
		tokens: Tokens;
		dark_tokens: Tokens;
		style: DesignStyle;
		custom_css: string;
	};
}

export interface Preset {
	label: string;
	hint: string;
	tokens: Tokens;
	structure: { drawer?: Partial<Profile[ 'drawer' ]>; bottom_bar?: Partial<Profile[ 'bottom_bar' ]> };
	/** Estilo completo del preset (puede faltar en servidores anteriores a la v0.3). */
	style?: Partial<DesignStyle>;
	/** Captura real del preset (retrato ~1:2, webp) o '' si no existe. */
	thumb?: string;
}

/** Diseño guardado: lo mismo que cambia un estilo prediseñado, sin el CSS propio. */
export interface OwnStyle {
	name: string;
	design: Omit<Profile[ 'design' ], 'custom_css'>;
	structure: Preset[ 'structure' ];
}

export interface CompileState {
	ok?: boolean;
	time?: number;
	hash?: string;
	/** Bytes; `*_gz`: comprimido, como viaja al celular (0 si el servidor no puede calcularlo). */
	sizes?: { critical: number; css: number; html: number; items: number; css_gz?: number; html_gz?: number };
	warnings?: string[];
	error?: string;
	purged?: string[];
	languages?: string[];
	/** Otra publicación estaba en curso: esta sale en cuanto termine. */
	queued?: boolean;
}

export interface Env {
	woo: boolean;
	/** Ruta de un producto para ver la ficha en la vista previa. */
	sample_product?: string;
	sample_category?: string;
	catalog_page?: CatalogPage | null;
	/** Id del directorio → su página publicada. */
	directory_pages?: Record<string, CatalogPage>;
	/** Rutas para la vista previa por tipo de contenido (y «post:ID» para las páginas elegidas aquí). */
	samples?: Record<string, { single: string; parent?: string; archive?: string }>;
	wp_menus: { id: number; name: string; count: number; /** Plugin de menú que lo muestra hoy. */ plugin?: string }[];
	theme: { name: string; template: string; selectors: string[]; /** Se sabe dónde termina su cabecera (para la barra horizontal). */ hbar?: boolean; header?: string[]; /** Barra inferior propia del tema («» si no tiene una conocida). */ bar?: string; /** El tema está en la lista de los conocidos: sus selectores son seguros. */ header_known?: boolean };
	optimizers: { name: string; advice: string }[];
	imagina_turbo: boolean;
	/** Plugin de favoritos activo: YITH o TI Wishlist. */
	wishlist?: 'yith' | 'ti' | '';
	/** Versión de Imagina Search (Woo Smart Search) si está activo; '' si no. */
	imagina_search: string | boolean;
	writable: boolean;
	has_logo: boolean;
	/** Dirección del logo del sitio (para comprobar que se lea sobre la cabecera). */
	logo?: string;
	license: { protected: boolean; licensed: boolean | null; client_active: boolean; license_page: string; masked_key: string };
	multilingual?: 'wpml' | 'polylang' | 'translatepress' | '';
	multicurrency?: 'fox' | 'curcy' | 'filter' | '';
	languages?: { code: string; name: string; default: boolean }[];
	post_types?: { slug: string; label: string; hierarchical?: boolean }[];
	/** types: a qué contenido pertenece (Entradas, Productos…). */
	taxonomies?: { slug: string; label: string; types?: string[]; /** Tipos de contenido que la usan. */ for?: string[] }[];
	roles?: { slug: string; label: string }[];
	core_speculation?: boolean;
	/** Iconos propios subidos como SVG, por su código. */
	own_icons?: Record<string, OwnIcon>;
	/** Diseños guardados con nombre, por su id. */
	own_styles?: Record<string, OwnStyle>;
	rule_labels?: Record<string, string>;
	can_edit_css?: boolean;
}

export interface StatsDay {
	day: string;
	open: number;
	click: number;
	search: number;
	bbar: number;
	tap: number;
}

export interface SearchTerm {
	term: string;
	count: number;
	missing: number;
}

export interface Stats {
	days: StatsDay[];
	totals: Omit<StatsDay, 'day'>;
	/** El periodo anterior, igual de largo; null si no hay datos completos. */
	prev: Omit<StatsDay, 'day'> | null;
	/** % de aperturas del panel que terminaron en un toque; null si aún no se sabe. */
	useful: number | null;
	terms: SearchTerm[];
	missing: SearchTerm[];
	/** Dirección para comprobar una búsqueda en el sitio («%s»). */
	search: string;
	top: { id: string; label: string; count: number }[];
	unused: { id: string; label: string }[];
	enabled: boolean;
	ga4: boolean;
}

export interface State {
	settings: Settings;
	menus: Menu[];
	profiles: Profile[];
	drafts: number;
	presets: Record<string, Preset>;
	defaults: { item: MenuItem; bottom_item: BottomItem; profile: Profile };
	compile: CompileState;
	dirty: boolean;
	/** Huella de cada documento («menu:12»): se envía al guardar para no pisar a otra persona. */
	revs?: Record<string, string>;
	pending?: boolean;
	health?: Health;
	env: Env;
}

/** missing: faltan los archivos compilados; css: falta la hoja; home: cambió el dominio; version: actualización a medias. */
export type Health = '' | 'missing' | 'css' | 'home' | 'version';

export interface PublishResult {
	compile: CompileState;
	pending: boolean;
	health: Health;
	message: string;
}

export interface SearchResult {
	kind: 'post' | 'term';
	id: number;
	type: string;
	label: string;
	url: string;
	subtitle: string;
	image?: string;
	image_id?: number;
}

export interface SourcePreviewItem {
	id: string;
	label: string;
	url: string;
	image: string;
	/** Id del término (categorías y taxonomías; 0 en menús de WordPress). */
	term_id: number;
	/** Oculto a mano en esta fuente (se muestra tachado en la vista previa). */
	hidden: boolean;
	children: SourcePreviewItem[];
}
