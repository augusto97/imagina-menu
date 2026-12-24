<?php
declare(strict_types=1);

namespace ImaginaMenu\Compiler;

use ImaginaMenu\Core\Schedule;
use ImaginaMenu\Frontend\Trail;
use ImaginaMenu\Integrations\SmartSearch;
use ImaginaMenu\Sources\SourceResolver;

defined( 'ABSPATH' ) || exit;

/**
 * Genera el HTML del menú (se ejecuta al compilar, no en cada visita).
 *
 * Mejora progresiva:
 * - El panel y el buscador son elementos con el atributo `popover`: los botones con `popovertarget`
 *   los abren sin JavaScript. Con JS, el panel se abre como diálogo modal (foco atrapado, fondo inerte).
 * - Los submenús son `<details>`: sin JS funcionan como acordeón; con JS (modo deslizante) se
 *   convierten en paneles que entran desde el lado.
 * - Todos los enlaces son `<a href>` reales (SEO) y la página actual se marca en el servidor.
 */
final class Renderer {

	/** Marcador que el frontend reemplaza por el nombre del usuario conectado (escapado). */
	public const NAME_TOKEN = '%%IMM_NAME%%';

	/** Marcador del selector de idioma (se reemplaza en tiempo de ejecución). */
	public const LANGS_TOKEN = '<!--imm:langs-->';

	/** Selector de moneda: depende de la página y de la moneda elegida. */
	public const CURRENCY_TOKEN = '<!--imm:cur-->';

	/** Texto libre con shortcodes: se ejecutan en cada visita (parts['block']). */
	public const BLOCK_TOKEN = '<!--imm:block-->';

	/** Enlace para cerrar la sesión: lleva un código de seguridad por usuario. */
	public const LOGOUT_TOKEN = '%%IMM_LOGOUT%%';

	/** Lo que solo ven ciertos roles: `<!--imm:r1:rol,rol-->…<!--/imm:r1-->`. */
	public const GATE     = '<!--imm:r';
	public const GATE_END = '<!--/imm:r';

	/** Marcadores del mensaje de WhatsApp (ya codificados en la URL): página o producto actual. */
	public const PAGE_TITLE_TOKEN = '%7Btitulo%7D';
	public const PAGE_URL_TOKEN   = '%7Burl%7D';

	/**
	 * Ficha de producto: lo que depende del producto se rellena en cada visita (Frontend::product).
	 * La página en caché ya es por URL, así que el HTML sigue siendo cacheable.
	 */
	public const P_PRICE   = '<!--imm:price-->';
	public const P_FROM_ON  = '<!--imm:from-->'; // «Desde %s»: productos con varios precios
	public const P_FROM_OFF = '<!--/imm:from-->';
	public const P_ADD     = '%%IMM_ADD%%';
	public const P_BUY     = '%%IMM_BUY%%';
	public const P_TITLE   = '%%IMM_PTITLE%%';
	public const P_BACK    = '%%IMM_BACK%%';
	public const P_STATE   = '%%IMM_PSTATE%%';
	public const P_ADD_ON  = '<!--imm:add-->';
	public const P_ADD_OFF = '<!--/imm:add-->';
	public const P_BUY_ON  = '<!--imm:buy-->';
	public const P_BUY_OFF = '<!--/imm:buy-->';
	public const P_OOS_ON  = '<!--imm:oos-->';
	public const P_OOS_OFF = '<!--/imm:oos-->';
	public const P_LEFT_ON  = '<!--imm:left-->'; // «Quedan %s» y, para una, «Última unidad»
	public const P_LEFT_OFF = '<!--/imm:left-->';
	public const P_LAST_ON  = '<!--imm:last-->';
	public const P_LAST_OFF = '<!--/imm:last-->';

	/**
	 * Listado de categoría: las subcategorías, el orden, los filtros activos y el número de
	 * resultados dependen de la página y se ponen en cada visita (Frontend\Listing).
	 */
	public const L_SUBS      = '<!--imm:subs-->';
	public const L_NAV_ON    = '<!--imm:nav-->';
	public const L_NAV_OFF   = '<!--/imm:nav-->';
	public const L_ALL_ON    = '<!--imm:all-->';
	public const L_ALL_OFF   = '<!--/imm:all-->';
	public const L_ALL_URL   = '%%IMM_AURL%%';
	public const L_ALL_CUR   = '%%IMM_ACUR%%';
	public const L_BAR_ON    = '<!--imm:bar-->';
	public const L_BAR_OFF   = '<!--/imm:bar-->';
	public const L_ONE_ON    = '<!--imm:n1-->';
	public const L_ONE_OFF   = '<!--/imm:n1-->';
	public const L_MANY_ON   = '<!--imm:nn-->';
	public const L_MANY_OFF  = '<!--/imm:nn-->';
	public const L_SORT      = '<!--imm:sort-->';
	public const L_CHECK_ON  = '<!--imm:ck-->';
	public const L_CHECK_OFF = '<!--/imm:ck-->';
	public const L_FCOUNT    = '%%IMM_FCOUNT%%';
	public const L_QUICK_ON  = '<!--imm:q-->'; // Accesos rápidos y filtros activos
	public const L_QUICK_OFF = '<!--/imm:q-->';
	public const L_QUICK     = '<!--imm:qi-->';
	public const L_QT_ON     = '<!--imm:qt-->'; // Sus textos, uno por línea (no se imprimen)
	public const L_QT_OFF    = '<!--/imm:qt-->';

	/** Página de categorías: el contenido se arma en cada visita (Frontend\Catalog) con estos textos. */
	public const C_BODY     = '%%IMM_CAT%%';
	public const C_ALL_ON   = '<!--imm:va-->';
	public const C_ALL_OFF  = '<!--/imm:va-->';
	public const C_CHEV_ON  = '<!--imm:chev-->';
	public const C_CHEV_OFF = '<!--/imm:chev-->';

	private Icons $icons;

	/** @var array<string, mixed> */
	private array $profile;

	private string $variant = 'guest';

	/** Submenú que se está pintando: los de su mismo nivel comparten nombre (acordeón con uno abierto). */
	private string $group = 'root';

	private int $gates = 0;

	/** @var list<array<string, mixed>> Lo que ven todos en el menú: para los accesos de la barra que abren un submenú. */
	private array $tree = array();

	/** @var array<string, string> id => etiqueta (para la analítica). */
	private array $labels = array();

	/**
	 * @param array<string, mixed> $profile Perfil normalizado.
	 * @param array<string, mixed> $site    Datos del sitio: name, logo, account_url, cart_url, home_url, woo, search_post_type.
	 */
	public function __construct( array $profile, private array $site, ?Icons $icons = null ) {
		$this->profile = $profile;
		$this->icons   = $icons ?? new Icons();
	}

	public function icons(): Icons {
		return $this->icons;
	}

	/** @return array<string, string> */
	public function labels(): array {
		return $this->labels;
	}

	/**
	 * Textos propios del menú. Se escriben con __() aquí para que las herramientas de traducción los
	 * encuentren; el compilador además los pasa por WPML/Polylang por idioma (site['ui']).
	 *
	 * @return array<string, string> texto fuente => texto en el idioma del sitio
	 */
	public static function ui_strings(): array {
		return array(
			'Menú'                   => __( 'Menú', 'imagina-menu' ),
			'Abrir menú'             => __( 'Abrir menú', 'imagina-menu' ),
			'Cerrar menú'            => __( 'Cerrar menú', 'imagina-menu' ),
			'Menú principal'         => __( 'Menú principal', 'imagina-menu' ),
			'Secciones del sitio'    => __( 'Secciones del sitio', 'imagina-menu' ),
			/* translators: %s: nombre de la categoría */
			'Subcategorías de %s'    => __( 'Subcategorías de %s', 'imagina-menu' ),
			'Hola, %s'               => __( 'Hola, %s', 'imagina-menu' ),
			'Mi cuenta'              => __( 'Mi cuenta', 'imagina-menu' ),
			'Mis pedidos'            => __( 'Mis pedidos', 'imagina-menu' ),
			'Salir'                  => __( 'Salir', 'imagina-menu' ),
			'Hola, inicia sesión'    => __( 'Hola, inicia sesión', 'imagina-menu' ),
			'Ingresar o registrarse' => __( 'Ingresar o registrarse', 'imagina-menu' ),
			'Ingresar'               => __( 'Ingresar', 'imagina-menu' ),
			'Buscar'                 => __( 'Buscar', 'imagina-menu' ),
			'Cerrar búsqueda'        => __( 'Cerrar búsqueda', 'imagina-menu' ),
			'Búsquedas recientes'    => __( 'Búsquedas recientes', 'imagina-menu' ),
			'Populares'              => __( 'Populares', 'imagina-menu' ),
			'Explora'                => __( 'Explora', 'imagina-menu' ),
			'En el menú'             => __( 'En el menú', 'imagina-menu' ),
			'Productos'              => __( 'Productos', 'imagina-menu' ),
			'Resultados'             => __( 'Resultados', 'imagina-menu' ),
			/* translators: %s: lo que escribió el visitante */
			'Ver todos los resultados de «%s»' => __( 'Ver todos los resultados de «%s»', 'imagina-menu' ),
			/* translators: %s: lo que escribió el visitante */
			'Ningún producto se llama «%s»' => __( 'Ningún producto se llama «%s»', 'imagina-menu' ),
			/* translators: %s: lo que escribió el visitante */
			'No encontramos «%s»'    => __( 'No encontramos «%s»', 'imagina-menu' ),
			'Navegación inferior'    => __( 'Navegación inferior', 'imagina-menu' ),
			'Promociones'            => __( 'Promociones', 'imagina-menu' ),
			'Carrito'                => __( 'Carrito', 'imagina-menu' ),
			'Favoritos'              => __( 'Favoritos', 'imagina-menu' ),
			'Llamar'                 => __( 'Llamar', 'imagina-menu' ),
			'Comprar'                => __( 'Comprar', 'imagina-menu' ),
			'Agotado'                => __( 'Agotado', 'imagina-menu' ),
			/* translators: %s: precio más bajo de un producto con variaciones */
			'Desde %s'               => __( 'Desde %s', 'imagina-menu' ),
			/* translators: %s: precio máximo del filtro */
			'Hasta %s'               => __( 'Hasta %s', 'imagina-menu' ),
			/* translators: %s: unidades que quedan de un producto */
			'Quedan %s'              => __( 'Quedan %s', 'imagina-menu' ),
			'Última unidad'          => __( 'Última unidad', 'imagina-menu' ),
			'Elige tus opciones'     => __( 'Elige tus opciones', 'imagina-menu' ),
			'Elige una opción'       => __( 'Elige una opción', 'imagina-menu' ),
			'Más'                    => __( 'Más', 'imagina-menu' ),
			'Menos'                  => __( 'Menos', 'imagina-menu' ),
			'Anuncio'                => __( 'Anuncio', 'imagina-menu' ),
			'Cerrar anuncio'         => __( 'Cerrar anuncio', 'imagina-menu' ),
			'En oferta'              => __( 'En oferta', 'imagina-menu' ),
			'Disponibles'            => __( 'Disponibles', 'imagina-menu' ),
			'Quitar todo'            => __( 'Quitar todo', 'imagina-menu' ),
			/* translators: %s: filtro activo, por ejemplo «Rojo» */
			'Quitar filtro: %s'      => __( 'Quitar filtro: %s', 'imagina-menu' ),
			'Filtros rápidos'        => __( 'Filtros rápidos', 'imagina-menu' ),
			/* translators: %s: estrellas de la valoración */
			'%s estrellas'           => __( '%s estrellas', 'imagina-menu' ),
			'Ver en una columna'     => __( 'Ver en una columna', 'imagina-menu' ),
			'Compartir'              => __( 'Compartir', 'imagina-menu' ),
			'Volver'                 => __( 'Volver', 'imagina-menu' ),
			'Inicio'                 => __( 'Inicio', 'imagina-menu' ),
			'Producto'               => __( 'Producto', 'imagina-menu' ),
			'Barra superior'         => __( 'Barra superior', 'imagina-menu' ),
			'Todo'                   => __( 'Todo', 'imagina-menu' ),
			'Ver todo'               => __( 'Ver todo', 'imagina-menu' ),
			'Categorías'             => __( 'Categorías', 'imagina-menu' ),
			'Subcategorías'          => __( 'Subcategorías', 'imagina-menu' ),
			'Ordenar'                => __( 'Ordenar', 'imagina-menu' ),
			'Ordenar por'            => __( 'Ordenar por', 'imagina-menu' ),
			'Filtrar'                => __( 'Filtrar', 'imagina-menu' ),
			'Ordenar y filtrar'      => __( 'Ordenar y filtrar', 'imagina-menu' ),
			'Ver resultados'         => __( 'Ver resultados', 'imagina-menu' ),
			'Cerrar'                 => __( 'Cerrar', 'imagina-menu' ),
			'1 resultado'            => __( '1 resultado', 'imagina-menu' ),
			/* translators: %s: número de productos del listado */
			'%s resultados'          => __( '%s resultados', 'imagina-menu' ),
			'Enlace copiado' => __( 'Enlace copiado', 'imagina-menu' ),
			'Tu carrito' => __( 'Tu carrito', 'imagina-menu' ),
			'Tu carrito está vacío' => __( 'Tu carrito está vacío', 'imagina-menu' ),
			'Seguir comprando' => __( 'Seguir comprando', 'imagina-menu' ),
			'Subtotal' => __( 'Subtotal', 'imagina-menu' ),
			'Descuento' => __( 'Descuento', 'imagina-menu' ),
			'Ver carrito' => __( 'Ver carrito', 'imagina-menu' ),
			'Ir a pagar' => __( 'Ir a pagar', 'imagina-menu' ),
			'Quitar' => __( 'Quitar', 'imagina-menu' ),
			'Cargando…' => __( 'Cargando…', 'imagina-menu' ),
			'No se pudo cambiar. Inténtalo de nuevo.' => __( 'No se pudo cambiar. Inténtalo de nuevo.', 'imagina-menu' ),
			'Acciones'               => __( 'Acciones', 'imagina-menu' ),
			'Secciones'              => __( 'Secciones', 'imagina-menu' ),
			'Más información'        => __( 'Más información', 'imagina-menu' ),
			'Escribir'               => __( 'Escribir', 'imagina-menu' ),
			'Cómo llegar'            => __( 'Cómo llegar', 'imagina-menu' ),
			'WhatsApp'               => __( 'WhatsApp', 'imagina-menu' ),
			'Abierto ahora'          => __( 'Abierto ahora', 'imagina-menu' ),
			'Cerrado'                => __( 'Cerrado', 'imagina-menu' ),
			/* translators: %s: hora de cierre */
			'cierra a las %s'        => __( 'cierra a las %s', 'imagina-menu' ),
			/* translators: 1: día («hoy», «mañana», «el lunes»), 2: hora de apertura */
			'abre %1$s a las %2$s'   => __( 'abre %1$s a las %2$s', 'imagina-menu' ),
			'hoy'                    => __( 'hoy', 'imagina-menu' ),
			'mañana'                 => __( 'mañana', 'imagina-menu' ),
			'el domingo'             => __( 'el domingo', 'imagina-menu' ),
			'el lunes'               => __( 'el lunes', 'imagina-menu' ),
			'el martes'              => __( 'el martes', 'imagina-menu' ),
			'el miércoles'           => __( 'el miércoles', 'imagina-menu' ),
			'el jueves'              => __( 'el jueves', 'imagina-menu' ),
			'el viernes'             => __( 'el viernes', 'imagina-menu' ),
			'el sábado'              => __( 'el sábado', 'imagina-menu' ),
			'Dom'                    => __( 'Dom', 'imagina-menu' ),
			'Lun'                    => __( 'Lun', 'imagina-menu' ),
			'Mar'                    => __( 'Mar', 'imagina-menu' ),
			'Mié'                    => __( 'Mié', 'imagina-menu' ),
			'Jue'                    => __( 'Jue', 'imagina-menu' ),
			'Vie'                    => __( 'Vie', 'imagina-menu' ),
			'Sáb'                    => __( 'Sáb', 'imagina-menu' ),
			'Todos los días'         => __( 'Todos los días', 'imagina-menu' ),
			'24 horas'               => __( '24 horas', 'imagina-menu' ),
			/* translators: días seguidos de un horario: «Lun a Vie» */
			'%1$s a %2$s'            => __( '%1$s a %2$s', 'imagina-menu' ),
		);
	}

