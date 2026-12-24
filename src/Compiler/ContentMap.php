<?php
declare(strict_types=1);

namespace ImaginaMenu\Compiler;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Integrations\Languages;
use ImaginaMenu\Sources\SourceResolver;

/**
 * Mapas del contenido del sitio para lo que no es tienda: servicios, proyectos, sedes, temas del blog.
 * Se arman al compilar, ya escapados, y en cada visita solo se leen (sin consultas a la base de datos).
 *
 * Tienen la misma forma que el de categorías de producto (Compiler::category_map), así que las páginas
 * de directorio y las secciones a un toque se pintan con el mismo código que en una tienda.
 */
final class ContentMap {

	/** Topes: más allá, un menú o una página de sección deja de servir en un celular. */
	public const MAX_POSTS = 300;
	public const MAX_TERMS = 500;

	/** Temas sin foto propia a los que se les busca la de su contenido más reciente. */
	private const MAX_PHOTOS = 60;

	/** Términos que se recorren para saber a qué sección pertenece cada uno. */
	private const MAX_TRAIL = 1500;

	/** Los hijos que son contenido (no categorías) van con número negativo: un término y una entrada pueden tener el mismo. */
	public static function post_key( int $id ): int {
		return -$id;
	}

	/**
	 * Tipo de contenido que estos módulos pueden usar: público, sin adjuntos ni productos (la tienda
	 * tiene los suyos).
	 */
	public static function type_ok( string $type ): bool {
		return 'product' !== $type && SourceResolver::post_type_ok( $type );
	}

	public static function taxonomy_ok( string $taxonomy, string $type ): bool {
		return '' !== $taxonomy && taxonomy_exists( $taxonomy ) && is_taxonomy_viewable( $taxonomy ) && is_object_in_taxonomy( $type, $taxonomy );
	}

	/**
	 * @param array<string, mixed> $o type, taxonomy ('' = por páginas hijas), posts (el contenido dentro de cada
	 *                                categoría), parent (solo lo que está dentro de esa página), roots (páginas y todo lo
	 *                                que tienen dentro), orderby, excerpt, images, counts, directories.
	 * @return array{cats: array<int, array<string, mixed>>, kids: array<int, list<int>>, roots: array<string, list<int>>, shop: array<string, string>}
	 */
	public static function build( array $o, SourceResolver $resolver ): array {
		$map  = array(
			'cats'  => array(),
			'kids'  => array(),
			'roots' => array(),
			'shop'  => array(),
		);
		$type = (string) $o['type'];
		$tax  = (string) ( $o['taxonomy'] ?? '' );
		if ( ! self::type_ok( $type ) || ( '' !== $tax && ! self::taxonomy_ok( $tax, $type ) ) ) {
			return $map;
		}
		if ( '' !== $tax ) {
			$resolver->ref_taxonomy( $tax );
		}
		if ( '' === $tax || ! empty( $o['posts'] ) ) {
			$resolver->ref_type( $type );
		}
		foreach ( Languages::compiled() as $lang ) {
			$previous = Languages::switch_to( $lang );
			try {
				$map['shop'][ $lang ]  = esc_url( self::archive( $type, $lang, (array) ( $o['directories'] ?? array() ) ) );
				$map['roots'][ $lang ] = array();
				if ( '' !== $tax ) {
					self::terms( $map, $o, $lang );
				} else {
					self::tree( $map, $o, $lang, $resolver );
				}
				if ( '' !== $tax && ! empty( $o['posts'] ) ) {
					self::posts_in_terms( $map, $o, $lang, $resolver );
				}
			} finally {
				Languages::restore( $previous );
			}
		}
		return $map;
	}

