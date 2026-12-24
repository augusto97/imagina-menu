<?php
declare(strict_types=1);

namespace ImaginaMenu\Compiler;

defined( 'ABSPATH' ) || exit;

/**
 * CSS del frontend.
 *
 * - Crítico (inline en <head>, ~1,5 KB): tokens, botón flotante, barra inferior, reserva de espacio y
 *   ocultar el menú del tema. Evita saltos de diseño (CLS) sin bloquear el render con un archivo.
 * - Completo (archivo con hash, cargado al final del <body>): panel, submenús y buscador. Como el
 *   panel está cerrado al cargar, no afecta el primer pintado.
 *
 * El CSS fuente está en frontend/css y se minifica en assets/dist (npm run build).
 */
final class CssBuilder {

	private const NUMERIC = array(
		'overlay'     => array( '--imm-ov', '' ),
		'radius'      => array( '--imm-r', 'px' ),
		'item_height' => array( '--imm-ih', 'px' ),
		'font_size'   => array( '--imm-fs', 'px' ),
		'duration'    => array( '--imm-dur', 'ms' ),
	);

	/**
	 * @param array<string, mixed> $profile
	 * @param array<string, mixed> $settings
	 * @return array{critical: string, bbar_space: string, announce: string, full: string, toggle: string, hbar: string, product: string, listing: string, action: string, sections: string, catalog: string}
	 */
	public static function build( array $profile, array $settings ): array {
		$bp       = (int) $settings['breakpoint'];
		$mobile   = (bool) $settings['mobile_only'];
		$design   = $profile['design'];
		$critical = self::vars( $design['tokens'] );

		if ( 'dark' === $design['color_mode'] ) {
			$critical .= self::vars( self::dark( $design ) );
		} elseif ( 'auto' === $design['color_mode'] ) {
			$critical .= '@media (prefers-color-scheme:dark){' . self::vars( self::dark( $design ) ) . '}';
		}
		$critical .= self::asset( 'critical.css' );
		if ( '' !== Renderer::fab_kind( $profile ) ) {
			$critical .= self::fab_css( $profile['trigger'] );
			if ( 'floating' === $profile['listing']['bar'] && Renderer::listing_on( $profile ) ) {
				// En los listados, la cápsula «Ordenar / Filtrar» va a la misma altura: el botón sube.
				$critical .= '@media (max-width:' . $bp . 'px){body:has(.imm-lbar) .imm-fab{margin-bottom:54px}}';
			}
		}
		if ( $profile['bottom_bar']['enabled'] && $profile['bottom_bar']['items'] ) {
			$critical .= self::bottom_bar_css( $profile['bottom_bar'] );
		}
		// Dentro de un iframe de otro sitio (Ajustes → Dónde no se muestra) el <html> lleva .imm-framed:
		// nada del menú se ve y no se reserva su espacio ni se oculta la cabecera o el menú del tema.
		$root = ! empty( $settings['exclude']['iframes'] ) ? 'html:not(.imm-framed) ' : '';
		if ( '' !== $root ) {
			$critical .= '.imm-framed :is(.imm-fab,.imm-bbar,.imm-toggle' . ( $profile['app_bar']['enabled'] ? ',.imm-appbar' : '' ) . '){display:none!important}';
		}
		if ( ! empty( $profile['bottom_bar']['badge_custom'] ) ) {
			// Colores propios de los contadores de la barra inferior (hexadecimales validados).
			$critical .= '.imm-bbar{--imm-bb-bbg:' . $profile['bottom_bar']['badge_bg'] . ';--imm-bb-bfg:' . $profile['bottom_bar']['badge_fg'] . '}';
		}

		$desk = $profile['desktop'];
		$on   = (bool) $desk['enabled'];
		if ( $mobile ) {
			// En escritorio el botón flotante y la barra inferior se ocultan, salvo que el perfil los pida.
			$hide = array_keys(
				array_filter(
					array(
						'.imm-fab'  => ! ( $on && $desk['floating'] ),
						'.imm-bbar' => ! ( $on && $desk['bottom_bar'] ),
					)
				)
			);
			if ( $hide ) {
				$critical .= '@media (min-width:' . ( $bp + 1 ) . 'px){' . implode( ',', $hide ) . '{display:none!important}}';
			}
		}
		// Botón del shortcode/bloque solo en escritorio o solo en celular (only="desktop|mobile").
		$critical .= '@media (max-width:' . $bp . 'px){.imm-only-desktop{display:none!important}}@media (min-width:' . ( $bp + 1 ) . 'px){.imm-only-mobile{display:none!important}}';
		$bar = $desk['bar'];
		if ( Renderer::hbar_on( $profile ) ) {
			$critical .= '' !== $root ? '.imm-framed .imm-hbar{display:none!important}' : '';
			$critical .= '' !== $bar['hide'] ? '@media (min-width:' . ( $bp + 1 ) . 'px){' . self::scope( $root, $bar['hide'] ) . '{display:none!important}}' : '';
		}
		if ( '' !== $profile['hide_theme_selector'] ) {
			$rule      = self::scope( $root, $profile['hide_theme_selector'] ) . '{display:none!important}';
			$critical .= $mobile ? '@media (max-width:' . $bp . 'px){' . $rule . '}' : $rule;
		}

		// Barra superior móvil: su CSS va en el crítico (se ve en el primer pintado) y su alto queda
		// reservado en el <body>. Solo en celulares (hasta el breakpoint).
		$ab     = $profile['app_bar'];
		$height = 0;
		if ( $ab['enabled'] ) {
			// 52 px la fila; 50 más con el buscador debajo; la isla flotante deja 8 px arriba y abajo.
			$field     = array( 'sm' => 44, 'lg' => 56 )[ $ab['field_size'] ] ?? 50; // el campo y 8 px debajo
			$height    = 52 + ( $ab['search'] && 'inline' !== $ab['layout'] ? $field : 0 ) + ( 'floating' === $ab['shape'] ? 16 : 0 );
			// La cabecera del tema se oculta solo en celulares y solo con la barra activa (la reemplaza).
			$header    = '' !== $ab['hide_header'] ? self::scope( $root, $ab['hide_header'] ) . '{display:none!important}' : '';
			$critical .= '@media (max-width:' . $bp . 'px){' . self::asset( 'appbar.css' ) . self::app_bar_extras( $ab ) . self::app_bar_vars( $ab ) . self::app_bar_colors( $ab ) . $header . $root . 'body{padding-top:calc(' . $height . 'px + env(safe-area-inset-top,0px))!important}' . ( trim( $root ) ?: 'html' ) . '{scroll-padding-top:' . $height . 'px}}'
				. '@media (min-width:' . ( $bp + 1 ) . 'px){.imm-appbar{display:none!important}}';
		}

		// Reserva el alto de la barra (sin saltos) y sube el botón flotante por encima de ella.
		// scroll-padding: lo que se enfoca con el teclado o se enlaza con #ancla no queda tapado por las barras.
		$gap        = 'floating' === $profile['bottom_bar']['shape'] ? 10 : 0;
		// La barra inferior del tema se oculta solo donde se ve la nuestra (en el pago, por ejemplo, vuelve).
		$theirs     = '' !== $profile['bottom_bar']['hide_theme'] ? self::scope( $root, $profile['bottom_bar']['hide_theme'] ) . '{display:none!important}' : '';
		$space      = $theirs . ':root{--imm-fab-y:calc(var(--imm-bb-h) + ' . ( $gap + 16 ) . 'px)}' . $root . 'body{padding-bottom:calc(var(--imm-bb-h) + ' . $gap . 'px + env(safe-area-inset-bottom,0px))!important}' . ( trim( $root ) ?: 'html' ) . '{scroll-padding-bottom:' . ( 62 + $gap ) . 'px}';
		$bbar_space = $mobile && ! ( $on && $desk['bottom_bar'] ) ? '@media (max-width:' . $bp . 'px){' . $space . '}' : $space;

		$full = self::asset( 'drawer.css' );
		$mode = $profile['drawer']['submenu_mode'];
		if ( 'two_pane' === $mode || 'tabs' === $mode ) {
			$full .= self::asset( 'two-pane.css' );
		} elseif ( 'accordion' !== $mode ) {
			$full .= self::asset( 'slide.css' );
		}
		if ( 'tabs' === $mode ) {
			$full .= self::asset( 'tabs.css' );
		}
		if ( 'grid' === $mode ) {
			$full .= self::asset( 'grid.css' );
		}
		if ( $on ) {
			// Escritorio: panel de ancho fijo (Amazon: ~380 px). !important gana a las variables inline del panel.
			$wide  = '.imm-drawer{--imm-w:100vw!important;--imm-mw:' . (int) $desk['width'] . 'px!important;--imm-fly:' . (int) $desk['flyout'] . 'px}';
			$wide .= in_array( $mode, array( 'slide', 'grid' ), true ) && 'cascade' === $desk['layout'] && 'bottom' !== $profile['drawer']['side'] ? self::cascade_design( $desk ) : ''; // Su base va en desktop.js.
			$full .= '@media (min-width:' . ( $bp + 1 ) . 'px){' . $wide . '}';
		}
		$full .= self::search_design( $profile['search'], $bp );
		$full .= self::style( $design['style'], $design['tokens'] );
		if ( $profile['drawer']['width'] >= 100 && 'rounded' === $design['style']['panel'] && 'bottom' !== $profile['drawer']['side'] ) {
			// A pantalla completa las esquinas redondeadas dejaban ver la página por detrás.
			$full .= '@media (max-width:' . (int) $profile['drawer']['max_width'] . 'px){.imm-side-' . $profile['drawer']['side'] . '{border-radius:0}}';
		}
		$full .= self::panel_extras( $profile['drawer'] );
		if ( '' !== trim( (string) $design['custom_css'] ) ) {
			$full .= "\n" . self::raise( $design['custom_css'] );
		}

		return array(
			'critical'   => $critical,
			'bbar_space' => $bbar_space,
			// Franja de anuncio: en la cabecera de la página, solo con un mensaje vigente.
			'announce'   => self::announce_css( $profile, $bp, $root, $height ),
			'full'       => $full,
			// Botón del shortcode, bloque o Elementor: se imprime junto al primero de la página.
			'toggle'     => self::asset( 'toggle.css' ),
			// Barra horizontal de escritorio: dentro de la barra.
			'hbar'       => Renderer::hbar_on( $profile ) ? '@media (max-width:' . $bp . 'px){nav.imm-hbar{display:none!important}}@media (min-width:' . ( $bp + 1 ) . 'px){' . self::asset( 'hbar.css' ) . '}' : '',
			// Ficha de producto: solo en las fichas, junto a su barra o su cabecera.
			'product'    => self::product_css( $profile, $bp, $root ),
			// Barra de acción: solo donde sale, junto a ella. Secciones: solo donde salen, dentro de su bloque.
			'action'     => self::action_css( $profile, $bp, $root ),
			'sections'   => self::sections_css( $profile['sections'], $bp, $root ),
			// Listado de categoría: solo en los listados, junto a su bloque.
			'listing'    => self::listing_css( $profile, $bp, $root ),
			// Página de categorías: solo en esa página, dentro de su bloque.
			'catalog'    => $profile['catalog']['enabled'] ? self::asset( 'catalog.css' ) . self::asset( 'catalog/' . $profile['catalog']['layout'] . '.css' ) . ( $profile['catalog']['search'] ? self::asset( 'catalog/search.css' ) : '' ) . ( $profile['catalog']['banners'] ? self::asset( 'catalog/banner.css' ) : '' ) : '',
		);
	}

