<?php
declare(strict_types=1);

namespace ImaginaMenu\Sources;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Integrations\Languages;
use ImaginaMenu\Model\Defaults;

/**
 * Convierte el árbol guardado en el árbol final: expande las fuentes dinámicas (menú de WordPress,
 * categorías de WooCommerce, taxonomías), resuelve los objetos enlazados a su URL actual y vuelve
 * absolutas las URLs relativas. Solo corre al compilar: el frontend nunca consulta términos ni menús.
 */
final class SourceResolver {

	private const MAX_TERMS = 1500;

	private int $term_count = 0;

	/** Idioma en el que se resuelve (vacío: el del sitio). */
	private string $lang = '';

	/** @var array<string, true> Textos de ítems cuyo destino ya no existe. */
	private array $missing = array();

	/** Una página que el menú enlaza (cambiar su estado o su enlace recompila). */
	public function ref_post( int $id ): void {
		if ( $id > 0 ) {
			$this->refs['posts'][ $id ] = true;
		}
	}

	/** Taxonomías usadas por reglas de perfil: si cambian sus términos, se recompila. */
	public function ref_taxonomy( string $taxonomy ): void {
		$this->refs['taxonomies'][ $taxonomy ] = true;
	}

	/** Tipos de contenido que se listan (secciones, directorios): publicar o quitar algo recompila. */
	public function ref_type( string $type ): void {
		$this->refs['post_types'][ $type ] = true;
	}

	/** @return list<string> */
	public function missing(): array {
		return array_map( 'strval', array_keys( $this->missing ) );
	}

	/**
	 * «Sin categorizar» no aporta en un menú. Solo si conserva su nombre de fábrica: quien renombró su
	 * categoría predeterminada («Varios», «Accesorios») sí la quiere ver.
	 */
	public static function is_uncategorized( \WP_Term $term ): bool {
		return 1 === preg_match( '/^(uncategori[sz]ed|sin-categori[a-z]*|sem-categoria|non-classe|senza-categoria|sense-categoria|unkategorisiert)(-[a-z]{2})?(-\d+)?$/', $term->slug );
	}

	public function for_language( string $lang ): self {
		$this->lang       = $lang;
		$this->term_count = 0;
		return $this;
	}

	/** @var array{posts: array<int, true>, taxonomies: array<string, true>, menus: array<int, true>, post_types: array<string, true>} */
	private array $refs = array(
		'posts'      => array(),
		'taxonomies' => array(),
		'menus'      => array(),
		'post_types' => array(),
	);

	/**
	 * Objetos de los que depende el menú (para recompilar solo cuando cambian).
	 *
	 * @return array{posts: list<int>, taxonomies: list<string>, menus: list<int>, post_types: list<string>}
	 */
	public function refs(): array {
		return array(
			'posts'      => array_keys( $this->refs['posts'] ),
			'taxonomies' => array_map( 'strval', array_keys( $this->refs['taxonomies'] ) ),
			'menus'      => array_keys( $this->refs['menus'] ),
			'post_types' => array_map( 'strval', array_keys( $this->refs['post_types'] ) ),
		);
	}

	/**
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	public function resolve( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			if ( 'source' === $item['type'] ) {
				foreach ( $this->expand( $item['source'] ) as $generated ) {
					$out[] = $generated;
				}
				continue;
			}
			$object           = $item['object'] ?? array();
			$linked           = (int) ( $object['id'] ?? 0 ) > 0;
			$item['label']    = $linked
				? Languages::local_label( (string) $item['label'], (string) ( $object['kind'] ?? '' ), (string) ( $object['type'] ?? '' ), (int) $object['id'], $this->lang )
				: Languages::local_label_of_url( (string) $item['label'], (string) $item['url'], $this->lang );
			$url              = $this->item_url( $item );
			$item['url']      = (string) $url;
			$item['children'] = $this->resolve( $item['children'] ?? array() );
			if ( null === $url && ! $item['children'] ) {
				continue; // Lo que enlaza se borró o dejó de ser público: ni su nombre ni su dirección. Vuelve solo al publicarlo.
			}
			$out[] = $item;
		}
		return $out;
	}

	/** Dirección de algo publicado. Con contraseña también: quien arma el menú lo eligió, y la página la sigue pidiendo. */
	private function post_url( int $id ): string {
		$this->refs['posts'][ $id ] = true;
		$type = get_post_type( $id );
		$link = $type && is_post_type_viewable( $type ) && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
		return is_string( $link ) ? $link : '';
	}