	/**
	 * Página que lista un tipo de contenido: el blog, el archivo del tipo o, si no tiene, la página que
	 * usa su misma dirección (/proyectos/) o su directorio.
	 *
	 * @param array<string, int> $directories Tipo de contenido => página de su directorio.
	 */
	public static function archive( string $type, string $lang = '', array $directories = array() ): string {
		if ( 'post' === $type ) {
			$id = (int) get_option( 'page_for_posts' );
			$id = 'page' === get_option( 'show_on_front' ) && $id > 0 ? Languages::object_id( $id, 'post', 'page', $lang ) : 0;
			if ( $id > 0 ) {
				return 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
			}
			return 'page' === get_option( 'show_on_front' ) ? '' : ( Languages::home( $lang ) ?: home_url( '/' ) );
		}
		$link = get_post_type_archive_link( $type );
		if ( is_string( $link ) && '' !== $link ) {
			return $link;
		}
		$object = get_post_type_object( $type );
		$slug   = $object && is_array( $object->rewrite ) ? trim( (string) ( $object->rewrite['slug'] ?? '' ), '/' ) : '';
		$page   = '' !== $slug ? get_page_by_path( $slug ) : null;
		$id   = $page instanceof \WP_Post && 'publish' === $page->post_status ? $page->ID : (int) ( $directories[ $type ] ?? 0 );
		$id   = $id > 0 ? Languages::object_id( $id, 'post', 'page', $lang ) : 0;
		return $id > 0 ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Categorías, temas o sectores con su foto.
	 *
	 * @param array<string, mixed> $map
	 * @param array<string, mixed> $o
	 */
	private static function terms( array &$map, array $o, string $lang ): void {
		/** @var array<string, mixed> $args 'lang' (Polylang) no está en la firma de get_terms. */
		$args  = array(
			'taxonomy'   => (string) $o['taxonomy'],
			'hide_empty' => false,
			'pad_counts' => true, // Una categoría cuyo contenido está en sus hijas no está vacía.
			'orderby'    => 'count' === ( $o['orderby'] ?? '' ) ? 'count' : 'name',
			'order'      => 'count' === ( $o['orderby'] ?? '' ) ? 'DESC' : 'ASC',
			'number'     => self::MAX_TERMS,
		) + Languages::terms_args( $lang );
		$terms  = get_terms( $args );
		$photos = 0;
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! $term instanceof \WP_Term || SourceResolver::is_uncategorized( $term ) ) {
				continue;
			}
			if ( ! isset( $map['cats'][ $term->term_id ] ) && count( $map['cats'] ) < self::MAX_TERMS ) {
				$link  = get_term_link( $term );
				$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
				if ( $thumb < 1 && ! empty( $o['images'] ) && $term->count > 0 && $photos++ < self::MAX_PHOTOS ) {
					$thumb = self::photo_of( $term, (string) $o['type'] );
				}
				$map['cats'][ $term->term_id ] = self::node( $term->name, is_string( $link ) ? $link : '', $thumb, empty( $o['counts'] ) ? min( 1, (int) $term->count ) : (int) $term->count, ! empty( $o['excerpt'] ) ? $term->description : '' );
				if ( $term->parent > 0 ) {
					$map['kids'][ $term->parent ][] = $term->term_id;
				}
			}
			if ( $term->parent < 1 && isset( $map['cats'][ $term->term_id ] ) ) {
				$map['roots'][ $lang ][] = $term->term_id;
			}
		}
	}

	/** WordPress no les pone foto a las categorías: se usa la del contenido más reciente que tenga. */
	private static function photo_of( \WP_Term $term, string $type ): int {
		$ids = ( new \WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'fields'                 => 'ids',
				'meta_key'               => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- al compilar, no en la visita.
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- al compilar, no en la visita.
					array(
						'taxonomy' => $term->taxonomy,
						'terms'    => $term->term_id,
					),
				),
			)
		) )->posts;
		return $ids ? (int) get_post_thumbnail_id( (int) $ids[0] ) : 0;
	}

	/**
	 * El contenido dentro de cada categoría: «Proyectos» de cada sector.
	 *
	 * @param array<string, mixed> $map
	 * @param array<string, mixed> $o
	 */
	private static function posts_in_terms( array &$map, array $o, string $lang, SourceResolver $resolver ): void {
		foreach ( self::query( $o, $lang ) as $post ) {
			$terms = get_the_terms( $post, (string) $o['taxonomy'] );
			$key   = self::post_key( $post->ID );
			$used  = false;
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( isset( $map['cats'][ $term->term_id ] ) ) {
					$map['kids'][ $term->term_id ][] = $key;
					$used                            = true;
				}
			}
			if ( $used ) {
				$map['cats'][ $key ] = self::post_node( $post, $o );
				$resolver->ref_post( $post->ID );
			}
		}
	}

	/**
	 * Servicios, sedes o páginas, con lo que tienen dentro.
	 *
	 * @param array<string, mixed> $map
	 * @param array<string, mixed> $o
	 */
	private static function tree( array &$map, array $o, string $lang, SourceResolver $resolver ): void {
		$type  = (string) $o['type'];
		$local = static fn( int $id ): int => Languages::object_id( $id, 'post', $type, $lang );
		$roots = array_filter( array_map( $local, array_map( 'intval', (array) ( $o['roots'] ?? array() ) ) ) );
		$from  = (int) ( $o['parent'] ?? 0 ) > 0 ? $local( (int) $o['parent'] ) : 0;
		$posts = self::query( $o, $lang );
		$by    = array();
		$own   = array();
		foreach ( $posts as $post ) {
			$own[ $post->ID ]            = $post;
			$by[ $post->post_parent ][] = $post->ID;
		}
		$add = static function ( int $id, int $depth ) use ( &$add, &$map, &$by, $own, $o, $resolver ): void {
			if ( isset( $map['cats'][ $id ] ) || ! isset( $own[ $id ] ) || $depth > 5 ) {
				return;
			}
			$map['cats'][ $id ] = self::post_node( $own[ $id ], $o );
			$resolver->ref_post( $id );
			foreach ( $by[ $id ] ?? array() as $child ) {
				$map['kids'][ $id ][] = $child;
				$add( $child, $depth + 1 );
			}
		};
		if ( $roots ) {
			array_walk( $roots, static fn( int $id ) => $add( $id, 1 ) );
			return; // Solo lo que está dentro de esas páginas: no hay un primer nivel propio.
		}
		// Primer nivel: los que no tienen padre o lo tienen sin publicar (si no, desaparecerían).
		$top = $from > 0 ? ( $by[ $from ] ?? array() ) : array_keys( array_filter( $own, static fn( $p ) => ! isset( $own[ $p->post_parent ] ) ) );
		foreach ( $top as $id ) {
			$add( $id, 1 );
			$map['roots'][ $lang ][] = $id;
		}
	}

	/**
	 * @param array<string, mixed> $o
	 * @return list<\WP_Post>
	 */
	private static function query( array $o, string $lang ): array {
		$type  = (string) $o['type'];
		$order = match ( (string) ( $o['orderby'] ?? '' ) ) {
			'date'  => array( 'date' => 'DESC' ),
			'name'  => array( 'title' => 'ASC' ),
			default => array( 'menu_order' => 'ASC' ) + ( is_post_type_hierarchical( $type ) ? array( 'title' => 'ASC' ) : array( 'date' => 'DESC' ) ),
		};
		$posts = ( new \WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => self::MAX_POSTS,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'orderby'                => $order,
				'update_post_term_cache' => ! empty( $o['posts'] ),
			) + Languages::terms_args( $lang )
		) )->posts;
		$posts  = array_values( array_filter( $posts, static fn( $p ) => $p instanceof \WP_Post ) );
		$thumbs = array_filter( array_map( static fn( $p ) => (int) get_post_thumbnail_id( $p ), $posts ) );
		if ( $thumbs && ! empty( $o['images'] ) && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( array_unique( $thumbs ) ), false, true );
		}
		return $posts;
	}

	/**
	 * @param array<string, mixed> $o
	 * @return array<string, mixed>
	 */
	private static function post_node( \WP_Post $post, array $o ): array {
		$text = '';
		if ( ! empty( $o['excerpt'] ) ) {
			$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : strip_shortcodes( excerpt_remove_blocks( $post->post_content ) );
		}
		return self::node( get_the_title( $post ), (string) get_permalink( $post ), ! empty( $o['images'] ) ? (int) get_post_thumbnail_id( $post ) : 0, 1, $text );
	}

	/** @return array<string, mixed> Nombre, enlace, fotos (miniatura y mediana), cuántos hay, inicial y texto corto. */
	private static function node( string $name, string $url, int $thumb, int $count, string $text ): array {
		$name  = trim( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$small = $thumb > 0 ? (string) wp_get_attachment_image_url( $thumb, 'thumbnail' ) : '';
		$big   = $thumb > 0 ? (string) wp_get_attachment_image_url( $thumb, 'medium' ) : '';
		$text  = '' !== $text ? wp_trim_words( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 14, '…' ) : '';
		return array(
			'n' => esc_html( $name ),
			'u' => esc_url( $url ),
			'i' => esc_url( $small ),
			'I' => $big !== $small ? esc_url( $big ) : '',
			'c' => $count,
			'a' => esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ),
		) + ( '' !== $text ? array( 'd' => esc_html( $text ) ) : array() );
	}

	/**
	 * A qué enlace del menú pertenece cada cosa, para marcar la sección de lo que se ve (Frontend\Trail).
	 *
	 * @param array<string, string> $parts       HTML compilado: de ahí salen los enlaces que tiene el menú.
	 * @param array<string, int>    $directories Tipo de contenido => página de su directorio.
	 * @return array<string, mixed> h (portada), a (tipo => enlace), t (término => enlace), x (tipo => taxonomías), y (taxonomía => tipo).
	 */
	public static function trail( array $parts, string $lang, array $directories = array() ): array {
		$links = array();
		if ( preg_match_all( '/ href="(https?:[^"#]+)"/', $parts['drawer_guest'] . $parts['drawer_user'] . $parts['bbar'] . $parts['hbar'], $found ) ) {
			foreach ( array_unique( $found[1] ) as $href ) {
				$links[ rtrim( $href, '/' ) ] = $href;
			}
		}
		$home = Languages::home( $lang );
		$home = rtrim( esc_url( '' !== $home ? $home : home_url( '/' ) ), '/' );
		unset( $links[ $home ] ); // «Inicio» no es la sección de nada.
		$map = array(
			'h' => $home,
			'a' => array(),
			't' => array(),
			'x' => array(),
			'y' => array(),
		);
		if ( ! $links ) {
			return $map;
		}
		$taxonomies = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( in_array( $type, array( 'attachment', 'page' ), true ) || ! is_post_type_viewable( $type ) ) {
				continue;
			}
			$archive = 'product' === $type && function_exists( 'wc_get_page_id' ) ? (string) get_permalink( Languages::object_id( (int) wc_get_page_id( 'shop' ), 'post', 'page', $lang ) ) : self::archive( $type, $lang, $directories );
			$page    = isset( $directories[ $type ] ) ? (string) get_permalink( Languages::object_id( $directories[ $type ], 'post', 'page', $lang ) ) : '';
			foreach ( array( $archive, $page ) as $url ) {
				$url = rtrim( esc_url( $url ), '/' );
				if ( isset( $links[ $url ] ) ) {
					$map['a'][ $type ] = $links[ $url ];
					break;
				}
			}
			foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
				if ( ! is_taxonomy_viewable( $taxonomy ) ) {
					continue;
				}
				$map['y'][ $taxonomy->name ] ??= $type;
				if ( $taxonomy->hierarchical ) {
					$taxonomies[ $taxonomy->name ][] = $type;
				}
			}
		}
		foreach ( $taxonomies as $taxonomy => $types ) {
			$own = self::term_links( (string) $taxonomy, $links, $lang );
			if ( $own ) {
				$map['t'] += $own;
				foreach ( $types as $type ) {
					$map['x'][ $type ][] = $taxonomy;
				}
			}
		}
		// Un tipo sin ningún enlace en el menú no necesita nada.
		$map['y'] = array_filter( $map['y'], static fn( $type ) => isset( $map['a'][ $type ] ) );
		return $map;
	}

	/**
	 * Cada término con su enlace del menú o, si no está, el de su categoría madre más cercana.
	 *
	 * @param array<string, string> $links
	 * @return array<int, string>
	 */
	private static function term_links( string $taxonomy, array $links, string $lang ): array {
		/** @var array<string, mixed> $args 'lang' (Polylang) no está en la firma de get_terms. */
		$args  = array(
			'taxonomy'               => $taxonomy,
			'hide_empty'             => false,
			'number'                 => self::MAX_TRAIL,
			'update_term_meta_cache' => false,
		) + Languages::terms_args( $lang );
		$terms  = get_terms( $args );
		$own    = array();
		$parent = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$parent[ $term->term_id ] = $term->parent;
			$link                     = get_term_link( $term );
			$link                     = is_string( $link ) ? rtrim( esc_url( $link ), '/' ) : '';
			if ( isset( $links[ $link ] ) ) {
				$own[ $term->term_id ] = $links[ $link ];
			}
		}
		$out = $own;
		foreach ( $own ? $parent : array() as $id => $up ) {
			for ( $i = 0; $i < 8 && $up > 0 && ! isset( $out[ $id ] ); $i++ ) {
				if ( isset( $own[ $up ] ) ) {
					$out[ $id ] = $own[ $up ];
				}
				$up = $parent[ $up ] ?? 0;
			}
		}
		return $out;
	}
}
