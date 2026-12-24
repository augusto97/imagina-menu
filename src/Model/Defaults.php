<?php
declare(strict_types=1);

namespace ImaginaMenu\Model;

defined( 'ABSPATH' ) || exit;

/**
 * Valores por defecto del modelo. Son también la "forma" contra la que el Normalizer valida:
 * una clave que no está aquí no entra; un valor de otro tipo se convierte al tipo del defecto.
 */
final class Defaults {

	public const SCHEMA_VERSION = 1;

	/** @return array<string, mixed> */
	public static function settings(): array {
		return array(
			'breakpoint'          => 1024,
			'mobile_only'         => true,
			'load_js'             => 'eager', // eager | interaction
			'cart_cookie'         => true,
			'name_cookie'         => false,
			'delete_on_uninstall' => false,
			'html_depth'          => 'auto', // auto | full | hybrid
			'prefetch'            => true,
			// Dónde no se muestra nada del menú (ni HTML, ni CSS, ni JS). Se decide por URL: compatible
			// con la caché de página. Los editores visuales (Elementor, Divi…) se excluyen siempre.
			'exclude'             => array(
				'ids'     => array(), // páginas, entradas o productos concretos
				'urls'    => '', // una por línea; «*» = cualquier cosa; sin «*»: la ruta contiene el texto
				'blank'   => true, // plantillas en blanco o lienzo (Elementor Canvas y similares)
				'iframes' => true, // dentro de un iframe de otro sitio (lo decide el navegador)
			),
			'analytics'           => array(
				'enabled'   => false,
				'server'    => true,
				'ga4'       => true,
				'terms'     => true, // qué se busca y qué no aparece
				'sample'    => 100,
				'retention' => 180,
			),
		);
	}