	/**
	 * El CSS propio del dueño siempre gana. Las reglas de botones y enlaces del menú llevan «:not(#_)»
	 * (bin/build-frontend.mjs) para no perder contra el estilo general del tema o de Elementor; las del
	 * dueño se refuerzan igual y, como van al final, mandan. No cambia a qué se aplican.
	 */
	private static function raise( string $css ): string {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		return (string) preg_replace_callback(
			'/([^{};]+)\{/',
			static function ( array $m ): string {
				if ( ! str_contains( $m[1], 'imm-' ) || str_starts_with( ltrim( $m[1] ), '@' ) ) {
					return $m[0];
				}
				// Por comas fuera de paréntesis: «:is(a, b)» no se parte.
				$parts = preg_split( '/,(?![^(]*\))/', $m[1] );
				$parts = array_map(
					static fn( string $s ): string => str_contains( $s, 'imm-' ) ? (string) preg_replace( '/^(.*?)(::?(?:before|after|marker|placeholder|backdrop|selection|details-content|-webkit-[a-z-]+))?(\s*)$/s', '$1:not(#_)$2$3', rtrim( $s ), 1 ) : $s,
					is_array( $parts ) ? $parts : array( $m[1] )
				);
				return implode( ',', $parts ) . '{';
			},
			$css
		);
	}