	/** Texto con un solo dato («Hola, %s»). No falla si una traducción trae marcadores de más. */
	private static function with( string $format, string $value ): string {
		return str_replace( array( '%1$s', '%s' ), $value, $format );
	}

	private function s( string $source ): string {
		if ( isset( $this->site['ui'][ $source ] ) ) {
			return (string) $this->site['ui'][ $source ];
		}
		return self::ui_strings()[ $source ] ?? $source;
	}

	/** Niveles desde el 3.º en <template> (catálogos grandes: menos nodos DOM). */
	private function hybrid(): bool {
		return ! empty( $this->site['hybrid'] );
	}

	/** Atributo con la configuración que lee el JS (analítica, prefetch, perfil). */
	private function cfg_attr(): string {
		return '' !== ( $this->site['cfg'] ?? '' ) ? ' data-imm-cfg="' . esc_attr( (string) $this->site['cfg'] ) . '"' : '';
	}

	/**
	 * Partes del HTML de un perfil.
	 *
	 * @param list<array<string, mixed>> $items Árbol ya resuelto (SourceResolver).
	 * @return array<string, string>
	 */
	public function render( array $items ): array {
		$parts = array(
			'appbar'       => '',
			'fab'          => '',
			'drawer_guest' => '',
			'drawer_user'  => '',
			'block'        => '',
			'search'       => '',
			'bbar'         => '',
			'hbar'         => '',
			'hbar_user'    => '',
		);
		$drawer = $this->profile['drawer'];
		if ( $drawer['enabled'] ) {
			// El icono del disparador siempre va en el sprite: lo usan el shortcode y el bloque.
			$this->icons->use( $this->profile['trigger']['icon'] );
			$kind = self::fab_kind( $this->profile );
			if ( 'mobile' === $kind ) {
				$parts['fab'] = $this->fab();
			} elseif ( 'fallback' === $kind ) {
				// Red de seguridad: si el botón del tema no está en la página, el JS muestra este.
				$parts['fab'] = $this->fab( true );
			} elseif ( 'desktop' === $kind ) {
				$parts['fab'] = $this->fab( false, ' imm-only-desktop' );
			}
			$this->variant         = 'guest';
			$parts['drawer_guest'] = $this->drawer( $items );
			$this->variant         = 'user';
			$parts['drawer_user']  = $this->drawer( $items );
			if ( $parts['drawer_user'] === $parts['drawer_guest'] ) {
				$parts['drawer_user'] = ''; // Sin diferencias: el frontend usa la de invitado.
			}
			if ( self::hbar_on( $this->profile ) ) {
				$parts['hbar_user'] = $this->header_bar( $items );
				$this->variant      = 'guest';
				$parts['hbar']      = $this->header_bar( $items );
				$parts['hbar_user'] = $parts['hbar_user'] === $parts['hbar'] ? '' : $parts['hbar_user'];
			}
		}
		if ( $this->needs_search() ) {
			$parts['search'] = $this->search();
		}
		if ( $this->profile['app_bar']['enabled'] ) {
			$parts['appbar'] = $this->app_bar();
		}
		if ( $this->profile['bottom_bar']['enabled'] && $this->profile['bottom_bar']['items'] ) {
			$this->variant      = 'guest';
			list( $this->tree ) = $this->audience( $items );
			$parts['bbar'] = $this->bottom_bar();
		}
		$parts['block']    = (string) $this->profile['drawer']['block']['content']; // Con shortcodes: en cada visita.
		$parts['announce'] = $this->announce();
		// Ficha de producto (WooCommerce): barra de compra y cabecera sobre las fotos.
		$product          = $this->profile['product'];
		$parts['buy']     = $product['enabled'] && 'none' !== $product['bar'] && '' !== ( $this->site['cart_url'] ?? '' ) ? $this->buy_bar() : '';
		$parts['prodhead'] = self::product_head_on( $this->profile ) && '' !== ( $this->site['cart_url'] ?? '' ) ? $this->product_head() : '';
		// Listado de categoría (WooCommerce): subcategorías y barra de Ordenar / Filtrar.
		$parts['listing'] = self::listing_on( $this->profile ) && '' !== ( $this->site['cart_url'] ?? '' ) ? $this->listing() : '';
		// Página de categorías ([imagina_menu_categories]).
		$parts['catalog'] = $this->profile['catalog']['enabled'] && '' !== ( $this->site['cart_url'] ?? '' ) ? $this->catalog() : '';
		// Servicios, proyectos, sedes y blog: barra de acción, secciones y directorios.
		$content      = $this->content();
		$parts       += $content->render();
		$this->labels += $content->labels;
		return $parts;
	}

	private function content(): ContentParts {
		return new ContentParts( $this->profile, $this->site, $this->icons, $this->s( ... ) );
	}