	/** @return array<string, mixed> */
	public static function profile(): array {
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'id'                  => 0,
			'title'               => 'Predeterminado',
			'enabled'             => true,
			'is_default'          => true,
			'rules'               => array(
				'match'      => 'all', // all | any
				'conditions' => array(), // [{type, not, value, ids}] — vacío = perfil general
			),
			'hide_theme_selector' => '',
			'trigger'             => array(
				'mode'           => 'floating', // floating | theme_selector | manual
				'selector'       => '',
				'icon'           => 'menu',
				'label'          => '',
				'position'       => 'bottom-left', // bottom-left | bottom-right | top-left | top-right
				'offset'         => 16,
				'size'           => 52,
				'shape'          => 'circle', // circle | rounded (cuadrado suave)
				'style'          => 'solid', // solid (colores del botón en Diseño) | light (claro con borde) | glass
				'hide_on_scroll' => false,
			),
			'drawer'              => array(
				'enabled'          => true,
				'menu_id'          => 0,
				'side'             => 'left', // left | right | bottom
				'width'            => 86,
				'max_width'        => 420,
				'submenu_mode'     => 'slide', // slide | accordion | two_pane | tabs | grid
				'menu_by_lang'     => array(), // {código de idioma: id de menú}
				'language_switcher' => true,
				'currency'         => false, // selector de moneda (con WOOCS o CURCY)
				'close_position'   => 'outside', // outside | inside | none
				'show_logo'        => true,
				'logo_image'       => array( // otra imagen solo para el panel (vacía = el logo del sitio)
					'id'  => 0,
					'url' => '',
				),
				'title'            => '',
				'account'          => true,
				'account_links'    => false, // con la sesión abierta: «Mis pedidos» y «Salir»
				'search'           => true,
				'back_label'       => 'Menú principal',
				'view_all_label'   => 'Ver todo',
				'view_all_position' => 'bottom', // bottom | top — «Ver todo …» al final o al inicio de cada submenú
				'show_level_title' => true,
				'open_active'      => true,
				// Un artículo, un proyecto o un producto que no está en el menú marca su sección («Blog», su
				// categoría) en el panel y en las barras. En una página única, la sección que se está viendo.
				'mark_section'     => true,
				'remember_level'   => false,
				'single_open'      => false, // acordeón: al abrir un submenú se cierra el que estaba abierto
				'swipe_close'      => true,
				'whatsapp'         => array(
					'enabled' => false,
					'number'  => '',
					'message' => '',
					'label'   => 'Escríbenos por WhatsApp',
					// Horario de atención (hora del sitio). Fuera de horario el botón muestra off_label;
					// lo decide el navegador (las páginas están en caché).
					'hours'   => array(
						'enabled'   => false,
						'days'      => array( 1, 2, 3, 4, 5 ), // 0 = domingo … 6 = sábado
						'from'      => '08:00',
						'to'        => '18:00',
						'off_label' => 'Déjanos tu mensaje',
					),
				),
				// Banners de promoción: [{image: {id, url}, url, alt, from, to}] (from/to: campaña programada).
				'banners'          => array(),
				'banners_position' => 'top', // top (bajo el buscador) | bottom (antes del pie)
				// Botón «Llamar» en el pie.
				'call'             => array(
					'enabled' => false,
					'number'  => '',
					'label'   => 'Llámanos',
				),
				// Texto libre: HTML sencillo y shortcodes (horario, sellos de pago, un formulario).
				'block'            => array(
					'enabled' => false,
					'place'   => 'bottom', // bottom (en el pie) | top (bajo el buscador)
					'content' => '',
				),
				'cta'              => array(
					'enabled' => false,
					'label'   => '',
					'url'     => '',
				),
				// Sedes: dirección, cómo llegar, llamar, WhatsApp y si está abierta ahora (lo decide el navegador).
				'places'           => array(
					'enabled' => false,
					'title'   => 'Nuestras sedes',
					'place'   => 'bottom', // bottom (antes del pie) | top (bajo el buscador)
					'items'   => array(), // hasta 12: self::place()
				),
				'footer_links'     => array(), // [{label, url, icon}]
				'social'           => array(), // [{network, url}]
			),
			'bottom_bar'          => array(
				'enabled'        => false,
				'items'          => array(),
				'style'          => 'labels', // labels | icons | active_label
				'indicator'      => 'pill', // pill | line | dot | color
				'shape'          => 'bar', // bar | floating (isla) | rounded (esquinas de arriba redondeadas)
				'hide_on_scroll' => true,
				'hide_on'        => array( 'checkout' ),
				// Barra inferior del tema que se oculta en celulares cuando esta se muestra (selector CSS).
				'hide_theme'     => '',
				'blur'           => false,
				// Contadores (carrito, favoritos, texto fijo) con colores propios; apagado: los de las
				// insignias (Diseño → Acento e insignias).
				'badge_custom'   => false,
				'badge_bg'       => '#e11d48',
				'badge_fg'       => '#ffffff',
			),
			// Tocar el carrito en cualquier barra lo muestra en una hoja, sin salir de la página.
			'cart'                => array(
				'mini' => false,
			),
			'search'              => array(
				'placeholder' => 'Buscar…',
				'post_type'   => 'auto', // auto | any | product | post
				'popular'     => array(), // [string]
				'recent'      => true,
				'live'        => true, // resultados mientras se escribe (buscador propio)
				'sku'         => true, // la página de resultados también busca por código (SKU), con las variaciones
				'cats'        => false, // categorías principales con foto antes de escribir
				'provider'    => 'auto', // auto (Imagina Search si está activo) | native
				// Diseño (plantillas en el admin).
				'header'      => 'plain', // plain | color (la cabecera del panel)
				'field'       => 'pill', // pill | rounded | underline
				'list'        => 'chips', // chips | list: recientes y populares
				'layout'      => 'full', // full | sheet (tarjeta centrada en escritorio)
			),
			// Barra superior móvil (app bar): hamburguesa, logo, cuenta, carrito y, debajo, el buscador
			// siempre a la vista (Amazon, Mercado Libre). Se imprime al inicio del <body> (wp_body_open).
			'app_bar'             => array(
				'enabled'        => false,
				'logo'           => true, // mostrar logo (sin imagen: el nombre del sitio)
				'logo_image'     => array( // otra imagen solo para la barra (vacía = el logo del sitio)
					'id'  => 0,
					'url' => '',
				),
				'logo_height'    => 28, // alto en px (la barra mide 52)
				'logo_width'     => 150, // ancho máximo en px
				'logo_align'     => 'left', // left (junto al menú) | center
				// Diseño (plantillas en el admin): distribución, forma, campo de búsqueda y efecto vidrio.
				'layout'         => 'stacked', // stacked (buscador debajo) | inline (todo en una fila)
				'shape'          => 'flat', // flat | curved (esquinas de abajo redondeadas) | floating (isla) | line (minimal, sin sombra)
				'field'          => 'pill', // pill | rounded | soft (translúcido, del color de la barra)
				'field_size'     => 'md', // sm | md | lg: alto del campo (debajo 36/42/48 px; en una fila 32/38/44)
				'glass'          => false, // fondo translúcido con desenfoque
				// Cabecera del tema que se oculta en celulares cuando la barra está activa (selector CSS).
				'hide_header'    => '',
				// Botones de la derecha (hasta 3): iconos o un botón con texto, con su acción.
				// Por defecto, los de una tienda; sin WooCommerce el carrito no se muestra.
				'actions'        => array(
					array_merge( self::app_bar_action(), array( 'id' => 'ab_account', 'action' => 'account', 'icon' => 'user-round' ) ),
					array_merge( self::app_bar_action(), array( 'id' => 'ab_cart', 'action' => 'cart', 'icon' => 'shopping-cart' ) ),
				),
				'search'         => true, // campo de búsqueda debajo (abre el buscador)
				'hide_on_scroll' => 'top', // none | top (al bajar queda el buscador) | all
				// Colores propios (apagado: los de la cabecera del panel, en Diseño).
				'custom_colors'  => false,
				'colors'         => array(
					'bg'        => '#0f172a', // fondo
					'bg2'       => '', // segundo color: degradado (vacío = color sólido)
					'fg'        => '#ffffff', // iconos, nombre del sitio
					'search_bg' => '#ffffff', // fondo del campo de búsqueda
					'search_fg' => '#62626b', // texto e icono del campo de búsqueda
					'badge_bg'  => '#e11d48', // contador del carrito
					'badge_fg'  => '#ffffff',
					'cta_bg'    => '#ffffff', // botón con texto (por defecto: los colores de la barra invertidos)
					'cta_fg'    => '#0f172a',
				),
			),
			// Franja de anuncio («Envío gratis desde $150.000», «Black Friday»): el primer mensaje vigente. Al
			// inicio del <body>: debajo de la barra superior (se va al bajar) o encima de ella (siempre a la vista).
			'announce'            => array(
				'enabled' => false,
				'place'   => 'below', // below | above (encima de la barra superior)
				'desktop' => false,
				'close'   => true, // el visitante puede cerrarla (hasta que cambie el mensaje)
				'bg'      => '#111827',
				'fg'      => '#ffffff',
				'items'   => array(), // [{id, text, url, icon, countdown, from, to}]: se ve el primero vigente
			),
			// Ficha de producto (WooCommerce, solo en celulares): barra de compra y cabecera sobre las fotos,
			// como Amazon, Mercado Libre, AliExpress y Temu. Todo opcional.
			'product'             => array(
				'enabled'       => false,
				// scroll (Amazon: la barra inferior al subir, la de compra al bajar) | button (cuando el
				// botón de comprar de la ficha sale de la vista) | always | none
				'bar'           => 'scroll',
				'price'         => true, // precio en la barra
				// Talla, color y cantidad en una hoja desde abajo (Temu, AliExpress) al tocar la barra de compra.
				'sheet'         => true,
				'low_stock'     => false, // «Quedan 3», desde el umbral de pocas existencias de WooCommerce
				'add_label'     => 'Agregar al carrito',
				'second'        => 'none', // none | buy_now | whatsapp
				'buy_label'     => 'Comprar ahora',
				'icons'         => array(), // hasta 2, a la izquierda: whatsapp | cart | wishlist | share | home
				'whatsapp'      => '', // número; vacío = el de WhatsApp del panel
				'message'       => 'Hola, me interesa {titulo} {url}',
				'shape'         => 'bar', // bar | floating
				'custom_colors' => false,
				'colors'        => array(
					'add_bg' => '#f97316', // botón principal
					'add_fg' => '#18181b',
					'buy_bg' => '#111827', // segundo botón
					'buy_fg' => '#ffffff',
				),
				'header'        => 'normal', // normal | transparent (sobre las fotos; con la barra superior activa)
				'title'         => true, // nombre del producto en la cabecera al bajar
				'share'         => true, // botón compartir en la cabecera
				'hide_crumbs'   => true, // con la cabecera transparente, ocultar las migas de pan de WooCommerce en el celular
			),
			// Listado de una categoría (y la tienda): subcategorías con foto arriba (AliExpress, Temu) y una
			// barra de Ordenar / Filtrar que queda fija al bajar (Mercado Libre, Amazon). Todo opcional.
			'listing'             => array(
				'enabled'         => false,
				'shop'            => true, // también en la página de la tienda (con las categorías principales)
				'placement'       => 'auto', // auto (antes de los productos) | shortcode ([imagina_menu_subcats])
				'subcats'         => true,
				'style'           => 'circles', // circles | cards | chips | chips_img | rows | tiles
				'size'            => 'md', // sm | md | lg
				'all'             => true, // «Todo» al principio
				'siblings'        => true, // sin subcategorías: las de su mismo nivel, con la actual marcada
				'hide_empty'      => true, // sin las categorías vacías
				'count'           => false, // número de productos de cada subcategoría
				'desktop'         => false, // subcategorías también en escritorio (la barra es solo del celular)
				'bar'             => 'pills', // pills | split | floating | icons | none
				'sort'            => true,
				'filter'          => 'site', // site (los filtros que ya tiene la tienda) | none
				'filter_selector' => '', // dónde están esos filtros; vacío = detectarlos
				'results'         => true, // «128 resultados»
				'sticky'          => true, // la barra queda fija arriba al bajar
				'quick'           => array(), // accesos rápidos: sale (En oferta) | stock (Disponibles)
				'chips'           => true, // filtros activos con × para quitarlos
				'columns'         => false, // botón para ver una o dos columnas
				'hide_theme'      => true, // ocultar el orden y el contador del tema en el celular
			),
			// Página «Todas las categorías» (la pestaña «Categorías» de AliExpress o Temu): la página que
			// crea el admin con [imagina_menu_categories]. Funciona sin JS (radios y CSS).
			'catalog'             => array(
				'enabled'    => false,
				'layout'     => 'rail', // rail (columna + rejilla) | chips (arriba) | circles | list (desplegable) | tiles (mosaico)
				'groups'     => true, // las nietas agrupadas bajo el título de cada subcategoría (Temu)
				'images'     => true,
				'hide_empty' => true,
				'view_all'   => true, // «Ver todo» arriba de cada categoría
				'search'     => false, // campo que abre el buscador, encima de las categorías
				'banners'    => array(), // [{image, url, alt, from, to, term}]: term 0 = arriba de todas
			),
			// Barra de acción en cada servicio, proyecto, sede o página («Cotizar», «Agendar», WhatsApp con el
			// nombre de lo que se ve), como la de compra de una tienda. Solo en celulares.
			'action_bar'          => array(
				'enabled'       => false,
				'items'         => array(), // hasta 5: self::action_bar(). En cada página sale la primera que le toca.
				'bar'           => 'scroll', // scroll (al bajar, en lugar de la barra inferior) | always
				'shape'         => 'bar', // bar | floating
				'custom_colors' => false,
				'colors'        => array(
					'main_bg' => '#2563eb', // botón principal
					'main_fg' => '#ffffff',
					'alt_bg'  => '#111827', // segundo botón
					'alt_fg'  => '#ffffff',
				),
				// Cabecera con volver, el nombre y compartir. Reemplaza a la barra superior en esas páginas.
				'header'        => 'normal', // normal | solid | transparent (sobre la foto de arriba)
				'title'         => true, // el nombre de lo que se ve en la cabecera
				'share'         => true,
			),
			// Secciones a un toque: los temas del blog, los sectores de los proyectos o los servicios de su mismo
			// grupo, arriba del listado o del contenido (como las subcategorías de una tienda).
			'sections'            => array(
				'enabled'    => false,
				'items'      => array(), // hasta 5: self::section()
				'placement'  => 'auto', // auto | shortcode ([imagina_menu_sections])
				'single'     => 'top', // en un servicio o una página: top | bottom del contenido
				'style'      => 'chips', // circles | cards | chips | chips_img | rows | tiles
				'size'       => 'md',
				'all'        => true, // «Todo» al principio
				'siblings'   => true, // sin nada dentro: lo de su mismo nivel, con lo actual marcado
				'hide_empty' => true,
				'count'      => false,
				'desktop'    => false,
			),
			// Páginas de directorio: todos los servicios, los proyectos por sector, las sedes o los temas del blog.
			// Cada una es una página con [imagina_menu_directory id="…"], con el diseño de la de categorías.
			'directory'           => array(
				'enabled' => false,
				'items'   => array(), // hasta 6: self::directory()
			),
			// Escritorio: el mismo panel con un botón tipo «☰ Todo» (Amazon) o con submenús en columnas
			// a la derecha (Falabella, Mercado Libre). Se decide con CSS a partir del breakpoint.
			'desktop'             => array(
				'enabled'    => false,
				'floating'   => false, // botón flotante también en escritorio (si no: shortcode, bloque o selector)
				'selector'   => '', // elementos del tema que abren el panel (p. ej. un ítem del menú principal)
				'width'      => 380, // ancho del panel en px
				'layout'     => 'panel', // panel (como en el celular) | cascade (submenús en columnas a la derecha)
				'flyout'     => 640, // ancho de la columna de subcategorías en cascada (px)
				'hover'      => true, // abrir subcategorías al pasar el mouse (cascada y dos columnas)
				'bottom_bar' => false, // barra inferior también en escritorio
				// Barra horizontal bajo la cabecera: «☰ Todo» y las categorías del primer nivel (Amazon, Falabella).
				'bar'        => array(
					'enabled'  => false,
					'button'   => true, // «☰ Todo» al inicio
					'label'    => 'Todo',
					'dropdown' => true, // sus subcategorías en un desplegable
					'style'    => 'plain', // plain (como la página) | header (colores de la cabecera del panel) | accent
					'align'    => 'start', // start | center
					'width'    => 0, // ancho del contenido en px; 0 = el del sitio
					'place'    => 'auto', // auto (debajo de la cabecera del tema) | shortcode ([imagina_menu_bar])
					'hide'     => '', // menú principal del tema que se oculta en escritorio (selector CSS)
				),
				// Diseño de la cascada (plantillas en el admin).
				'columns'    => 'auto', // auto | 2 | 3 | 4: columnas de grupos en la columna de subcategorías
				'headings'   => 'bold', // bold | accent | caps: títulos de grupo
				'groups'     => 'plain', // plain | cards: cada grupo en una tarjeta suave
				'active'     => 'tint', // tint | bar | solid: la categoría abierta en la lista
				'images'     => false, // imagen de cada subcategoría junto a su título
				'view_all'   => 'top', // top (debajo del título) | bottom
			),
			'design'              => array(
				'preset'      => 'marketplace',
				'color_mode'  => 'light', // light | dark | auto
				'tokens'      => Presets::tokens( 'marketplace' ),
				'dark_tokens' => Presets::dark_tokens(),
				'style'       => Presets::style( 'marketplace' ),
				'custom_css'  => '',
			),
		);
	}

	/** @return array<string, mixed> */
	public static function menu(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'id'             => 0,
			'title'          => 'Menú móvil',
			'items'          => array(),
		);
	}

	/** @return array<string, mixed> */
	public static function item(): array {
		return array(
			'id'          => '',
			'type'        => 'link', // link | heading | divider | source
			'label'       => '',
			'url'         => '',
			'object'      => array(
				'kind' => '', // '' | post | term
				'id'   => 0,
				'type' => '', // post type o taxonomía
			),
			'icon'        => '',
			'image'       => array(
				'id'  => 0,
				'url' => '',
			),
			'badge'       => array(
				'text'  => '',
				'style' => 'sale', // new | sale | hot | info
			),
			'description' => '',
			// Campaña: el ítem solo aparece entre estas fechas (hora del sitio, «2026-11-27T00:00»).
			'schedule'    => array(
				'from' => '',
				'to'   => '',
			),
			'highlight'   => false,
			'view_all'    => true,
			'target'      => '_self',
			'rel'         => '',
			'visibility'  => 'any', // any | logged_in | logged_out
			'roles'       => array(), // con «logged_in»: solo estos roles (vacío: cualquiera con sesión)
			'css_class'   => '',
			'source'      => array(
				'kind'        => 'woo_categories', // wp_menu | woo_categories | taxonomy | posts
				'menu_id'     => 0,
				'taxonomy'    => 'category',
				'post_type'   => 'post', // con «posts»: entradas, páginas o un tipo de contenido propio
				'parent'      => 0,
				'depth'       => 2,
				'hide_empty'  => true,
				'limit'       => 30,
				'orderby'     => 'menu_order', // menu_order | name | count | date (entradas: las más recientes)
				'with_images' => true,
				'exclude'     => array(), // ids de términos que no se muestran (con sus hijos)
			),
			'children'    => array(),
		);
	}

	/**
	 * Botón de la derecha de la barra superior.
	 *
	 * @return array<string, mixed>
	 */
	public static function app_bar_action(): array {
		return array(
			'id'     => '',
			'action' => 'link', // link | search | account | cart | wishlist | whatsapp | phone
			'style'  => 'icon', // icon (solo icono) | button (botón con texto, como «Cotizar»)
			'icon'   => 'star', // con «button» puede ir vacío (solo texto)
			'label'  => '', // texto del botón; en los iconos, lo que lee el lector de pantalla
			'url'    => '', // enlace, o número de WhatsApp o teléfono
		);
	}

	/**
	 * Mensaje de la franja de anuncio.
	 *
	 * @return array<string, mixed>
	 */
	public static function announcement(): array {
		return array(
			'id'        => '',
			'text'      => '',
			'url'       => '',
			'icon'      => '',
			'countdown' => false, // cuenta regresiva hasta la fecha de fin
			'from'      => '',
			'to'        => '',
		);
	}

	/** @return array<string, mixed> */
	public static function bottom_item(): array {
		return array(
			'id'         => '',
			'action'     => 'link', // link | drawer | submenu | search | cart | account | wishlist | whatsapp | phone | share | top | categories
			'label'      => '',
			'icon'       => 'house',
			'url'        => '',
			'target'     => '', // con «submenu»: id del ítem del menú que se abre
			'badge'      => 'none', // none | cart | custom
			'badge_text' => '',
			'prominent'  => false,
		);
	}

	/**
	 * Barra de acción de un tipo de contenido.
	 *
	 * @return array<string, mixed>
	 */
	public static function action_bar(): array {
		return array(
			'id'      => '',
			'types'   => array(), // tipos de contenido (servicio, proyecto, post…); «page»: todas las páginas
			'pages'   => array(), // páginas concretas, con todo lo que tienen dentro
			'name'    => false, // el nombre de lo que se ve, a la izquierda
			'buttons' => array(), // hasta 2 botones y 2 iconos: self::action_button()
		);
	}

	/**
	 * Botón de la barra de acción. En el destino y en el mensaje: {titulo}, {url} y {campo:nombre} (un
	 * campo personalizado de lo que se ve; si está vacío, el botón no sale).
	 *
	 * @return array<string, mixed>
	 */
	public static function action_button(): array {
		return array(
			'id'      => '',
			'action'  => 'link', // link | whatsapp | phone | email | map | share
			'style'   => 'main', // main | alt | icon
			'label'   => '',
			'icon'    => '',
			'value'   => '', // enlace, número, correo o dirección; en WhatsApp y teléfono, vacío = el del panel
			'message' => '', // WhatsApp y correo
		);
	}

	/**
	 * Secciones a un toque de un tipo de contenido.
	 *
	 * @return array<string, mixed>
	 */
	public static function section(): array {
		return array(
			'id'       => '',
			'type'     => 'post',
			'taxonomy' => 'category', // vacío: por páginas hijas (servicios dentro de servicios)
			'pages'    => array(), // con «page»: estas páginas y lo que tienen dentro
		);
	}

	/**
	 * Página de directorio.
	 *
	 * @return array<string, mixed>
	 */
	public static function directory(): array {
		return array(
			'id'         => '',
			'title'      => '',
			'type'       => 'post',
			'taxonomy'   => '', // agrupado por esta taxonomía; vacío: por páginas hijas
			'posts'      => true, // el contenido dentro de cada grupo; apagado: solo los grupos
			'parent'     => 0, // con «page»: solo lo que está dentro de esta página
			'orderby'    => 'menu_order', // menu_order | name | date
			'layout'     => 'cards', // rail | chips | circles | list | tiles | cards (foto, nombre y texto corto)
			'groups'     => true,
			'images'     => true,
			'excerpt'    => true, // texto corto (diseño «cards»)
			'hide_empty' => true,
			'view_all'   => true,
			'search'     => false,
		);
	}

	/**
	 * Sede.
	 *
	 * @return array<string, mixed>
	 */
	public static function place(): array {
		return array(
			'id'       => '',
			'name'     => '',
			'address'  => '',
			'map'      => '', // enlace propio al mapa; vacío: se busca la dirección
			'phone'    => '',
			'whatsapp' => '',
			'hours'    => array(), // hasta 4 tramos: [{days, from, to}] (0 = domingo … 6 = sábado)
		);
	}

	/**
	 * Barra inferior sugerida: con WooCommerce, la clásica de tienda; sin él, una de contenido.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function suggested_bottom_items( bool $woo ): array {
		$items = array(
			array( 'action' => 'link', 'label' => 'Inicio', 'icon' => 'house', 'url' => '/' ),
			array( 'action' => 'drawer', 'label' => $woo ? 'Categorías' : 'Menú', 'icon' => 'layout-grid' ),
			array( 'action' => 'search', 'label' => 'Buscar', 'icon' => 'search' ),
		);
		if ( $woo ) {
			$items[] = array( 'action' => 'cart', 'label' => 'Carrito', 'icon' => 'shopping-cart', 'badge' => 'cart' );
			$items[] = array( 'action' => 'account', 'label' => 'Cuenta', 'icon' => 'user' );
		} else {
			$items[] = array( 'action' => 'whatsapp', 'label' => 'WhatsApp', 'icon' => 'message-circle' );
		}
		return $items;
	}
}