	/**
	 * Limita un selector del dueño (puede ser una lista) a las páginas fuera de un iframe ajeno.
	 * :is() acepta listas y descarta las partes inválidas sin anular la regla.
	 */
	private static function scope( string $root, string $selector ): string {
		return '' === $root ? $selector : $root . ':is(' . $selector . ')';
	}

	/**
	 * Medidas del logo de la barra superior (solo si no son las de por defecto).
	 *
	 * @param array<string, mixed> $ab
	 */
	private static function app_bar_vars( array $ab ): string {
		$h = (int) $ab['logo_height'];
		$w = (int) $ab['logo_width'];
		return 28 === $h && 150 === $w ? '' : '.imm-appbar{--imm-ab-logo-h:' . $h . 'px;--imm-ab-logo-w:' . $w . 'px}';
	}

	/**
	 * Colores propios de la barra superior (los mismos en modo claro y oscuro). Valores ya validados
	 * como hexadecimales por el Normalizer.
	 *
	 * @param array<string, mixed> $ab
	 */
	private static function app_bar_colors( array $ab ): string {
		if ( empty( $ab['custom_colors'] ) ) {
			return '';
		}
		$c  = $ab['colors'];
		$bg = '' !== $c['bg2'] ? 'linear-gradient(135deg,' . $c['bg'] . ',' . $c['bg2'] . ')' : $c['bg'];
		return '.imm-appbar{--imm-ab-bg:' . $bg . ';--imm-ab-ring:' . $c['bg'] . ';--imm-ab-fg:' . $c['fg'] . ';--imm-ab-sbg:' . $c['search_bg'] . ';--imm-ab-sfg:' . $c['search_fg'] . ';--imm-ab-bbg:' . $c['badge_bg'] . ';--imm-ab-bfg:' . $c['badge_fg'] . ';--imm-ab-cbg:' . $c['cta_bg'] . ';--imm-ab-cfg:' . $c['cta_fg'] . '}';
	}

