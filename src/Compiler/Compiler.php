<?php
declare(strict_types=1);

namespace ImaginaMenu\Compiler;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Core\Health;
use ImaginaMenu\Core\Lock;
use ImaginaMenu\Integrations\CachePurge;
use ImaginaMenu\Integrations\Languages;
use ImaginaMenu\Repository\MenuRepository;
use ImaginaMenu\Repository\ProfileRepository;
use ImaginaMenu\Repository\SettingsRepository;
use ImaginaMenu\Rest\LiveSearch;
use ImaginaMenu\Sources\SourceResolver;

/**
 * Convierte menús, perfiles y ajustes en la configuración que usa el frontend.
 * Todo el trabajo caro (consultas, árboles, HTML, CSS) ocurre aquí, al publicar.
 */
final class Compiler {

	public const STATE_OPTION = 'imm_compile_state';
	public const DIRTY_OPTION = 'imm_dirty';
	public const REFS_OPTION  = 'imm_refs';

	/** Cambios del admin que esperan a «Publicar» y no son borradores (ajustes, orden, borrados). */
	public const PENDING_OPTION = 'imm_pending';

	/** Recompilación diaria: recoge lo que no avisa (fotos, conteos, cambios directos en la base). */
	public const DAILY = 'imm_daily';

	private const LOCK        = 'imm_compile_lock';

	private SourceResolver $resolver;

	/** Con más ítems que esto, «auto» pasa los niveles profundos a <template>. */
	public const HYBRID_FROM = 150;

	/** @var array<int, array<string, string>> Etiquetas por perfil (analítica). */
	private array $labels = array();

	/** @var array<string, string> Cadenas traducibles encontradas. */
	private array $strings = array();

	/** @var array<string, array<string, mixed>> Mapas de contenido (ContentMap), compartidos entre perfiles. */
	private array $maps = array();

	/** @var list<int> Inicios y fines de campañas (Core\Schedule). */
	private array $bounds = array();

	public function __construct(
		private MenuRepository $menus,
		private ProfileRepository $profiles,
		private SettingsRepository $settings
	) {}

