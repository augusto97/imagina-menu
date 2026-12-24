<?php
declare(strict_types=1);

namespace ImaginaMenu\Rest;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Compiler;
use ImaginaMenu\Core\Health;
use ImaginaMenu\Core\Plugin;
use ImaginaMenu\Core\Transfer;
use ImaginaMenu\Frontend\Preview;
use ImaginaMenu\Integrations\Environment;
use ImaginaMenu\Licensing\ImaginaUpdater;
use ImaginaMenu\Model\Defaults;
use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Model\Presets;
use ImaginaMenu\Repository\IconRepository;
use ImaginaMenu\Repository\MenuRepository;
use ImaginaMenu\Repository\ProfileRepository;
use ImaginaMenu\Repository\SettingsRepository;
use ImaginaMenu\Repository\StyleRepository;
use ImaginaMenu\Sources\SourceResolver;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * API del admin (namespace imagina-menu/v1). Todo requiere la capacidad imm_manage y el nonce wp_rest.
 *
 * Flujo: el admin edita borradores (PUT menus/profiles), los ve en la vista previa y al pulsar
 * «Publicar» (POST /publish) los borradores pasan a publicados y se compila.
 */
final class Routes {

	public const NAMESPACE = 'imagina-menu/v1';

	/**
	 * Para el admin, los mapas vacíos van como objeto JSON ({}), no como lista ([]).
	 *
	 * @param array<string, mixed>|null $profile
	 * @return array<string, mixed>|null
	 */
	private static function out( ?array $profile ): ?array {
		if ( $profile && ! $profile['drawer']['menu_by_lang'] ) {
			$profile['drawer']['menu_by_lang'] = new \stdClass();
		}
		return $profile;
	}

	/**
	 * Un menú para el admin: los ítems vinculados llevan su dirección actual.
	 *
	 * @param array<string, mixed>|null $menu
	 * @return array<string, mixed>|null
	 */
	private static function menu_out( ?array $menu ): ?array {
		if ( $menu ) {
			$menu['items'] = self::with_urls( $menu['items'] );
		}
		return $menu;
	}

	public static function register(): void {
		$auth = array( self::class, 'can' );
		$id   = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);