	/**
	 * Variantes de la barra superior que el perfil usa (diseño, logo centrado, botón con texto): un
	 * archivo por opción en assets/dist/appbar/. Nada extra con el diseño clásico.
	 *
	 * @param array<string, mixed> $ab
	 */
	private static function app_bar_extras( array $ab ): string {
		$inline = $ab['search'] && 'inline' === $ab['layout'];
		$files  = array();
		if ( 'flat' !== $ab['shape'] ) {
			$files[] = 'shape-' . $ab['shape'];
		}
		if ( 'pill' !== $ab['field'] && $ab['search'] ) {
			$files[] = 'field-' . $ab['field'];
		}
		if ( $ab['glass'] ) {
			$files[] = 'glass';
		}
		// En una fila con el buscador no hay sitio para el logo centrado: va junto al menú.
		if ( $inline ) {
			$files[] = 'inline';
		} elseif ( 'center' === $ab['logo_align'] ) {
			$files[] = 'center';
		}
		// Después de «inline»: el tamaño también cambia el alto del campo en una fila.
		if ( 'md' !== $ab['field_size'] && $ab['search'] ) {
			$files[] = 'size-' . $ab['field_size'];
		}
		foreach ( $ab['actions'] as $action ) {
			if ( 'button' === $action['style'] && '' !== $action['label'] ) {
				$files[] = 'cta';
				break;
			}
		}
		return implode( '', array_map( static fn( $f ) => self::asset( 'appbar/' . $f . '.css' ), $files ) );
	}

	/**
	 * Botón flotante con solo su posición, forma y estilo; tamaño y distancia al borde como variables
	 * (solo si cambian).
	 *
	 * @param array<string, mixed> $t
	 */
	private static function fab_css( array $t ): string {
		$css = self::asset( 'fab.css' ) . self::asset( 'fab/' . $t['position'] . '.css' );
		if ( 'circle' !== $t['shape'] ) {
			$css .= self::asset( 'fab/shape-' . $t['shape'] . '.css' );
		}
		if ( 'solid' !== $t['style'] ) {
			$css .= self::asset( 'fab/style-' . $t['style'] . '.css' );
		}
		$vars = ( 52 !== (int) $t['size'] ? '--imm-fab-s:' . (int) $t['size'] . 'px;' : '' ) . ( 16 !== (int) $t['offset'] ? '--imm-fab-o:' . (int) $t['offset'] . 'px;' : '' );
		return $css . ( '' !== $vars ? '.imm-fab{' . $vars . '}' : '' );
	}

	/**
	 * Piezas opcionales del panel: solo las que el perfil usa (panel/).
	 *
	 * @param array<string, mixed> $d
	 */
	private static function panel_extras( array $d ): string {
		$places = $d['places']['enabled'] && $d['places']['items']; // Usa las piezas del texto libre y de los enlaces de la cuenta.
		$files = array_keys(
			array_filter(
				array(
					'pills'   => $d['language_switcher'] || $d['currency'],
					'call'    => $d['call']['enabled'] && '' !== $d['call']['number'],
					'block'   => ( $d['block']['enabled'] && '' !== $d['block']['content'] ) || $places,
					'account' => ( $d['account'] && $d['account_links'] ) || $places,
					'places'  => $places,
				)
			)
		);
		return implode( '', array_map( static fn( $f ) => self::asset( 'panel/' . $f . '.css' ), $files ) );
	}

	/** Alto de la franja de anuncio en px (el de announce.css). */
	private const ANNOUNCE = 36;

	/**
	 * Franja de anuncio: va en la cabecera de la página, con el CSS crítico, solo si hay un mensaje vigente.
	 * Debajo de la barra superior está en el contenido (se va al bajar); encima, fija: la barra y el
	 * espacio reservado bajan su alto. Cerrada (.imm-a0, antes del primer pintado) no ocupa nada.
	 *
	 * @param array<string, mixed> $profile
	 */
	private static function announce_css( array $profile, int $bp, string $root, int $appbar ): string {
		$a = $profile['announce'];
		if ( null === Renderer::announcement( $profile, time() ) ) {
			return '';
		}
		$css = self::asset( 'announce.css' ) . '.imm-ann{background:' . $a['bg'] . ';color:' . $a['fg'] . '}';
		if ( Renderer::announce_above( $profile ) ) {
			$h    = self::ANNOUNCE . 'px + env(safe-area-inset-top,0px)';
			$on   = 'html:not(.imm-a0)' . ( '' !== $root ? ':not(.imm-framed)' : '' ) . ' ';
			$css .= '@media (max-width:' . $bp . 'px){div.imm-ann{position:fixed;top:var(--wp-admin--admin-bar--height,0px);right:0;left:0;z-index:99991;box-sizing:border-box;height:calc(' . $h . ');padding-top:env(safe-area-inset-top,0px)}'
				. $on . '.imm-appbar{top:calc(' . $h . ' + var(--wp-admin--admin-bar--height,0px));padding-top:0}'
				. $on . 'body{padding-top:calc(' . ( self::ANNOUNCE + $appbar ) . 'px + env(safe-area-inset-top,0px))!important}' . rtrim( $on ) . '{scroll-padding-top:' . ( self::ANNOUNCE + $appbar ) . 'px}}';
		}
		return $css . ( $a['desktop'] ? '' : '@media (min-width:' . ( $bp + 1 ) . 'px){.imm-ann{display:none!important}}' )
			. ( $a['close'] || '' !== $root ? implode( ',', array_filter( array( $a['close'] ? '.imm-a0 .imm-ann' : '', '' !== $root ? '.imm-framed .imm-ann' : '' ) ) ) . '{display:none!important}' : '' );
	}