	private function term_url( int $id, string $taxonomy ): string {
		$this->refs['taxonomies'][ $taxonomy ] = true;
		$link = taxonomy_exists( $taxonomy ) && is_taxonomy_viewable( $taxonomy ) ? get_term_link( $id, $taxonomy ) : '';
		return is_string( $link ) ? $link : '';
	}

	/**
	 * Dirección de un ítem; null si enlaza a algo que ya no existe o no es público.
	 *
	 * @param array<string, mixed> $item
	 */
	private function item_url( array $item ): ?string {
		$object = $item['object'] ?? array();
		$kind   = (string) ( $object['kind'] ?? '' );
		$type   = (string) ( $object['type'] ?? '' );
		$id     = (int) ( $object['id'] ?? 0 );
		// Primero la traducción; si aún es un borrador, la página en su idioma original.
		foreach ( $id > 0 ? array_unique( array( Languages::object_id( $id, $kind, $type, $this->lang ), $id ) ) : array() as $target ) {
			$link = 'post' === $kind ? $this->post_url( $target ) : ( 'term' === $kind ? $this->term_url( $target, $type ) : '' );
			if ( '' !== $link ) {
				return $link;
			}
		}
		if ( $id > 0 && '' !== $kind ) {
			$this->missing[ (string) $item['label'] ] = true;
			return null; // La dirección guardada llevaría a un error 404 o contaría lo que ya es privado.
		}
		$local = Languages::local_url( (string) $item['url'], $this->lang );
		return '' !== $local ? $local : self::absolute( (string) $item['url'] );
	}

	/** Portada del idioma que se compila (vacío: la del sitio). Las URL relativas cuelgan de ella. */
	private static string $home = '';

	/** Idioma que se compila: un enlace escrito a mano va a la página traducida. */
	private static string $url_lang = '';

	public static function set_home( string $home, string $lang = '' ): void {
		self::$home     = $home;
		self::$url_lang = $lang;
	}

