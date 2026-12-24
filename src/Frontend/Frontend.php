<?php
declare(strict_types=1);

namespace ImaginaMenu\Frontend;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Compiler\Compiler;
use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Compiler\Storage;
use ImaginaMenu\Core\Health;
use ImaginaMenu\Core\Plugin;
use ImaginaMenu\Integrations\Currency;
use ImaginaMenu\Integrations\Languages;
use ImaginaMenu\Integrations\SmartSearch;

/**
 * Lo que corre en cada visita. Presupuesto: < 1 ms, 0 consultas propias.
 *
 * 1. template_redirect: carga la configuración compilada (un include que vive en OPcache) y elige el perfil.
 * 2. wp_head: CSS crítico inline (tokens, botón, barra inferior, reserva de espacio).
 * 3. wp_footer: HTML ya renderizado + CSS completo (no bloquea: está al final del body) + módulo JS.
 */
final class Frontend {

	/** @var array<string, mixed>|null|false false = aún no se cargó. */
	private static array|null|false $config = false;

	/** @var array<string, mixed>|null */
	private static ?array $profile = null;

	private static bool $show_bbar = false;

	/** Ficha de producto con el módulo activo (barra de compra o cabecera sobre las fotos). */
	private static bool $product = false;

	private static bool $product_css_done = false;

	/** Listado de categoría (o la tienda) con el módulo activo. */
	private static bool $listing = false;

	/** Barra de acción que toca en esta página (-1: ninguna). */
	private static int $action = -1;

	/** Secciones a un toque que tocan en esta página (-1: ninguna). */
	private static int $section = -1;

	private static bool $preview = false;

	/** @var array{0: list<string>, 1: list<string>}|null Página que se ve y su sección, para marcarlas en el menú. */
	private static ?array $here = null;

	/** La barra superior ya se imprimió al inicio del <body>. */
	private static bool $appbar_done = false;