	/**
	 * CSS de la ficha de producto (barra de compra y, si se usa, la cabecera sobre las fotos), solo
	 * en celulares. Colores propios del botón como variables.
	 *
	 * Dentro de un iframe de otro sitio (`$root`) no se ve ni reserva espacio, como el resto del menú.
	 *
	 * @param array<string, mixed> $profile
	 */
	private static function product_css( array $profile, int $bp, string $root ): string {
		$p = $profile['product'];
		if ( ! $p['enabled'] ) {
			return '';
		}
		$css = 'none' !== $p['bar'] ? self::asset( 'product.css' ) : '';
		if ( Renderer::product_head_on( $profile ) ) {
			// Sólida, con los colores propios de la barra superior (si los tiene).
			$css .= self::asset( 'product-head.css' ) . str_replace( '.imm-appbar{', '.imm-ph{', self::app_bar_colors( $profile['app_bar'] ) );
			// Las migas de pan de WooCommerce (clásicas y de bloques) quedarían debajo de los botones;
			// «volver» ya lleva a la categoría. Solo en el celular y solo si el dueño no las quiere ver.
			$css .= $p['hide_crumbs'] ? $root . 'body.single-product :is(.woocommerce-breadcrumb,.wp-block-woocommerce-breadcrumbs){display:none!important}' : '';
		}
		if ( '' === $css ) {
			return '';
		}
		if ( $p['custom_colors'] ) {
			$c    = $p['colors'];
			$css .= '.imm-buy{--imm-buy-ab:' . $c['add_bg'] . ';--imm-buy-af:' . $c['add_fg'] . ';--imm-buy-bb:' . $c['buy_bg'] . ';--imm-buy-bf:' . $c['buy_fg'] . '}';
		}
		// La barra de compra reserva su alto abajo (aunque la barra inferior no se muestre en la ficha).
		$css .= 'none' !== $p['bar'] ? ( '' !== $root ? $root : 'html ' ) . 'body.single-product{padding-bottom:calc(' . ( 'floating' === $p['shape'] ? 78 : 66 ) . 'px + env(safe-area-inset-bottom,0px))!important}' : '';
		return '@media (max-width:' . $bp . 'px){' . $css . '}@media (min-width:' . ( $bp + 1 ) . 'px){.imm-buy,.imm-ph{display:none!important}}'
			. ( '' !== $root ? '.imm-framed :is(.imm-buy,.imm-ph){display:none!important}' : '' );
	}

	/**
	 * Barra de acción de servicios y proyectos: la misma de una ficha de producto, en la página donde
	 * se imprime (sin depender de las clases que ponga el tema en el <body>).
	 *
	 * @param array<string, mixed> $profile
	 */
	private static function action_css( array $profile, int $bp, string $root ): string {
		$a = $profile['action_bar'];
		if ( ! $a['enabled'] || ! $a['items'] ) {
			return '';
		}
		$body = 'body:not(#_)'; // Gana al espacio que reservan la barra inferior y la superior.
		$css  = self::asset( 'product.css' );
		if ( in_array( true, array_column( $a['items'], 'name' ), true ) ) {
			$css .= self::asset( 'action-name.css' );
		}
		if ( ContentParts::action_head_on( $profile ) ) {
			$css .= str_replace( 'body.single-product', $body, self::asset( 'product-head.css' ) ) . str_replace( '.imm-appbar{', '.imm-ph{', self::app_bar_colors( $profile['app_bar'] ) );
			$css .= 'solid' === $a['header'] ? 'html:not(.imm-framed) ' . $body . '{padding-top:calc(56px + env(safe-area-inset-top,0px))!important}' : '';
		}
		if ( $a['custom_colors'] ) {
			$c    = $a['colors'];
			$css .= '.imm-buy{--imm-buy-ab:' . $c['main_bg'] . ';--imm-buy-af:' . $c['main_fg'] . ';--imm-buy-bb:' . $c['alt_bg'] . ';--imm-buy-bf:' . $c['alt_fg'] . '}';
		}
		$css .= ( '' !== $root ? $root : 'html ' ) . $body . '{padding-bottom:calc(' . ( 'floating' === $a['shape'] ? 78 : 66 ) . 'px + env(safe-area-inset-bottom,0px))!important}';
		return '@media (max-width:' . $bp . 'px){' . $css . '}@media (min-width:' . ( $bp + 1 ) . 'px){.imm-buy,.imm-ph{display:none!important}}'
			. ( '' !== $root ? '.imm-framed :is(.imm-buy,.imm-ph){display:none!important}' : '' );
	}