	/** @param array<string, mixed> $profile */
	private static function bottom_bar_opens( array $profile ): bool {
		if ( ! $profile['bottom_bar']['enabled'] ) {
			return false;
		}
		foreach ( $profile['bottom_bar']['items'] as $item ) {
			if ( 'drawer' === $item['action'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ¿Qué botón flotante lleva el perfil? mobile (en todas las pantallas que lo muestren), fallback
	 * (respaldo del botón del tema), desktop (solo en escritorio) o '' (ninguno). El compilador lo usa
	 * también para incluir su CSS solo si hace falta.
	 *
	 * - Si la barra inferior o la superior ya tienen el botón que abre el panel, en el celular sobra
	 *   (con la barra superior, en escritorio, donde no se muestra, el flotante sí sale).
	 * - Escritorio con botón flotante: si en el celular lo abre una barra (que en escritorio no se
	 *   muestra) o un botón propio del tema, el flotante sale solo en escritorio.
	 *
	 * @param array<string, mixed> $profile
	 */
	public static function fab_kind( array $profile ): string {
		if ( ! $profile['drawer']['enabled'] ) {
			return '';
		}
		$mode   = $profile['trigger']['mode'];
		$bottom = self::bottom_bar_opens( $profile );
		if ( ! $bottom ) {
			if ( ! empty( $profile['app_bar']['enabled'] ) ) {
				if ( 'floating' === $mode ) {
					return 'desktop';
				}
			} elseif ( 'floating' === $mode ) {
				return 'mobile';
			} elseif ( 'theme_selector' === $mode ) {
				return 'fallback';
			}
		}
		$desk = $profile['desktop'];
		return $desk['enabled'] && $desk['floating'] && ! ( $desk['bottom_bar'] && $bottom ) ? 'desktop' : '';
	}

	private function needs_search(): bool {
		if ( $this->profile['drawer']['enabled'] && $this->profile['drawer']['search'] ) {
			return true;
		}
		if ( $this->profile['catalog']['enabled'] && $this->profile['catalog']['search'] ) {
			return true; // El campo de la página de categorías.
		}
		if ( self::product_head_on( $this->profile ) || ContentParts::action_head_on( $this->profile ) ) {
			return true; // La cabecera de la ficha o del servicio tiene su botón de buscar.
		}
		if ( $this->profile['directory']['enabled'] && in_array( true, array_column( $this->profile['directory']['items'], 'search' ), true ) ) {
			return true; // El campo de una página de directorio.
		}
		if ( $this->profile['app_bar']['enabled'] ) {
			if ( $this->profile['app_bar']['search'] ) {
				return true;
			}
			foreach ( $this->profile['app_bar']['actions'] as $action ) {
				if ( 'search' === $action['action'] ) {
					return true;
				}
			}
		}
		if ( $this->profile['bottom_bar']['enabled'] ) {
			foreach ( $this->profile['bottom_bar']['items'] as $item ) {
				if ( 'search' === $item['action'] ) {
					return true;
				}
			}
		}
		return false;
	}

	// ── Disparador flotante ─────────────────────────────────────────────────────────────────────

	private function fab( bool $fallback = false, string $extra = '' ): string {
		$t     = $this->profile['trigger'];
		$label = '' !== $t['label'] ? $t['label'] : $this->s( 'Menú' );
		$class = 'imm-fab imm-fab--' . $t['position'] . ( '' !== $t['label'] ? ' imm-fab--label' : '' ) . ( $t['hide_on_scroll'] ? ' imm-hide-scroll' : '' ) . $extra;
		// Con texto a la vista, ese es su nombre (WCAG 2.5.3: quien usa la voz dice lo que lee).
		$name = '' === $t['label'] ? ' aria-label="' . esc_attr( $this->s( 'Abrir menú' ) ) . '"' : '';
		return '<button type="button" class="' . esc_attr( $class ) . '" popovertarget="imm-drawer" aria-controls="imm-drawer" aria-expanded="false"' . $name . ' data-imm-open' . ( $fallback ? ' data-imm-fallback hidden' : '' ) . '>'
			. $this->icons->use( $t['icon'] )
			. ( '' !== $t['label'] ? '<span>' . esc_html( $label ) . '</span>' : '' )
			. '</button>';
	}

	// ── Panel ───────────────────────────────────────────────────────────────────────────────────

	/** @param list<array<string, mixed>> $items */
	private function drawer( array $items ): string {
		$d              = $this->profile['drawer'];
		list( $items ) = $this->audience( $items );
		// A ancho casi completo no queda espacio fuera del panel: el botón de cerrar va dentro.
		if ( 'outside' === $d['close_position'] && $d['width'] >= 92 && 'bottom' !== $d['side'] ) {
			$d['close_position']                       = 'inside';
			$this->profile['drawer']['close_position'] = 'inside';
		}
		$mode  = $d['submenu_mode'];
		$class = 'imm-drawer imm-side-' . $d['side'] . ' imm-mode-' . $mode . ( 'grid' === $mode ? ' imm-mode-slide' : '' ) . ( 'tabs' === $mode ? ' imm-mode-two_pane' : '' ) . ' imm-close-' . $d['close_position'];
		$data  = array(
			'data-back'   => $d['back_label'],
			'data-active' => $d['open_active'] ? '1' : '0',
			'data-swipe'  => $d['swipe_close'] ? '1' : '0',
			'data-recall' => $d['remember_level'] ? '1' : '0',
		);
		// Elementos del tema que abren el panel: el botón móvil del tema y, en escritorio, el que se indique.
		$desk      = $this->profile['desktop'];
		$selectors = array();
		if ( 'theme_selector' === $this->profile['trigger']['mode'] && '' !== $this->profile['trigger']['selector'] ) {
			$selectors[] = $this->profile['trigger']['selector'];
		}
		if ( $desk['enabled'] && '' !== $desk['selector'] ) {
			$selectors[] = $desk['selector'];
		}
		if ( $selectors ) {
			$data['data-trigger'] = implode( ', ', $selectors );
		}
		// Escritorio en cascada (Falabella, Mercado Libre): los submenús se abren en columnas a la derecha.
		$cascade = $desk['enabled'] && 'cascade' === $desk['layout'] && in_array( $mode, array( 'slide', 'grid' ), true ) && 'bottom' !== $d['side'];
		if ( $cascade ) {
			$class .= ' imm-casc';
		}
		if ( $cascade || ( $desk['enabled'] && $desk['hover'] && in_array( $mode, array( 'two_pane', 'tabs' ), true ) ) || ( self::hbar_on( $this->profile ) && $desk['bar']['dropdown'] ) ) {
			// El JS de escritorio (desktop.js, bajo demanda) solo se descarga en pantallas de este ancho o más.
			$data['data-desk']  = '(min-width:' . ( (int) ( $this->site['breakpoint'] ?? 1024 ) + 1 ) . 'px)';
			$data['data-hover'] = $desk['hover'] ? '1' : '0';
		}

		$style = '--imm-w:' . (int) $d['width'] . 'vw;--imm-mw:' . (int) $d['max_width'] . 'px';
		$html  = '<dialog id="imm-drawer" class="' . esc_attr( $class ) . '" style="' . esc_attr( $style ) . '" popover aria-label="' . esc_attr( $this->s( 'Menú' ) ) . '"' . self::attrs( $data ) . $this->cfg_attr() . '>';
		$html .= '<div class="imm-d-in">';
		$html .= $this->drawer_head();
		$html .= 'top' === $d['block']['place'] ? $this->block() : '';
		$html .= 'top' === $d['banners_position'] ? $this->banners() : '';
		$html .= 'top' === $d['places']['place'] ? $this->content()->places( $this->offset() ) : '';
		$html .= '<nav class="imm-nav" aria-label="' . esc_attr( $this->s( 'Menú principal' ) ) . '">';
		if ( 'slide' === $mode || 'grid' === $mode ) {
			$html .= '<div class="imm-nav-bar" hidden><button type="button" class="imm-back" data-imm-back>'
				. $this->icons->use( 'chevron-left' ) . '<span class="imm-back-l">' . esc_html( $d['back_label'] ) . '</span></button>'
				. ( $d['show_level_title'] ? '<p class="imm-level-t" aria-live="polite"></p>' : '<p class="imm-level-t imm-sr" aria-live="polite"></p>' )
				. '</div>';
		}
		if ( 'two_pane' === $mode || 'tabs' === $mode ) {
			$html .= $this->two_pane( $items, 'tabs' === $mode );
		} else {
			$root  = 'grid' === $mode ? 'imm-level imm-root imm-grid' : 'imm-level imm-root';
			$html .= '<div class="imm-vp"><ul class="' . $root . '" role="list" data-pos="cur">' . $this->items( $items ) . '</ul></div>';
		}
		$html .= '</nav>';
		$html .= 'bottom' === $d['banners_position'] ? $this->banners() : '';
		$html .= 'bottom' === $d['places']['place'] ? $this->content()->places( $this->offset() ) : '';
		$html .= $this->drawer_foot();
		$html .= '</div>';
		if ( 'outside' === $d['close_position'] ) {
			$html .= $this->close_button( 'imm-close imm-close--out' );
		}
		$html .= '</dialog>';
		return $html;
	}

	private function close_button( string $class ): string {
		return '<button type="button" class="' . esc_attr( $class ) . '" popovertarget="imm-drawer" popovertargetaction="hide" aria-label="' . esc_attr( $this->s( 'Cerrar menú' ) ) . '" data-imm-close>'
			. $this->icons->use( 'x' ) . '</button>';
	}

	private function drawer_head(): string {
		$d    = $this->profile['drawer'];
		$top  = '';
		$logo = '' !== $d['logo_image']['url'] ? $d['logo_image']['url'] : (string) ( $this->site['logo'] ?? '' );
		if ( $d['show_logo'] && '' !== $logo ) {
			$top .= '<a class="imm-logo" href="' . esc_url( $this->site['home_url'] ) . '"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $this->site['name'] ) . '" height="32" decoding="async" loading="lazy"></a>';
		} elseif ( '' !== $d['title'] ) {
			$top .= '<p class="imm-d-title">' . esc_html( $d['title'] ) . '</p>';
		}
		$alone = '' === $top && $d['account'] && 'inside' === $d['close_position'];
		if ( $alone ) {
			$top = $this->account(); // Sin logo ni título: la cuenta y el botón de cerrar en la misma fila.
		}
		if ( 'inside' === $d['close_position'] ) {
			$top .= $this->close_button( 'imm-close imm-close--in' );
		}

		$html = '';
		if ( '' !== $top || $d['account'] ) {
			$html .= '<header class="imm-d-head">';
			if ( '' !== $top ) {
				$html .= '<div class="imm-d-top">' . $top . '</div>';
			}
			if ( $d['account'] && ! $alone ) {
				$html .= $this->account();
			}
			$html .= $d['account'] ? $this->account_links() : '';
			$html .= '</header>';
		}
		if ( $d['search'] ) {
			$html .= '<button type="button" class="imm-d-search" popovertarget="imm-search" data-imm-search>'
				. $this->icons->use( 'search' ) . '<span>' . esc_html( $this->profile['search']['placeholder'] ) . '</span></button>';
		}
		return $html;
	}

	private function account(): string {
		$url = (string) ( $this->site['account_url'] ?? '' );
		if ( 'user' === $this->variant ) {
			$hello = self::with( $this->s( 'Hola, %s' ), self::NAME_TOKEN );
			$cta   = $this->s( 'Mi cuenta' );
		} else {
			$hello = $this->s( 'Hola, inicia sesión' );
			// Si el sitio no permite registrarse, no lo ofrece.
			$cta   = $this->s( false === ( $this->site['can_register'] ?? true ) ? 'Ingresar' : 'Ingresar o registrarse' );
		}
		// Invitado: el JS puede saludar por nombre si existe la cookie opcional imm_un (páginas en caché).
		$data = 'guest' === $this->variant
			? ' data-hello="' . esc_attr( $this->s( 'Hola, %s' ) ) . '" data-cta="' . esc_attr( $this->s( 'Mi cuenta' ) ) . '"'
			: '';
		return '<a class="imm-account" href="' . esc_url( $url ) . '"' . $data . '>'
			. '<span class="imm-avatar">' . $this->icons->use( 'user-round' ) . '</span>'
			. '<span class="imm-account-t"><small>' . str_replace( esc_html( self::NAME_TOKEN ), self::NAME_TOKEN, esc_html( $hello ) ) . '</small><strong>' . esc_html( $cta ) . '</strong></span>'
			. '</a>'; // Sin flecha: es un enlace, no abre un submenú (la flecha confundía).
	}

	/** Con la sesión abierta: «Mis pedidos» (con WooCommerce) y «Salir». */
	private function account_links(): string {
		if ( 'user' !== $this->variant || ! $this->profile['drawer']['account_links'] ) {
			return '';
		}
		$orders = (string) ( $this->site['orders_url'] ?? '' );
		return '<p class="imm-acl">'
			. ( '' !== $orders ? '<a href="' . esc_url( $orders ) . '">' . $this->icons->use( 'package' ) . esc_html( $this->s( 'Mis pedidos' ) ) . '</a>' : '' )
			. '<a href="' . self::LOGOUT_TOKEN . '">' . $this->icons->use( 'log-out' ) . esc_html( $this->s( 'Salir' ) ) . '</a></p>';
	}

	/**
	 * Texto libre del dueño. Con shortcodes se ejecuta en cada visita (pueden depender de la página o
	 * necesitar sus propios archivos); sin ellos queda dentro del HTML compilado.
	 */
	private function block(): string {
		$b = $this->profile['drawer']['block'];
		return $b['enabled'] && '' !== $b['content'] ? '<div class="imm-blk">' . ( str_contains( $b['content'], '[' ) ? self::BLOCK_TOKEN : wpautop( $b['content'] ) ) . '</div>' : '';
	}

	private function drawer_foot(): string {
		$d    = $this->profile['drawer'];
		$html = '';
		if ( $d['cta']['enabled'] && '' !== $d['cta']['label'] && '' !== $d['cta']['url'] ) {
			$html .= '<a class="imm-cta" href="' . esc_url( SourceResolver::absolute( $d['cta']['url'] ) ) . '">' . esc_html( $d['cta']['label'] ) . '</a>';
		}
		if ( $d['whatsapp']['enabled'] && '' !== $d['whatsapp']['number'] ) {
			$html .= '<a class="imm-wa" href="' . esc_url( self::whatsapp_url( $d['whatsapp']['number'], $d['whatsapp']['message'] ) ) . '" target="_blank" rel="noopener"' . $this->hours_attr( $d['whatsapp']['hours'] ) . '>'
				. $this->icons->use( 'si-whatsapp' ) . '<span>' . esc_html( $d['whatsapp']['label'] ) . '</span></a>';
		}
		if ( $d['call']['enabled'] && '' !== $d['call']['number'] ) {
			$html .= '<a class="imm-cta imm-call" href="' . esc_url( 'tel:' . $d['call']['number'] ) . '">' . $this->icons->use( 'phone' ) . esc_html( $d['call']['label'] ) . '</a>';
		}
		$html .= 'bottom' === $d['block']['place'] ? $this->block() : '';
		if ( $d['footer_links'] ) {
			$html .= '<ul class="imm-links" role="list">';
			foreach ( $d['footer_links'] as $link ) {
				$html .= '<li><a href="' . esc_url( SourceResolver::absolute( $link['url'] ) ) . '">' . $this->icons->use( $link['icon'] ) . '<span>' . esc_html( $link['label'] ) . '</span></a></li>';
			}
			$html .= '</ul>';
		}
		if ( $d['social'] ) {
			$html .= '<ul class="imm-social" role="list">';
			foreach ( $d['social'] as $row ) {
				$html .= '<li><a href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( ucfirst( $row['network'] ) ) . '">' . $this->icons->use( 'si-' . $row['network'] ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		if ( $d['language_switcher'] && ! empty( $this->site['multilingual'] ) ) {
			$html .= self::LANGS_TOKEN; // Depende de la página: se reemplaza en cada visita.
		}
		if ( $d['currency'] && ! empty( $this->site['multicurrency'] ) ) {
			$html .= self::CURRENCY_TOKEN;
		}
		return '' === $html ? '' : '<footer class="imm-d-foot">' . $html . '</footer>';
	}

	private function now(): int {
		return (int) ( $this->site['now'] ?? time() );
	}

	/**
	 * Horario de atención de WhatsApp: el navegador cambia el texto fuera de horario (las páginas
	 * están en caché, así que no lo puede decidir el servidor). Días|desde|hasta|desfase UTC en minutos.
	 *
	 * @param array<string, mixed> $hours
	 */
	private function hours_attr( array $hours ): string {
		if ( empty( $hours['enabled'] ) || ! $hours['days'] ) {
			return '';
		}
		return self::attrs(
			array(
				'data-imm-hours' => implode( ',', $hours['days'] ) . '|' . $hours['from'] . '|' . $hours['to'] . '|' . $this->offset(),
				'data-off'       => (string) $hours['off_label'],
			)
		);
	}

	/** Desfase con UTC de la hora del sitio, en minutos. */
	private function offset(): int {
		return function_exists( 'wp_timezone' ) ? (int) round( wp_timezone()->getOffset( new \DateTimeImmutable( '@' . $this->now() ) ) / 60 ) : 0;
	}

	/**
	 * Banners de promoción: carrusel con scroll-snap (sin JS). Las imágenes se cargan al abrir el
	 * panel (loading="lazy" dentro de un diálogo cerrado). Solo los vigentes (campañas).
	 */
	private function banners(): string {
		$list = array_values( array_filter( $this->profile['drawer']['banners'], fn( $b ) => Schedule::active( $b, $this->now() ) ) );
		if ( ! $list ) {
			return '';
		}
		$html = '<section class="imm-banners' . ( count( $list ) > 1 ? ' imm-bn-many' : '' ) . '" aria-label="' . esc_attr( $this->s( 'Promociones' ) ) . '"><ul class="imm-bn-track" role="list">';
		foreach ( $list as $b ) {
			$img = '<img src="' . esc_url( $b['image']['url'] ) . '" alt="' . esc_attr( $b['alt'] ) . '" loading="lazy" decoding="async">';
			$html .= '<li>' . ( '' !== $b['url'] ? '<a class="imm-bn" href="' . esc_url( SourceResolver::absolute( $b['url'] ) ) . '">' . $img . '</a>' : '<span class="imm-bn">' . $img . '</span>' ) . '</li>';
		}
		return $html . '</ul></section>';
	}

	/** @param list<array<string, mixed>> $items */
	private function items( array $items, int $depth = 0 ): string {
		$html = '';
		foreach ( $items as $item ) {
			$html .= $this->gate(
				$item,
				match ( $item['type'] ) {
					'divider' => '<li class="imm-div" role="separator"></li>',
					'heading' => '<li class="imm-head">' . esc_html( $item['label'] ) . '</li>' . $this->items( $item['children'], $depth ),
					default   => $this->item( $item, $depth ),
				}
			);
		}
		return $html;
	}

	/** @param array<string, mixed> $item */
	private function visible( array $item ): bool {
		// Campaña programada: fuera de sus fechas el ítem no se compila (Core\Schedule recompila en cada límite).
		if ( ! empty( $item['schedule'] ) && ! Schedule::active( (array) $item['schedule'], $this->now() ) ) {
			return false;
		}
		return match ( $item['visibility'] ?? 'any' ) {
			'logged_in'  => 'user' === $this->variant,
			'logged_out' => 'guest' === $this->variant,
			default      => true,
		};
	}

	/**
	 * Lo que ve cada quien: quita lo que no corresponde a esta variante (visitante o conectado) o a la
	 * fecha, y anota en `_if` las condiciones por rol de lo demás.
	 *
	 * Un submenú cuyos ítems son todos para ciertos roles no puede abrirse vacío a los demás: si el
	 * padre tiene página propia, para ellos va como enlace simple; si no la tiene, no aparece.
	 *
	 * @param list<array<string, mixed>> $items
	 * @return array{0: list<array<string, mixed>>, 1: list<string>} Ítems y, si todos están limitados, los roles que ven alguno.
	 */
	private function audience( array $items ): array {
		$out   = array();
		$cover = array();
		$open  = false;
		foreach ( $items as $item ) {
			if ( ! $this->visible( $item ) ) {
				continue;
			}
			if ( 'divider' === $item['type'] ) {
				$out[] = $item;
				continue;
			}
			$roles                = 'logged_in' === ( $item['visibility'] ?? 'any' ) ? (array) ( $item['roles'] ?? array() ) : array();
			$if                   = $roles ? array( implode( ',', $roles ) ) : array();
			$group                = 'heading' === $item['type'] || '' === $item['url'];
			list( $kids, $inner ) = $this->audience( $item['children'] );
			if ( $item['children'] && ! $kids && $group ) {
				continue; // Sin página propia y con todo su submenú oculto: no lleva a ninguna parte.
			}
			if ( $inner ) {
				if ( $group ) {
					$roles = $roles ? ( array_values( array_intersect( $roles, $inner ) ) ?: $roles ) : $inner;
				} else {
					$out[] = array(
						'children' => array(),
						'_if'      => array_merge( $if, array( '!' . implode( ',', $inner ) ) ),
					) + $item;
				}
				$if[] = implode( ',', $inner );
			}
			$out[] = array(
				'children' => $kids,
				'_if'      => $if,
			) + $item;
			$cover = array_merge( $cover, $roles );
			$open  = $open || ! $roles;
		}
		return array( $out, $open ? array() : array_values( array_unique( $cover ) ) );
	}

	/**
	 * Encierra lo que solo ven ciertos roles: Frontend::gates() lo deja o lo quita en cada visita.
	 * Los visitantes sin sesión reciben otra variante, donde esto ni siquiera existe.
	 *
	 * @param array<string, mixed> $item
	 */
	private function gate( array $item, string $html ): string {
		if ( empty( $item['_if'] ) || '' === $html ) {
			return $html;
		}
		$n = ++$this->gates;
		return self::GATE . $n . ':' . implode( '&', $item['_if'] ) . '-->' . $html . self::GATE_END . $n . '-->';
	}

	/** @param array<string, mixed> $item */
	private function item( array $item, int $depth = 0 ): string {
		$children = $item['children'];
		$classes  = 'imm-it' . ( $item['highlight'] ? ' imm-hl' : '' ) . ( '' !== $item['css_class'] ? ' ' . $item['css_class'] : '' );
		$inner    = $this->item_inner( $item );
		$li       = ( 0 === $depth ? Trail::ROOT : '<li' ) . ' class="'; // Para marcar en cada visita el de primer nivel que contiene la página actual.

		if ( ! $children ) {
			if ( '' === $item['url'] ) {
				return $li . esc_attr( $classes ) . '"><span class="imm-a imm-a--text">' . $inner . '</span></li>';
			}
			return $li . esc_attr( $classes ) . '"><a class="imm-a" href="' . esc_url( $item['url'] ) . '"' . $this->link_attrs( $item ) . '>' . $inner . '</a></li>';
		}

		// El padre de un submenú no se puede tocar (abre el submenú): «Ver todo …» lleva a su página.
		$all = '';
		if ( $item['view_all'] && self::is_page_url( $item['url'] ) ) {
			$end  = 'bottom' === $this->profile['drawer']['view_all_position'];
			$all  = '<li class="imm-it imm-all' . ( $end ? ' imm-end' : '' ) . '"><a class="imm-a" href="' . esc_url( $item['url'] ) . '"' . $this->link_attrs( $item ) . '>'
				. '<span class="imm-t">' . esc_html( $this->view_all_label( $item ) ) . '</span></a></li>'; // Sin flecha: es un enlace, no un submenú.
		}
		$group = $this->group;
		$this->group = (string) $item['id'];
		$rest = $this->items( $children, $depth + 1 );
		$this->group = $group;
		$tpl  = '';
		if ( $depth >= 1 && $this->hybrid() ) {
			// Sin JS queda «Ver todo»; con JS el resto se clona al abrir el submenú (antes de «Ver todo» si va al final).
			$tpl = '<template class="imm-tpl">' . $rest . '</template>';
			$sub = $all;
		} else {
			$sub = '' !== $all && str_contains( $all, ' imm-end' ) ? $rest . $all : $all . $rest;
		}

		// Acordeón con uno abierto a la vez: lo hace el navegador (<details name>), también sin JS.
		$name = 'accordion' === $this->profile['drawer']['submenu_mode'] && $this->profile['drawer']['single_open'] ? ' name="' . esc_attr( 'imm-g-' . $group ) . '"' : '';
		return $li . esc_attr( $classes . ' imm-has' ) . '"><details class="imm-sub" id="imm-s-' . esc_attr( $item['id'] ) . '"' . $name . '>'
			. '<summary class="imm-a">' . $inner . $this->chevron() . '</summary>'
			. '<ul class="imm-level" role="list" data-title="' . esc_attr( $item['label'] ) . '">' . $sub . '</ul>' . $tpl
			. '</details></li>';
	}

	// ── Barra horizontal de escritorio ───────────────────────────────────────────────────────────

	/** Ítems de la barra horizontal: más no caben en una fila, y «☰ Todo» los tiene todos. */
	private const HBAR_MAX = 20;

	/** @param array<string, mixed> $profile */
	public static function hbar_on( array $profile ): bool {
		return $profile['desktop']['enabled'] && $profile['desktop']['bar']['enabled'] && $profile['drawer']['enabled'];
	}

	/**
	 * «☰ Todo» y los ítems del primer nivel como enlaces. Junto a los que tienen submenú va un botón:
	 * con JS muestra sus subcategorías en un desplegable (hbar.js las copia del panel, que ya está en
	 * la página); sin JS abre el panel.
	 *
	 * @param list<array<string, mixed>> $items
	 */
	private function header_bar( array $items ): string {
		$b             = $this->profile['desktop']['bar'];
		list( $items ) = $this->audience( $items );
		$panel         = ' popovertarget="imm-drawer" aria-haspopup="dialog"';
		$li            = '';
		$n             = 0;
		foreach ( $this->flatten_headings( $items ) as $item ) {
			$links = 'link' === $item['type'] ? array_filter( $item['children'], static fn( $c ) => 'divider' !== $c['type'] ) : array();
			if ( 'link' !== $item['type'] || ( '' === $item['url'] && ! $links ) || $n >= self::HBAR_MAX ) {
				continue;
			}
			++$n;
			$class = $item['highlight'] ? ' class="imm-hl"' : '';
			$drop  = $links && $b['dropdown'] ? ' data-hb="' . esc_attr( (string) $item['id'] ) . '"' : '';
			if ( '' === $item['url'] ) {
				$inner = '<button type="button"' . $class . $panel . $drop . '>' . esc_html( $item['label'] ) . $this->icons->use( 'chevron-right' ) . '</button>';
			} else {
				$inner = '<a' . $class . ' href="' . esc_url( $item['url'] ) . '"' . $this->link_attrs( $item ) . '>' . esc_html( $item['label'] ) . '</a>'
					. ( '' !== $drop ? '<button type="button"' . $panel . $drop . ' aria-label="' . esc_attr( self::with( $this->s( 'Subcategorías de %s' ), (string) $item['label'] ) ) . '">' . $this->icons->use( 'chevron-right' ) . '</button>' : '' );
			}
			$li .= $this->gate( $item, '<li>' . $inner . '</li>' );
		}
		$all = $b['button'] ? '<button type="button"' . $panel . ' aria-controls="imm-drawer">' . $this->icons->use( $this->profile['trigger']['icon'] ) . '<span>' . esc_html( $b['label'] ) . '</span></button>' : '';
		if ( '' === $li && '' === $all ) {
			return '';
		}
		$style = $b['width'] > 0 ? ' style="--imm-hb-w:' . (int) $b['width'] . 'px"' : '';
		return '<nav class="imm-hbar imm-hbar--' . esc_attr( $b['style'] ) . ( 'center' === $b['align'] ? ' imm-hbar--center' : '' ) . '" aria-label="' . esc_attr( $this->s( 'Secciones del sitio' ) ) . '"' . $style . '><div class="imm-hb-in">'
			. $all . ( '' !== $li ? '<ul role="list">' . $li . '</ul>' : '' ) . '</div></nav>';
	}

	// ── Dos columnas (rail de categorías + rejilla con imágenes) ─────────────────────────────────

	/**
	 * Patrón de las apps de compras: a la izquierda las categorías de primer nivel; a la derecha
	 * las subcategorías como títulos y sus hijas como tarjetas con imagen.
	 *
	 * Sin JS funciona con radios + CSS (`:checked + .imm-tp-pane`); el JS marca la pestaña activa y
	 * carga las imágenes del panel visible.
	 *
	 * @param list<array<string, mixed>> $items
	 */
	private function two_pane( array $items, bool $tabs = false ): string {
		$rail  = '';
		$panes = '';
		$first = true;
		$n     = 0;
		$top   = $this->flatten_headings( $items );
		$free  = (bool) array_filter( $top, static fn( $i ) => 'link' === $i['type'] && $i['children'] && empty( $i['_if'] ) );
		foreach ( $top as $item ) {
			if ( 'link' !== $item['type'] ) {
				continue;
			}
			$children = array_values( array_filter( $item['children'], static fn( $c ) => 'link' === $c['type'] ) );
			$checked  = $first && ( ! $free || empty( $item['_if'] ) ); // La primera abierta es una que ven todos.
			$icon     = '' !== $item['icon'] ? $this->icons->use( $item['icon'] ) : '';
			$label    = '<span>' . esc_html( $item['label'] ) . '</span>';
			$badge    = '' !== $item['badge']['text'] ? '<span class="imm-badge imm-badge--' . esc_attr( $item['badge']['style'] ) . '">' . esc_html( $item['badge']['text'] ) . '</span>' : '';
			$hl       = $item['highlight'] ? ' imm-hl' : '';
			if ( ! $children ) {
				if ( '' === $item['url'] ) {
					continue; // Sin destino ni subcategorías (p. ej. la página se borró): no hay nada que abrir.
				}
				$rail .= $this->gate( $item, '<li><a class="imm-tp-tab' . $hl . '" href="' . esc_url( $item['url'] ) . '"' . $this->link_attrs( $item ) . '>' . $icon . $label . $badge . '</a></li>' );
				continue;
			}
			$id    = 'imm-tp-' . $item['id'];
			$rail .= $this->gate( $item, '<li><label class="imm-tp-tab' . $hl . ( $checked ? ' imm-on' : '' ) . '" for="' . esc_attr( $id ) . '">' . $icon . $label . $badge . '</label></li>' );
			$panes .= $this->gate(
				$item,
				'<input class="imm-tp-r imm-sr" type="radio" name="imm-tp" id="' . esc_attr( $id ) . '"' . ( $checked ? ' checked' : '' ) . '>'
				. '<div class="imm-tp-pane" data-title="' . esc_attr( $item['label'] ) . '">' . $this->pane( $item, $children, ! $checked && $this->hybrid() ) . '</div>'
			);
			$first = $first && ! $checked;
			++$n;
		}
		if ( ! $n && ! $rail ) {
			return '<div class="imm-vp"><ul class="imm-level imm-root" role="list">' . $this->items( $items ) . '</ul></div>';
		}
		return '<div class="imm-tp' . ( $tabs ? ' imm-tabs' : '' ) . '"><ul class="imm-tp-rail" role="list">' . $rail . '</ul><div class="imm-tp-panes">' . $panes . '</div></div>';
	}

	/**
	 * Los encabezados de sección no tienen sentido en el rail: sus hijos suben de nivel.
	 *
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	private function flatten_headings( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			if ( 'heading' === $item['type'] ) {
				foreach ( $this->flatten_headings( $item['children'] ) as $child ) {
					$child['_if'] = array_merge( $item['_if'] ?? array(), $child['_if'] ?? array() ); // Las condiciones de la sección siguen valiendo.
					$out[]        = $child;
				}
				continue;
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * @param array<string, mixed>       $item
	 * @param list<array<string, mixed>> $children
	 */
	private function pane( array $item, array $children, bool $defer = false ): string {
		$html = '';
		$end  = 'bottom' === $this->profile['drawer']['view_all_position'];
		if ( $item['view_all'] && self::is_page_url( $item['url'] ) ) {
			$html .= '<a class="imm-tp-all' . ( $end ? ' imm-end' : '' ) . '" href="' . esc_url( $item['url'] ) . '"' . $this->link_attrs( $item ) . '>'
				. esc_html( $this->view_all_label( $item ) ) . $this->icons->use( 'chevron-right' ) . '</a>';
		}
		$loose    = array();
		$sections = '';
		foreach ( $children as $child ) {
			$grand = array_values( array_filter( $child['children'], static fn( $c ) => 'link' === $c['type'] ) );
			if ( ! $grand ) {
				$loose[] = $child;
				continue;
			}
			$title     = '' !== $child['url']
				? '<a href="' . esc_url( $child['url'] ) . '"' . $this->link_attrs( $child ) . '>' . esc_html( $child['label'] ) . $this->icons->use( 'chevron-right' ) . '</a>'
				: esc_html( $child['label'] );
			$sections .= $this->gate( $child, '<section class="imm-tp-sec"><p class="imm-tp-h">' . $title . '</p>' . $this->tiles( $grand ) . '</section>' );
		}
		$body = ( $loose ? '<section class="imm-tp-sec">' . $this->tiles( $loose ) . '</section>' : '' ) . $sections;
		$body = $defer ? '<template class="imm-tpl">' . $body . '</template>' : $body;
		return $end ? $body . $html : $html . $body;
	}

	/** @param list<array<string, mixed>> $items */
	private function tiles( array $items ): string {
		// Con palabras largas («Consultoría», «Electrodomésticos») van menos tarjetas por fila: si no, se parten o se enciman.
		$long = (bool) array_filter( $items, static fn( $i ) => 1 === preg_match( '/[^\s\-\/]{11,}/u', (string) $i['label'] ) );
		$html = '<ul class="imm-tp-grid' . ( $long ? ' imm-long' : '' ) . '" role="list">';
		foreach ( $items as $item ) {
			if ( '' === $item['url'] ) {
				continue;
			}
			if ( '' !== $item['image']['url'] ) {
				$media = '<img class="imm-tp-img" data-src="' . esc_url( $item['image']['url'] ) . '" alt="" width="64" height="64" decoding="async">';
			} elseif ( '' !== $item['icon'] ) {
				$media = '<span class="imm-tp-ph">' . $this->icons->use( $item['icon'] ) . '</span>';
			} else {
				$media = '<span class="imm-tp-ph" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $item['label'], 0, 1 ) ) ) . '</span>';
			}
			$badge = '' !== $item['badge']['text'] ? '<span class="imm-badge imm-badge--' . esc_attr( $item['badge']['style'] ) . '">' . esc_html( $item['badge']['text'] ) . '</span>' : '';
			$html .= $this->gate( $item, '<li><a class="imm-tile" href="' . esc_url( $item['url'] ) . '"' . $this->link_attrs( $item ) . '>' . $media . $badge . '<span class="imm-tile-l">' . esc_html( $item['label'] ) . '</span></a></li>' );
		}
		return $html . '</ul>';
	}

	/**
	 * «Ver todo Celulares» (o con %s en el texto: «Todo en %s»).
	 *
	 * @param array<string, mixed> $item
	 */
	private function view_all_label( array $item ): string {
		$label = (string) $this->profile['drawer']['view_all_label'];
		return str_contains( $label, '%s' ) ? str_replace( '%s', (string) $item['label'], $label ) : trim( $label . ' ' . $item['label'] );
	}

	/** Una URL que lleva a una página (no vacía ni un ancla «#»). */
	private static function is_page_url( string $url ): bool {
		return '' !== $url && '#' !== $url[0];
	}

	/** Flecha de los ítems con submenú según el estilo (ninguna: se oculta con CSS). */
	private function chevron(): string {
		$style = $this->profile['design']['style']['chevron'] ?? 'chevron';
		return $this->icons->use( 'arrow' === $style ? 'arrow-right' : 'chevron-right', 'imm-i imm-chev' );
	}

	/** @param array<string, mixed> $item */
	private function item_inner( array $item ): string {
		$html = '';
		if ( '' !== $item['image']['url'] ) {
			// data-src: la imagen no se descarga hasta que el nivel se muestra.
			$html .= '<img class="imm-img" data-src="' . esc_url( $item['image']['url'] ) . '" alt="" width="32" height="32" decoding="async">';
		} elseif ( '' !== $item['icon'] ) {
			$html .= $this->icons->use( $item['icon'] );
		}
		$html .= '<span class="imm-t">' . esc_html( $item['label'] );
		if ( '' !== $item['description'] ) {
			$html .= '<small>' . esc_html( $item['description'] ) . '</small>';
		}
		$html .= '</span>';
		if ( '' !== $item['badge']['text'] ) {
			$html .= '<span class="imm-badge imm-badge--' . esc_attr( $item['badge']['style'] ) . '">' . esc_html( $item['badge']['text'] ) . '</span>';
		}
		return $html;
	}

	/** @param array<string, mixed> $item */
	private function link_attrs( array $item ): string {
		$rel = trim( (string) $item['rel'] );
		$out = '';
		if ( '_blank' === $item['target'] ) {
			$out .= ' target="_blank"';
			$rel  = trim( $rel . ' noopener' );
		}
		if ( '' !== $rel ) {
			$out .= ' rel="' . esc_attr( implode( ' ', array_unique( explode( ' ', $rel ) ) ) ) . '"';
		}
		$this->labels[ (string) $item['id'] ] = (string) $item['label'];
		return $out . $this->track_attr( $item );
	}

	/**
	 * Identificador del enlace para contar sus clics. Sin analítica no se imprime: en un catálogo de
	 * 1.500 categorías es la cuarta parte del peso del panel (los números no se comprimen).
	 *
	 * @param array<string, mixed> $item
	 */
	private function track_attr( array $item ): string {
		return empty( $this->site['track'] ) ? '' : ' data-imm-id="' . esc_attr( $item['id'] ) . '"';
	}

	// ── Buscador ────────────────────────────────────────────────────────────────────────────────

	private function live_attr(): string {
		$url = (string) ( $this->site['live_url'] ?? '' );
		if ( ! $this->profile['search']['live'] || '' === $url ) {
			return '';
		}
		$product = 'product' === ( $this->site['search_post_type'] ?? '' );
		$conf    = array(
			'u' => $url,
			't' => array(
				'm'  => $this->s( 'En el menú' ),
				'r'  => $this->s( $product ? 'Productos' : 'Resultados' ),
				'a'  => $this->s( 'Ver todos los resultados de «%s»' ),
				'n'  => $this->s( $product ? 'Ningún producto se llama «%s»' : 'No encontramos «%s»' ),
				'e'  => $this->s( 'Explora' ),
				'o'  => $this->s( 'Agotado' ),
				'c1' => $this->s( '1 resultado' ),
				'c'  => $this->s( '%s resultados' ),
			),
		);
		if ( ! $product ) {
			$conf['y'] = (object) ( $this->site['live_types'] ?? array() );
		}
		return ' data-live="' . esc_attr( (string) wp_json_encode( $conf, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '"';
	}

	private function search(): string {
		$s         = $this->profile['search'];
		$post_type = $this->site['search_post_type'] ?? '';
		$hidden    = '' !== $post_type ? '<input type="hidden" name="post_type" value="' . esc_attr( $post_type ) . '">' : '';

		$html  = '<dialog id="imm-search" class="imm-search" popover aria-label="' . esc_attr( $this->s( 'Buscar' ) ) . '"' . ( $s['recent'] ? ' data-recent="1"' : '' ) . $this->live_attr() . $this->cfg_attr() . '>';
		// Marcadores: en cada visita se cambian por el widget de Imagina Search si está activo (Integrations\SmartSearch).
		$html .= SmartSearch::FORM_OPEN . '<form class="imm-s-form" role="search" method="get" action="' . esc_url( $this->site['home_url'] ) . '">' . SmartSearch::FORM_OPEN_END;
		$html .= '<button type="button" class="imm-s-back" popovertarget="imm-search" popovertargetaction="hide" aria-label="' . esc_attr( $this->s( 'Cerrar búsqueda' ) ) . '" data-imm-close>' . $this->icons->use( 'arrow-left' ) . '</button>';
		$html .= SmartSearch::FIELD . '<input class="imm-s-input" type="search" name="s" placeholder="' . esc_attr( $s['placeholder'] ) . '" aria-label="' . esc_attr( $s['placeholder'] ) . '" autocomplete="off" enterkeyhint="search" autofocus>' . $hidden;
		$html .= '<button type="submit" class="imm-s-go" aria-label="' . esc_attr( $this->s( 'Buscar' ) ) . '">' . $this->icons->use( 'search' ) . '</button>' . SmartSearch::FIELD_END;
		$html .= '</form><div class="imm-s-body">';
		if ( $s['recent'] ) {
			$html .= '<section class="imm-s-sec imm-s-recent" hidden><p class="imm-s-h">' . esc_html( $this->s( 'Búsquedas recientes' ) ) . '</p><ul class="imm-chips" role="list"></ul></section>';
		}
		if ( ! empty( $this->site['search_cats'] ) ) {
			$html .= '<section class="imm-s-sec"><p class="imm-s-h">' . esc_html( $this->s( 'Categorías' ) ) . '</p><ul class="imm-s-cats" role="list">';
			foreach ( (array) $this->site['search_cats'] as $c ) {
				$img   = '' !== $c['img'] ? '<img src="' . esc_url( $c['img'] ) . '" alt="" width="150" height="150" loading="lazy" decoding="async">' : '<i aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( (string) $c['name'], 0, 1 ) ) ) . '</i>';
				$html .= '<li><a href="' . esc_url( $c['url'] ) . '">' . $img . '<span>' . esc_html( $c['name'] ) . '</span></a></li>';
			}
			$html .= '</ul></section>';
		}
		if ( $s['popular'] ) {
			$html .= '<section class="imm-s-sec"><p class="imm-s-h">' . esc_html( $this->s( 'Populares' ) ) . '</p><ul class="imm-chips" role="list">';
			foreach ( $s['popular'] as $term ) {
				$args = array( 's' => $term );
				if ( '' !== $post_type ) {
					$args['post_type'] = $post_type;
				}
				$html .= '<li><a href="' . esc_url( add_query_arg( array_map( 'rawurlencode', $args ), $this->site['home_url'] ) ) . '">' . $this->icons->use( 'trending-up' ) . esc_html( $term ) . '</a></li>';
			}
			$html .= '</ul></section>';
		}
		$html .= '</div></dialog>';
		return $html;
	}

	// ── Franja de anuncio ───────────────────────────────────────────────────────────────────────

	/**
	 * Mensaje de la franja que toca ahora: el primero vigente (campañas programadas).
	 *
	 * @param array<string, mixed> $profile
	 * @return array<string, mixed>|null
	 */
	public static function announcement( array $profile, int $now ): ?array {
		foreach ( $profile['announce']['enabled'] ? $profile['announce']['items'] : array() as $m ) {
			if ( '' !== $m['text'] && Schedule::active( $m, $now ) ) {
				return $m;
			}
		}
		return null;
	}

	/**
	 * ¿Encima de la barra superior? Solo con ella activa; la isla flotante no lleva nada encima.
	 *
	 * @param array<string, mixed> $profile
	 */
	public static function announce_above( array $profile ): bool {
		return 'above' === $profile['announce']['place'] && $profile['app_bar']['enabled'] && 'floating' !== $profile['app_bar']['shape'];
	}

	/** Franja de anuncio: el botón de cerrar y la cuenta regresiva solo funcionan con JS (announce.js). */
	private function announce(): string {
		$m = self::announcement( $this->profile, $this->now() );
		if ( null === $m ) {
			return '';
		}
		$end  = $m['countdown'] ? Schedule::ts( (string) $m['to'] ) : 0;
		$body = ( '' !== $m['icon'] ? $this->icons->inline( $m['icon'] ) : '' ) . '<span>' . esc_html( $m['text'] ) . '</span>' . ( $end > 0 ? '<b data-end="' . $end . '" role="timer"></b>' : '' );
		$html = '<div class="imm-ann" data-imm-ann="' . esc_attr( (string) ( $this->site['announce_key'] ?? self::announce_key( $m ) ) ) . '" role="region" aria-label="' . esc_attr( $this->s( 'Anuncio' ) ) . '">';
		if ( '' !== $m['url'] ) {
			$item  = array( 'id' => 'ann_' . $m['id'] );
			$this->labels[ $item['id'] ] = (string) $m['text'];
			$html .= '<a class="imm-ann-m" href="' . esc_url( SourceResolver::absolute( (string) $m['url'] ) ) . '"' . $this->track_attr( $item ) . '>' . $body . '</a>';
		} else {
			$html .= '<p class="imm-ann-m">' . $body . '</p>';
		}
		if ( $this->profile['announce']['close'] ) {
			$html .= '<button type="button" class="imm-ann-x" hidden aria-label="' . esc_attr( $this->s( 'Cerrar anuncio' ) ) . '">' . $this->icons->inline( 'x' ) . '</button>';
		}
		return $html . '</div>';
	}

	/**
	 * Clave del mensaje cerrado (localStorage): otro mensaje vuelve a mostrar la franja.
	 *
	 * @param array<string, mixed> $m
	 */
	public static function announce_key( array $m ): string {
		return substr( md5( $m['id'] . '|' . $m['text'] . '|' . $m['from'] . '|' . $m['to'] ), 0, 8 );
	}

	// ── Barra superior móvil ────────────────────────────────────────────────────────────────────

	/**
	 * Barra superior tipo app (Amazon, Mercado Libre): se imprime al inicio del <body> y con los
	 * iconos en línea, para verse en el primer pintado. Su alto queda reservado en el CSS crítico
	 * (CLS = 0). Los botones abren el panel y el buscador con popovertarget (sin JS).
	 */
	private function app_bar(): string {
		$a      = $this->profile['app_bar'];
		$inline = $a['search'] && 'inline' === $a['layout'];
		// En una fila no hay fila de arriba que esconder: al bajar se oculta toda.
		$keep  = 'top' === $a['hide_on_scroll'] && $a['search'] && ! $inline;
		$class = 'imm-appbar' . ( $keep ? ' imm-ab-keep' : '' ) . ( $inline ? ' imm-ab-inline' : ( 'center' === $a['logo_align'] ? ' imm-ab-center' : '' ) );
		$html  = '<div class="' . $class . '" role="navigation" aria-label="' . esc_attr( $this->s( 'Barra superior' ) ) . '"' . ( 'none' !== $a['hide_on_scroll'] ? ' data-hide-scroll' : '' ) . '><div class="imm-ab-row">';
		if ( $this->profile['drawer']['enabled'] ) {
			$html .= '<button type="button" class="imm-ab-btn" popovertarget="imm-drawer" aria-controls="imm-drawer" aria-expanded="false" aria-label="' . esc_attr( $this->s( 'Abrir menú' ) ) . '" data-imm-open>' . $this->icons->inline( $this->profile['trigger']['icon'] ) . '</button>';
		}
		// Imagen propia de la barra, o el logo del sitio; sin imagen, el nombre. Su tamaño lo fija el
		// CSS (alto y ancho máximo con !important: un tema o un plugin de imágenes no la agranda).
		$src   = '' !== $a['logo_image']['url'] ? $a['logo_image']['url'] : (string) ( $this->site['logo'] ?? '' );
		$logo  = $a['logo'] && '' !== $src
			? '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $this->site['name'] ) . '" height="' . (int) $a['logo_height'] . '" decoding="async">'
			: esc_html( $this->site['name'] );
		$field = $a['search'] ? '<div class="imm-ab-search"><button type="button" class="imm-ab-field" popovertarget="imm-search" data-imm-search>' . $this->icons->inline( 'search' ) . '<span>' . esc_html( $this->profile['search']['placeholder'] ) . '</span></button></div>' : '';
		// En una fila el campo ocupa el hueco entre el logo y los botones; si no, va debajo.
		$html .= '<a class="imm-ab-logo" href="' . esc_url( $this->site['home_url'] ) . '">' . $logo . '</a>' . ( $inline ? $field : '<span class="imm-ab-sp"></span>' );
		foreach ( $a['actions'] as $action ) {
			$html .= $this->app_bar_action( $action );
		}
		$html .= '</div>' . ( $inline ? '' : $field );
		return $html . '</div>';
	}

	/** Nombre de cada acción para los lectores de pantalla (los iconos sin etiqueta propia). */
	private const AB_NAMES = array(
		'search'   => 'Buscar',
		'account'  => 'Mi cuenta',
		'cart'     => 'Carrito',
		'wishlist' => 'Favoritos',
		'whatsapp' => 'WhatsApp',
		'phone'    => 'Llamar',
	);

	/** Icono por defecto de cada acción (si se dejó vacío). */
	private const AB_ICONS = array(
		'link'     => 'arrow-up-right',
		'search'   => 'search',
		'account'  => 'user-round',
		'cart'     => 'shopping-cart',
		'wishlist' => 'heart',
		'whatsapp' => 'si-whatsapp',
		'phone'    => 'phone',
	);

	/**
	 * Botón de la derecha de la barra superior: un icono (con nombre para el lector de pantalla) o un
	 * botón con texto («Cotizar», «Agendar»). Sin destino (sin WooCommerce, sin número…) no se muestra.
	 *
	 * @param array<string, mixed> $action
	 */
	private function app_bar_action( array $action ): string {
		$type   = (string) $action['action'];
		$label  = '' !== (string) $action['label'] ? (string) $action['label'] : $this->s( self::AB_NAMES[ $type ] ?? (string) $this->site['name'] );
		$button = 'button' === $action['style'] && '' !== (string) $action['label'];
		$icon   = $this->icons->inline( (string) $action['icon'] );
		if ( '' === $icon && ! $button ) {
			$icon = $this->icons->inline( self::AB_ICONS[ $type ] ?? 'star' );
		}
		$count = 'cart' === $type || 'wishlist' === $type;
		$badge = $count ? '<span class="imm-badge imm-bb-badge" data-imm-count="' . $type . '" hidden></span>' : '';
		// Con contador, el nombre va como texto oculto: un aria-label taparía el número.
		$attrs = ' class="imm-ab-btn' . ( $button ? ' imm-ab-cta' : '' ) . '"' . ( $button || $count ? '' : ' aria-label="' . esc_attr( $label ) . '"' );
		$inner = $icon . ( $button ? '<span>' . esc_html( $label ) . '</span>' : ( $count ? self::sr( $label ) : '' ) ) . $badge;
		$url   = (string) $action['url'];
		$extra = '';
		switch ( $type ) {
			case 'search':
				return '<button type="button"' . $attrs . ' popovertarget="imm-search" data-imm-search>' . $inner . '</button>';
			case 'account':
				$url = (string) ( $this->site['account_url'] ?? '' );
				break;
			case 'cart':
				$url   = (string) ( $this->site['cart_url'] ?? '' );
				$extra = $this->cart_attr();
				break;
			case 'wishlist':
				$url = '' !== $url ? SourceResolver::absolute( $url ) : (string) ( $this->site['wishlist_url'] ?? '' );
				break;
			case 'whatsapp':
				$url   = $this->whatsapp_link( $url );
				$extra = ' target="_blank" rel="noopener"';
				break;
			case 'phone':
				$url = $this->phone( $url );
				return '' !== $url ? '<a' . $attrs . ' href="' . esc_url( 'tel:' . $url, array( 'tel' ) ) . '">' . $inner . '</a>' : '';
			default:
				$url = '' !== $url ? SourceResolver::absolute( $url ) : '';
		}
		return '' !== $url ? '<a' . $attrs . ' href="' . esc_url( $url ) . '"' . $extra . '>' . $inner . '</a>' : '';
	}

	// ── Ficha de producto ───────────────────────────────────────────────────────────────────────

	/**
	 * ¿Cabecera transparente sobre las fotos? Reemplaza a la barra superior en la ficha, así que
	 * solo con ella activa (la cabecera del tema ya está oculta y la galería queda arriba).
	 *
	 * @param array<string, mixed> $profile
	 */
	public static function product_head_on( array $profile ): bool {
		return ! empty( $profile['product']['enabled'] ) && 'transparent' === $profile['product']['header'] && ! empty( $profile['app_bar']['enabled'] );
	}

	/** Enlace de WhatsApp de la ficha: el número propio o el del panel, con el mensaje del producto. */
	private function product_whatsapp(): string {
		$p      = $this->profile['product'];
		$number = '' !== $p['whatsapp'] ? $p['whatsapp'] : (string) $this->profile['drawer']['whatsapp']['number'];
		// {titulo} y {url} se cambian en cada visita por el producto (Frontend::finish).
		return '' !== $number ? self::whatsapp_url( $number, (string) $p['message'] ) : '';
	}

	/**
	 * Barra de compra (Amazon, Mercado Libre, Temu): iconos, precio y uno o dos botones. Sin JS los
	 * botones son enlaces reales: añadir al carrito (?add-to-cart) o ir al formulario si hay que
	 * elegir talla o color; con JS usan el formulario de la ficha (product.js).
	 */
	private function buy_bar(): string {
		$p     = $this->profile['product'];
		$wa    = $this->product_whatsapp();
		$html  = '<div class="imm-buy imm-buy--' . esc_attr( $p['shape'] ) . ' imm-buy--' . esc_attr( $p['bar'] ) . ( $p['price'] && 'none' !== $p['second'] ? ' imm-buy--full' : '' ) . self::P_STATE . '" data-imm-product data-mode="' . esc_attr( $p['bar'] ) . '"' . $this->sheet_attr() . ' role="region" aria-label="' . esc_attr( $this->s( 'Comprar' ) ) . '"><div class="imm-buy-row">';
		foreach ( $p['icons'] as $icon ) {
			$html .= $this->buy_icon( (string) $icon, $wa );
		}
		if ( $p['price'] || $p['low_stock'] ) {
			$left  = $p['low_stock'] ? self::P_LEFT_ON . '<small class="imm-buy-q">' . esc_html( $this->s( 'Quedan %s' ) ) . '</small>' . self::P_LEFT_OFF . self::P_LAST_ON . '<small class="imm-buy-q">' . esc_html( $this->s( 'Última unidad' ) ) . '</small>' . self::P_LAST_OFF : '';
			$html .= '<div class="imm-buy-price">' . ( $p['price'] ? self::P_FROM_ON . esc_html( $this->s( 'Desde %s' ) ) . self::P_FROM_OFF . self::P_PRICE : '' ) . $left . '</div>';
		}
		$html .= '<div class="imm-buy-btns">';
		if ( 'whatsapp' === $p['second'] && '' !== $wa ) {
			$html .= '<a class="imm-buy-b imm-buy-wa" href="' . esc_url( $wa ) . '" target="_blank" rel="noopener">' . $this->icons->use( 'si-whatsapp' ) . '<span>WhatsApp</span></a>';
		} elseif ( 'buy_now' === $p['second'] ) {
			$html .= self::P_BUY_ON . '<a class="imm-buy-b imm-buy-2" href="' . self::P_BUY . '" rel="nofollow" data-imm-buy>' . esc_html( $p['buy_label'] ) . '</a>' . self::P_BUY_OFF;
		}
		$html .= self::P_ADD_ON . '<a class="imm-buy-b imm-buy-1" href="' . self::P_ADD . '" rel="nofollow" data-imm-add>' . esc_html( $p['add_label'] ) . '</a>' . self::P_ADD_OFF;
		// Agotado: en lugar del botón (se deja uno de los dos en cada visita).
		$html .= self::P_OOS_ON . '<span class="imm-buy-b imm-buy-1" aria-disabled="true">' . esc_html( $this->s( 'Agotado' ) ) . '</span>' . self::P_OOS_OFF;
		return $html . '</div></div></div>';
	}

	/** Textos de la hoja de opciones (talla, color y cantidad), si el perfil la usa. */
	private function sheet_attr(): string {
		if ( ! $this->profile['product']['sheet'] ) {
			return '';
		}
		$texts = array(
			't' => $this->s( 'Elige tus opciones' ),
			'c' => $this->s( 'Cerrar' ),
			'e' => $this->s( 'Elige una opción' ),
			'p' => $this->s( 'Más' ),
			'm' => $this->s( 'Menos' ),
		);
		return ' data-sheet="' . esc_attr( (string) wp_json_encode( $texts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '"';
	}

	private function buy_icon( string $icon, string $wa ): string {
		$a = static fn( string $href, string $label, string $svg, string $extra = '' ) => '<a class="imm-buy-ic" href="' . esc_url( $href ) . '"' . $extra . '>' . self::sr( $label ) . $svg . '</a>';
		switch ( $icon ) {
			case 'whatsapp':
				return '' !== $wa ? $a( $wa, 'WhatsApp', $this->icons->use( 'si-whatsapp' ), ' target="_blank" rel="noopener"' ) : '';
			case 'cart':
				return $a( (string) $this->site['cart_url'], $this->s( 'Carrito' ), $this->icons->use( 'shopping-cart' ) . '<span class="imm-badge imm-bb-badge" data-imm-count="cart" hidden></span>', $this->cart_attr() );
			case 'wishlist':
				$url = (string) ( $this->site['wishlist_url'] ?? '' );
				return '' !== $url ? $a( $url, $this->s( 'Favoritos' ), $this->icons->use( 'heart' ) . '<span class="imm-badge imm-bb-badge" data-imm-count="wishlist" hidden></span>' ) : '';
			case 'share':
				// Solo con JS (Web Share o copiar el enlace): sin él no hace nada, así que va oculto.
				return '<button type="button" class="imm-buy-ic" data-imm-share hidden aria-label="' . esc_attr( $this->s( 'Compartir' ) ) . '">' . $this->icons->use( 'share-2' ) . '</button>';
			case 'home':
				return $a( (string) $this->site['home_url'], $this->s( 'Inicio' ), $this->icons->use( 'house' ) );
		}
		return '';
	}

	/**
	 * Cabecera de la ficha sobre las fotos (Mercado Libre, AliExpress, Temu): botones en círculos
	 * claros; al bajar se vuelve sólida con el nombre del producto (product.js). Va al inicio del
	 * <body> con los iconos en línea, como la barra superior a la que reemplaza en la ficha.
	 */
	private function product_head(): string {
		$p    = $this->profile['product'];
		$btn  = static fn( string $tag, string $attrs, string $svg ) => '<' . $tag . ' class="imm-ph-btn"' . $attrs . '>' . $svg . '</' . $tag . '>';
		$html = '<div class="imm-ph" data-imm-ph role="navigation" aria-label="' . esc_attr( $this->s( 'Producto' ) ) . '">';
		// Sin JS vuelve a la categoría del producto; con JS, a la página anterior si es del sitio.
		$html .= $btn( 'a', ' href="' . self::P_BACK . '" data-imm-back aria-label="' . esc_attr( $this->s( 'Volver' ) ) . '"', $this->icons->inline( 'arrow-left' ) );
		$html .= '<span class="imm-ph-t">' . ( $p['title'] ? self::P_TITLE : '' ) . '</span>';
		$html .= $btn( 'button', ' type="button" popovertarget="imm-search" data-imm-search aria-label="' . esc_attr( $this->s( 'Buscar' ) ) . '"', $this->icons->inline( 'search' ) );
		if ( $p['share'] ) {
			$html .= $btn( 'button', ' type="button" data-imm-share hidden aria-label="' . esc_attr( $this->s( 'Compartir' ) ) . '"', $this->icons->inline( 'share-2' ) );
		}
		$html .= $btn( 'a', ' href="' . esc_url( (string) $this->site['cart_url'] ) . '"' . $this->cart_attr(), self::sr( $this->s( 'Carrito' ) ) . $this->icons->inline( 'shopping-cart' ) . '<span class="imm-badge imm-bb-badge" data-imm-count="cart" hidden></span>' );
		if ( $this->profile['drawer']['enabled'] ) {
			$html .= $btn( 'button', ' type="button" popovertarget="imm-drawer" aria-controls="imm-drawer" aria-expanded="false" aria-label="' . esc_attr( $this->s( 'Abrir menú' ) ) . '" data-imm-open', $this->icons->inline( $this->profile['trigger']['icon'] ) );
		}
		return $html . '</div>';
	}

	/**
	 * ¿El listado de categoría muestra algo? (subcategorías o la barra)
	 *
	 * @param array<string, mixed> $profile
	 */
	public static function listing_on( array $profile ): bool {
		$l = $profile['listing'];
		return $l['enabled'] && ( $l['subcats'] || $l['quick'] || ( 'none' !== $l['bar'] && ( $l['sort'] || 'none' !== $l['filter'] ) ) );
	}

	/**
	 * Listado de una categoría: subcategorías con foto (AliExpress, Temu) y una barra de Ordenar /
	 * Filtrar (Mercado Libre, Shein). Aquí solo lo que no depende de la página: los textos, los
	 * iconos y los paneles. Las subcategorías, el orden actual y los números van en cada visita.
	 */
	private function listing(): string {
		$l     = $this->profile['listing'];
		$x     = $this->icons->inline( 'x' );
		$class = 'imm-lst imm-lst--' . str_replace( '_', '-', $l['style'] ) . ( 'md' !== $l['size'] ? ' imm-lst--' . $l['size'] : '' );
		$bar   = 'none' !== $l['bar'] && ( $l['sort'] || 'none' !== $l['filter'] );
		$html  = '<div class="' . esc_attr( $class ) . '" data-imm-listing' . ( $bar && $l['sticky'] && 'floating' !== $l['bar'] ? ' data-sticky' : '' ) . '>';
		if ( $l['subcats'] ) {
			$html .= self::L_NAV_ON . '<nav class="imm-sub" aria-label="' . esc_attr( $this->s( 'Subcategorías' ) ) . '">';
			if ( $l['all'] ) {
				// «Todo»: la categoría que se ve (marcada) o, si se muestran las de su nivel, la de arriba.
				$img   = 'chips' === $l['style'] ? '' : '<span class="imm-sub-img" aria-hidden="true">' . $this->icons->inline( 'layout-grid' ) . '</span>';
				$html .= self::L_ALL_ON . '<a class="imm-sub-i imm-sub-all" href="' . self::L_ALL_URL . '"' . self::L_ALL_CUR . '>' . $img . '<span class="imm-sub-t">' . esc_html( $this->s( 'Todo' ) ) . '</span></a>' . self::L_ALL_OFF;
			}
			$html .= self::L_SUBS . '</nav>' . self::L_NAV_OFF;
		}
		if ( $bar ) {
			$html .= self::L_BAR_ON . '<div class="imm-lbar-w"><div class="imm-lbar imm-lbar--' . esc_attr( $l['bar'] ) . '" data-imm-lbar role="region" aria-label="' . esc_attr( $this->s( 'Ordenar y filtrar' ) ) . '">';
			$html .= '<span class="imm-lbar-n">' . ( $l['results'] ? self::L_ONE_ON . esc_html( $this->s( '1 resultado' ) ) . self::L_ONE_OFF . self::L_MANY_ON . esc_html( $this->s( '%s resultados' ) ) . self::L_MANY_OFF : '' ) . '</span>';
			if ( $l['columns'] && 'floating' !== $l['bar'] ) {
				// Solo con JS: aparece cuando encuentra la lista de productos.
				$html .= '<button type="button" class="imm-lbar-b imm-lbar-g" data-imm-cols hidden aria-pressed="false" aria-label="' . esc_attr( $this->s( 'Ver en una columna' ) ) . '">' . $this->icons->inline( 'rows-2' ) . '</button>';
			}
			if ( $l['sort'] ) {
				$html .= '<button type="button" class="imm-lbar-b" popovertarget="imm-sort" aria-haspopup="dialog">' . $this->icons->inline( 'arrow-up-down' ) . '<span class="imm-lbar-l">' . esc_html( $this->s( 'Ordenar' ) ) . '</span></button>';
			}
			if ( 'site' === $l['filter'] ) {
				// Solo con JS (mueve los filtros de la tienda a su panel): aparece cuando los encuentra.
				$html .= '<button type="button" class="imm-lbar-b" popovertarget="imm-filters" aria-haspopup="dialog" data-imm-filter hidden>' . $this->icons->inline( 'sliders-horizontal' ) . '<span class="imm-lbar-l">' . esc_html( $this->s( 'Filtrar' ) ) . '</span>' . self::L_FCOUNT . '</button>';
			}
			$html .= '</div></div>';
			$close = static fn( string $id, string $label ) => '<button type="button" class="imm-sheet-x" popovertarget="' . $id . '" popovertargetaction="hide" aria-label="' . esc_attr( $label ) . '">' . $x . '</button>';
			if ( $l['sort'] ) {
				$html .= '<div popover id="imm-sort" class="imm-sheet" role="dialog" aria-label="' . esc_attr( $this->s( 'Ordenar por' ) ) . '"><div class="imm-sheet-h">' . esc_html( $this->s( 'Ordenar por' ) ) . $close( 'imm-sort', $this->s( 'Cerrar' ) ) . '</div><nav class="imm-sort">' . self::L_SORT . '</nav>' . self::L_CHECK_ON . $this->icons->inline( 'check' ) . self::L_CHECK_OFF . '</div>';
			}
			if ( 'site' === $l['filter'] ) {
				$sel   = (string) $l['filter_selector'];
				$html .= '<div popover id="imm-filters" class="imm-sheet imm-fsheet" role="dialog" aria-label="' . esc_attr( $this->s( 'Filtrar' ) ) . '" data-imm-fsheet' . ( '' !== $sel ? ' data-sel="' . esc_attr( $sel ) . '"' : '' ) . '><div class="imm-sheet-h">' . esc_html( $this->s( 'Filtrar' ) ) . $close( 'imm-filters', $this->s( 'Cerrar' ) ) . '</div><div class="imm-fsheet-b"></div><div class="imm-fsheet-f"><button type="button" class="imm-fsheet-ok" popovertarget="imm-filters" popovertargetaction="hide">' . esc_html( $this->s( 'Ver resultados' ) ) . '</button></div></div>';
			}
			$html .= self::L_BAR_OFF;
		}
		if ( $l['quick'] || $l['chips'] ) {
			$texts = array( $this->s( 'En oferta' ), $this->s( 'Disponibles' ), $this->s( 'Quitar todo' ), $this->s( 'Quitar filtro: %s' ), $this->s( 'Desde %s' ), $this->s( 'Hasta %s' ), $this->s( '%s estrellas' ) );
			$html .= self::L_QUICK_ON . '<nav class="imm-sub imm-q" aria-label="' . esc_attr( $this->s( 'Filtros rápidos' ) ) . '">' . self::L_QUICK . '</nav>'
				. self::L_QT_ON . implode( "\n", array_map( 'esc_html', $texts ) ) . "\n" . $x . self::L_QT_OFF . self::L_QUICK_OFF;
		}
		return $html . '</div>';
	}

	/**
	 * Página «Todas las categorías» (AliExpress, Temu): el envoltorio y los textos; las categorías
	 * salen en cada visita del mapa compilado. Sin JS: radios y CSS cambian de categoría.
	 */
	private function catalog(): string {
		$c   = $this->profile['catalog'];
		$top = '';
		$by  = '';
		if ( $c['search'] ) {
			$top .= '<button type="button" class="imm-cat-s" popovertarget="imm-search" data-imm-search>' . $this->icons->inline( 'search' ) . '<span>' . esc_html( $this->profile['search']['placeholder'] ) . '</span></button>';
		}
		foreach ( $c['banners'] as $b ) {
			if ( ! Schedule::active( $b, $this->now() ) ) {
				continue;
			}
			// La URL guardada puede ser de un tamaño reducido: la proporción es la misma.
			$size = $this->site['image_sizes'][ (int) $b['image']['id'] ] ?? array();
			$img  = '<img src="' . esc_url( $b['image']['url'] ) . '" alt="' . esc_attr( $b['alt'] ) . '"' . ( $size ? ' width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"' : '' ) . ' decoding="async"' . ( $b['term'] > 0 ? ' loading="lazy"' : '' ) . '>';
			$html = '' !== $b['url'] ? '<a class="imm-cat-bn" href="' . esc_url( SourceResolver::absolute( $b['url'] ) ) . '">' . $img . '</a>' : '<span class="imm-cat-bn">' . $img . '</span>';
			if ( $b['term'] > 0 ) {
				$by .= '<!--imm:cb:' . (int) $b['term'] . '-->' . $html . '<!--/imm:cb-->';
			} else {
				$top .= $html;
			}
		}
		return '<div data-imm-catalog>' . $top . '<div class="imm-cat imm-cat--' . esc_attr( $c['layout'] ) . '" role="group" aria-label="' . esc_attr( $this->s( 'Categorías' ) ) . '">' . self::C_BODY . '</div></div>' . $by
			. self::C_ALL_ON . esc_html( $this->s( 'Ver todo' ) ) . self::C_ALL_OFF . self::C_CHEV_ON . $this->icons->inline( 'chevron-right' ) . self::C_CHEV_OFF;
	}

	// ── Barra inferior ──────────────────────────────────────────────────────────────────────────

	private function bottom_bar(): string {
		$b     = $this->profile['bottom_bar'];
		$class = 'imm-bbar imm-bb--' . $b['shape'] . ' imm-bb-ind--' . $b['indicator'] . ' imm-bb-st--' . $b['style'] . ( $b['blur'] ? ' imm-bb--blur' : '' );
		$html  = '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $this->s( 'Navegación inferior' ) ) . '"' . ( $b['hide_on_scroll'] ? ' data-hide-scroll' : '' ) . $this->cfg_attr() . '><ul role="list">';
		foreach ( $b['items'] as $item ) {
			$inner = $this->bottom_item( $item );
			if ( '' !== $inner ) {
				$html .= '<li' . ( $item['prominent'] ? ' class="imm-bb-main"' : '' ) . '>' . $inner . '</li>';
			}
		}
		return $html . '</ul></nav>';
	}

	/** @param array<string, mixed> $item */
	private function bottom_item( array $item ): string {
		$inner = '<span class="imm-bb-ic">' . $this->icons->use( $item['icon'] ) . $this->bottom_badge( $item ) . '</span><span class="imm-bb-l">' . esc_html( $item['label'] ) . '</span>';
		$attrs = ' class="imm-bb-it"' . $this->track_attr( $item );
		$this->labels[ (string) $item['id'] ] = (string) $item['label'];

		switch ( $item['action'] ) {
			case 'drawer':
				if ( ! $this->profile['drawer']['enabled'] ) {
					return '';
				}
				return '<button type="button"' . $attrs . ' popovertarget="imm-drawer" aria-controls="imm-drawer" aria-expanded="false" data-imm-open>' . $inner . '</button>';
			case 'search':
				return '<button type="button"' . $attrs . ' popovertarget="imm-search" data-imm-search>' . $inner . '</button>';
			case 'submenu':
				return $this->submenu_button( $item, $attrs, $inner );
			case 'share':
				// Sin JS (o sin el menú de compartir del celular) queda el enlace para enviarla por WhatsApp.
				return '<a' . $attrs . ' href="' . esc_url( 'https://wa.me/?text=' . self::PAGE_URL_TOKEN ) . '" target="_blank" rel="noopener nofollow" data-imm-do="share" data-ok="' . esc_attr( $this->s( 'Enlace copiado' ) ) . '">' . $inner . '</a>';
			case 'top':
				return '<a' . $attrs . ' href="#" data-imm-do="top">' . $inner . '</a>';
			case 'categories':
				// La página de categorías (Página de categorías → Crear la página); sin ella, no se muestra.
				$url = (string) ( $this->site['catalog_url'] ?? '' );
				if ( '' === $url ) {
					return '';
				}
				break;
			case 'cart':
				$url    = (string) ( $this->site['cart_url'] ?? '' );
				$attrs .= '' !== $url ? $this->cart_attr() : '';
				break;
			case 'account':
				$url = (string) ( $this->site['account_url'] ?? '' );
				break;
			case 'wishlist':
				// Página de favoritos de YITH o TI Wishlist; si se escribió un enlace, manda ese.
				$url = '' !== (string) $item['url'] ? SourceResolver::absolute( (string) $item['url'] ) : (string) ( $this->site['wishlist_url'] ?? '' );
				if ( '' === $url ) {
					return ''; // Sin plugin de favoritos (o sin su página): el ítem no se muestra.
				}
				break;
			case 'whatsapp':
				$url = $this->whatsapp_link( (string) $item['url'] );
				return '' === $url ? '' : '<a' . $attrs . ' href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $inner . '</a>';
			case 'phone':
				$url = $this->phone( (string) $item['url'] );
				return '' === $url ? '' : '<a' . $attrs . ' href="' . esc_url( 'tel:' . $url, array( 'tel' ) ) . '">' . $inner . '</a>';
			default:
				$url = SourceResolver::absolute( (string) $item['url'] );
		}
		if ( '' === $url ) {
			$url = $this->site['home_url'];
		}
		return '<a' . $attrs . ' href="' . esc_url( $url ) . '">' . $inner . '</a>';
	}

	/**
	 * Acceso que abre el panel en una categoría. Sin JS (o si no tiene submenú) lleva a su página; si
	 * no tiene página, abre el panel desde el inicio.
	 *
	 * @param array<string, mixed> $item
	 */
	private function submenu_button( array $item, string $attrs, string $inner ): string {
		$path = '' !== $item['target'] ? $this->path_to( $this->tree, (string) $item['target'] ) : array();
		$last = end( $path );
		if ( ! $last ) {
			return ''; // Ya no está en el menú (o solo lo ven algunos roles).
		}
		$url = (string) $last['url'];
		if ( $last['children'] && $this->profile['drawer']['enabled'] ) {
			// En dos columnas se abre la pestaña de su primer nivel; en catálogos grandes, del tercer nivel en adelante llega al abrir.
			$panes  = in_array( $this->profile['drawer']['submenu_mode'], array( 'two_pane', 'tabs' ), true );
			$open   = $path[ $panes ? 0 : min( 1, count( $path ) - 1 ) ];
			$attrs .= ' data-imm-open="' . esc_attr( (string) $open['id'] ) . '" aria-haspopup="dialog"';
			if ( '' === $url ) {
				return '<button type="button"' . $attrs . ' popovertarget="imm-drawer" aria-controls="imm-drawer" aria-expanded="false">' . $inner . '</button>';
			}
		}
		return '' !== $url ? '<a' . $attrs . ' href="' . esc_url( $url ) . '">' . $inner . '</a>' : '';
	}

	/**
	 * Ítems desde el primer nivel hasta el buscado (los encabezados no cuentan: no son un nivel).
	 *
	 * @param list<array<string, mixed>> $items
	 * @param list<array<string, mixed>> $path
	 * @return list<array<string, mixed>>
	 */
	private function path_to( array $items, string $id, array $path = array() ): array {
		foreach ( $items as $item ) {
			$here = 'heading' === $item['type'] ? $path : array_merge( $path, array( $item ) );
			if ( $id === (string) $item['id'] && 'link' === $item['type'] ) {
				return $here;
			}
			$found = $this->path_to( $item['children'], $id, $here );
			if ( $found ) {
				return $found;
			}
		}
		return array();
	}

	/** El carrito de las barras se abre en una hoja (cart.js, con la Store API de WooCommerce). */
	private function cart_attr(): string {
		$api = (string) ( $this->site['cart_api'] ?? '' );
		if ( ! $this->profile['cart']['mini'] || '' === $api ) {
			return '';
		}
		$conf = array(
			'u' => $api,
			'c' => (string) ( $this->site['checkout_url'] ?? '' ),
			'i' => empty( $this->site['cart_tax'] ) ? 0 : 1,
			't' => array(
				't' => $this->s( 'Tu carrito' ),
				'x' => $this->s( 'Cerrar' ),
				'e' => $this->s( 'Tu carrito está vacío' ),
				'k' => $this->s( 'Seguir comprando' ),
				's' => $this->s( 'Subtotal' ),
				'd' => $this->s( 'Descuento' ),
				'v' => $this->s( 'Ver carrito' ),
				'p' => $this->s( 'Ir a pagar' ),
				'q' => $this->s( 'Quitar' ),
				'm' => $this->s( 'Menos' ),
				'a' => $this->s( 'Más' ),
				'l' => $this->s( 'Cargando…' ),
				'f' => $this->s( 'No se pudo cambiar. Inténtalo de nuevo.' ),
			),
		);
		return ' data-imm-do="cart" data-imm-cart="' . esc_attr( (string) wp_json_encode( $conf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '"';
	}

	/** @param array<string, mixed> $item */
	private function bottom_badge( array $item ): string {
		if ( 'cart' === $item['badge'] || ( 'cart' === $item['action'] && 'none' !== $item['badge'] ) ) {
			return '<span class="imm-badge imm-bb-badge" data-imm-count="cart" hidden></span>';
		}
		if ( 'wishlist' === $item['badge'] || ( 'wishlist' === $item['action'] && 'none' !== $item['badge'] ) ) {
			return '<span class="imm-badge imm-bb-badge" data-imm-count="wishlist" hidden></span>';
		}
		if ( 'custom' === $item['badge'] && '' !== $item['badge_text'] ) {
			return '<span class="imm-badge imm-bb-badge">' . esc_html( $item['badge_text'] ) . '</span>';
		}
		return '';
	}

	/** Teléfono de un botón; vacío, el de «Llamar» del panel. */
	private function phone( string $number ): string {
		return '' !== $number ? $number : (string) $this->profile['drawer']['call']['number'];
	}

	/** Enlace a un número de WhatsApp; vacío, el del panel. Sin ninguno, sin botón. */
	private function whatsapp_link( string $number ): string {
		$number = '' !== $number ? $number : (string) $this->profile['drawer']['whatsapp']['number'];
		return '' !== $number ? self::whatsapp_url( $number, '' ) : '';
	}

	public static function whatsapp_url( string $number, string $message ): string {
		$number = preg_replace( '/[^0-9]/', '', $number ) ?? '';
		$url    = 'https://wa.me/' . $number;
		return '' !== $message ? $url . '?text=' . rawurlencode( $message ) : $url;
	}

	/** Texto solo para lectores de pantalla. */
	private static function sr( string $text ): string {
		return '<span class="imm-sr">' . esc_html( $text ) . '</span> ';
	}

	/** @param array<string, string> $attrs */
	private static function attrs( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $key => $value ) {
			$out .= ' ' . $key . '="' . esc_attr( $value ) . '"';
		}
		return $out;
	}
}