		self::route( '/state', 'GET', 'state', $auth );
		self::route( '/settings', 'PUT', 'save_settings', $auth );
		self::route( '/menus', 'POST', 'create_menu', $auth );
		self::route( '/menus/(?P<id>\d+)', 'PUT', 'save_menu', $auth, $id );
		self::route( '/menus/(?P<id>\d+)', 'DELETE', 'delete_menu', $auth, $id );
		self::route( '/menus/(?P<id>\d+)/duplicate', 'POST', 'duplicate_menu', $auth, $id );
		self::route( '/profiles/(?P<id>\d+)/duplicate', 'POST', 'duplicate_profile', $auth, $id );
		self::route( '/profiles', 'POST', 'create_profile', $auth );
		self::route( '/profiles/(?P<id>\d+)', 'PUT', 'save_profile', $auth, $id );
		self::route( '/profiles/(?P<id>\d+)', 'DELETE', 'delete_profile', $auth, $id );
		self::route( '/publish', 'POST', 'publish', $auth );
		self::route( '/recompile', 'POST', 'recompile', $auth );
		self::route( '/discard', 'POST', 'discard', $auth );
		self::route( '/preview', 'POST', 'preview', $auth );
		self::route( '/search', 'GET', 'search', $auth );
		self::route( '/source-preview', 'POST', 'source_preview', $auth );
		self::route( '/export', 'GET', 'export', $auth );
		self::route( '/profiles/order', 'PUT', 'order_profiles', $auth );
		self::route( '/stats', 'GET', 'stats', $auth );
		self::route( '/offers-page', 'POST', 'offers_page', $auth );
		self::route( '/catalog-page', 'POST', 'catalog_page', $auth );
		self::route( '/directory-page', 'POST', 'directory_page', $auth );
		self::route( '/site-types', 'GET', 'site_types', $auth );
		// Público: recibe los clics de la analítica (sin cookies). Solo existe si la analítica en el
		// servidor está activa; validación estricta y cola en archivo.
		$config = \ImaginaMenu\Frontend\Frontend::config();
		if ( ! empty( $config['settings']['analytics_server'] ) ) {
			self::route( '/hit', 'POST', 'hit', '__return_true' );
		}
		self::route( '/import', 'POST', 'import', $auth );
		self::route( '/icons', 'POST', 'add_icon', $auth );
		self::route( '/icons/(?P<slug>[a-f0-9]{10})', 'DELETE', 'delete_icon', $auth );
		self::route( '/styles', 'POST', 'save_style', $auth );
		self::route( '/styles/(?P<id>[a-f0-9]{10})', 'DELETE', 'delete_style', $auth );
	}

	/**
	 * @param array<string, mixed> $args
	 */
	private static function route( string $path, string $method, string $callback, callable|string $auth, array $args = array() ): void {
		register_rest_route(
			self::NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( self::class, $callback ),
				'permission_callback' => $auth,
				'args'                => $args,
			)
		);
	}

	public static function can(): bool {
		return current_user_can( Plugin::CAP );
	}

	// ── Estado ──────────────────────────────────────────────────────────────────────────────────

	public static function state(): WP_REST_Response {
		$menus    = new MenuRepository();
		$profiles = new ProfileRepository();
		$all_m    = array_map( array( self::class, 'menu_out' ), $menus->all( true ) );
		$all_p    = array_map( array( self::class, 'out' ), $profiles->all( true ) );
		$drafts   = 0;
		$revs     = array(); // Huella de cada documento: al guardar se comprueba que nadie más lo cambió.
		foreach ( $all_m as $m ) {
			$drafts                    += $menus->has_draft( (int) $m['id'] ) ? 1 : 0;
			$revs[ 'menu:' . $m['id'] ] = $menus->rev( (int) $m['id'] );
		}
		foreach ( $all_p as $p ) {
			$drafts                       += $profiles->has_draft( (int) $p['id'] ) ? 1 : 0;
			$revs[ 'profile:' . $p['id'] ] = $profiles->rev( (int) $p['id'] );
		}
		$compiler = Plugin::compiler();
		return new WP_REST_Response(
			array(
				'settings' => ( new SettingsRepository() )->get(),
				'menus'    => $all_m,
				'profiles' => $all_p,
				'drafts'   => $drafts,
				'revs'     => (object) $revs,
				'presets'  => Presets::all(),
				'defaults' => array(
					'item'        => Defaults::item(),
					'bottom_item' => Defaults::bottom_item(),
					'profile'     => Defaults::profile(),
				),
				'compile'  => $compiler->state(),
				'dirty'    => Compiler::is_dirty(),
				// Cambios sin borrador (ajustes, orden, un borrado) que todavía no están en el sitio.
				'pending'  => Compiler::is_pending(),
				// Por qué el sitio no muestra lo último publicado: missing | css | home | version | ''.
				'health'   => Health::issue(),
				'env'      => Environment::info() + array( 'license' => ( new ImaginaUpdater() )->status() ) + self::env_lists(),
			)
		);
	}

	/**
	 * Para el constructor: los ítems enlazados a un contenido muestran su URL actual.
	 *
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	private static function with_urls( array $items ): array {
		foreach ( $items as &$item ) {
			$id = (int) ( $item['object']['id'] ?? 0 );
			$visible = 'term' === $item['object']['kind']
				? taxonomy_exists( (string) $item['object']['type'] ) && is_taxonomy_viewable( (string) $item['object']['type'] )
				: self::public_post( $id );
			if ( $id > 0 && '' === $item['url'] && $visible ) {
				$link = 'term' === $item['object']['kind'] ? get_term_link( $id, (string) $item['object']['type'] ) : get_permalink( $id );
				if ( is_string( $link ) ) {
					$item['url'] = $link;
				}
			}
			$item['children'] = self::with_urls( $item['children'] ?? array() );
		}
		unset( $item );
		return $items;
	}

	/**
	 * Listas para el editor de reglas e idiomas.
	 *
	 * @return array<string, mixed>
	 */
	private static function env_lists(): array {
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$post_types[] = array(
					'slug'         => $type->name,
					'label'        => $type->labels->name,
					'hierarchical' => (bool) $type->hierarchical,
				);
			}
		}
		$taxonomies = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			if ( 'post_format' !== $tax->name ) {
				// A qué contenido pertenece (Entradas, Productos…): distingue «Categorías» de «Categorías del producto».
				$types = array();
				foreach ( (array) $tax->object_type as $object ) {
					$object_type = get_post_type_object( (string) $object );
					if ( $object_type && $object_type->public ) {
						$types[] = (string) $object_type->labels->name;
					}
				}
				$taxonomies[] = array(
					'slug'  => $tax->name,
					'label' => $tax->labels->name,
					'types' => $types,
					'for'   => array_values( array_map( 'strval', (array) $tax->object_type ) ),
				);
			}
		}
		$roles = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[] = array( 'slug' => (string) $slug, 'label' => translate_user_role( (string) $name ) );
		}
		return array(
			'multilingual' => \ImaginaMenu\Integrations\Languages::provider(),
			'multicurrency' => \ImaginaMenu\Integrations\Currency::provider(),
			'languages'    => \ImaginaMenu\Integrations\Languages::languages(),
			'post_types'   => $post_types,
			'taxonomies'   => $taxonomies,
			'roles'        => $roles,
			// Un producto para ver la ficha en la vista previa (el más reciente publicado y visible).
			'sample_product' => self::sample_product(),
			'sample_category' => self::sample_category(),
			'catalog_page'    => \ImaginaMenu\Integrations\CatalogPage::current(),
			'directory_pages' => (object) \ImaginaMenu\Integrations\DirectoryPage::all(),
			'samples'         => (object) self::samples( array_column( $post_types, 'slug' ) ),
			// WordPress 6.8+ ya precarga los enlaces al tocarlos: el prefetch propio no se usa.
			'core_speculation' => function_exists( 'wp_get_speculation_rules_configuration' ),
			'rule_labels'      => self::rule_labels(),
			'own_icons'        => self::own_icons(),
			'own_styles'       => self::own_styles(),
			// CSS propio y selectores que ocultan o capturan partes del tema: como «CSS adicional».
			'can_edit_css'     => current_user_can( 'edit_css' ),
		);
	}

	/**
	 * Nombres de las páginas y términos usados en las reglas (el perfil solo guarda los ids).
	 *
	 * @return array<string, string>|\stdClass
	 */
	private static function rule_labels(): array|\stdClass {
		$out = array();
		foreach ( ( new ProfileRepository() )->all( true ) as $profile ) {
			foreach ( $profile['rules']['conditions'] as $c ) {
				foreach ( $c['ids'] as $id ) {
					if ( 'page' === $c['type'] ) {
						if ( self::public_post( (int) $id ) ) {
							$out[ 'post:' . $id ] = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
						}
					} elseif ( 'term' === $c['type'] ) {
						$term = get_term( $id );
						if ( $term instanceof \WP_Term && is_taxonomy_viewable( $term->taxonomy ) ) {
							$out[ 'term:' . $id ] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
						}
					}
				}
			}
		}
		// Y las páginas excluidas en Ajustes → Dónde no se muestra.
		foreach ( ( new SettingsRepository() )->get()['exclude']['ids'] as $id ) {
			if ( self::public_post( (int) $id ) ) {
				$out[ 'post:' . $id ] = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
			}
		}
		// Las de las barras de acción, las secciones y los directorios (se eligen por nombre).
		foreach ( self::content_pages() as $id ) {
			if ( self::public_post( $id ) ) {
				$out[ 'post:' . $id ] = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
			}
		}
		return $out ? $out : new \stdClass();
	}

	/** @return list<int> Páginas elegidas en las barras de acción, las secciones y los directorios. */
	private static function content_pages(): array {
		$ids = array();
		foreach ( ( new ProfileRepository() )->all( true ) as $profile ) {
			foreach ( array_merge( $profile['action_bar']['items'], $profile['sections']['items'] ) as $item ) {
				$ids = array_merge( $ids, $item['pages'] );
			}
			$ids = array_merge( $ids, array_column( $profile['directory']['items'], 'parent' ) );
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Una página de cada tipo de contenido para la vista previa: la más reciente (single), una con algo
	 * dentro (parent) y su listado (archive).
	 *
	 * @param array<int, string> $types
	 * @return array<string, array{single: string, parent: string, archive: string}>
	 */
	private static function samples( array $types ): array {
		$out  = array();
		$path = static fn( mixed $id ): string => $id ? wp_make_link_relative( (string) get_permalink( (int) $id ) ) : '';
		$args = array(
			'post_status'      => 'publish',
			'posts_per_page'   => 1,
			'has_password'     => false,
			'no_found_rows'    => true,
			'post__not_in'     => array_filter( array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) ),
			'suppress_filters' => false,
		);
		foreach ( array_slice( $types, 0, 15 ) as $type ) {
			$post = get_posts( array( 'post_type' => $type, 'fields' => 'ids' ) + $args )[0] ?? 0;
			$kid  = is_post_type_hierarchical( $type ) ? ( get_posts( array( 'post_type' => $type, 'post_parent__not_in' => array( 0 ) ) + $args )[0] ?? null ) : null;
			$out[ $type ] = array(
				'single'  => $path( $post ),
				'parent'  => $kid instanceof \WP_Post && 'publish' === get_post_status( $kid->post_parent ) ? $path( $kid->post_parent ) : '',
				'archive' => wp_make_link_relative( \ImaginaMenu\Compiler\ContentMap::archive( $type ) ),
			);
		}
		// Y las páginas elegidas en esas pantallas.
		foreach ( self::content_pages() as $id ) {
			if ( self::public_post( $id ) ) {
				$out[ 'post:' . $id ] = array( 'single' => $path( $id ), 'parent' => '', 'archive' => '' );
			}
		}
		return $out;
	}

	/** Una categoría con subcategorías (la más grande), para la vista previa del listado. */
	private static function sample_category(): string {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return '';
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => 0,
				'hide_empty' => true,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 10,
			)
		);
		$pick = null;
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! $term instanceof \WP_Term || SourceResolver::is_uncategorized( $term ) ) {
				continue;
			}
			$pick = $pick ?? $term;
			$kids = get_term_children( $term->term_id, 'product_cat' );
			if ( is_array( $kids ) && $kids ) {
				$pick = $term;
				break;
			}
		}
		$link = $pick ? get_term_link( $pick ) : '';
		return is_string( $link ) && '' !== $link ? wp_make_link_relative( $link ) : '';
	}

	private static function sample_product(): string {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return '';
		}
		$ids = wc_get_products(
			array(
				'limit'      => 1,
				'status'     => 'publish',
				'visibility' => 'visible',
				'return'     => 'ids',
			)
		);
		$link = is_array( $ids ) && $ids ? get_permalink( (int) $ids[0] ) : false;
		return is_string( $link ) ? wp_make_link_relative( $link ) : '';
	}

	/**
	 * Contenido publicado de un tipo público y legible por el usuario: lo único que el admin del menú
	 * puede nombrar o enlazar (nada de borradores, privados, cupones ni solicitudes de privacidad).
	 */
	private static function public_post( int $id ): bool {
		$post = get_post( $id );
		return $post instanceof \WP_Post
			&& 'publish' === $post->post_status
			&& '' === $post->post_password
			&& is_post_type_viewable( $post->post_type )
			&& current_user_can( 'read_post', $id );
	}

	public static function order_profiles( WP_REST_Request $request ): WP_REST_Response {
		$data = $request->get_json_params();
		$repo = new ProfileRepository();
		foreach ( array_values( array_map( 'intval', (array) ( $data['ids'] ?? array() ) ) ) as $i => $id ) {
			if ( $repo->get( $id ) ) {
				$repo->set_order( $id, $i );
			}
		}
		Compiler::mark_pending();
		return new WP_REST_Response( array( 'profiles' => array_map( array( self::class, 'out' ), $repo->all( true ) ) ) );
	}

	public static function stats( WP_REST_Request $request ): WP_REST_Response {
		$days = (int) $request->get_param( 'days' );
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 7;
		return new WP_REST_Response( \ImaginaMenu\Analytics\Stats::summary( $days, (int) $request->get_param( 'profile' ) ) );
	}

	/** Un evento de analítica. Siempre 204: nunca se le da información a quien llama. */
	public static function hit( WP_REST_Request $request ): WP_REST_Response {
		$config = \ImaginaMenu\Frontend\Frontend::config();
		$body   = (string) $request->get_body();
		$data   = strlen( $body ) <= 600 ? json_decode( $body, true ) : null;
		$data   = is_array( $data ) ? $data : array();
		$event  = is_string( $data['e'] ?? null ) ? $data['e'] : '';
		$item   = is_string( $data['i'] ?? null ) ? $data['i'] : '';
		$pid    = is_int( $data['p'] ?? null ) ? $data['p'] : 0;
		$term   = '';
		if ( \ImaginaMenu\Analytics\Stats::TERM === $event ) {
			// Lo que se buscó es texto libre: se limpia y, si parece un dato personal, no se guarda.
			$term  = ! empty( $config['settings']['terms'] ) && is_string( $data['t'] ?? null ) ? \ImaginaMenu\Analytics\Stats::clean_term( $data['t'] ) : '';
			$event = '' !== $term && in_array( $item, array( '0', '1' ), true ) ? $event : '';
		}
		$ok     = $config && ! empty( $config['settings']['analytics_server'] )
			&& self::same_site( $request )
			&& ( '' !== $term ? '' !== $event : in_array( $event, \ImaginaMenu\Analytics\Stats::EVENTS, true ) )
			&& isset( $config['hit_ids'][ $pid ] )
			// Solo ítems que existen en el menú publicado (no se aceptan ids inventados).
			&& ( '' === $item || '' !== $term || isset( $config['hit_ids'][ $pid ][ $item ] ) );
		if ( $ok ) {
			$who = \ImaginaMenu\Analytics\Stats::visitor();
			if ( ! \ImaginaMenu\Analytics\Stats::throttled( $who['ip'] ) ) {
				\ImaginaMenu\Analytics\Stats::record( $pid, $event, $item, $who, $term );
			}
		}
		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Los navegadores marcan de dónde viene la petición: se rechazan los envíos desde otros sitios
	 * (alguien usando a sus visitantes para inflar tus cifras). Un cliente sin esas cabeceras
	 * (curl) pasa, pero igual le aplican los topes por visitante.
	 */
	private static function same_site( WP_REST_Request $request ): bool {
		$fetch = (string) $request->get_header( 'sec_fetch_site' );
		if ( '' !== $fetch && ! in_array( $fetch, array( 'same-origin', 'none' ), true ) ) {
			return false;
		}
		$origin = (string) $request->get_header( 'origin' );
		if ( '' !== $origin ) {
			return strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return true;
	}

	public static function save_settings( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data     = $request->get_json_params();
		$incoming = $data['settings'] ?? null;
		if ( ! is_array( $incoming ) ) {
			return self::incomplete();
		}
		$repo     = new SettingsRepository();
		// Borrar todo al desinstalar y guardar el nombre de cada usuario en una cookie legible por JS
		// son decisiones del dueño del sitio: solo con manage_options.
		if ( ! current_user_can( 'manage_options' ) ) {
			$current                         = $repo->get();
			$incoming['delete_on_uninstall'] = $current['delete_on_uninstall'];
			$incoming['name_cookie']         = $current['name_cookie'];
		}
		$before = $repo->get();
		$saved  = $repo->save( $incoming );
		if ( $saved !== $before ) {
			Compiler::mark_pending();
		}
		return new WP_REST_Response( array( 'settings' => $saved ) );
	}

	/** Un guardado sin contenido (petición cortada, otra versión del admin) nunca vacía lo que había. */
	private static function incomplete(): WP_Error {
		return new WP_Error( 'imm_incomplete', __( 'La petición llegó incompleta y no se guardó. Recarga la página e inténtalo de nuevo.', 'imagina-menu' ), array( 'status' => 400 ) );
	}

	/**
	 * Otra persona (u otra pestaña) guardó después de que esta cargó el documento. Se devuelve el
	 * actual para que el admin deje elegir: ninguna de las dos versiones se pierde en silencio.
	 *
	 * @param array<string, mixed>|null $doc
	 */
	private static function conflict( ?array $doc, string $rev ): WP_Error {
		return new WP_Error(
			'imm_conflict',
			__( 'Alguien más cambió esto mientras lo editabas.', 'imagina-menu' ),
			array(
				'status' => 409,
				'doc'    => $doc,
				'rev'    => $rev,
			)
		);
	}

	// ── Menús ───────────────────────────────────────────────────────────────────────────────────

	public static function create_menu( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data  = $request->get_json_params();
		$title = Normalizer::text( $data['title'] ?? '', 80 );
		$items = array();
		$from  = (string) ( $data['from'] ?? 'empty' );
		if ( 'woo' === $from ) {
			$items[] = array(
				'type'   => 'source',
				'source' => array( 'kind' => 'woo_categories', 'depth' => 3 ),
			);
		} elseif ( 'wp_menu' === $from ) {
			$items = \ImaginaMenu\Integrations\MenuImport::items( (int) ( $data['wp_menu_id'] ?? 0 ) );
		}
		$repo = new MenuRepository();
		$id   = $repo->create(
			array(
				'title' => '' !== $title ? $title : __( 'Menú nuevo', 'imagina-menu' ),
				'items' => $items,
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'imm_create_failed', __( 'No se pudo crear el menú.', 'imagina-menu' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'menu' => self::menu_out( $repo->get( $id, true ) ), 'rev' => $repo->rev( $id ) ), 201 );
	}

	public static function save_menu( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id   = (int) $request['id'];
		$data = $request->get_json_params();
		$repo = new MenuRepository();
		if ( ! is_array( $data['menu'] ?? null ) ) {
			return self::incomplete();
		}
		return $repo->exclusive( $id, static fn(): WP_REST_Response|WP_Error => self::save_menu_now( $repo, $id, $data['menu'], self::known( $data ) ) );
	}

	/** @param array<mixed> $sent */
	private static function save_menu_now( MenuRepository $repo, int $id, array $sent, string $known ): WP_REST_Response|WP_Error {
		$rev = $repo->rev( $id );
		if ( '' !== $rev && '' !== $known && $rev !== $known ) {
			return self::conflict( self::menu_out( $repo->get( $id, true ) ), $rev );
		}
		if ( ! $repo->save_draft( $id, $sent ) ) {
			return new WP_Error( 'imm_not_found', __( 'El menú no existe.', 'imagina-menu' ), array( 'status' => 404 ) );
		}
		$menu = $repo->get( $id, true );
		return new WP_REST_Response(
			array(
				'menu'    => $menu,
				'rev'     => $repo->rev( $id ),
				// Ítems que no caben (más de 6 niveles o de 1.500 ítems): el admin avisa, no se pierden callados.
				'dropped' => max( 0, self::count_items( $sent['items'] ?? array() ) - self::count_items( $menu['items'] ?? array() ) ),
			)
		);
	}

	/**
	 * Revisión que tenía el admin al guardar.
	 *
	 * @param mixed $data
	 */
	private static function known( $data ): string {
		$rev = is_array( $data ) ? $data['rev'] ?? '' : '';
		return is_scalar( $rev ) ? (string) $rev : '';
	}

	/** @param mixed $items */
	private static function count_items( $items, int $depth = 0 ): int {
		$n = 0;
		foreach ( is_array( $items ) && $depth < 30 ? $items : array() as $item ) {
			$n += is_array( $item ) ? 1 + self::count_items( $item['children'] ?? array(), $depth + 1 ) : 0;
		}
		return $n;
	}

	public static function duplicate_menu( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$repo = new MenuRepository();
		$menu = $repo->get( (int) $request['id'], true );
		if ( ! $menu ) {
			return new WP_Error( 'imm_not_found', __( 'El menú no existe.', 'imagina-menu' ), array( 'status' => 404 ) );
		}
		/* translators: %s: nombre del menú */
		$menu['title'] = sprintf( __( '%s (copia)', 'imagina-menu' ), $menu['title'] );
		$id            = $repo->create( $menu );
		if ( ! $id ) {
			return new WP_Error( 'imm_create_failed', __( 'No se pudo crear el menú.', 'imagina-menu' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'menu' => self::menu_out( $repo->get( $id, true ) ), 'rev' => $repo->rev( $id ) ), 201 );
	}

	public static function delete_menu( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id   = (int) $request['id'];
		$repo = new ProfileRepository();
		// En el borrador y en lo publicado (que es lo que ven los visitantes), y en cualquier idioma.
		foreach ( array_merge( $repo->all( true ), $repo->all() ) as $profile ) {
			if ( in_array( $id, array_map( 'intval', array_merge( array( $profile['drawer']['menu_id'] ), array_values( (array) $profile['drawer']['menu_by_lang'] ) ) ), true ) ) {
				/* translators: %s: perfil */
				return new WP_Error( 'imm_in_use', sprintf( __( 'El perfil «%s» usa este menú (o lo usa la versión publicada). Cámbialo y publica antes de eliminarlo.', 'imagina-menu' ), $profile['title'] ), array( 'status' => 409 ) );
			}
		}
		( new MenuRepository() )->delete( $id );
		Compiler::mark_pending();
		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	// ── Perfiles ────────────────────────────────────────────────────────────────────────────────

	public static function create_profile( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data                  = $request->get_json_params();
		$profile               = Defaults::profile();
		$profile['title']      = Normalizer::text( $data['title'] ?? '', 80 ) ?: __( 'Perfil nuevo', 'imagina-menu' );
		$profile['is_default'] = false;
		$repo                  = new ProfileRepository();
		$id                    = $repo->create( $profile + array( 'menu_order' => count( $repo->all() ) ) );
		if ( ! $id ) {
			return new WP_Error( 'imm_create_failed', __( 'No se pudo crear el perfil.', 'imagina-menu' ), array( 'status' => 500 ) );
		}
		Compiler::mark_pending();
		return new WP_REST_Response( array( 'profile' => self::out( $repo->get( $id, true ) ), 'rev' => $repo->rev( $id ) ), 201 );
	}

	/** Copia apagada: no cambia el sitio hasta que se le pongan reglas y se active. */
	public static function duplicate_profile( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$repo    = new ProfileRepository();
		$profile = $repo->get( (int) $request['id'], true );
		if ( ! $profile ) {
			return new WP_Error( 'imm_not_found', __( 'El perfil no existe.', 'imagina-menu' ), array( 'status' => 404 ) );
		}
		/* translators: %s: nombre del perfil */
		$profile['title']      = Normalizer::text( sprintf( __( '%s (copia)', 'imagina-menu' ), $profile['title'] ), 80 );
		$profile['enabled']    = false;
		$profile['is_default'] = false;
		$profile['menu_order'] = count( $repo->all() );
		$id                    = $repo->create( $profile );
		if ( ! $id ) {
			return new WP_Error( 'imm_create_failed', __( 'No se pudo crear el perfil.', 'imagina-menu' ), array( 'status' => 500 ) );
		}
		Compiler::mark_pending();
		return new WP_REST_Response( array( 'profile' => self::out( $repo->get( $id, true ) ), 'rev' => $repo->rev( $id ) ), 201 );
	}

	public static function save_profile( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id   = (int) $request['id'];
		$data = $request->get_json_params();
		$repo = new ProfileRepository();
		$doc  = $data['profile'] ?? null;
		if ( ! is_array( $doc ) ) {
			return self::incomplete();
		}
		return $repo->exclusive( $id, static fn(): WP_REST_Response|WP_Error => self::save_profile_now( $repo, $id, $doc, self::known( $data ) ) );
	}

	/** @param array<mixed> $doc */
	private static function save_profile_now( ProfileRepository $repo, int $id, array $doc, string $known ): WP_REST_Response|WP_Error {
		$rev = $repo->rev( $id );
		if ( '' !== $rev && '' !== $known && $rev !== $known ) {
			return self::conflict( self::out( $repo->get( $id, true ) ), $rev );
		}
		$doc = self::guard_css( $doc, $repo->get( $id, true ) );
		if ( ! $repo->save_draft( $id, $doc ) ) {
			return new WP_Error( 'imm_not_found', __( 'El perfil no existe.', 'imagina-menu' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'profile' => self::out( $repo->get( $id, true ) ), 'rev' => $repo->rev( $id ) ) );
	}

	/**
	 * El CSS propio y los selectores que ocultan partes del tema cambian el aspecto de todo el sitio:
	 * igual que el «CSS adicional» de WordPress, solo los edita quien tiene `edit_css` (normalmente
	 * el administrador). A los demás se les conserva el valor actual.
	 *
	 * @param array<mixed>              $doc
	 * @param array<string, mixed>|null $current
	 * @return array<mixed>
	 */
	private static function guard_css( array $doc, ?array $current ): array {
		if ( current_user_can( 'edit_css' ) ) {
			return $doc;
		}
		// JSON malformado ("design":"x") no debe provocar un error 500.
		foreach ( array( 'design', 'trigger', 'desktop', 'app_bar', 'bottom_bar', 'listing' ) as $key ) {
			$doc[ $key ] = is_array( $doc[ $key ] ?? null ) ? $doc[ $key ] : array();
		}
		$doc['design']['custom_css'] = $current['design']['custom_css'] ?? '';
		$doc['hide_theme_selector']  = $current['hide_theme_selector'] ?? '';
		$doc['trigger']['selector']  = $current['trigger']['selector'] ?? '';
		$doc['desktop']['selector']  = $current['desktop']['selector'] ?? '';
		$doc['desktop']['bar']       = is_array( $doc['desktop']['bar'] ?? null ) ? $doc['desktop']['bar'] : array();
		$doc['desktop']['bar']['hide'] = $current['desktop']['bar']['hide'] ?? '';
		$doc['bottom_bar']['hide_theme'] = $current['bottom_bar']['hide_theme'] ?? '';
		$doc['app_bar']['hide_header'] = $current['app_bar']['hide_header'] ?? '';
		// Dónde están los filtros de la tienda: el JS los mueve a un panel (cambia partes del tema).
		$doc['listing']['filter_selector'] = $current['listing']['filter_selector'] ?? '';
		return $doc;
	}

	public static function delete_profile( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$repo = new ProfileRepository();
		$all  = $repo->all();
		if ( count( $all ) <= 1 ) {
			return new WP_Error( 'imm_last_profile', __( 'Debe quedar al menos un perfil.', 'imagina-menu' ), array( 'status' => 409 ) );
		}
		$repo->delete( (int) $request['id'] );
		Compiler::mark_pending();
		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	// ── Iconos propios ──────────────────────────────────────────────────────────────────────────

	/** @return array<string, array{name: string, vb: string, body: string}>|\stdClass */
	private static function own_icons(): array|\stdClass {
		$icons = IconRepository::all();
		return $icons ? $icons : new \stdClass();
	}

	public static function add_icon( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data = $request->get_json_params();
		$svg  = is_string( $data['svg'] ?? null ) ? $data['svg'] : '';
		if ( count( IconRepository::all() ) >= IconRepository::MAX ) {
			/* translators: %d: cantidad máxima de iconos */
			return new WP_Error( 'imm_icons_full', sprintf( __( 'Ya hay %d iconos propios: elimina alguno para subir otro.', 'imagina-menu' ), IconRepository::MAX ), array( 'status' => 400 ) );
		}
		$name = IconRepository::add( is_string( $data['name'] ?? null ) ? $data['name'] : '', $svg );
		if ( null === $name ) {
			return new WP_Error( 'imm_bad_icon', __( 'Ese SVG no sirve como icono: no tiene formas (trazos, círculos…), pesa demasiado o contiene fotos o texto. Prueba con uno más sencillo, menor de 16 KB.', 'imagina-menu' ), array( 'status' => 400 ) );
		}
		return new WP_REST_Response( array( 'icon' => $name, 'icons' => self::own_icons() ), 201 );
	}

	public static function delete_icon( WP_REST_Request $request ): WP_REST_Response {
		IconRepository::delete( (string) $request['slug'] );
		return new WP_REST_Response( array( 'icons' => self::own_icons() ) );
	}

	// ── Estilos propios ─────────────────────────────────────────────────────────────────────────

	/** @return array<string, array<string, mixed>>|\stdClass */
	private static function own_styles(): array|\stdClass {
		$styles = StyleRepository::all();
		return $styles ? $styles : new \stdClass();
	}

	public static function save_style( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data  = $request->get_json_params();
		$text  = static fn( string $key ): string => is_string( $data[ $key ] ?? null ) ? $data[ $key ] : '';
		$saved = StyleRepository::save( $text( 'name' ), is_array( $data['profile'] ?? null ) ? $data['profile'] : array(), $text( 'id' ) );
		if ( null === $saved ) {
			/* translators: %d: cantidad máxima de estilos */
			return new WP_Error( 'imm_style_not_saved', sprintf( __( 'Ponle un nombre al estilo. Se pueden guardar hasta %d.', 'imagina-menu' ), StyleRepository::MAX ), array( 'status' => 400 ) );
		}
		return new WP_REST_Response(
			array(
				'id'     => $saved,
				'styles' => self::own_styles(),
			),
			201
		);
	}

	public static function delete_style( WP_REST_Request $request ): WP_REST_Response {
		StyleRepository::delete( (string) $request['id'] );
		return new WP_REST_Response( array( 'styles' => self::own_styles() ) );
	}

	// ── Publicar, descartar, vista previa ───────────────────────────────────────────────────────

	public static function publish(): WP_REST_Response {
		return self::compiled( Transfer::publish() );
	}

	/** Vuelve a generar los archivos de lo ya publicado (sin tocar los borradores). */
	public static function recompile(): WP_REST_Response {
		return self::compiled( Plugin::compiler()->publish() );
	}

	/** @param array<string, mixed> $state */
	private static function compiled( array $state ): WP_REST_Response {
		$ok = ! empty( $state['ok'] );
		return new WP_REST_Response(
			array(
				'compile' => $state,
				'pending' => Compiler::is_pending(),
				'health'  => Health::issue(),
				'message' => $ok ? '' : (string) ( $state['error'] ?? __( 'No se pudo publicar.', 'imagina-menu' ) ),
			),
			$ok ? 200 : 500
		);
	}

	public static function discard(): WP_REST_Response {
		$menus    = new MenuRepository();
		$profiles = new ProfileRepository();
		foreach ( $menus->all() as $menu ) {
			$menus->discard_draft( (int) $menu['id'] );
		}
		foreach ( $profiles->all() as $profile ) {
			$profiles->discard_draft( (int) $profile['id'] );
		}
		return self::state();
	}

	public static function preview( WP_REST_Request $request ): WP_REST_Response {
		$data = $request->get_json_params();
		$path = is_string( $data['path'] ?? null ) ? $data['path'] : '/';
		$path = '/' . ltrim( wp_parse_url( $path, PHP_URL_PATH ) ?: '/', '/' );
		// WordPress en una subcarpeta (/tienda): la ruta ya la trae y home_url() la vuelve a poner.
		$sub = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $sub && str_starts_with( $path . '/', $sub . '/' ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $sub ) ), '/' );
		}
		return new WP_REST_Response( array( 'url' => Preview::url( get_current_user_id(), SourceResolver::absolute( $path ), absint( $data['profile'] ?? 0 ) ) ) );
	}

	// ── Búsqueda de objetos para enlazar ────────────────────────────────────────────────────────

	public static function search( WP_REST_Request $request ): WP_REST_Response {
		$q    = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$kind = (string) $request->get_param( 'kind' );
		$only = sanitize_key( (string) $request->get_param( 'type' ) );
		$out  = array();

		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		if ( '' !== $only && 'post' === $kind && in_array( $only, $types, true ) ) {
			$types = array( $only );
		}
		$posts = 'term' === $kind ? array() : get_posts(
			array(
				's'              => $q,
				'post_type'      => $types,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 12,
				'orderby'        => '' === $q ? 'date' : 'relevance',
				'no_found_rows'  => true,
			)
		);
		foreach ( $posts as $post ) {
			$type  = get_post_type_object( $post->post_type );
			$out[] = array(
				'kind'     => 'post',
				'id'       => $post->ID,
				'type'     => $post->post_type,
				'label'    => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'      => (string) get_permalink( $post ),
				'subtitle' => $type ? $type->labels->singular_name : $post->post_type,
			);
		}

		$taxonomies = array_values( array_diff( get_taxonomies( array( 'public' => true ) ), array( 'post_format' ) ) );
		if ( '' !== $only && 'term' === $kind && in_array( $only, $taxonomies, true ) ) {
			$taxonomies = array( $only );
		}
		$terms      = 'post' === $kind ? array() : get_terms(
			array(
				'taxonomy'   => $taxonomies,
				'search'     => $q,
				'number'     => 12,
				'hide_empty' => false,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$tax   = get_taxonomy( $term->taxonomy );
			$link  = get_term_link( $term );
			$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
			$out[] = array(
				'kind'     => 'term',
				'id'       => $term->term_id,
				'type'     => $term->taxonomy,
				'label'    => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'url'      => is_string( $link ) ? $link : '',
				'subtitle' => $tax ? $tax->labels->singular_name : $term->taxonomy,
				'image'    => $thumb ? (string) wp_get_attachment_image_url( $thumb, 'thumbnail' ) : '',
				'image_id' => $thumb,
			);
		}
		return new WP_REST_Response( array( 'results' => $out ) );
	}

	/**
	 * Nombre de la categoría o página de la que parte una fuente (el admin no muestra números de id).
	 *
	 * @param array<string, mixed> $source
	 */
	private static function parent_label( array $source ): string {
		$id = (int) ( $source['parent'] ?? 0 );
		if ( $id <= 0 ) {
			return '';
		}
		if ( 'posts' === $source['kind'] ) {
			return self::public_post( $id ) ? html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) : '';
		}
		$term = get_term( $id );
		return $term instanceof \WP_Term && is_taxonomy_viewable( $term->taxonomy ) ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : '';
	}

	/** Cómo se verá una fuente dinámica (para el constructor). */
	public static function source_preview( WP_REST_Request $request ): WP_REST_Response {
		$data = $request->get_json_params();
		$menu = Normalizer::menu(
			array(
				'items' => array(
					array(
						'type'   => 'source',
						'source' => is_array( $data['source'] ?? null ) ? $data['source'] : array(),
					),
				),
			)
		);
		// Con las ocultas marcadas: el admin las muestra tachadas para poder volver a mostrarlas.
		$items = ( new SourceResolver() )->with_excluded()->resolve( $menu['items'] );
		$slim  = static function ( array $list ) use ( &$slim ): array {
			return array_map(
				static fn( $i ) => array(
					'id'       => (string) $i['id'],
					'label'    => $i['label'],
					'url'      => $i['url'],
					'image'    => $i['image']['url'],
					'term_id'  => (int) ( $i['term_id'] ?? 0 ),
					'hidden'   => ! empty( $i['hidden'] ),
					'children' => $slim( $i['children'] ),
				),
				$list
			);
		};
		return new WP_REST_Response( array(
				'items'        => $slim( $items ),
				'parent_label' => self::parent_label( $menu['items'][0]['source'] ?? array() ),
			) );
	}

	// ── Exportar / importar ─────────────────────────────────────────────────────────────────────

	/**
	 * Crea (o reutiliza) la página «Ofertas» con los productos rebajados. Crear páginas exige además
	 * el permiso de WordPress para publicarlas.
	 */
	public static function offers_page(): WP_REST_Response|WP_Error {
		if ( ! current_user_can( 'publish_pages' ) ) {
			return new WP_Error( 'imm_forbidden', __( 'Tu usuario no puede publicar páginas.', 'imagina-menu' ), array( 'status' => 403 ) );
		}
		$page = \ImaginaMenu\Integrations\OffersPage::ensure();
		return is_wp_error( $page ) ? $page : new WP_REST_Response( $page, $page['created'] ? 201 : 200 );
	}

	/** Crea (o devuelve) la página «Categorías» con [imagina_menu_categories]. Mismo permiso que la de ofertas. */
	public static function catalog_page(): WP_REST_Response|WP_Error {
		if ( ! current_user_can( 'publish_pages' ) ) {
			return new WP_Error( 'imm_forbidden', __( 'Tu usuario no puede publicar páginas.', 'imagina-menu' ), array( 'status' => 403 ) );
		}
		$page = \ImaginaMenu\Integrations\CatalogPage::ensure();
		return is_wp_error( $page ) ? $page : new WP_REST_Response( $page, $page['created'] ? 201 : 200 );
	}

	/** Crea (o devuelve) la página de un directorio. Mismo permiso que la de ofertas. */
	public static function directory_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! current_user_can( 'publish_pages' ) ) {
			return new WP_Error( 'imm_forbidden', __( 'Tu usuario no puede publicar páginas.', 'imagina-menu' ), array( 'status' => 403 ) );
		}
		$id    = is_string( $request['id'] ) && '' !== $request['id'] ? \ImaginaMenu\Model\Normalizer::id( $request['id'] ) : '';
		$title = is_string( $request['title'] ) ? mb_substr( sanitize_text_field( $request['title'] ), 0, 80 ) : '';
		if ( '' === $id ) {
			return new WP_Error( 'imm_directory', __( 'Falta el directorio.', 'imagina-menu' ), array( 'status' => 400 ) );
		}
		$page = \ImaginaMenu\Integrations\DirectoryPage::ensure( $id, $title );
		return is_wp_error( $page ) ? $page : new WP_REST_Response( $page, $page['created'] ? 201 : 200 );
	}

	/** Cambios que haría cada tipo de sitio en el perfil, con lo que ya tiene el sitio. */
	public static function site_types(): WP_REST_Response {
		return new WP_REST_Response( array( 'types' => \ImaginaMenu\Model\SiteTypes::all( \ImaginaMenu\Integrations\SiteScan::found() ) ) );
	}

	public static function export(): WP_REST_Response {
		return new WP_REST_Response( Transfer::export() );
	}

	/**
	 * Importa menús y perfiles como nuevos (borradores publicados al pulsar «Publicar»). Los ids de
	 * menú de los perfiles se reasignan a los menús importados.
	 */
	public static function import( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data   = (array) $request->get_json_params();
		$result = Transfer::import(
			$data,
			! empty( $data['import_settings'] ) && current_user_can( 'manage_options' ),
			false,
			static fn( array $profile ): array => self::guard_css( $profile, null )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = self::state();
		$response->set_data( (array) $response->get_data() + array( 'imported' => $result ) );
		return $response;
	}
}