	/**
	 * Compila lo publicado, escribe los archivos y purga la caché de página.
	 *
	 * Una sola compilación a la vez: si hay otra en curso espera hasta $wait segundos. Si aun así no
	 * termina, queda pendiente para el cron y el estado lleva 'queued'.
	 *
	 * @param bool $auto Nadie pulsó «Publicar» (cambió una categoría, una página…): el vaciado de la caché tiene tope.
	 * @return array<string, mixed> Estado de la compilación.
	 */
	public function publish( bool $purge = true, int $wait = 15, bool $auto = false ): array {
		if ( ! Lock::acquire( self::LOCK, 2 * MINUTE_IN_SECONDS, $wait ) ) {
			self::mark_dirty();
			if ( ! wp_next_scheduled( 'imm_recompile' ) ) {
				wp_schedule_single_event( time() + 30, 'imm_recompile' );
			}
			return array( 'queued' => true, 'ok' => true, 'error' => '' ) + $this->state(); // Se compila en segundo plano.
		}
		try {
			// Si algo cambia mientras se compila, la marca es otra y no se borra al terminar.
			$mark     = self::dirty_mark();
			$config   = $this->build( false );
			$previous = $this->state();
			$bounds   = $config['bounds'];
			unset( $config['bounds'] );
			$live = Storage::load();
			// Si nada cambió (p. ej. se editó una categoría que no sale en el menú), no se reescribe ni se
			// vacía la caché de todo el sitio.
			$same = ( $previous['hash'] ?? '' ) === $config['hash'] && ! empty( $previous['ok'] ) && ( $live['hash'] ?? '' ) === $config['hash'] && ( $live['version'] ?? '' ) === IMM_VERSION;
			// Lo que solo usa el admin no va al archivo que se carga en cada visita.
			$ok = $same || Storage::write_config( array_diff_key( $config, array_flip( array( 'labels', 'strings', 'refs', 'warnings' ) ) ) );
			$state  = array(
				'ok'          => $ok,
				'time'        => time(),
				'hash'        => $config['hash'],
				'sizes'       => $config['sizes'],
				'warnings'    => $config['warnings'],
				'error'       => $ok ? '' : __( 'No se pudo escribir en wp-content/imagina-menu. Revisa los permisos de la carpeta.', 'imagina-menu' ),
				'purged'      => array(),
				'languages'   => $config['languages'],
				'unchanged'   => $same,
			);
			if ( $ok ) {
				self::clear_dirty( $mark );
				delete_option( self::PENDING_OPTION );
				Health::clear();
				update_option( self::REFS_OPTION, $config['refs'], false );
				update_option( 'imm_labels', $config['labels'], false );
				update_option( 'imm_i18n_strings', $config['strings'], false );
				\ImaginaMenu\Analytics\Stats::sync_schedule( ! empty( $config['settings']['analytics_server'] ) );
				$urls = static fn( ?array $c ): array => array_values( array_filter( array_column( (array) ( $c['profiles'] ?? array() ), 'css_url' ) ) );
				Storage::cleanup( $urls( $config ), $urls( $live ) );
				if ( ! wp_next_scheduled( self::DAILY ) ) {
					wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::DAILY );
				}
				$state['next_change'] = \ImaginaMenu\Core\Schedule::sync( $bounds );
				if ( $purge && ! $same ) {
					$state['purged'] = $auto ? CachePurge::automatic() : CachePurge::purge_all();
				}
			}
			update_option( self::STATE_OPTION, $state, false );
			do_action( 'imm/compiled', $config, $state );
			return $state;
		} catch ( \Throwable $e ) {
			// Otro plugin (o una traducción mal hecha) falló a mitad: el sitio sigue con el menú que tenía, y quien
			// administra ve el motivo en vez de un error 500.
			error_log( 'Imagina Menu: no se pudo compilar: ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			$state = array(
				'ok'    => false,
				'time'  => time(),
				'error' => __( 'No se pudo preparar el menú; el sitio sigue con el anterior. Motivo:', 'imagina-menu' ) . ' ' . $e->getMessage(),
			) + $this->state();
			update_option( self::STATE_OPTION, $state, false );
			return $state;
		} finally {
			Lock::release( self::LOCK );
		}
	}

	/** @return array<string, mixed> */
	public function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/** Algo cambió fuera del plugin: se recompila en segundo plano. Cada marca es distinta. */
	public static function mark_dirty(): void {
		update_option( self::DIRTY_OPTION, uniqid( '', true ), false );
	}

	/** Marca actual, leída de la base (otro proceso pudo ponerla después de arrancar este). */
	private static function dirty_mark(): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::DIRTY_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private static function clear_dirty( string $mark ): void {
		global $wpdb;
		if ( '' !== $mark ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => self::DIRTY_OPTION, 'option_value' => $mark ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_delete( self::DIRTY_OPTION, 'options' );
		}
	}

	/** El admin cambió algo sin borrador (ajustes, orden, un borrado): falta publicar. */
	public static function mark_pending(): void {
		update_option( self::PENDING_OPTION, 1, false );
	}

	public static function is_pending(): bool {
		return (bool) get_option( self::PENDING_OPTION, false );
	}

	public static function is_dirty(): bool {
		return (bool) get_option( self::DIRTY_OPTION, false );
	}

	/**
	 * Configuración completa. Con $draft usa los borradores (vista previa) y deja el CSS inline.
	 *
	 * Se arma como la ve un visitante sin sesión: el resultado es el mismo para todos, y un plugin de
	 * membresía o de permisos le enseñaría de más a quien pulsa «Publicar».
	 *
	 * @return array<string, mixed>
	 */
	public function build( bool $draft ): array {
		$user = get_current_user_id();
		if ( $user > 0 ) {
			wp_set_current_user( 0 );
		}
		try {
			return $this->assemble( $draft );
		} finally {
			if ( $user > 0 ) {
				wp_set_current_user( $user );
			}
		}
	}

	/** @return array<string, mixed> */
	private function assemble( bool $draft ): array {
		$this->resolver = new SourceResolver();
		Languages::forget_urls();
		$this->labels   = array();
		$this->strings  = array();
		$this->bounds   = array();
		$this->maps     = array();
		$settings       = $this->settings->get();
		$menus    = array();
		foreach ( $this->menus->all( $draft ) as $menu ) {
			$menus[ (int) $menu['id'] ] = $menu;
			$this->item_bounds( $menu['items'] );
		}

		$profiles = array();
		$warnings = array();
		$listing  = false;
		$sizes    = array(
			'critical' => 0,
			'css'      => 0,
			'html'     => 0,
			'items'    => 0,
			'css_gz'   => 0,
			'html_gz'  => 0,
		);

		foreach ( $this->profiles->all( $draft ) as $profile ) {
			if ( ! $profile['enabled'] && ! $draft ) {
				continue; // En la vista previa sí: se puede ver el que se está editando (imm_profile).
			}
			if ( Renderer::listing_on( $profile ) || $profile['catalog']['enabled'] ) {
				$this->resolver->ref_taxonomy( 'product_cat' ); // Editar una categoría recompila su listado.
				$listing = true;
			}
			if ( $profile['catalog']['enabled'] ) {
				$this->resolver->ref_post( \ImaginaMenu\Integrations\CatalogPage::id() ); // Su enlace en la barra inferior.
			}
			$compiled = $this->compile_profile( $profile, $menus, $settings, $draft, $warnings );
			$sizes['critical'] = max( $sizes['critical'], strlen( $compiled['critical'] ) );
			$sizes['css']      = max( $sizes['css'], $compiled['css_size'] );
			$sizes['html']     = max( $sizes['html'], strlen( $compiled['sprite'] . implode( '', $compiled['parts'] ) ) );
			$sizes['items']    = max( $sizes['items'], $compiled['item_count'] );
			if ( ! $draft ) {
				$sizes['css_gz']  = max( $sizes['css_gz'], self::gz_size( $compiled['critical'] ) + $compiled['css_gz'] );
				$sizes['html_gz'] = max( $sizes['html_gz'], self::gz_size( $compiled['sprite'] . implode( '', $compiled['parts'] ) ) );
			}
			unset( $compiled['css_size'], $compiled['css_gz'], $compiled['item_count'] );
			if ( ! $profile['enabled'] ) {
				$compiled['off'] = true;
			}
			$profiles[] = $compiled;
		}

		foreach ( Languages::linked_posts() as $id ) {
			$this->resolver->ref_post( $id );
		}
		$config = array(
			'version'  => IMM_VERSION,
			'home'     => Health::origin(),
			'time'     => time(),
			'settings' => array(
				'load_js'     => $settings['load_js'],
				'cart_cookie' => (bool) $settings['cart_cookie'],
				'name_cookie' => (bool) $settings['name_cookie'],
				'analytics_server' => $settings['analytics']['enabled'] && $settings['analytics']['server'],
				'terms'       => $settings['analytics']['enabled'] && $settings['analytics']['terms'],
				'exclude'     => self::exclusions( $settings['exclude'] ),
				'sku'         => (bool) array_filter( $profiles, static fn( $p ) => ! empty( $p['sku'] ) ),
			),
			'profiles' => $profiles,
			'sizes'    => $sizes,
			'warnings' => array_values( array_unique( $warnings ) ),
			'refs'     => $this->resolver->refs(),
			'labels'   => $this->labels,
			'strings'  => $this->strings,
			'languages' => array_values( array_filter( Languages::compiled() ) ),
			'bounds'   => array_values( array_unique( $this->bounds ) ),
		);
		// Categorías de WooCommerce para el listado: en cada visita se leen de aquí (sin consultas).
		if ( $listing && function_exists( 'wc_get_page_id' ) ) {
			$config['cats'] = self::category_map( self::shows_counts( $profiles ) );
		}
		// Lo mismo para el contenido que no es tienda (secciones y directorios).
		if ( $this->maps ) {
			$config['maps'] = $this->maps;
		}
		// Ids válidos para /hit (solo con la analítica en el servidor): el endpoint rechaza los demás.
		if ( ! empty( $config['settings']['analytics_server'] ) ) {
			foreach ( $this->labels as $pid => $map ) {
				$config['hit_ids'][ (int) $pid ] = array_fill_keys( array_map( 'strval', array_keys( $map ) ), 1 );
			}
		}

		// Primero los perfiles con condiciones (en su orden); los generales al final.
		usort( $profiles, static fn( $a, $b ) => ( $a['rules']['conditions'] ? 0 : 1 ) <=> ( $b['rules']['conditions'] ? 0 : 1 ) );
		$config['profiles'] = $profiles;
		$config['hash']     = substr( md5( (string) wp_json_encode( array( $profiles, $config['settings'], $config['hit_ids'] ?? array(), $config['cats'] ?? null, $this->visible_maps(), $config['home'], IMM_VERSION ) ) ), 0, 12 );
		return apply_filters( 'imm/compile/config', $config, $draft );
	}

	/**
	 * @param array<string, mixed>              $profile
	 * @param array<int, array<string, mixed>>  $menus
	 * @param array<string, mixed>              $settings
	 * @param list<string>                      $warnings
	 * @return array<string, mixed>
	 */
	private function compile_profile( array $profile, array $menus, array $settings, bool $draft, array &$warnings ): array {
		if ( 'theme_selector' === $profile['trigger']['mode'] && '' === $profile['trigger']['selector'] ) {
			/* translators: %s: nombre del perfil */
			$warnings[] = self::notice( __( 'El perfil «%s» se abre con el botón del tema, pero falta el selector.', 'imagina-menu' ), $profile['title'] );
		}

		if ( $profile['bottom_bar']['enabled'] ) {
			foreach ( $profile['bottom_bar']['items'] as $item ) {
				$from = array( 'phone' => 'call', 'whatsapp' => 'whatsapp' )[ $item['action'] ] ?? '';
				if ( '' === $item['url'] && '' !== $from && '' === $profile['drawer'][ $from ]['number'] ) {
					/* translators: 1: texto del botón, 2: nombre del perfil */
					$warnings[] = self::notice( __( 'El botón «%1$s» de la barra inferior no se muestra en «%2$s»: falta el número.', 'imagina-menu' ), $item['label'], $profile['title'] );
				}
			}
		}
		if ( $profile['bottom_bar']['enabled'] && '' === $profile['bottom_bar']['hide_theme'] && \ImaginaMenu\Integrations\Environment::theme_bar() ) {
			/* translators: 1: nombre del tema, 2: nombre del perfil */
			$warnings[] = self::notice( __( '%1$s tiene su propia barra inferior y se asoma detrás de la de «%2$s». Ocúltala en Barra inferior → Barra del tema.', 'imagina-menu' ), (string) wp_get_theme()->get( 'Name' ), $profile['title'] );
		}
		if ( $profile['app_bar']['enabled'] && '' === $profile['app_bar']['hide_header'] ) {
			/* translators: %s: nombre del perfil */
			$warnings[] = self::notice( __( 'En «%s» la barra superior está activa y la cabecera del tema también se ve en el celular. Indica cuál ocultar en Barra superior → Cabecera del tema.', 'imagina-menu' ), $profile['title'] );
		}

		$content = $this->content( $profile, $warnings );

		foreach ( $profile['rules']['conditions'] as $c ) {
			if ( 'term' === $c['type'] && '' !== $c['value'] ) {
				$this->resolver->ref_taxonomy( (string) $c['value'] );
			}
		}

		$provider     = Languages::provider();
		$langs        = Languages::compiled();
		$default_lang = Languages::default();
		$cfg          = self::client_config( $profile, $settings, $draft );
		foreach ( array_merge( $profile['drawer']['banners'], $profile['catalog']['enabled'] ? $profile['catalog']['banners'] : array() ) as $banner ) {
			array_push( $this->bounds, ...\ImaginaMenu\Core\Schedule::bounds( $banner ) );
		}
		$ann = array();
		if ( $profile['announce']['enabled'] ) {
			foreach ( $profile['announce']['items'] as $message ) {
				array_push( $this->bounds, ...\ImaginaMenu\Core\Schedule::bounds( $message ) );
			}
			$current = Renderer::announcement( $profile, time() );
			$ann     = null !== $current ? array( 'announce_key' => Renderer::announce_key( $current ) ) : array();
		}
		if ( $profile['search']['cats'] ) {
			$this->resolver->ref_taxonomy( 'product_cat' ); // Sus fotos y nombres van en el HTML del buscador.
		}
		$i18n         = array();
		$count        = 0;

		foreach ( $langs as $lang ) {
			$previous = Languages::switch_to( $lang );
			$locale   = Languages::locale( $lang );
			$switched = '' !== $locale && switch_to_locale( $locale );
			try {
				$tr      = new Translator( $lang );
				$p       = $tr->profile( $profile );
				$menu_id = (int) ( $profile['drawer']['menu_by_lang'][ $lang ] ?? 0 );
				$menu_id = $menu_id > 0 && isset( $menus[ $menu_id ] ) ? $menu_id : (int) $profile['drawer']['menu_id'];
				$menu    = $menus[ $menu_id ] ?? ( $menus ? reset( $menus ) : null );
				$raw     = $menu ? $tr->items( $menu['items'], (int) $menu['id'] ) : array();
				$items   = apply_filters( 'imm/menu/items', $this->resolver->for_language( $lang )->resolve( $raw ), $profile, $lang );
				$seen    = array();
				$items   = self::unique_ids( $items, $seen );
				$count   = max( $count, self::count_items( $items ) );
				foreach ( $this->resolver->missing() as $label ) {
					/* translators: %s: texto del enlace del menú */
					$warnings[] = self::notice( __( '«%s» enlaza a una página o categoría que ya no existe o no está publicada: no se muestra (si tiene submenú, sale sin enlace).', 'imagina-menu' ), $label );
				}

				if ( $profile['drawer']['enabled'] && ! $items ) {
					/* translators: %s: nombre del perfil */
					$warnings[] = self::notice( __( 'El perfil «%s» tiene el panel activo pero su menú está vacío.', 'imagina-menu' ), $profile['title'] );
				}

				$depth = (string) $settings['html_depth'];
				SourceResolver::set_home( Languages::home( $lang ), $lang );
				$site  = self::site( $p, $lang ) + array(
					'now'          => time(),
					'hybrid'       => 'hybrid' === $depth || ( 'auto' === $depth && self::count_items( $items ) > self::HYBRID_FROM ),
					'multilingual' => in_array( $provider, array( 'wpml', 'polylang' ), true ),
					'cfg'          => $cfg,
					'track'        => str_contains( $cfg, '"a":{' ),
					'ui'           => $tr->ui( Renderer::ui_strings() ),
					'breakpoint'   => (int) $settings['breakpoint'],
				) + $ann;
				$renderer      = new Renderer( $p, $site );
				$parts         = $renderer->render( $items );
				$i18n[ $lang ] = array(
					'parts'  => $parts,
					'sprite' => $renderer->icons()->sprite(),
					'trail'  => $profile['drawer']['mark_section'] ? ContentMap::trail( $parts, $lang, \ImaginaMenu\Integrations\DirectoryPage::by_type( $profile ) ) : null,
				);
				$this->labels[ (int) $profile['id'] ] = ( $this->labels[ (int) $profile['id'] ] ?? array() ) + $renderer->labels();
				$this->strings                        = $this->strings + $tr->strings();
			} finally {
				SourceResolver::set_home( '' );
				if ( $switched ) {
					restore_previous_locale();
				}
				Languages::restore( $previous );
			}
		}

		$main = $i18n[ $default_lang ] ?? reset( $i18n );
		unset( $i18n[ $default_lang ] );
		if ( 1 === count( $langs ) ) {
			$i18n = array();
		}

		$css     = CssBuilder::build( $profile, $settings );
		$css_url = null;
		if ( ! $draft ) {
			$css_url = Storage::write_css( $css['full'] );
			if ( null === $css_url ) {
				$warnings[] = __( 'No se pudo escribir el CSS en uploads/imagina-menu: se imprime inline.', 'imagina-menu' );
			}
		}

		return array(
			'id'           => (int) $profile['id'],
			'title'        => (string) $profile['title'],
			'rules'        => $this->expand_rules( $profile['rules'] ),
			'parts'        => $main['parts'],
			'sprite'       => $main['sprite'],
			'trail'        => $main['trail'],
			'i18n'         => $i18n,
			'critical'     => $css['critical'],
			'bbar_space'   => $css['bbar_space'],
			'announce_css' => $css['announce'],
			// Solo si se guarda qué se busca: lo usa la página de resultados.
			'cfg'          => ! $draft && $settings['analytics']['enabled'] && $settings['analytics']['terms'] ? str_replace( '<', '\\u003C', $cfg ) : '',
			// Clave del mensaje de la franja: si el visitante ya lo cerró, se oculta antes de pintar.
			'announce_id'  => $profile['announce']['close'] ? (string) ( $ann['announce_key'] ?? '' ) : '',
			'toggle_css'   => $css['toggle'],
			'hbar_css'     => $css['hbar'],
			'hbar_auto'    => 'auto' === $profile['desktop']['bar']['place'],
			'product_css'  => $css['product'],
			'listing_css'  => $css['listing'],
			// Lo que el listado decide en cada visita (los textos ya están en parts['listing']).
			'listing'      => '' !== $css['listing'] ? array_intersect_key( $profile['listing'], array_flip( array( 'shop', 'placement', 'subcats', 'style', 'siblings', 'hide_empty', 'count', 'sort', 'filter', 'results', 'quick', 'chips', 'columns' ) ) ) : null,
			'catalog_css'  => $css['catalog'],
			'catalog'      => $profile['catalog']['enabled'] ? array_diff_key( $profile['catalog'], array( 'banners' => 1 ) ) : null, // Los banners ya van en su HTML.
			'actions'      => $content['actions'],
			'action_css'   => $css['action'],
			'sections'     => $content['sections'],
			'sections_css' => $css['sections'],
			'directory'    => $content['directory'],
			'css_url'      => $css_url,
			'css_inline'   => null === $css_url ? $css['full'] : '',
			'css_size'     => strlen( $css['full'] ),
			'css_gz'       => $draft ? 0 : self::gz_size( $css['full'] ),
			'item_count'   => $count,
			'bbar_hide_on' => $profile['bottom_bar']['hide_on'],
			'trigger'      => array(
				'mode'     => $profile['trigger']['mode'],
				'selector' => $profile['trigger']['selector'],
				'icon'     => $profile['trigger']['icon'],
			),
			// El JS se carga al inicio (no con el primer gesto) si hay que capturar botones del tema.
			'eager'        => 'theme_selector' === $profile['trigger']['mode'] || ( $profile['desktop']['enabled'] && '' !== $profile['desktop']['selector'] ),
			'search'       => $profile['search']['provider'],
			'sku'          => $profile['search']['sku'],
			'color_mode'   => $profile['design']['color_mode'],
		);
	}

	/**
	 * Barra de acción, secciones y directorios: lo que se decide en cada visita y los mapas que leen.
	 *
	 * @param array<string, mixed> $profile
	 * @param list<string>         $warnings
	 * @return array{actions: array<string, mixed>|null, sections: array<string, mixed>|null, directory: array<string, array<string, mixed>>}
	 */
	private function content( array $profile, array &$warnings ): array {
		$out = array(
			'actions'   => null,
			'sections'  => null,
			'directory' => array(),
		);
		$ab  = $profile['action_bar'];
		if ( $ab['enabled'] && $ab['items'] ) {
			$bars = array();
			foreach ( $ab['items'] as $bar ) {
				$fields = array();
				foreach ( $bar['buttons'] as $n => $b ) {
					$value = ContentParts::fallback( $b, $profile );
					if ( str_contains( $value, '{campo:' ) ) {
						$fields[ $n ] = array(
							'a' => $b['action'],
							'v' => $value,
							'm' => $b['message'],
						);
					} elseif ( '' === $value && 'share' !== $b['action'] ) {
						/* translators: 1: texto del botón, 2: nombre del perfil */
						$warnings[] = self::notice( __( 'El botón «%1$s» de la barra de acción no se muestra en «%2$s»: falta el número o el enlace.', 'imagina-menu' ), '' !== $b['label'] ? $b['label'] : $b['action'], $profile['title'] );
					}
				}
				$bars[] = array(
					'types'  => $bar['types'],
					'ids'    => $this->pages_inside( $bar['pages'] ),
					'fields' => $fields,
				);
			}
			$out['actions'] = array(
				'bars'  => $bars,
				'backs' => ContentParts::action_head_on( $profile ) ? self::archives( $profile ) : array(),
			);
		}

		$sec  = $profile['sections'];
		$dirs = \ImaginaMenu\Integrations\DirectoryPage::by_type( $profile );
		if ( $sec['enabled'] && $sec['items'] ) {
			$items = array();
			foreach ( $sec['items'] as $item ) {
				$tree = '' === $item['taxonomy'];
				if ( ! ContentMap::type_ok( $item['type'] ) || ( $tree && ! is_post_type_hierarchical( $item['type'] ) ) || ( ! $tree && ! ContentMap::taxonomy_ok( $item['taxonomy'], $item['type'] ) ) || ( 'page' === $item['type'] && ! $item['pages'] ) ) {
					continue; // El tipo de contenido ya no existe (se quitó su plugin), o faltan las páginas.
				}
				$items[] = array(
					'type'     => $item['type'],
					'taxonomy' => $item['taxonomy'],
					'map'      => $this->map(
						array(
							'type'     => $item['type'],
							'taxonomy' => $item['taxonomy'],
							'roots'    => 'page' === $item['type'] ? $item['pages'] : array(),
							'images'   => 'chips' !== $sec['style'],
							'counts'   => (bool) $sec['count'],
							'hide_empty' => (bool) $sec['hide_empty'],
							'directories' => $dirs,
						)
					),
				);
			}
			$out['sections'] = $items ? array( 'items' => $items ) + array_intersect_key( $sec, array_flip( array( 'placement', 'single', 'style', 'siblings', 'hide_empty', 'count' ) ) ) : null;
		}

		if ( $profile['directory']['enabled'] ) {
			foreach ( $profile['directory']['items'] as $dir ) {
				if ( ! ContentMap::type_ok( $dir['type'] ) || ( '' !== $dir['taxonomy'] && ! ContentMap::taxonomy_ok( $dir['taxonomy'], $dir['type'] ) ) ) {
					/* translators: 1: título del directorio, 2: nombre del perfil */
					$warnings[] = self::notice( __( 'El directorio «%1$s» de «%2$s» usa un tipo de contenido que ya no existe.', 'imagina-menu' ), '' !== $dir['title'] ? $dir['title'] : $dir['id'], $profile['title'] );
					continue;
				}
				$out['directory'][ $dir['id'] ] = array(
					'map'  => $this->map(
						array(
							'type'     => $dir['type'],
							'taxonomy' => $dir['taxonomy'],
							'posts'    => '' !== $dir['taxonomy'] && $dir['posts'],
							'parent'   => $dir['parent'],
							'orderby'  => $dir['orderby'],
							'images'   => $dir['images'],
							'excerpt'  => 'cards' === $dir['layout'] && $dir['excerpt'],
							'hide_empty' => (bool) $dir['hide_empty'],
						)
					),
					'css'  => CssBuilder::directory( $dir ),
				) + array_intersect_key( $dir, array_flip( array( 'layout', 'groups', 'images', 'hide_empty', 'view_all' ) ) );
				$this->resolver->ref_post( \ImaginaMenu\Integrations\DirectoryPage::id( $dir['id'] ) );
			}
		}
		return $out;
	}

	/**
	 * Clave del mapa con esas opciones (se arma una vez aunque lo usen varios módulos o perfiles).
	 *
	 * @param array<string, mixed> $o
	 */
	private function map( array $o ): string {
		$key = substr( md5( (string) wp_json_encode( $o ) ), 0, 10 );
		if ( ! isset( $this->maps[ $key ] ) ) {
			$this->maps[ $key ]       = ContentMap::build( $o, $this->resolver );
			$this->hide_empty[ $key ] = ! empty( $o['hide_empty'] );
		}
		return $key;
	}

	/** @var array<string, bool> Mapas donde lo vacío no se muestra. */
	private array $hide_empty = array();

	/**
	 * Los mapas sin los temas vacíos que nadie ve. Es lo que cuenta para saber si algo cambió: una
	 * etiqueta nueva sin contenido (la puede crear cualquier colaborador) no vacía la caché del sitio.
	 *
	 * @return array<string, mixed>
	 */
	private function visible_maps(): array {
		$out = $this->maps;
		foreach ( $out as $key => $map ) {
			if ( empty( $this->hide_empty[ $key ] ) ) {
				continue;
			}
			$empty = array_keys( array_filter( $map['cats'], static fn( $c ) => 1 > (int) $c['c'] ) );
			if ( ! $empty ) {
				continue;
			}
			$out[ $key ]['cats'] = array_diff_key( $map['cats'], array_flip( $empty ) );
			foreach ( array( 'kids', 'roots' ) as $list ) {
				foreach ( $map[ $list ] as $parent => $ids ) {
					$out[ $key ][ $list ][ $parent ] = array_values( array_diff( $ids, $empty ) );
				}
				$out[ $key ][ $list ] = array_filter( $out[ $key ][ $list ] );
			}
		}
		return $out;
	}

	/**
	 * Páginas elegidas (con sus traducciones) y todo lo que tienen dentro.
	 *
	 * @param list<int> $ids
	 * @return list<int>
	 */
	private function pages_inside( array $ids ): array {
		if ( ! $ids ) {
			return array();
		}
		$all = self::translations( $ids, 'post', '' );
		foreach ( $all as $id ) {
			$type = (string) get_post_type( $id );
			$this->resolver->ref_post( $id );
			if ( is_post_type_hierarchical( $type ) ) {
				$this->resolver->ref_type( $type );
				$all = array_merge( $all, self::inside( $id, $type ) );
			}
		}
		return array_values( array_unique( $all ) );
	}

	/**
	 * Todo lo publicado dentro de una página, a cualquier nivel. No se usa get_pages( child_of ): con dos
	 * páginas que se tienen una a otra de padre (bases importadas a mano) WordPress no termina nunca.
	 *
	 * @return list<int>
	 */
	private static function inside( int $root, string $type ): array {
		static $parents = array();
		if ( ! isset( $parents[ $type ] ) ) {
			$parents[ $type ] = array();
			foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'id=>parent', 'no_found_rows' => true, 'orderby' => 'none' ) ) as $id => $parent ) {
				$parents[ $type ][ (int) ( is_object( $parent ) ? $parent->post_parent : $parent ) ][] = (int) ( is_object( $parent ) ? $parent->ID : $id );
			}
		}
		$out  = array();
		$next = $parents[ $type ][ $root ] ?? array();
		while ( $next ) {
			$id = array_shift( $next );
			if ( $id !== $root && ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $id;
				array_push( $next, ...( $parents[ $type ][ $id ] ?? array() ) );
			}
		}
		return array_values( $out );
	}

	/**
	 * Aviso con datos. Una traducción con marcadores de más no puede impedir que se publique el menú.
	 */
	private static function notice( string $format, string ...$values ): string {
		try {
			return vsprintf( $format, $values );
		} catch ( \Throwable $e ) {
			return $format . ' ' . implode( ', ', $values );
		}
	}

	/**
	 * Página que lista cada tipo de contenido: a donde lleva «volver» sin JS.
	 *
	 * @param array<string, mixed> $profile
	 * @return array<string, string>
	 */
	private static function archives( array $profile ): array {
		$out  = array();
		$dirs = \ImaginaMenu\Integrations\DirectoryPage::by_type( $profile );
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			$url = in_array( $type, array( 'page', 'attachment' ), true ) ? '' : ContentMap::archive( $type, '', $dirs );
			if ( '' !== $url ) {
				$out[ $type ] = $url;
			}
		}
		return $out;
	}

	/**
	 * Precalcula las subcategorías de las reglas por término: en cada visita la comprobación es un
	 * in_array, sin consultas a la base de datos.
	 *
	 * @param array<string, mixed> $rules
	 * @return array<string, mixed>
	 */
	private function expand_rules( array $rules ): array {
		foreach ( $rules['conditions'] as $i => $c ) {
			if ( 'date' === $c['type'] ) {
				list( $from, $to ) = array_pad( explode( '|', (string) $c['value'] ), 2, '' );
				$window = array(
					'from' => $from,
					'to'   => $to,
				);
				$rules['conditions'][ $i ]['span'] = array( \ImaginaMenu\Core\Schedule::ts( $from ), \ImaginaMenu\Core\Schedule::ts( $to ) );
				array_push( $this->bounds, ...\ImaginaMenu\Core\Schedule::bounds( $window ) );
				continue;
			}
			if ( 'page' === $c['type'] && $c['ids'] ) {
				$rules['conditions'][ $i ]['all'] = self::translations( $c['ids'], 'post', '' );
				continue;
			}
			if ( 'term' !== $c['type'] || ! $c['ids'] || ! taxonomy_exists( $c['value'] ) ) {
				continue;
			}
			$all = self::translations( $c['ids'], 'term', (string) $c['value'] );
			foreach ( $all as $id ) {
				$children = get_term_children( (int) $id, $c['value'] );
				if ( is_array( $children ) ) {
					$all = array_merge( $all, array_map( 'intval', $children ) );
				}
			}
			$rules['conditions'][ $i ]['all'] = array_values( array_unique( $all ) );
		}
		return $rules;
	}

	/**
	 * Los ids y los de sus traducciones: una regla vale en todos los idiomas.
	 *
	 * @param array<mixed> $ids
	 * @return list<int>
	 */
	private static function translations( array $ids, string $kind, string $type ): array {
		$all = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$all[] = $id;
			foreach ( Languages::compiled() as $lang ) {
				$all[] = Languages::object_id( $id, $kind, 'post' === $kind && '' === $type ? (string) get_post_type( $id ) : $type, $lang );
			}
		}
		return array_values( array_unique( array_filter( $all ) ) );
	}

	/** Tope de categorías del mapa del listado (catálogos enormes: las demás no muestran subcategorías). */
	public const MAX_CATS = 1500;

	/**
	 * Categorías de producto para el listado, ya escapadas: nombre, enlace, fotos (miniatura y la de
	 * WooCommerce para pantallas densas), número de productos e inicial (sin foto). Hijas por padre y
	 * principales por idioma (con Polylang o WPML cada idioma tiene las suyas), más la tienda.
	 *
	 * @param bool $counts Guardar el número exacto de productos (si se muestra) o solo si hay alguno: así
	 *                     cada venta o alta no cambia la compilación ni vacía la caché.
	 * @return array{cats: array<int, array<string, mixed>>, kids: array<int, list<int>>, roots: array<string, list<int>>, shop: array<string, string>}
	 */
	public static function category_map( bool $counts = true ): array {
		$map = array(
			'cats'  => array(),
			'kids'  => array(),
			'roots' => array(),
			'shop'  => array(),
		);
		foreach ( Languages::compiled() as $lang ) {
			$previous = Languages::switch_to( $lang );
			try {
				$shop                 = Languages::object_id( (int) wc_get_page_id( 'shop' ), 'post', 'page', $lang );
				$map['shop'][ $lang ] = $shop > 0 && 'publish' === get_post_status( $shop ) ? esc_url( (string) get_permalink( $shop ) ) : '';
				$map['roots'][ $lang ] = array();
				/** @var array<string, mixed> $args 'lang' (Polylang) no está en la firma de get_terms. */
				$args  = array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'orderby'    => 'menu_order',
					'number'     => self::MAX_CATS,
				) + Languages::terms_args( $lang );
				$terms = get_terms( $args );
				$terms = is_array( $terms ) ? $terms : array();
				self::prime_thumbs( $terms );
				foreach ( $terms as $term ) {
					if ( ! $term instanceof \WP_Term || SourceResolver::is_uncategorized( $term ) ) {
						continue;
					}
					if ( isset( $map['cats'][ $term->term_id ] ) ) {
						// Categorías sin traducir (Polylang gratis): las mismas en todos los idiomas.
						if ( $term->parent < 1 ) {
							$map['roots'][ $lang ][] = $term->term_id;
						}
						continue;
					}
					if ( count( $map['cats'] ) >= self::MAX_CATS ) {
						continue;
					}
					$link  = get_term_link( $term );
					$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
					$small = $thumb > 0 ? (string) wp_get_attachment_image_url( $thumb, 'thumbnail' ) : '';
					$big   = $thumb > 0 ? (string) wp_get_attachment_image_url( $thumb, 'woocommerce_thumbnail' ) : '';
					$name  = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
					$map['cats'][ $term->term_id ] = array(
						'n' => esc_html( $name ),
						'u' => is_string( $link ) ? esc_url( $link ) : '',
						'i' => esc_url( $small ),
						'I' => $big !== $small ? esc_url( $big ) : '',
						'c' => $counts ? (int) $term->count : min( 1, (int) $term->count ),
						'a' => esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ),
					);
					if ( $term->parent > 0 ) {
						$map['kids'][ $term->parent ][] = $term->term_id;
					} else {
						$map['roots'][ $lang ][] = $term->term_id;
					}
				}
			} finally {
				Languages::restore( $previous );
			}
		}
		return $map;
	}

	/**
	 * Carga las fotos de todas las categorías de una vez (si no, son dos consultas por categoría).
	 *
	 * @param array<mixed> $terms
	 */
	private static function prime_thumbs( array $terms ): void {
		$ids = array();
		foreach ( $terms as $term ) {
			$id = $term instanceof \WP_Term ? (int) get_term_meta( $term->term_id, 'thumbnail_id', true ) : 0;
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( $ids ), false, true );
		}
	}

	/**
	 * ¿Algún perfil muestra el número de productos de cada categoría?
	 *
	 * @param list<array<string, mixed>> $profiles
	 */
	private static function shows_counts( array $profiles ): bool {
		foreach ( $profiles as $profile ) {
			if ( ! empty( $profile['listing']['count'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Tamaño comprimido, como viaja al celular (0 si el servidor no tiene zlib). */
	private static function gz_size( string $text ): int {
		return function_exists( 'gzencode' ) ? strlen( (string) gzencode( $text, 6 ) ) : 0;
	}

	/**
	 * Exclusiones listas para cada visita: ids como claves (isset) y patrones de URL ya convertidos
	 * en expresiones regulares (sin trabajo de texto por visita).
	 *
	 * @param array<string, mixed> $exclude
	 * @return array{ids: array<int, true>, urls: list<string>, blank: bool, iframes: bool}
	 */
	private static function exclusions( array $exclude ): array {
		$urls = array();
		foreach ( \ImaginaMenu\Model\Normalizer::url_patterns( (string) $exclude['urls'] ) as $pattern ) {
			// «/» sola es la portada (si no, excluiría todo el sitio); lo demás: la ruta contiene el texto.
			$urls[] = '/' === $pattern ? '#^' . preg_quote( (string) ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?? '/' ), '#' ) . '$#' : '#' . str_replace( '\\*', '.*', preg_quote( $pattern, '#' ) ) . '#iu';
		}
		return array(
			'ids'     => array_fill_keys( array_map( 'intval', (array) $exclude['ids'] ), true ),
			'urls'    => $urls,
			'blank'   => (bool) $exclude['blank'],
			'iframes' => (bool) $exclude['iframes'],
		);
	}

	/**
	 * Límites de las campañas de ítems (recursivo).
	 *
	 * @param list<array<string, mixed>> $items
	 */
	private function item_bounds( array $items ): void {
		foreach ( $items as $item ) {
			if ( ! empty( $item['schedule'] ) ) {
				array_push( $this->bounds, ...\ImaginaMenu\Core\Schedule::bounds( (array) $item['schedule'] ) );
			}
			$this->item_bounds( (array) ( $item['children'] ?? array() ) );
		}
	}

	/**
	 * Configuración mínima para el JS (va en un atributo data-imm-cfg): perfil, prefetch y analítica.
	 *
	 * @param array<string, mixed> $profile
	 * @param array<string, mixed> $settings
	 */
	private static function client_config( array $profile, array $settings, bool $draft = false ): string {
		$a   = $settings['analytics'];
		$cfg = array(
			'p'  => (int) $profile['id'],
			// Con Imagina Turbo o con WordPress 6.8+ (que ya precarga los enlaces al tocarlos con sus
			// propias Speculation Rules) no se duplica: solo en sitios sin ninguno de los dos.
			'pf' => $settings['prefetch'] && ! defined( 'ITB_VERSION' ) && ! function_exists( 'wp_get_speculation_rules_configuration' ) ? 1 : 0,
		);
		// En la vista previa no se mide nada: no se ensucian las cifras ni se envía a GA4.
		if ( ! $draft && $a['enabled'] && ( $a['server'] || $a['ga4'] ) ) {
			$cfg['a'] = array(
				's' => $a['server'] ? 1 : 0,
				'g' => $a['ga4'] ? 1 : 0,
				't' => $a['terms'] ? 1 : 0,
				'r' => (int) $a['sample'],
				'u' => esc_url_raw( rest_url( 'imagina-menu/v1/hit' ) ),
			);
		}
		return (string) wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES );
	}

	/**
	 * La misma categoría puede llegar de dos fuentes: cada submenú necesita un id propio en la página.
	 *
	 * @param list<array<string, mixed>> $items
	 * @param array<string, int>         $seen
	 * @return list<array<string, mixed>>
	 */
	private static function unique_ids( array $items, array &$seen ): array {
		foreach ( $items as &$item ) {
			$id          = (string) $item['id'];
			$seen[ $id ] = ( $seen[ $id ] ?? 0 ) + 1;
			if ( $seen[ $id ] > 1 ) {
				$item['id'] = $id . '-' . $seen[ $id ];
			}
			$item['children'] = self::unique_ids( $item['children'] ?? array(), $seen );
		}
		unset( $item );
		return $items;
	}

	/** @param list<array<string, mixed>> $items */
	private static function count_items( array $items ): int {
		$count = 0;
		foreach ( $items as $item ) {
			$count += 1 + self::count_items( $item['children'] ?? array() );
		}
		return $count;
	}

	/**
	 * Ancho y alto de las fotos de unos banners, por id: con ellos la página reserva su lugar (sin saltos).
	 *
	 * @param list<array<string, mixed>> $banners
	 * @return array<int, array{int, int}>
	 */
	private static function image_sizes( array $banners ): array {
		$out = array();
		foreach ( $banners as $b ) {
			$id   = (int) $b['image']['id'];
			$meta = $id > 0 ? wp_get_attachment_metadata( $id ) : false;
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$out[ $id ] = array( (int) $meta['width'], (int) $meta['height'] );
			}
		}
		return $out;
	}

	/** La página de categorías (traducida si hay plugin de idiomas), o vacío. */
	private static function catalog_url( string $lang ): string {
		$id = \ImaginaMenu\Integrations\CatalogPage::id();
		$id = $id > 0 ? Languages::object_id( $id, 'post', 'page', $lang ) : 0;
		return $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Categorías principales con productos para el buscador (hasta 12, en el orden de la tienda).
	 *
	 * @return list<array{name: string, url: string, img: string}>
	 */
	private static function search_cats( string $lang ): array {
		/** @var array<string, mixed> $args 'lang' (Polylang) no está en la firma de get_terms. */
		$args  = array(
			'taxonomy'   => 'product_cat',
			'parent'     => 0,
			'hide_empty' => true,
			'orderby'    => 'menu_order',
			'number'     => 13,
		) + Languages::terms_args( $lang );
		$terms = get_terms( $args );
		$terms = is_array( $terms ) ? $terms : array();
		self::prime_thumbs( $terms );
		$out = array();
		foreach ( $terms as $term ) {
			$link = $term instanceof \WP_Term && ! SourceResolver::is_uncategorized( $term ) ? get_term_link( $term ) : '';
			if ( ! $term instanceof \WP_Term || ! is_string( $link ) || '' === $link ) {
				continue;
			}
			$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
			$out[] = array(
				'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'url'  => $link,
				'img'  => $thumb > 0 ? (string) wp_get_attachment_image_url( $thumb, 'thumbnail' ) : '',
			);
		}
		return array_slice( $out, 0, 12 );
	}

	/**
	 * Datos del sitio que usan las plantillas.
	 *
	 * @param array<string, mixed> $profile
	 * @return array<string, mixed>
	 */
	public static function site( array $profile, string $lang = '' ): array {
		$woo     = function_exists( 'wc_get_page_permalink' );
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		$home    = Languages::home( $lang );
		$home    = '' !== $home ? $home : home_url( '/' );
		$page    = static function ( string $option ) use ( $lang ): string {
			$id = Languages::object_id( (int) get_option( $option ), 'post', 'page', $lang );
			return $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
		};
		$account = $woo ? $page( 'woocommerce_myaccount_page_id' ) : '';
		$orders  = $account;
		if ( '' === $account || home_url( '/' ) === $account ) {
			$account = wp_login_url();
		}
		$post_type = (string) $profile['search']['post_type'];
		if ( 'auto' === $post_type ) {
			$post_type = $woo ? 'product' : '';
		} elseif ( 'any' === $post_type ) {
			$post_type = '';
		}
		return array(
			'name'             => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'logo'             => $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '',
			'home_url'         => $home,
			'account_url'      => $account,
			'can_register'     => (bool) get_option( 'users_can_register' ) || ( $woo && 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ),
			'orders_url'       => $woo && '' !== $orders ? (string) wc_get_endpoint_url( 'orders', '', $orders ) : '',
			'multicurrency'    => '' !== \ImaginaMenu\Integrations\Currency::provider(),
			'cart_url'         => $woo ? $page( 'woocommerce_cart_page_id' ) : '',
			// Mini-carrito: la Store API viene con WooCommerce; los textos de precio siguen su ajuste de impuestos.
			'cart_api'         => $woo && $profile['cart']['mini'] ? rest_url( 'wc/store/v1/cart' ) : '',
			'checkout_url'     => $woo ? $page( 'woocommerce_checkout_page_id' ) : '',
			'cart_tax'         => $woo && 'incl' === get_option( 'woocommerce_tax_display_cart' ),
			'wishlist_url'     => \ImaginaMenu\Integrations\Wishlist::url(),
			'catalog_url'      => $woo ? self::catalog_url( $lang ) : '',
			'image_sizes'      => $profile['catalog']['enabled'] ? self::image_sizes( $profile['catalog']['banners'] ) : array(),
			'search_post_type' => $post_type,
			'search_cats'      => $woo && $profile['search']['cats'] ? self::search_cats( $lang ) : array(),
		) + LiveSearch::site( $post_type, $lang );
	}
}