	/**
	 * Secciones a un toque: el diseño de las subcategorías de una tienda.
	 *
	 * @param array<string, mixed> $s
	 */
	private static function sections_css( array $s, int $bp, string $root ): string {
		return ! $s['enabled'] || ! $s['items'] ? '' : self::asset( 'subs.css' ) . self::subs_style( (string) $s['style'], (string) $s['size'] )
			// Dentro de la rejilla de entradas del tema: la fila completa.
			. '.imm-secs{grid-column:1/-1;flex:0 0 100%;width:100%;margin-top:8px}'
			. ( $s['desktop'] ? '' : '@media (min-width:' . ( $bp + 1 ) . 'px){.imm-secs{display:none!important}}' )
			. ( '' !== $root ? '.imm-framed .imm-secs{display:none!important}' : '' );
	}

	/** Plantilla y tamaño de las subcategorías o secciones (listing/). */
	private static function subs_style( string $style, string $size ): string {
		$files = match ( $style ) {
			'rows'      => array( 'circles', 'rows' ),
			'chips_img' => array( 'chips', 'chips-img' ),
			default     => array( $style ),
		};
		$px = 'cards' === $style ? array( 'sm' => 64, 'md' => 76, 'lg' => 96 ) : array( 'sm' => 52, 'md' => 64, 'lg' => 80 );
		return implode( '', array_map( static fn( $f ) => self::asset( 'listing/' . $f . '.css' ), $files ) ) . ( 64 !== $px[ $size ] ? '.imm-lst{--imm-sub:' . $px[ $size ] . 'px}' : '' );
	}

	/**
	 * Página de directorio: el diseño de la página de categorías.
	 *
	 * @param array<string, mixed> $dir
	 */
	public static function directory( array $dir ): string {
		return self::asset( 'catalog.css' ) . self::asset( 'catalog/' . $dir['layout'] . '.css' ) . ( $dir['search'] ? self::asset( 'catalog/search.css' ) : '' );
	}

	/**
	 * CSS del listado de categoría: la base y solo la plantilla elegida de las subcategorías y de la
	 * barra (listing/). La barra es del celular; las subcategorías, también en escritorio si se pidió.
	 *
	 * @param array<string, mixed> $profile
	 */
	private static function listing_css( array $profile, int $bp, string $root ): string {
		if ( ! Renderer::listing_on( $profile ) ) {
			return '';
		}
		$l   = $profile['listing'];
		$bar = 'none' !== $l['bar'] && ( $l['sort'] || 'none' !== $l['filter'] );
		$css = self::asset( 'subs.css' ) . self::asset( 'listing.css' ) . ( $l['subcats'] ? self::subs_style( (string) $l['style'], (string) $l['size'] ) : '' );
		if ( $bar && $l['columns'] && 'floating' !== $l['bar'] ) {
			// Una o dos columnas: solo cuando el visitante la elige (clase .imm-cols) y solo en el celular.
			$css .= '@media (max-width:' . $bp . 'px){' . self::asset( 'listing/columns.css' ) . '}';
		}
		if ( $bar && 'pills' !== $l['bar'] ) {
			$css .= self::asset( 'listing/bar-' . $l['bar'] . '.css' );
			if ( 'floating' === $l['bar'] && $profile['bottom_bar']['enabled'] && $profile['bottom_bar']['items'] ) {
				$css .= '.imm-lbar{--imm-lst-bb:var(--imm-bb-h)}'; // Encima de la barra inferior.
			}
		}
		$mobile = $bar && $l['hide_theme'] ? self::scope( $root, '.woocommerce-ordering,.woocommerce-result-count,.wp-block-woocommerce-catalog-sorting,.wp-block-woocommerce-product-results-count,.storefront-sorting .imm-lst~.woocommerce-pagination' ) . '{display:none!important}' : '';
		$wide   = $l['subcats'] && $l['desktop'] ? '.imm-lbar-w{display:none!important}' : '.imm-lst{display:none!important}';
		return $css . ( '' !== $mobile ? '@media (max-width:' . $bp . 'px){' . $mobile . '}' : '' ) . '@media (min-width:' . ( $bp + 1 ) . 'px){' . $wide . '}'
			. ( '' !== $root ? '.imm-framed .imm-lst{display:none!important}' : '' );
	}