	public static function boot(): void {
		if ( is_admin() ) {
			return;
		}
		if ( defined( 'IMM_DISABLE' ) && IMM_DISABLE ) {
			foreach ( array( 'imagina_menu_toggle', 'imagina_menu_subcats', 'imagina_menu_categories', 'imagina_menu_bar', 'imagina_menu_sections', 'imagina_menu_directory' ) as $tag ) {
				add_shortcode( $tag, '__return_empty_string' ); // Que no se lea «[imagina_menu_toggle]» en la página.
			}
			return;
		}
		add_action( 'template_redirect', array( self::class, 'select' ), 1 );
		if ( isset( $_GET['imm_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- el token lleva su propia firma.
			// Antes de template_redirect: ahí WordPress ya decide la barra y el espacio que le reserva arriba.
			add_filter( 'show_admin_bar', array( Preview::class, 'admin_bar' ) );
		}
		add_shortcode( 'imagina_menu_toggle', array( Toggle::class, 'shortcode' ) );
		add_shortcode( 'imagina_menu_subcats', array( self::class, 'listing' ) );
		add_shortcode( 'imagina_menu_categories', array( self::class, 'catalog' ) );
		add_shortcode( 'imagina_menu_bar', array( HeaderBar::class, 'render' ) );
		add_shortcode( 'imagina_menu_sections', array( self::class, 'sections_shortcode' ) );
		add_shortcode( 'imagina_menu_directory', array( self::class, 'directory' ) );
		add_filter( 'woocommerce_add_to_cart_redirect', array( self::class, 'buy_now' ), 20 );
	}

	/**
	 * «Comprar ahora» de la barra de compra: después del añadido (que valida WooCommerce: stock,
	 * talla, cantidades), directo al pago. El destino es siempre el pago de la tienda.
	 *
	 * @param mixed $url
	 * @return mixed
	 */
	public static function buy_now( $url ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige el destino; el añadido lo valida WooCommerce.
		return isset( $_REQUEST['imm_buy_now'] ) && function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : $url;
	}

	/**
	 * Configuración publicada (memorizada).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function config(): ?array {
		if ( false === self::$config ) {
			self::$config = Storage::load();
		}
		return self::$config;
	}

	/**
	 * Perfil elegido para este request (null si no hay menú en esta página).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function profile(): ?array {
		return self::$profile;
	}

	public static function select(): void {
		if ( is_feed() || is_embed() || is_robots() || is_trackback() || is_favicon() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- solo lectura; el token de vista previa lleva su propia firma.
		if ( isset( $_GET['imm_off'] ) && current_user_can( Plugin::CAP ) ) {
			return;
		}
		if ( isset( $_GET['imm_preview'] ) && Preview::verify( sanitize_text_field( wp_unslash( $_GET['imm_preview'] ) ) ) ) {
			self::$preview = true;
			self::$config  = Preview::config();
			Preview::prepare_request();
		}
		// phpcs:enable

		$config = self::config();
		if ( null === $config && ! self::$preview ) {
			// Los archivos compilados no están (copia de solo la base de datos, limpieza del hosting): se
			// rehacen en esta visita, o el sitio se queda sin menú. Si falla, no se insiste en 10 minutos.
			$config       = Health::repair();
			self::$config = $config;
		}
		if ( ! $config || ! $config['profiles'] ) {
			return;
		}
		// Sitio mudado de dominio: los enlaces compilados pasan al actual.
		if ( isset( $config['home'] ) && Health::origin() !== $config['home'] ) {
			$config       = Health::rebase( $config, $config['home'], Health::origin() );
			self::$config = $config;
		}
		// Exclusiones: nada del menú en esta página (ni HTML, ni CSS, ni JS).
		if ( self::excluded( (array) ( $config['settings']['exclude'] ?? array() ) ) ) {
			return;
		}
		// Tras actualizar el plugin, la recompilación va a WP-Cron (nunca en la visita).
		if ( IMM_VERSION !== ( $config['version'] ?? '' ) && ! self::$preview && ! wp_next_scheduled( 'imm_upgrade' ) && ! Health::waiting() ) {
			wp_schedule_single_event( time(), 'imm_upgrade' );
		}
		$profile = null;
		// Vista previa del constructor: el perfil que se está editando, aunque aquí no le toque salir.
		$forced = self::$preview && isset( $_GET['imm_profile'] ) ? absint( $_GET['imm_profile'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo con el token firmado de la vista previa.
		foreach ( $config['profiles'] as $candidate ) {
			if ( $forced > 0 ? $forced === (int) $candidate['id'] : empty( $candidate['off'] ) && RuleMatcher::matches( $candidate['rules'] ?? array() ) ) {
				$profile = $candidate;
				break;
			}
		}
		$profile = apply_filters( 'imm/profile/match', $profile, $config['profiles'] );
		if ( ! is_array( $profile ) ) {
			return;
		}
		// HTML del idioma actual (WPML/Polylang). Sin traducción compilada: el del idioma principal.
		$lang = ! empty( $profile['i18n'] ) ? Languages::current() : '';
		if ( '' !== $lang && isset( $profile['i18n'][ $lang ] ) ) {
			$profile['parts']  = $profile['i18n'][ $lang ]['parts'];
			$profile['sprite'] = $profile['i18n'][ $lang ]['sprite'];
			$profile['trail']  = $profile['i18n'][ $lang ]['trail'] ?? null;
		}
		unset( $profile['i18n'] );
		self::$profile   = $profile;
		self::$show_bbar = '' !== $profile['parts']['bbar'] && ! self::bbar_hidden_here( $profile['bbar_hide_on'] );
		self::$product   = ( '' !== ( $profile['parts']['buy'] ?? '' ) || '' !== ( $profile['parts']['prodhead'] ?? '' ) ) && function_exists( 'is_product' ) && is_product() && ! post_password_required( (int) get_queried_object_id() );
		self::$listing   = '' !== ( $profile['parts']['listing'] ?? '' ) && ! empty( $profile['listing'] ) && Listing::applies( $profile['listing'] );
		if ( self::$listing ) {
			Listing::hooks( $profile['listing'] );
		}
		if ( ! self::$product && ! empty( $profile['actions'] ) ) {
			self::$action = ActionBar::pick( $profile['actions']['bars'] );
		}
		if ( ! empty( $profile['sections'] ) && '' !== ( $profile['parts']['sections'] ?? '' ) ) {
			self::$section = Sections::pick( $profile['sections']['items'], (array) ( $config['maps'] ?? array() ) );
			if ( self::$section >= 0 && 'auto' === $profile['sections']['placement'] ) {
				Sections::hooks( (string) $profile['sections']['single'] );
			}
		}
		if ( '' !== ( $profile['parts']['hbar'] ?? '' ) && ! empty( $profile['hbar_auto'] ) ) {
			HeaderBar::hooks();
		}

		add_action( 'wp_head', array( self::class, 'head' ), 2 );
		add_action( 'wp_footer', array( self::class, 'footer' ), 5 );
		add_action( 'wp_body_open', array( self::class, 'body_open' ), 1 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
	}

	/** @param list<string> $hide_on */
	private static function bbar_hidden_here( array $hide_on ): bool {
		foreach ( $hide_on as $page ) {
			$hidden = match ( $page ) {
				'checkout' => function_exists( 'is_checkout' ) && is_checkout(),
				'cart'     => function_exists( 'is_cart' ) && is_cart(),
				'product'  => function_exists( 'is_product' ) && is_product(),
				'account'  => function_exists( 'is_account_page' ) && is_account_page(),
				default    => false,
			};
			if ( $hidden ) {
				return true;
			}
		}
		return false;
	}

	public static function head(): void {
		$p = self::$profile;
		if ( ! $p ) {
			return;
		}
		$config = self::config();
		if ( ! self::$preview && ! empty( $config['settings']['exclude']['iframes'] ) ) {
			// Dentro de un iframe de otro sitio (landing embebida) el menú no se muestra. Solo lo sabe el
			// navegador (la página en caché es la misma): marca <html> antes del CSS crítico, que oculta
			// botones y barras y no reserva su espacio. Leer top.location falla si el marco es de otro origen.
			wp_print_inline_script_tag( 'try{top.location.href}catch(e){document.documentElement.classList.add("imm-framed")}' );
		}
		$css = $p['critical'] . ( self::$show_bbar ? $p['bbar_space'] : '' );
		if ( self::announce_here() ) {
			$css .= (string) $p['announce_css'];
			if ( ! self::$preview && '' !== ( $p['announce_id'] ?? '' ) ) {
				// Si el visitante ya cerró este mensaje, no ocupa su sitio ni un instante (la página en caché es la misma).
				wp_print_inline_script_tag( 'try{localStorage.immAnn===' . wp_json_encode( $p['announce_id'] ) . '&&document.documentElement.classList.add("imm-a0")}catch(e){}' );
			}
		}
		echo '<style id="imm-critical">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS compilado desde valores validados.
	}

	/**
	 * ¿Esta página está excluida? Por id, plantilla en blanco o URL (Ajustes → Dónde no se muestra),
	 * y siempre dentro de los editores visuales. Sin consultas: la plantilla sale de la caché de
	 * metadatos de la consulta principal.
	 *
	 * @param array<string, mixed> $ex
	 */
	private static function excluded( array $ex ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- solo se comprueba si existen.
		foreach ( array( 'elementor-preview', 'fl_builder', 'et_fb', 'ct_builder', 'brizy-edit-iframe', 'tve', 'breakdance_iframe' ) as $param ) {
			if ( isset( $_GET[ $param ] ) ) {
				return true; // Editor visual: el menú taparía lo que se edita.
			}
		}
		if ( isset( $_GET['bricks'] ) && 'run' === $_GET['bricks'] ) {
			return true;
		}
		// phpcs:enable
		$id = RuleMatcher::page_id();
		if ( $id > 0 && isset( $ex['ids'][ $id ] ) ) {
			return true;
		}
		if ( ! empty( $ex['blank'] ) && $id > 0 && is_singular() ) {
			$template = (string) get_page_template_slug( $id );
			if ( '' !== $template && preg_match( '/blank|canvas/i', $template ) ) {
				return true; // Elementor Canvas, «Blank» de Divi, Beaver, temas de bloques…
			}
		}
		if ( ! empty( $ex['urls'] ) ) {
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- solo se compara.
			$path = rawurldecode( (string) strtok( $uri, '?#' ) );
			foreach ( (array) $ex['urls'] as $regex ) {
				if ( preg_match( (string) $regex, $path ) ) {
					return true;
				}
			}
		}
		return (bool) apply_filters( 'imm/excluded', false );
	}

	/** ¿Va la franja de anuncio aquí? No donde la cabecera es la de la ficha o la del servicio (quedaría debajo de ella). */
	private static function announce_here(): bool {
		return '' !== ( self::$profile['parts']['announce'] ?? '' ) && '' === self::own_head();
	}

	/** Parte que reemplaza a la barra superior en esta página: la cabecera de la ficha o la del servicio. */
	private static function own_head(): string {
		$parts = self::$profile['parts'] ?? array();
		if ( self::$product && '' !== ( $parts['prodhead'] ?? '' ) ) {
			return 'prodhead';
		}
		return self::$action >= 0 && '' !== ( $parts['acthead'] ?? '' ) ? 'acthead' : '';
	}

	/** Barra superior y franja de anuncio al inicio del <body>: visibles en el primer pintado (su alto está reservado). */
	public static function body_open(): void {
		$p = self::$profile;
		if ( ! $p || self::$appbar_done ) {
			return;
		}
		self::$appbar_done = true;
		self::app_bar( $p );
		if ( self::announce_here() ) {
			$html = self::finish( $p['parts']['announce'] );
			echo self::$preview ? Preview::fingerprint( $html ) : $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML renderizado y escapado al compilar.
		}
	}

	/** @param array<string, mixed> $p Perfil compilado. */
	private static function app_bar( array $p ): void {
		if ( '' === ( $p['parts']['appbar'] ?? '' ) ) {
			return;
		}
		// En la ficha, la cabecera sobre las fotos reemplaza a la barra superior; en un servicio, la suya.
		$own = self::own_head();
		if ( '' !== $own ) {
			$html = self::finish( $p['parts'][ $own ] );
			$html = self::product_css() . ( 'prodhead' === $own ? self::product( $html ) : ActionBar::head( $html, (array) $p['actions']['backs'] ) );
			echo self::$preview ? Preview::fingerprint( $html ) : $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML compilado; los datos del producto o del servicio se escapan al ponerlos.
			return;
		}
		$html              = self::finish( $p['parts']['appbar'] );
		echo self::$preview ? Preview::fingerprint( $html ) : $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML renderizado y escapado al compilar.
	}

	public static function footer(): void {
		$p = self::$profile;
		if ( ! $p ) {
			return;
		}
		$parts  = $p['parts'];
		$user   = is_user_logged_in();
		$drawer = $user && '' !== $parts['drawer_user'] ? $parts['drawer_user'] : $parts['drawer_guest'];
		if ( $user && str_contains( $drawer, Renderer::NAME_TOKEN ) ) {
			$current = wp_get_current_user();
			$name    = '' !== $current->first_name ? $current->first_name : $current->display_name;
			$drawer  = str_replace( Renderer::NAME_TOKEN, esc_html( $name ), $drawer );
		}

		$search = SmartSearch::apply( $parts['search'], (string) ( $p['search'] ?? 'auto' ) );
		// Temas sin wp_body_open: la barra superior va aquí (fija arriba igual; su alto ya está reservado).
		$appbar = self::$appbar_done ? '' : (string) ( $parts['appbar'] ?? '' ) . ( self::announce_here() && str_contains( (string) $p['announce_css'], 'div.imm-ann{position:fixed' ) ? $parts['announce'] : '' );
		$bbar   = self::$show_bbar ? $parts['bbar'] : '';
		$buy    = '';
		$acts   = self::$action >= 0 ? ActionBar::fill( (string) ( $parts[ 'act_' . self::$action ] ?? '' ), $p['actions']['bars'][ self::$action ] ) : '';
		if ( '' !== $acts || ( self::$product && '' !== ( $parts['buy'] ?? '' ) ) ) {
			$buy = '' !== $acts ? $acts : $parts['buy'];
			if ( str_contains( $buy, 'imm-buy--scroll' ) ) {
				// Como Amazon: la de compra aparece cuando la barra inferior se oculta al bajar. Sin
				// barra inferior en la ficha, la de compra queda fija.
				if ( '' === $bbar ) {
					$buy = str_replace( 'imm-buy--scroll', 'imm-buy--always', $buy );
				} elseif ( ! str_contains( $bbar, 'data-hide-scroll' ) ) {
					$bbar = str_replace( '<nav class="imm-bbar', '<nav data-hide-scroll class="imm-bbar', $bbar );
				}
			}
			$buy = self::product_css() . ( '' !== $acts ? $buy : self::product( $buy ) );
		}
		$list   = array( $appbar, $p['sprite'], $parts['fab'], $drawer, $search, $bbar, $buy );
		$html   = '';
		foreach ( $list as $part ) {
			// Por separado: la página actual (o su sección) se marca en cada parte. En la vista previa en
			// vivo, cada una lleva además una huella para cambiar solo las que cambiaron.
			$part  = self::finish( $part );
			$html .= self::$preview ? Preview::fingerprint( $part ) : $part;
		}
		if ( isset( $p['trail'], self::$here ) && Trail::anchors( $html, self::$here[0] ) > 1 ) {
			$html .= '<i hidden data-imm-spy></i>'; // Página única: el JS marca la sección que se está viendo (spy.js).
		}

		if ( '' !== $p['css_url'] && null !== $p['css_url'] ) {
			// El esquema se ajusta a esta visita (la URL guardada puede venir de una compilación por CLI).
			echo '<link rel="stylesheet" id="imm-css" href="' . esc_url( set_url_scheme( $p['css_url'] ) ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- se imprime al final del body a propósito: no bloquea el render.
		} else {
			echo '<style id="imm-css">' . $p['css_inline'] . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo "\n<!-- Imagina Menu -->\n" . $html . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML renderizado y escapado al compilar.

		if ( self::$preview ) {
			wp_print_script_tag(
				array(
					'type' => 'module',
					'src'  => plugins_url( 'assets/dist/preview.js', IMM_FILE ) . '?ver=' . IMM_VERSION,
				)
			);
		}

		$config = self::config();
		if ( $config && ! self::$preview && ! empty( $p['cfg'] ) && is_search() && ! is_paged() && ! SmartSearch::active() ) {
			// Página de resultados: qué se buscó y si encontró algo (la página en caché es la misma para todos).
			// Con Imagina Search instalado, los resultados y su analítica son suyos.
			global $wp_query;
			echo wp_get_inline_script_tag( 'import(' . wp_json_encode( str_replace( '/core.js?', '/track.js?', self::script_url() ) ) . ').then(m=>m.page(' . $p['cfg'] . ',' . wp_json_encode( (string) get_search_query( false ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ',' . (int) $wp_query->found_posts . ')).catch(()=>{})', array( 'type' => 'module' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- código propio; las variables van como JSON (sin «<») y número.
		}
		if ( $config && 'interaction' === $config['settings']['load_js'] && ! self::eager( $p ) ) {
			// El panel abre sin JS (Popover API); el JS se descarga con el primer gesto del usuario.
			// Con wp_get_inline_script_tag los plugins de CSP pueden añadir su nonce (filtro wp_inline_script_attributes).
			// Con la barra horizontal de escritorio, también al mover el mouse: su desplegable se abre al pasar.
			echo wp_get_inline_script_tag( 'const e=[' . ( str_contains( (string) ( $p['parts']['hbar'] ?? '' ), ' data-hb=' ) ? '"pointerover",' : '' ) . '"pointerdown","keydown","scroll","touchstart"],l=()=>{e.forEach(t=>removeEventListener(t,l,{capture:!0}));import(' . wp_json_encode( self::script_url() ) . ')};e.forEach(t=>addEventListener(t,l,{capture:!0,passive:!0,once:!0}))', array( 'type' => 'module' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- código propio; la única variable es JSON.
		}
	}

	public static function enqueue(): void {
		$config = self::config();
		$p      = self::$profile;
		if ( ! $config || ! $p ) {
			return;
		}
		if ( 'interaction' === $config['settings']['load_js'] && ! self::eager( $p ) ) {
			return; // Lo carga el cargador por interacción del footer.
		}
		if ( function_exists( 'wp_enqueue_script_module' ) ) {
			wp_enqueue_script_module( 'imagina-menu', self::script_url(), array(), null );
		}
	}

	/**
	 * El JS va al inicio (no con el primer gesto) si debe capturar botones del tema o si es la vista previa.
	 *
	 * @param array<string, mixed> $p Perfil compilado.
	 */
	private static function eager( array $p ): bool {
		return self::$preview || ! empty( $p['eager'] ) || 'theme_selector' === ( $p['trigger']['mode'] ?? '' );
	}

	private static function script_url(): string {
		return plugins_url( 'assets/dist/core.js', IMM_FILE ) . '?ver=' . IMM_VERSION;
	}

	/**
	 * Bloque del listado de categoría (subcategorías y barra de Ordenar / Filtrar): lo imprime
	 * WooCommerce antes de los productos o el shortcode [imagina_menu_subcats]. Una vez por página.
	 */
	public static function listing(): string {
		if ( ! self::$listing || ! self::$profile ) {
			return '';
		}
		$config = self::config();
		$html   = Listing::render( self::$profile, (array) ( $config['cats'] ?? array() ) );
		return self::$preview ? Preview::fingerprint( $html ) : $html;
	}

	/** Barra horizontal de escritorio, con su CSS dentro (la imprime HeaderBar donde toca). */
	public static function header_bar(): string {
		$parts = self::$profile['parts'] ?? array();
		$html  = is_user_logged_in() && '' !== ( $parts['hbar_user'] ?? '' ) ? $parts['hbar_user'] : (string) ( $parts['hbar'] ?? '' );
		if ( '' === $html ) {
			return '';
		}
		$html = str_replace( '<div class="imm-hb-in">', '<style id="imm-hbar-css">' . self::$profile['hbar_css'] . '</style><div class="imm-hb-in">', self::finish( $html ) );
		return self::$preview ? Preview::fingerprint( $html ) : $html;
	}

	/** Página «Todas las categorías» ([imagina_menu_categories]), si el perfil la usa. */
	public static function catalog(): string {
		if ( ! self::$profile || empty( self::$profile['catalog'] ) ) {
			return '';
		}
		$config = self::config();
		$html   = Catalog::render( self::$profile, (array) ( $config['cats'] ?? array() ) );
		return self::$preview ? Preview::fingerprint( $html ) : $html;
	}

	/** Secciones a un toque de esta página, con su CSS dentro. */
	public static function sections(): string {
		if ( self::$section < 0 || ! self::$profile ) {
			return '';
		}
		return self::section( self::$section, '' );
	}

	/**
	 * [imagina_menu_sections]: las de la página que se ve; con type="…", las de ese tipo de contenido en
	 * cualquier página (los temas del blog en la portada).
	 *
	 * @param mixed $atts
	 */
	public static function sections_shortcode( $atts = array() ): string {
		$type = is_array( $atts ) && is_string( $atts['type'] ?? null ) ? sanitize_key( $atts['type'] ) : '';
		if ( '' === $type ) {
			return self::sections();
		}
		foreach ( (array) ( self::$profile['sections']['items'] ?? array() ) as $i => $s ) {
			if ( $type === $s['type'] ) {
				return self::section( (int) $i, $type );
			}
		}
		return '';
	}

	private static function section( int $i, string $type ): string {
		$p      = self::$profile;
		$config = self::config();
		$s      = $p['sections']['items'][ $i ] ?? null;
		$map    = $s ? ( $config['maps'][ $s['map'] ] ?? null ) : null;
		if ( ! $s || ! $map ) {
			return '';
		}
		$html = Sections::render( (string) $p['parts']['sections'], $p['sections'], $s, $map, (string) $p['sections_css'], $type );
		return self::$preview ? Preview::fingerprint( $html ) : $html;
	}

	/**
	 * Página de directorio: [imagina_menu_directory id="…"] (sin id, el primero).
	 *
	 * @param mixed $atts
	 */
	public static function directory( $atts = array() ): string {
		$all = (array) ( self::$profile['directory'] ?? array() );
		$id  = is_array( $atts ) && is_string( $atts['id'] ?? null ) ? sanitize_key( $atts['id'] ) : (string) array_key_first( $all );
		$dir = $all[ $id ] ?? null;
		if ( ! $dir ) {
			return '';
		}
		$config  = self::config();
		$profile = array(
			'parts'       => array( 'catalog' => (string) ( self::$profile['parts'][ 'dir_' . $id ] ?? '' ) ),
			'catalog'     => $dir,
			'catalog_css' => $dir['css'],
		);
		$html = Catalog::render( $profile, (array) ( $config['maps'][ $dir['map'] ] ?? array() ), $id );
		return self::$preview ? Preview::fingerprint( $html ) : $html;
	}

	/** CSS de la ficha de producto o de la barra de acción, una vez por página (junto a la cabecera o a la barra). */
	private static function product_css(): string {
		$css = (string) ( self::$profile[ self::$action >= 0 ? 'action_css' : 'product_css' ] ?? '' );
		if ( self::$product_css_done || '' === $css ) {
			return '';
		}
		self::$product_css_done = true;
		return '<style id="imm-product-css">' . $css . '</style>';
	}

	/**
	 * Datos del producto que se ve, en la barra de compra y en la cabecera: precio, enlaces de
	 * compra, nombre y categoría. El producto ya lo cargó WooCommerce (sin consultas propias).
	 * Sin JS los botones son enlaces reales: simple → ?add-to-cart; con tallas o colores, al
	 * formulario de la ficha; externo → la tienda externa; agotado → sin botón de compra.
	 */
	private static function product( string $html ): string {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) get_queried_object_id() ) : null;
		if ( ! $product instanceof \WC_Product ) {
			return '';
		}
		$id     = $product->get_id();
		$anchor = '#product-' . $id;
		$state  = '';
		$add    = $anchor;
		$buy    = $anchor;
		if ( $product instanceof \WC_Product_External ) {
			// Afiliado: el botón lleva a la tienda externa, con su texto; «Comprar ahora» sobra.
			$link = Normalizer::inert( '<a class="imm-buy-b imm-buy-1" href="' . esc_url( (string) $product->get_product_url() ) . '" target="_blank" rel="nofollow noopener">' . esc_html( (string) $product->get_button_text() ) . '</a>' );
			$html = self::swap( $html, Renderer::P_ADD_ON, Renderer::P_ADD_OFF, $link );
			$html = self::swap( $html, Renderer::P_BUY_ON, Renderer::P_BUY_OFF, '' );
		} elseif ( ! $product->is_in_stock() || ( ! $product->is_type( 'grouped' ) && ! $product->is_purchasable() ) ) { // Un grupo no tiene precio propio: se compran sus productos.
			$state = ' imm-oos';
			$html  = self::swap( $html, Renderer::P_ADD_ON, Renderer::P_ADD_OFF, '' );
			$html  = self::swap( $html, Renderer::P_BUY_ON, Renderer::P_BUY_OFF, '' );
		} elseif ( $product->is_type( 'simple' ) ) {
			$add = $product->add_to_cart_url();
			$buy = add_query_arg(
				array(
					'add-to-cart' => $id,
					'imm_buy_now' => 1,
				),
				wc_get_checkout_url()
			);
		} else {
			$state = ' imm-pick-first'; // Hay que elegir talla, color o cantidades en la ficha.
		}
		if ( '' === $state || ' imm-pick-first' === $state ) {
			$html = self::swap( $html, Renderer::P_OOS_ON, Renderer::P_OOS_OFF, '' );
		}
		// «Quedan 3»: con el inventario del producto y desde el umbral de pocas existencias de WooCommerce.
		$left = $product->managing_stock() && $product->is_in_stock() ? (int) $product->get_stock_quantity() : 0;
		$left = $left > 0 && function_exists( 'wc_get_low_stock_amount' ) && $left <= wc_get_low_stock_amount( $product ) ? $left : 0;
		if ( $left < 2 ) {
			$html = self::swap( $html, Renderer::P_LEFT_ON, Renderer::P_LEFT_OFF, '' );
		}
		if ( 1 !== $left ) {
			$html = self::swap( $html, Renderer::P_LAST_ON, Renderer::P_LAST_OFF, '' );
		}
		$price = self::bar_price( $product, $html );
		$html  = self::swap( $html, Renderer::P_FROM_ON, Renderer::P_FROM_OFF, '' );
		$terms = get_the_terms( $id, 'product_cat' );
		$back  = is_array( $terms ) && $terms ? get_term_link( $terms[0] ) : '';
		$back  = is_string( $back ) && '' !== $back ? $back : (string) ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) );
		return str_replace(
			array( Renderer::P_PRICE, Renderer::P_ADD, Renderer::P_BUY, Renderer::P_TITLE, Renderer::P_BACK, Renderer::P_STATE, Renderer::P_ADD_ON, Renderer::P_ADD_OFF, Renderer::P_BUY_ON, Renderer::P_BUY_OFF, Renderer::P_OOS_ON, Renderer::P_OOS_OFF, Renderer::P_LEFT_ON, Renderer::P_LEFT_OFF, Renderer::P_LAST_ON, Renderer::P_LAST_OFF ),
			array( $price, esc_url( $add ), esc_url( $buy ), Normalizer::inert( esc_html( wp_strip_all_tags( $product->get_name() ) ) ), esc_url( $back ), $state, '', '', '', '', '', '', '', '', '', '' ),
			$left > 1 ? self::swap( $html, Renderer::P_LEFT_ON, Renderer::P_LEFT_OFF, str_replace( '%s', (string) $left, self::inner( $html, Renderer::P_LEFT_ON, Renderer::P_LEFT_OFF ) ) ) : $html
		);
	}

	/**
	 * Precio de la barra de compra. Con varios precios, «Desde $149.900»: el rango completo no deja sitio
	 * a los botones en un celular. Solo si el precio que muestra la tienda contiene ese mínimo: así no se
	 * salta a los plugins que ocultan o cambian precios (mayoristas, «inicia sesión para ver el precio»).
	 */
	private static function bar_price( \WC_Product $product, string $html ): string {
		$price = wp_kses_post( (string) $product->get_price_html() );
		$start = strpos( $html, Renderer::P_FROM_ON );
		$end   = strpos( $html, Renderer::P_FROM_OFF );
		if ( false === $start || false === $end || ! $product instanceof \WC_Product_Variable ) {
			return $price;
		}
		$min  = wc_price( (float) $product->get_variation_price( 'min', true ) );
		$from = substr( $html, $start + strlen( Renderer::P_FROM_ON ), $end - $start - strlen( Renderer::P_FROM_ON ) );
		if ( $product->get_variation_price( 'min', true ) === $product->get_variation_price( 'max', true ) || ! str_contains( wp_strip_all_tags( $price ), wp_strip_all_tags( $min ) ) ) {
			return $price;
		}
		return str_replace( '%s', wp_kses_post( $min ), $from );
	}

	private static function inner( string $html, string $start, string $end ): string {
		$a = strpos( $html, $start );
		$b = false === $a ? false : strpos( $html, $end, $a );
		return false === $a || false === $b ? '' : substr( $html, $a + strlen( $start ), $b - $a - strlen( $start ) );
	}

	private static function swap( string $html, string $start, string $end, string $with ): string {
		$a = strpos( $html, $start );
		$b = false === $a ? false : strpos( $html, $end, $a );
		return false === $a || false === $b ? $html : substr( $html, 0, $a ) . $with . substr( $html, $b + strlen( $end ) );
	}

	/** Lo que depende de la página: el enlace actual, el selector de idioma y el mensaje de WhatsApp. */
	private static function finish( string $html ): string {
		if ( '' === $html ) {
			return '';
		}
		$html = self::mark_current( self::gates( $html, self::$preview ? null : ( is_user_logged_in() ? array_values( (array) wp_get_current_user()->roles ) : array() ) ) );
		if ( str_contains( $html, Renderer::PAGE_TITLE_TOKEN ) || str_contains( $html, Renderer::PAGE_URL_TOKEN ) ) {
			list( $title, $url ) = self::page_context();
			$html = str_replace( array( Renderer::PAGE_TITLE_TOKEN, Renderer::PAGE_URL_TOKEN ), array( rawurlencode( $title ), rawurlencode( $url ) ), $html );
		}
		// Después de marcar la página actual: el selector de idioma marca el suyo.
		if ( str_contains( $html, Renderer::LANGS_TOKEN ) ) {
			$html = str_replace( Renderer::LANGS_TOKEN, Languages::switcher(), $html );
		}
		if ( str_contains( $html, Renderer::CURRENCY_TOKEN ) ) {
			$html = str_replace( Renderer::CURRENCY_TOKEN, Currency::switcher( self::page_context()[1] ), $html );
		}
		if ( str_contains( $html, Renderer::LOGOUT_TOKEN ) ) {
			$html = str_replace( Renderer::LOGOUT_TOKEN, esc_url( wp_logout_url( home_url( '/' ) ) ), $html );
		}
		if ( str_contains( $html, Renderer::BLOCK_TOKEN ) ) {
			$html = str_replace( Renderer::BLOCK_TOKEN, self::block(), $html );
		}
		return $html;
	}

	/**
	 * Ítems para ciertos roles: deja los de esta persona y quita los demás del HTML (no se esconden).
	 *
	 * @param list<string>|null $roles Roles de la persona; null en la vista previa del admin: se ven todos.
	 */
	public static function gates( string $html, ?array $roles ): string {
		$from = 0;
		while ( false !== ( $start = strpos( $html, Renderer::GATE, $from ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition, WordPress.CodeAnalysis.AssignmentInCondition
			$open = strpos( $html, '-->', $start );
			if ( false === $open ) {
				return substr( $html, 0, $start );
			}
			$head          = $start + strlen( Renderer::GATE );
			list( $n, $if ) = array_pad( explode( ':', substr( $html, $head, $open - $head ), 2 ), 2, '' );
			$close         = Renderer::GATE_END . $n . '-->';
			$end           = strpos( $html, $close, $open );
			if ( false === $end ) {
				return substr( $html, 0, $start );
			}
			$show = true;
			foreach ( explode( '&', $if ) as $rule ) {
				$not  = str_starts_with( $rule, '!' );
				$has  = null === $roles || array() !== array_intersect( explode( ',', ltrim( $rule, '!' ) ), $roles );
				$show = $show && $has !== $not;
			}
			$inner = $show ? substr( $html, $open + 3, $end - $open - 3 ) : '';
			$html  = substr_replace( $html, $inner, $start, $end + strlen( $close ) - $start );
			$from  = $start; // Lo de adentro puede tener sus propias condiciones.
		}
		return $html;
	}

	/** Texto libre del panel con sus shortcodes (formularios, sellos de pago, el selector de otro plugin). */
	private static function block(): string {
		try {
			return do_shortcode( shortcode_unautop( wpautop( (string) ( self::$profile['parts']['block'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return ''; // Un shortcode que falla no deja la página sin menú.
		}
	}

	/**
	 * Título y URL de lo que se está viendo (producto, categoría o página), para el mensaje de
	 * WhatsApp: «Hola, me interesa {titulo}». Solo se calcula si el mensaje los usa.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function page_context(): array {
		$id = (int) get_queried_object_id();
		if ( is_singular() && $id ) {
			return array( self::plain( get_the_title( $id ) ), (string) get_permalink( $id ) );
		}
		$object = get_queried_object();
		if ( $object instanceof \WP_Term ) {
			$link = get_term_link( $object );
			return array( self::plain( $object->name ), is_string( $link ) ? $link : home_url( '/' ) );
		}
		// Ruta pedida sobre el dominio del sitio (nunca la cabecera Host, que la pone el cliente).
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se escapa abajo.
		$home = (array) wp_parse_url( home_url() );
		$base = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return array( self::plain( (string) get_bloginfo( 'name' ) ), esc_url_raw( $base . (string) strtok( $uri, '?#' ) ) );
	}

	/** Texto para un mensaje: sin etiquetas y con «–» o «&» en lugar de «&#8211;» o «&amp;». */
	private static function plain( string $text ): string {
		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Marca el enlace de la página actual con aria-current (sirve para el estilo activo y para abrir
	 * el panel en el nivel correcto) o, si no está en el menú, el de su sección. Un str_replace sobre
	 * HTML estático: la caché de página ya es por URL.
	 */
	private static function mark_current( string $html ): string {
		if ( null === self::$here ) {
			$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- solo se compara.
			$path  = (string) strtok( $uri, '?#' );
			$url   = (array) wp_parse_url( home_url() );
			$home  = ( $url['scheme'] ?? 'https' ) . '://' . ( $url['host'] ?? '' ) . ( isset( $url['port'] ) ? ':' . $url['port'] : '' );
			$trail = self::$profile['trail'] ?? null;
			self::$here = array(
				array_values( array_unique( array( $home . $path, $home . rtrim( $path, '/' ), $home . trailingslashit( $path ) ) ) ),
				is_array( $trail ) ? Trail::sections( $trail, $home, $path ) : array(),
			);
		}
		return Trail::mark( $html, self::$here[0], self::$here[1] );
	}

	public static function is_preview(): bool {
		return self::$preview;
	}
}
