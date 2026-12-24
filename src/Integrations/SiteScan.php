<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\ContentMap;

/**
 * Lo que ya tiene el sitio (páginas de contacto, citas, carta o servicios, y sus tipos de contenido),
 * para que el inicio por tipo de sitio arme botones que lleven a algo que existe. Solo lee.
 */
final class SiteScan {

	/** Palabras de cada página, en el título o en la dirección (sin tildes). La primera que coincide gana. */
	private const PAGES = array(
		'booking'  => '/\b(agenda|agendar|agendamiento|citas?|reservas?|reservar|reservaciones|booking|appointments?|turnos)\b/',
		'quote'    => '/\b(cotiza|cotizar|cotizacion|cotizaciones|presupuesto|presupuestos|quote)\b/',
		'contact'  => '/\b(contacto|contactenos|contactanos|contactar|contact|contact-us)\b/',
		'menu'     => '/\b(carta|menu|platos|nuestra-carta|domicilios)\b/',
		'services' => '/\b(servicios|services|tratamientos|especialidades|soluciones|que-hacemos)\b/',
		'projects' => '/\b(proyectos|portafolio|portfolio|projects|inmuebles|propiedades|casos|obras|trabajos)\b/',
		'places'   => '/\b(sedes|sucursales|oficinas|ubicacion|ubicaciones|locations|donde-estamos|puntos-de-venta|visitanos)\b/',
		'about'    => '/\b(nosotros|quienes-somos|about|about-us|equipo|empresa|historia)\b/',
	);

	/** Icono de cada papel en el menú inicial. */
	private const ICONS = array(
		'booking'  => 'calendar',
		'quote'    => 'file-text',
		'contact'  => 'mail',
		'menu'     => 'utensils',
		'dishes'   => 'utensils',
		'services' => 'briefcase',
		'projects' => 'building-2',
		'places'   => 'map-pin',
		'about'    => 'users',
	);

	/** Papel de cada tipo de contenido, por su nombre. */
	private const TYPES = array(
		'services' => '/servic|tratamient|especialidad|treatment|solucion/',
		'projects' => '/proye|project|portfoli|portafoli|inmueble|propiedad|propert|estate|listing|obras?\b|casos?\b|case.stud/',
		'dishes'   => '/platos?\b|dish|food|carta\b|menu.?items?\b|recetas?\b|recipe/',
		'places'   => '/sedes?\b|sucursal|location|oficina|branch/',
	);

	/**
	 * @return array{
	 *     pages: array<string, array{id: int, title: string, url: string, children: int}>,
	 *     types: list<array{slug: string, label: string, role: string, taxonomy: string, archive: string}>,
	 *     posts: int,
	 *     blog: string
	 * }
	 */
	public static function found(): array {
		return array(
			'pages' => self::pages(),
			'types' => self::types(),
			'posts' => (int) ( wp_count_posts( 'post' )->publish ?? 0 ),
			'blog'  => ContentMap::archive( 'post' ),
		);
	}

	public static function role( string $text, string $kind = 'type' ): string {
		$text = strtolower( remove_accents( $text ) );
		foreach ( 'page' === $kind ? self::PAGES : self::TYPES as $role => $pattern ) {
			if ( preg_match( $pattern, $text ) ) {
				return $role;
			}
		}
		return '';
	}

	/** Papel de una página, por su dirección (más corta y sin adornos) o, si no dice nada, por su título. */
	public static function page_role( string $slug, string $title ): string {
		$role = self::role( $slug, 'page' );
		return '' !== $role ? $role : self::role( sanitize_title( $title ), 'page' );
	}

	public static function icon( string $role ): string {
		return self::ICONS[ $role ] ?? 'file-text';
	}

	/** @return array<string, array{id: int, title: string, url: string, children: int}> */
	private static function pages(): array {
		$posts = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'posts_per_page'   => 300,
				'orderby'          => array( 'post_parent' => 'ASC', 'menu_order' => 'ASC', 'ID' => 'ASC' ),
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		$kids  = array_count_values( array_map( static fn( $p ) => (int) $p->post_parent, $posts ) );
		$own   = array_map( 'intval', array( ...array_values( DirectoryPage::pages() ), get_option( 'page_on_front' ), get_option( 'page_for_posts' ) ) );
		$out   = array();
		foreach ( $posts as $post ) {
			if ( in_array( $post->ID, $own, true ) ) {
				continue;
			}
			$role = self::page_role( $post->post_name, $post->post_title );
			if ( '' !== $role && ! isset( $out[ $role ] ) ) {
				$out[ $role ] = array(
					'id'       => $post->ID,
					'title'    => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'url'      => (string) get_permalink( $post ),
					'children' => $kids[ $post->ID ] ?? 0,
				);
			}
		}
		return $out;
	}

	/** @return list<array{slug: string, label: string, role: string, taxonomy: string, archive: string}> */
	public static function types(): array {
		$out  = array();
		$dirs = DirectoryPage::all();
		foreach ( get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' ) as $type ) {
			$role = self::role( $type->name . ' ' . $type->labels->name );
			if ( '' === $role || 'product' === $type->name || (int) ( wp_count_posts( $type->name )->publish ?? 0 ) < 1 ) {
				continue;
			}
			$out[] = array(
				'slug'     => $type->name,
				'label'    => (string) $type->labels->name,
				'role'     => $role,
				'taxonomy' => $type->hierarchical ? '' : self::taxonomy( $type->name ),
				// Sin archivo propio, su página de directorio si ya se creó (su id es el del tipo).
				'archive'  => ContentMap::archive( $type->name, '', array() ) ?: ( $dirs[ \ImaginaMenu\Model\Normalizer::id( $type->name ) ]['url'] ?? '' ),
			);
		}
		return $out;
	}

	/** La primera taxonomía pública del tipo que tenga contenido, jerárquica si hay. */
	private static function taxonomy( string $type ): string {
		$pick = '';
		foreach ( get_object_taxonomies( $type, 'objects' ) as $tax ) {
			if ( ! $tax->public || 'post_format' === $tax->name || ! (int) wp_count_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => true ) ) ) {
				continue;
			}
			if ( $tax->hierarchical ) {
				return $tax->name;
			}
			$pick = '' === $pick ? $tax->name : $pick;
		}
		return $pick;
	}
}