	/**
	 * Diseño del buscador: solo las variantes elegidas (search/). La tarjeta centrada, solo en escritorio.
	 *
	 * @param array<string, mixed> $s
	 */
	private static function search_design( array $s, int $bp ): string {
		$files = array();
		if ( 'color' === $s['header'] ) {
			$files[] = 'header-color';
		}
		if ( 'pill' !== $s['field'] ) {
			$files[] = 'field-' . $s['field'];
		}
		if ( 'list' === $s['list'] ) {
			$files[] = 'list';
		}
		if ( $s['cats'] ) {
			$files[] = 'cats';
		}
		$css = implode( '', array_map( static fn( $f ) => self::asset( 'search/' . $f . '.css' ), $files ) );
		return $css . ( 'sheet' === $s['layout'] ? '@media (min-width:' . ( $bp + 1 ) . 'px){' . self::asset( 'search/sheet.css' ) . '}' : '' );
	}

	/**
	 * Diseño de la cascada: solo las variantes elegidas (desktop/) y, con columnas fijas, la plantilla.
	 * La base (cascade.css) viaja en desktop.js, que solo descargan las pantallas anchas.
	 *
	 * @param array<string, mixed> $desk
	 */
	private static function cascade_design( array $desk ): string {
		$css = 'auto' !== $desk['columns'] ? '.imm-drawer{--imm-cols:repeat(' . (int) $desk['columns'] . ',minmax(0,1fr))}' : '';
		$files = array();
		if ( 'bold' !== $desk['headings'] ) {
			$files[] = 'headings-' . $desk['headings'];
		}
		if ( 'cards' === $desk['groups'] ) {
			$files[] = 'groups-cards';
		}
		if ( 'tint' !== $desk['active'] ) {
			$files[] = 'active-' . $desk['active'];
		}
		if ( $desk['images'] ) {
			$files[] = 'images';
		}
		if ( 'bottom' === $desk['view_all'] ) {
			$files[] = 'view-all-bottom';
		}
		return $css . implode( '', array_map( static fn( $f ) => self::asset( 'desktop/' . $f . '.css' ), $files ) );
	}

	/**
	 * Barra inferior con solo las variantes elegidas (indicador, etiquetas ocultas, flotante,
	 * translúcida, botón central).
	 *
	 * @param array<string, mixed> $bar
	 */
	private static function bottom_bar_css( array $bar ): string {
		$files = array( 'bbar' );
		if ( 'color' !== $bar['indicator'] ) {
			$files[] = 'bbar/ind-' . $bar['indicator'];
		}
		if ( 'labels' !== $bar['style'] ) {
			$files[] = 'bbar/labels-hidden';
		}
		if ( 'bar' !== $bar['shape'] ) {
			$files[] = 'bbar/' . $bar['shape']; // floating | rounded
		}
		if ( $bar['blur'] ) {
			$files[] = 'bbar/blur';
		}
		if ( in_array( true, array_column( $bar['items'], 'prominent' ), true ) ) {
			$files[] = 'bbar/main';
		}
		return implode( '', array_map( static fn( $f ) => self::asset( $f . '.css' ), $files ) );
	}

	/** Familias tipográficas del sistema (no se descarga ninguna fuente). */
	private const FONTS = array(
		'system'  => 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
		'rounded' => 'ui-rounded,"SF Pro Rounded","Nunito","Varela Round","Quicksand",system-ui,-apple-system,"Segoe UI",sans-serif',
		'serif'   => 'ui-serif,"New York","Iowan Old Style","Palatino Linotype",Palatino,Georgia,"Times New Roman",serif',
	);

	private const EASE = array(
		'smooth' => 'cubic-bezier(.2,.8,.2,1)',
		'snappy' => 'cubic-bezier(.16,1,.3,1)',
		'spring' => 'cubic-bezier(.16,1,.3,1)',
	);

	/** Resorte suave (≈4 % de rebote) para submenús e ítems; el panel nunca rebota (dejaría un hueco). */
	private const SPRING = 'linear(0,.157 7.4%,.483 15.3%,.788 24.2%,.958 32.4%,1.032 40.6%,1.045 47.6%,1.03 56.5%,1.008 68.5%,.998 82%,1)';

	private const SHADOW = array(
		'none'   => 'none',
		'soft'   => '0 0 0 1px rgb(0 0 0 / .04),0 18px 48px -12px rgb(0 0 0 / .28)',
		'strong' => '0 0 0 1px rgb(0 0 0 / .06),0 28px 70px -10px rgb(0 0 0 / .5)',
	);

	/** Opciones cuyo valor no predeterminado tiene un archivo de variante en assets/dist/styles. */
	private const VARIANTS = array( 'panel', 'header', 'items', 'icons', 'headings', 'active', 'chevron', 'badge', 'search', 'overlay' );

