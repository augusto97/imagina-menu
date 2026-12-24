<?php
declare(strict_types=1);

namespace ImaginaMenu\Core;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Model\Normalizer;

/**
 * Llevar una configuración a otro sitio. Los menús y las reglas guardan el número interno de cada
 * página, categoría o menú de WordPress, y en otro sitio ese número es otra cosa. Al exportar se
 * anota la ruta de cada uno; al importar se busca esa ruta y se cambia el número. Lo que no existe
 * se deja sin enlace y se avisa. Las direcciones del sitio de origen pasan a las del nuevo.
 *
 * En el mismo sitio (una copia de seguridad) no se toca nada.
 */
final class Portable {

	/** Páginas que cada tienda llama distinto (Carrito, Cart…): se buscan por su función. */
	private const ROLES = array( 'page_on_front', 'page_for_posts', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' );

	/** @var array<string, mixed> */
	private array $data;

	/** @var array<string, true> */
	private array $missing = array();

	private int $images = 0;

	/** @param array<string, mixed> $data Exportación sin validar. */
	public function __construct( array $data ) {
		$from = is_string( $data['site'] ?? null ) ? untrailingslashit( esc_url_raw( $data['site'], array( 'http', 'https' ) ) ) : '';
		if ( '' !== $from && self::bare( $from ) !== self::bare( home_url() ) ) {
			$refs = is_array( $data['refs'] ?? null ) ? $data['refs'] : array();
			$data = self::walk( $data, fn( string $kind, string $type, int $id, string $label ): int => $this->find( $refs, $kind, $id, $label ) );
			foreach ( array( 'menus', 'profiles' ) as $key ) {
				$data[ $key ] = $this->rebase( $data[ $key ], $from );
			}
		}
		$this->data = $data;
	}

	/** @return array<string, mixed> */
	public function data(): array {
		return $this->data;
	}

	/** @return list<string> Enlaces, fuentes y reglas que apuntan a algo que este sitio no tiene. */
	public function missing(): array {
		return array_map( 'strval', array_keys( $this->missing ) );
	}

	/** Imágenes que siguen en el sitio de origen. */
	public function images(): int {
		return $this->images;
	}

	/**
	 * Rutas de todo lo que la configuración enlaza por número.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, array<string, string>>
	 */
	public static function refs( array $data ): array {
		$refs = array();
		self::walk(
			$data,
			static function ( string $kind, string $type, int $id ) use ( &$refs ): int {
				$ref = 'term' === $kind ? self::term_ref( $id ) : self::post_ref( $id );
				if ( $ref ) {
					$refs[ $kind . ':' . $id ] = $ref;
				}
				return $id;
			}
		);
		return $refs;
	}

	/** El archivo nunca nombra lo que no se ve en el sitio: una página privada, un cupón, un pedido. */
	private static function is_public( \WP_Post $post ): bool {
		return 'publish' === $post->post_status && '' === $post->post_password && is_post_type_viewable( $post->post_type );
	}

	/** Taxonomías públicas y los menús de WordPress (una fuente puede apuntar a uno). */
	private static function taxonomy_ok( string $taxonomy ): bool {
		return 'nav_menu' === $taxonomy || ( taxonomy_exists( $taxonomy ) && is_taxonomy_viewable( $taxonomy ) );
	}

	/** @return array<string, string>|null */
	private static function post_ref( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! self::is_public( $post ) ) {
			return null;
		}
		$ref = array(
			'type' => $post->post_type,
			'path' => (string) get_page_uri( $post ),
		);
		foreach ( self::ROLES as $role ) {
			if ( (int) get_option( $role ) === $id ) {
				$ref['role'] = $role;
				break;
			}
		}
		return $ref;
	}

	/** @return array<string, string>|null */
	private static function term_ref( int $id ): ?array {
		$term = get_term( $id );
		return $term instanceof \WP_Term && self::taxonomy_ok( $term->taxonomy ) ? array(
			'type' => $term->taxonomy,
			'path' => $term->slug,
		) : null;
	}