	public static function absolute( string $url ): string {
		$local = Languages::local_url( $url, self::$url_lang );
		if ( '' !== $local ) {
			return $local;
		}
		// Un archivo («/wp-content/uploads/catalogo.pdf») no tiene versión por idioma.
		if ( 1 === preg_match( '~^/[^/?#][^?#]*\.[a-z0-9]{2,5}([?#]|$)~i', $url ) ) {
			return home_url( $url );
		}
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return '' !== self::$home ? rtrim( self::$home, '/' ) . $url : home_url( $url );
		}
		return $url;
	}

	/**
	 * @param array<string, mixed> $source
	 * @return list<array<string, mixed>>
	 */
	private function expand( array $source ): array {
		return match ( $source['kind'] ) {
			'wp_menu'        => $this->wp_menu( (int) $source['menu_id'], (int) $source['depth'] ),
			'woo_categories' => taxonomy_exists( 'product_cat' ) ? $this->terms( 'product_cat', $source, $this->parent( (int) $source['parent'], 'product_cat' ), 1 ) : array(),
			// Solo taxonomías públicas: nunca nav_menu, product_visibility ni las internas de otros plugins.
			'taxonomy'       => taxonomy_exists( (string) $source['taxonomy'] ) && is_taxonomy_viewable( (string) $source['taxonomy'] ) ? $this->terms( (string) $source['taxonomy'], $source, $this->parent( (int) $source['parent'], (string) $source['taxonomy'] ), 1 ) : array(),
			// Entradas, páginas o un tipo de contenido propio (solo públicos y publicados).
			'posts'          => self::post_type_ok( (string) $source['post_type'] ) ? $this->posts( $source, (int) $source['parent'] > 0 ? Languages::object_id( (int) $source['parent'], 'post', (string) $source['post_type'], $this->lang ) : 0, 1 ) : array(),
			default          => array(),
		};
	}

	/** Tipo de contenido público que se puede listar en un menú (nunca adjuntos ni los internos). */
	public static function post_type_ok( string $type ): bool {
		return '' !== $type && 'attachment' !== $type && post_type_exists( $type ) && is_post_type_viewable( $type );
	}

	/**
	 * Entradas de un tipo de contenido. En los jerárquicos (páginas), sus hijas como submenú.
	 *
	 * @param array<string, mixed> $source
	 * @return list<array<string, mixed>>
	 */
	private function posts( array $source, int $parent, int $level ): array {
		if ( $this->term_count >= self::MAX_TERMS ) {
			return array();
		}
		$type = (string) $source['post_type'];
		$hier = is_post_type_hierarchical( $type );
		// Publicar o despublicar algo de este tipo cambia la lista: se recompila (Core\Invalidator).
		$this->refs['post_types'][ $type ] = true;
		$args = array(
			'post_type'           => $type,
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => (int) $source['limit'],
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true, // WP_Query deja activos los filtros de idioma (WPML, Polylang)
		) + Languages::terms_args( $this->lang );
		if ( $hier ) {
			$args['post_parent'] = $parent;
		}
		switch ( $source['orderby'] ) {
			case 'name':
				$args['orderby'] = 'title';
				$args['order']   = 'ASC';
				break;
			case 'date':
			case 'count':
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				break;
			default:
				$args['orderby'] = array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				);
		}
		if ( 'product' === $type && taxonomy_exists( 'product_visibility' ) ) {
			// «Visibilidad en el catálogo: oculto»: tampoco en el menú.
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- al compilar, no en la visita.
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'exclude-from-catalog' ),
					'operator' => 'NOT IN',
				),
			);
		}
		$args['update_post_term_cache'] = false;
		$posts   = ( new \WP_Query( $args ) )->posts;
		$exclude = array_fill_keys( array_map( 'intval', (array) ( $source['exclude'] ?? array() ) ), true );
		$out     = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$hidden = isset( $exclude[ $post->ID ] );
			if ( $hidden && ! $this->show_excluded ) {
				continue;
			}
			++$this->term_count;
			$this->refs['posts'][ $post->ID ] = true;
			$link = get_permalink( $post );
			$item = self::base_item( 'p_' . $post->ID, get_the_title( $post ), is_string( $link ) ? $link : '' );
			if ( $this->show_excluded ) {
				$item['term_id'] = $post->ID; // Solo para la vista previa del admin (ocultar con el ojo).
				$item['hidden']  = $hidden;
			}
			if ( $source['with_images'] ) {
				$thumb = (int) get_post_thumbnail_id( $post );
				if ( $thumb > 0 ) {
					$item['image'] = array(
						'id'  => $thumb,
						'url' => (string) wp_get_attachment_image_url( $thumb, 'thumbnail' ),
					);
				}
			}
			if ( $hier && $level < (int) $source['depth'] ) {
				$item['children'] = $this->posts( $source, $post->ID, $level + 1 );
			}
			$out[] = $item;
		}
		return $out;
	}

	private function parent( int $id, string $taxonomy ): int {
		return $id > 0 ? Languages::object_id( $id, 'term', $taxonomy, $this->lang ) : 0;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function wp_menu( int $menu_id, int $depth ): array {
		if ( $menu_id <= 0 ) {
			return array();
		}
		$this->refs['menus'][ $menu_id ] = true;
		$menu_id                         = Languages::object_id( $menu_id, 'term', 'nav_menu', 'wpml' === Languages::provider() ? $this->lang : '' );
		$this->refs['menus'][ $menu_id ] = true;
		$items = wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) );
		if ( ! is_array( $items ) ) {
			return array();
		}
		$by_parent = array();
		foreach ( $items as $menu_item ) {
			if ( ! empty( $menu_item->_invalid ) ) {
				continue; // Enlaza a algo borrado (WordPress solo los quita fuera de wp-admin).
			}
			$by_parent[ (int) $menu_item->menu_item_parent ][] = $menu_item;
		}
		return $this->wp_menu_level( $by_parent, 0, 1, max( 1, $depth ) );
	}

	/**
	 * @param array<int, list<object>> $by_parent
	 * @return list<array<string, mixed>>
	 */
	private function wp_menu_level( array $by_parent, int $parent, int $level, int $max ): array {
		$out = array();
		foreach ( $by_parent[ $parent ] ?? array() as $menu_item ) {
			if ( 'post_type' === $menu_item->type ) {
				$this->refs['posts'][ (int) $menu_item->object_id ] = true;
				if ( 'publish' !== get_post_status( (int) $menu_item->object_id ) ) {
					// WordPress seguiría mostrando el nombre de una página que pasó a borrador o a privada. Lo que
					// tenía dentro sube un nivel.
					array_push( $out, ...$this->wp_menu_level( $by_parent, (int) $menu_item->ID, $level, $max ) );
					continue;
				}
			} elseif ( 'taxonomy' === $menu_item->type ) {
				$this->refs['taxonomies'][ (string) $menu_item->object ] = true;
			}
			$item = self::base_item( 'w_' . (int) $menu_item->ID, wp_strip_all_tags( (string) $menu_item->title ), (string) $menu_item->url );
			if ( '_blank' === $menu_item->target ) {
				$item['target'] = '_blank';
			}
			$item['description'] = '';
			$item['css_class']   = implode( ' ', array_filter( array_map( 'sanitize_html_class', (array) $menu_item->classes ) ) );
			if ( $level < $max ) {
				$item['children'] = $this->wp_menu_level( $by_parent, (int) $menu_item->ID, $level + 1, $max );
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $source
	 * @return list<array<string, mixed>>
	 */
	private function terms( string $taxonomy, array $source, int $parent, int $level ): array {
		if ( $this->term_count >= self::MAX_TERMS ) {
			return array();
		}
		$this->refs['taxonomies'][ $taxonomy ] = true;
		$args = array(
			'taxonomy'   => $taxonomy,
			'parent'     => $parent,
			'hide_empty' => (bool) $source['hide_empty'],
			'number'     => (int) $source['limit'],
		) + Languages::terms_args( $this->lang );
		switch ( $source['orderby'] ) {
			case 'name':
				$args['orderby'] = 'name';
				break;
			case 'count':
				$args['orderby'] = 'count';
				$args['order']   = 'DESC';
				break;
			default:
				// WooCommerce ordena product_cat por su meta "order"; otras taxonomías por nombre.
				$args['orderby'] = 'product_cat' === $taxonomy ? 'menu_order' : 'name';
		}
		/** @var array<string, mixed> $args 'lang' (Polylang) no está en la firma de get_terms. */
		$terms = get_terms( $args );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$out     = array();
		$exclude = $this->excluded( $taxonomy, $source );
		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			if ( 0 === $parent && in_array( $taxonomy, array( 'product_cat', 'category' ), true ) && self::is_uncategorized( $term ) ) {
				continue;
			}
			// Ocultas a mano (p. ej. una categoría «Ofertas» que solo se usa en una página): con sus hijas.
			$hidden = isset( $exclude[ (int) $term->term_id ] );
			if ( $hidden && ! $this->show_excluded ) {
				continue;
			}
			++$this->term_count;
			$link = get_term_link( $term );
			$item = self::base_item( 't_' . $term->term_id, $term->name, is_string( $link ) ? $link : '' );
			if ( $this->show_excluded ) {
				$item['term_id'] = (int) $term->term_id; // Solo para la vista previa del admin.
				$item['hidden']  = $hidden;
			}
			if ( $source['with_images'] ) {
				$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
				if ( $thumb > 0 ) {
					$item['image'] = array(
						'id'  => $thumb,
						'url' => (string) wp_get_attachment_image_url( $thumb, 'thumbnail' ),
					);
				}
			}
			if ( $level < (int) $source['depth'] ) {
				$item['children'] = $this->terms( $taxonomy, $source, (int) $term->term_id, $level + 1 );
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Vista previa del admin: incluye las ocultas (marcadas) para poder volver a mostrarlas.
	 */
	private bool $show_excluded = false;

	public function with_excluded( bool $show = true ): self {
		$this->show_excluded = $show;
		return $this;
	}

	/**
	 * Términos ocultos de una fuente, en el idioma que se compila (WPML/Polylang: la traducción).
	 *
	 * @param array<string, mixed> $source
	 * @return array<int, true>
	 */
	private function excluded( string $taxonomy, array $source ): array {
		$out = array();
		foreach ( (array) ( $source['exclude'] ?? array() ) as $id ) {
			$out[ (int) $id ] = true;
			$translated       = Languages::object_id( (int) $id, 'term', $taxonomy, $this->lang );
			if ( $translated > 0 ) {
				$out[ $translated ] = true;
			}
		}
		return $out;
	}

	/** @return array<string, mixed> */
	private static function base_item( string $id, string $label, string $url ): array {
		$item             = Defaults::item();
		$item['id']       = $id;
		$item['label']    = html_entity_decode( $label, ENT_QUOTES, 'UTF-8' );
		$item['url']      = $url;
		$item['children'] = array();
		return $item;
	}
}