	/**
	 * CSS del estilo visual del panel: variables (tipografía, peso, movimiento, sombra) y solo las
	 * variantes elegidas. Así cada sitio descarga el CSS de su estilo y nada más.
	 *
	 * @param array<string, mixed>      $style
	 * @param array<string, string|int> $tokens
	 */
	public static function style( array $style, array $tokens ): string {
		$weight = array(
			'regular'  => 400,
			'medium'   => 500,
			'semibold' => 600,
		);
		$vars   = '--imm-fw:' . ( $weight[ $style['weight'] ] ?? 500 ) . ';--imm-shadow:' . ( self::SHADOW[ $style['shadow'] ] ?? self::SHADOW['soft'] ) . ';';
		$vars  .= '--imm-ease:' . ( self::EASE[ $style['motion'] ] ?? self::EASE['smooth'] ) . ';';
		if ( isset( self::FONTS[ $style['font'] ] ) ) {
			$vars .= '--imm-ff:' . self::FONTS[ $style['font'] ] . ';';
		}
		// Sangría de los separadores: alineados con el texto (después del icono si lo hay).
		$sep   = array(
			'none'  => 18,
			'plain' => 52,
			'soft'  => 66,
			'tile'  => 64,
			'color' => 62,
		);
		$vars .= '--imm-sep:' . ( $sep[ $style['icons'] ] ?? 18 ) . 'px;';
		if ( 'image' === $style['header'] && '' !== $style['header_image']['url'] ) {
			$vars .= '--imm-head-img:url("' . str_replace( array( '"', '\\', "\n" ), '', esc_url_raw( (string) $style['header_image']['url'] ) ) . '");';
		}
		$css = ':root{' . $vars . '}';
		if ( 'spring' === $style['motion'] ) {
			$css .= '@supports (transition-timing-function:linear(0,1)){:root{--imm-ease-l:' . self::SPRING . '}}';
		}

		foreach ( self::VARIANTS as $key ) {
			$value = (string) ( $style[ $key ] ?? '' );
			if ( 'panel' === $key && 'glass' === $value ) {
				$css .= self::asset( 'styles/panel-floating.css' );
			}
			$css .= self::asset( 'styles/' . $key . '-' . $value . '.css' );
		}
		if ( ! empty( $style['stagger'] ) ) {
			$css .= self::asset( 'styles/stagger.css' );
		}
		return $css;
	}

	/**
	 * Colores del modo oscuro. El ítem activo de la barra inferior usa el color de la marca, pensado
	 * para fondo claro: si sobre el oscuro no se lee (menos de 4,5:1) se aclara lo justo.
	 *
	 * @param array<string, mixed> $design
	 * @return array<string, string|int>
	 */
	private static function dark( array $design ): array {
		$tokens = $design['dark_tokens'];
		$color  = (string) ( $tokens['bbar_active'] ?? $design['tokens']['bbar_active'] ?? '' );
		$bg     = (string) ( $tokens['bbar_bg'] ?? '' );
		if ( preg_match( '/^#[0-9a-f]{6}$/i', $color ) && preg_match( '/^#[0-9a-f]{6}$/i', $bg ) ) {
			$fixed = $color;
			for ( $white = 10; $white <= 100 && self::contrast( $fixed, $bg ) < 4.5; $white += 10 ) {
				$fixed = '#';
				foreach ( array( 1, 3, 5 ) as $i ) {
					$c      = hexdec( substr( $color, $i, 2 ) );
					$fixed .= sprintf( '%02x', (int) round( $c + ( 255 - $c ) * $white / 100 ) );
				}
			}
			if ( $fixed !== $color ) {
				$tokens['bbar_active'] = $fixed;
			}
		}
		return $tokens;
	}

	/** Contraste WCAG entre dos colores #rrggbb. */
	public static function contrast( string $a, string $b ): float {
		$lum = static function ( string $hex ): float {
			$sum = 0.0;
			foreach ( array( 1 => 0.2126, 3 => 0.7152, 5 => 0.0722 ) as $i => $weight ) {
				$x    = hexdec( substr( $hex, $i, 2 ) ) / 255;
				$sum += $weight * ( $x <= 0.03928 ? $x / 12.92 : ( ( $x + 0.055 ) / 1.055 ) ** 2.4 );
			}
			return $sum;
		};
		$x = array( $lum( $a ), $lum( $b ) );
		return ( max( $x ) + 0.05 ) / ( min( $x ) + 0.05 );
	}

	/** @param array<string, string|int> $tokens */
	private static function vars( array $tokens ): string {
		$out = '';
		foreach ( $tokens as $key => $value ) {
			if ( isset( self::NUMERIC[ $key ] ) ) {
				[ $name, $unit ] = self::NUMERIC[ $key ];
				$out            .= $name . ':' . ( 'overlay' === $key ? round( (int) $value / 100, 2 ) : (int) $value . $unit ) . ';';
				continue;
			}
			$out .= '--imm-' . str_replace( '_', '-', $key ) . ':' . $value . ';';
		}
		return '' === $out ? '' : ':root{' . $out . '}';
	}

	private static function asset( string $file ): string {
		$path = IMM_DIR . '/assets/dist/' . $file;
		return is_readable( $path ) ? trim( (string) file_get_contents( $path ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