	/**
	 * Número en este sitio (0 si no está).
	 *
	 * @param array<mixed> $refs
	 */
	private function find( array $refs, string $kind, int $id, string $label ): int {
		$ref   = $refs[ $kind . ':' . $id ] ?? null;
		$type  = is_array( $ref ) && is_string( $ref['type'] ?? null ) ? sanitize_key( $ref['type'] ) : '';
		$path  = is_array( $ref ) && is_string( $ref['path'] ?? null ) ? $ref['path'] : '';
		$found = 0;
		if ( 'term' === $kind && '' !== $path && self::taxonomy_ok( $type ) ) {
			$term  = get_term_by( 'slug', $path, $type );
			$found = $term instanceof \WP_Term ? (int) $term->term_id : 0;
		} elseif ( 'post' === $kind && '' !== $path && post_type_exists( $type ) ) {
			$role  = is_string( $ref['role'] ?? null ) && in_array( $ref['role'], self::ROLES, true ) ? (int) get_option( $ref['role'] ) : 0;
			$post  = $role > 0 ? get_post( $role ) : get_page_by_path( $path, OBJECT, $type );
			$found = $post instanceof \WP_Post && self::is_public( $post ) ? (int) $post->ID : 0;
		}
		if ( 0 === $found && '' !== $label ) {
			$this->missing[ $label ] = true;
		}
		return $found;
	}

	/**
	 * Recorre todo lo que se guarda por número. $map recibe (post|term, tipo, id, texto para avisar) y
	 * devuelve el número nuevo.
	 *
	 * @param array<string, mixed>                       $data
	 * @param callable(string, string, int, string): int $map
	 * @return array<string, mixed>
	 */
	private static function walk( array $data, callable $map ): array {
		$menus = array();
		foreach ( is_array( $data['menus'] ?? null ) ? $data['menus'] : array() as $menu ) {
			if ( is_array( $menu ) ) {
				$menu          = Normalizer::menu( $menu );
				$menu['items'] = self::walk_items( $menu['items'], $map );
				$menus[]       = $menu;
			}
		}
		$profiles = array();
		foreach ( is_array( $data['profiles'] ?? null ) ? $data['profiles'] : array() as $profile ) {
			if ( is_array( $profile ) ) {
				$profiles[] = self::walk_places( self::walk_rules( Normalizer::profile( $profile ), $map ), $map );
			}
		}
		$data['menus']    = $menus;
		$data['profiles'] = $profiles;
		if ( is_array( $data['settings'] ?? null ) ) {
			$settings                   = Normalizer::settings( $data['settings'] );
			$settings['exclude']['ids'] = self::ids( $settings['exclude']['ids'], 'post', '', $map );
			$data['settings']           = $settings;
		}
		return $data;
	}

	/**
	 * @param list<array<string, mixed>>                 $items
	 * @param callable(string, string, int, string): int $map
	 * @return list<array<string, mixed>>
	 */
	private static function walk_items( array $items, callable $map ): array {
		foreach ( $items as &$item ) {
			$label = (string) $item['label'];
			if ( '' !== $item['object']['kind'] && $item['object']['id'] > 0 ) {
				$id = $map( (string) $item['object']['kind'], (string) $item['object']['type'], (int) $item['object']['id'], $label );
				if ( 0 === $id ) {
					$item['url']            = '';
					$item['object']['kind'] = '';
				}
				$item['object']['id'] = $id;
			}
			if ( 'source' === $item['type'] ) {
				$s     = &$item['source'];
				$posts = 'posts' === $s['kind'];
				$tax   = 'woo_categories' === $s['kind'] ? 'product_cat' : (string) $s['taxonomy'];
				if ( 'wp_menu' === $s['kind'] && $s['menu_id'] > 0 ) {
					$s['menu_id'] = $map( 'term', 'nav_menu', (int) $s['menu_id'], '' !== $label ? $label : __( 'Menú de WordPress', 'imagina-menu' ) );
				}
				if ( $s['parent'] > 0 ) {
					$s['parent'] = $map( $posts ? 'post' : 'term', $posts ? (string) $s['post_type'] : $tax, (int) $s['parent'], '' !== $label ? $label : __( 'Categorías automáticas', 'imagina-menu' ) );
				}
				$s['exclude'] = self::ids( $s['exclude'], $posts ? 'post' : 'term', $posts ? (string) $s['post_type'] : $tax, $map );
				unset( $s );
			}
			$item['children'] = self::walk_items( $item['children'], $map );
		}
		unset( $item );
		return $items;
	}

	/**
	 * Una regla que se queda sin sus páginas o categorías cambia de significado: el perfil llega
	 * apagado aunque se pida activarlo.
	 *
	 * @param array<string, mixed>                       $profile
	 * @param callable(string, string, int, string): int $map
	 * @return array<string, mixed>
	 */
	private static function walk_rules( array $profile, callable $map ): array {
		foreach ( $profile['rules']['conditions'] as $i => $c ) {
			if ( ! $c['ids'] || ! in_array( $c['type'], array( 'page', 'term' ), true ) ) {
				continue;
			}
			/* translators: %s: nombre del perfil */
			$label = sprintf( __( 'reglas de «%s»', 'imagina-menu' ), $profile['title'] );
			$ids   = array();
			foreach ( $c['ids'] as $id ) {
				$ids[] = $map( 'term' === $c['type'] ? 'term' : 'post', 'term' === $c['type'] ? (string) $c['value'] : '', (int) $id, $label );
			}
			$profile['rules']['conditions'][ $i ]['ids'] = array_values( array_unique( array_filter( $ids ) ) );
			if ( in_array( 0, $ids, true ) ) {
				$profile['_lost_rules'] = true;
			}
		}
		return $profile;
	}

	/**
	 * Categorías que nombra un perfil: los banners de la página de categorías y los accesos de la barra
	 * inferior que abren una (su id es «t_» y el número del término; «p_», el de una página).
	 *
	 * @param array<string, mixed>                       $profile
	 * @param callable(string, string, int, string): int $map
	 * @return array<string, mixed>
	 */
	private static function walk_places( array $profile, callable $map ): array {
		foreach ( $profile['catalog']['banners'] as $i => $banner ) {
			if ( $banner['term'] > 0 ) {
				$id = $map( 'term', 'product_cat', (int) $banner['term'], '' !== $banner['alt'] ? (string) $banner['alt'] : __( 'Banner de una categoría', 'imagina-menu' ) );
				if ( 0 === $id ) {
					unset( $profile['catalog']['banners'][ $i ] ); // Arriba de todas no es lo que se pidió.
					continue;
				}
				$profile['catalog']['banners'][ $i ]['term'] = $id;
			}
		}
		$profile['catalog']['banners'] = array_values( $profile['catalog']['banners'] );
		foreach ( array( 'action_bar', 'sections' ) as $module ) {
			foreach ( $profile[ $module ]['items'] as $i => $item ) {
				$profile[ $module ]['items'][ $i ]['pages'] = self::ids( $item['pages'], 'post', 'page', $map );
			}
		}
		foreach ( $profile['directory']['items'] as $i => $dir ) {
			if ( $dir['parent'] > 0 ) {
				$profile['directory']['items'][ $i ]['parent'] = $map( 'post', (string) $dir['type'], (int) $dir['parent'], '' !== $dir['title'] ? (string) $dir['title'] : __( 'Directorio', 'imagina-menu' ) );
			}
		}
		foreach ( $profile['bottom_bar']['items'] as $i => $item ) {
			if ( preg_match( '/^([tp])_(\d+)$/', (string) $item['target'], $m ) ) {
				$id = $map( 't' === $m[1] ? 'term' : 'post', '', (int) $m[2], (string) $item['label'] );
				$profile['bottom_bar']['items'][ $i ]['target'] = $id > 0 ? $m[1] . '_' . $id : '';
			}
		}
		return $profile;
	}

	/**
	 * @param array<mixed>                               $ids
	 * @param callable(string, string, int, string): int $map
	 * @return list<int>
	 */
	private static function ids( array $ids, string $kind, string $type, callable $map ): array {
		return array_values( array_unique( array_filter( array_map( static fn( $id ): int => (int) $id > 0 ? $map( $kind, $type, (int) $id, '' ) : 0, $ids ) ) ) );
	}

	/**
	 * Enlaces del sitio de origen → este sitio. Las imágenes conservan su dirección (allá está el
	 * archivo) y pierden su número.
	 *
	 * @param array<mixed> $value
	 * @return array<mixed>
	 */
	private function rebase( array $value, string $from ): array {
		foreach ( $value as $key => $v ) {
			if ( is_array( $v ) ) {
				if ( in_array( $key, array( 'image', 'logo_image', 'header_image' ), true ) && isset( $v['url'] ) ) {
					$v['id']       = 0;
					$this->images += '' !== $v['url'] && str_starts_with( self::bare( (string) $v['url'] ), self::bare( $from ) . '/' ) ? 1 : 0;
					$value[ $key ] = $v;
				} else {
					$value[ $key ] = $this->rebase( $v, $from );
				}
			} elseif ( in_array( $key, array( 'url', 'value' ), true ) && is_string( $v ) && ( self::bare( $v ) === self::bare( $from ) || str_starts_with( self::bare( $v ), self::bare( $from ) . '/' ) ) ) {
				$path          = substr( (string) preg_replace( '~^https?://~i', '', $v ), strlen( self::bare( $from ) ) );
				$value[ $key ] = home_url( '/' . ltrim( $path, '/' ) );
			}
		}
		return $value;
	}

	/** Dirección sin protocolo ni barra final. */
	private static function bare( string $url ): string {
		return untrailingslashit( (string) preg_replace( '~^https?://~i', '', $url ) );
	}
}
