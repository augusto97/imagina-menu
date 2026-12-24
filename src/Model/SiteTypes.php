<?php
declare(strict_types=1);

namespace ImaginaMenu\Model;

defined( 'ABSPATH' ) || exit;

/**
 * Inicio por tipo de sitio: con un toque, el panel, las barras y los botones quedan como los usa una
 * empresa de servicios, un consultorio, un restaurante, una inmobiliaria, un blog o una página única.
 *
 * Aquí solo se decide qué cambia en el perfil, a partir de lo que ya tiene el sitio (lo busca
 * Integrations\SiteScan). El admin lo aplica al borrador: se ve en la vista previa y se deshace.
 */
final class SiteTypes {

	public const IDS = array( 'services', 'clinic', 'restaurant', 'projects', 'blog', 'onepage' );

	/** Papel del contenido y página que lo acompañan, en el orden en que se buscan. */
	private const MAIN = array(
		'services'   => array( 'services' ),
		'clinic'     => array( 'services' ),
		'restaurant' => array( 'dishes' ),
		'projects'   => array( 'projects', 'services' ),
	);

	/**
	 * @param array{
	 *     pages: array<string, array{id: int, title: string, url: string, children: int}>,
	 *     types: list<array{slug: string, label: string, role: string, taxonomy: string, archive: string}>,
	 *     posts: int,
	 *     blog: string
	 * } $found
	 * @return list<array{id: string, preset: string, patch: array<string, mixed>, uses: list<string>}>
	 */
	public static function all( array $found ): array {
		return array_map( static fn( string $id ): array => self::build( $id, $found ), self::IDS );
	}

	/**
	 * @param array<string, mixed> $found
	 * @return array{id: string, preset: string, patch: array<string, mixed>, uses: list<string>}
	 */
	private static function build( string $id, array $found ): array {
		$page    = static fn( string ...$roles ): ?array => self::first( $found['pages'], $roles );
		$type    = self::type_for( $found['types'], self::MAIN[ $id ] ?? array() );
		$main    = $page( ...( array( 'services' => array( 'services' ), 'clinic' => array( 'services' ), 'restaurant' => array( 'menu' ), 'projects' => array( 'projects' ) )[ $id ] ?? array() ) );
		$contact = $page( 'contact' );
		$book    = $page( 'booking', 'quote', 'contact' );
		$url     = $type && '' !== $type['archive'] ? $type['archive'] : ( $main['url'] ?? '' );
		$uses    = array_filter( array( $type['label'] ?? '', $main['title'] ?? '', $book['title'] ?? '', 'blog' === $id && $found['posts'] > 0 ? 'Blog' : '' ) );

		$patch = array(
			'drawer'     => array(
				'enabled'      => true,
				'account'      => false,
				'mark_section' => true,
				'whatsapp'     => array( 'enabled' => 'blog' !== $id ),
				'call'         => array( 'enabled' => in_array( $id, array( 'services', 'clinic', 'restaurant', 'projects' ), true ) ),
			),
			'bottom_bar' => array(
				'enabled' => true,
				'items'   => self::bottom( $id, $url, $book, $contact, $found ),
			),
			'app_bar'    => array(
				'enabled' => true,
				'search'  => in_array( $id, array( 'blog', 'projects' ), true ),
				'layout'  => 'stacked',
				'actions' => self::top( $id, $book ),
			),
			'action_bar' => self::action_bar( $id, $type, $main, $book ),
			'sections'   => self::sections( $id, $type, $main, $found ),
			'directory'  => self::directory( $id, $type, $main, $found ),
		);
		if ( 'onepage' === $id ) {
			$patch['drawer']['submenu_mode'] = 'accordion';
		}
		return array(
			'id'     => $id,
			'preset' => array( 'services' => 'corporate', 'clinic' => 'fresh', 'restaurant' => 'pop', 'projects' => 'minimal', 'blog' => 'editorial', 'onepage' => 'minimal' )[ $id ],
			'patch'  => $patch,
			'uses'   => array_values( array_unique( $uses ) ),
		);
	}

	/**
	 * @param array<string, mixed>      $found
	 * @param array<string, mixed>|null $book
	 * @param array<string, mixed>|null $contact
	 * @return list<array<string, mixed>>
	 */
	private static function bottom( string $id, string $url, ?array $book, ?array $contact, array $found ): array {
		$home  = array( 'action' => 'link', 'label' => 'Inicio', 'icon' => 'house', 'url' => '/' );
		$menu  = array( 'action' => 'drawer', 'label' => 'Menú', 'icon' => 'menu' );
		$wa    = array( 'action' => 'whatsapp', 'label' => 'WhatsApp', 'icon' => 'si-whatsapp' );
		$call  = array( 'action' => 'phone', 'label' => 'Llamar', 'icon' => 'phone' );
		$find  = array( 'action' => 'search', 'label' => 'Buscar', 'icon' => 'search' );
		$link  = static fn( string $label, string $icon, string $to, bool $big = false ): ?array => '' !== $to ? array( 'action' => 'link', 'label' => $label, 'icon' => $icon, 'url' => $to, 'prominent' => $big ) : null;
		$book  = (string) ( $book['url'] ?? '' );
		$place = $found['pages']['places']['url'] ?? ( $contact['url'] ?? '' );
		$items = match ( $id ) {
			'clinic'     => array( $home, $link( 'Servicios', 'stethoscope', $url ), $link( 'Agendar', 'calendar', $book, true ), $wa, $menu ),
			'restaurant' => array( $home, $link( 'Carta', 'utensils', $url ), $wa + array( 'prominent' => true ), $link( 'Visítanos', 'map-pin', (string) $place ), $menu ),
			'projects'   => array( $home, $link( 'Proyectos', 'building-2', $url ), $find, $wa, $menu ),
			'blog'       => array( $home, $link( 'Artículos', 'newspaper', $found['blog'] ), $find, array( 'action' => 'share', 'label' => 'Compartir', 'icon' => 'share-2' ), $menu ),
			'onepage'    => array( $home, $wa + array( 'prominent' => true ), $call, $menu ),
			default      => array( $home, $link( 'Servicios', 'briefcase', $url ), $call, $wa, $menu ),
		};
		$out = array();
		foreach ( array_values( array_filter( $items ) ) as $i => $item ) {
			$out[] = array_merge( Defaults::bottom_item(), $item, array( 'id' => 'b_' . $id . $i ) );
		}
		return $out;
	}

	/**
	 * Botón con texto de la barra superior: lleva a la página que ya existe o, si no hay, a WhatsApp.
	 *
	 * @param array<string, mixed>|null $book
	 * @return list<array<string, mixed>>
	 */
	private static function top( string $id, ?array $book ): array {
		if ( 'blog' === $id ) {
			return array();
		}
		$to = (string) ( $book['url'] ?? '' );
		return array(
			array_merge(
				Defaults::app_bar_action(),
				array(
					'id'     => 'ab_main',
					'action' => '' !== $to ? 'link' : 'whatsapp',
					'style'  => 'button',
					'icon'   => '',
					'label'  => self::cta( $id ),
					'url'    => $to,
				)
			),
		);
	}

	private static function cta( string $id ): string {
		return array( 'clinic' => 'Agendar cita', 'restaurant' => 'Reservar', 'projects' => 'Contacto', 'onepage' => 'Contacto' )[ $id ] ?? 'Cotizar';
	}

	/**
	 * @param array<string, mixed>|null $type
	 * @param array<string, mixed>|null $main
	 * @param array<string, mixed>|null $book
	 * @return array<string, mixed>
	 */
	private static function action_bar( string $id, ?array $type, ?array $main, ?array $book ): array {
		if ( 'blog' === $id || 'onepage' === $id || ( ! $type && ! $main ) ) {
			return array( 'enabled' => false, 'items' => array() );
		}
		$button = static fn( string $key, array $b ): array => array_merge( Defaults::action_button(), array( 'id' => 'ac_' . $key ), $b );
		$ask    = 'restaurant' === $id ? 'Hola, quiero pedir {titulo} {url}' : 'Hola, me interesa {titulo} {url}';
		// Un consultorio agenda en su página; los demás piden información por WhatsApp con el nombre de lo que ven.
		$buttons = 'clinic' === $id && $book
			? array(
				$button( 'main', array( 'action' => 'link', 'label' => 'Agendar cita', 'icon' => 'calendar', 'value' => $book['url'] ) ),
				$button( 'wa', array( 'action' => 'whatsapp', 'style' => 'icon', 'message' => $ask ) ),
			)
			: array( $button( 'main', array( 'action' => 'whatsapp', 'label' => array( 'restaurant' => 'Pedir', 'projects' => 'Me interesa', 'clinic' => 'Agendar cita' )[ $id ] ?? 'Cotizar', 'message' => $ask ) ) );
		$buttons[] = $button( 'call', array( 'action' => 'phone', 'style' => 'icon' ) );
		return array(
			'enabled' => true,
			'bar'     => 'scroll',
			'header'  => 'projects' === $id ? 'transparent' : 'solid',
			'title'   => true,
			'share'   => true,
			'items'   => array(
				array_merge(
					Defaults::action_bar(),
					array(
						'id'      => 'ab_' . $id,
						'types'   => $type ? array( $type['slug'] ) : array(),
						'pages'   => $type ? array() : array( (int) $main['id'] ),
						'name'    => true,
						'buttons' => $buttons,
					)
				),
			),
		);
	}

	/**
	 * @param array<string, mixed>|null $type
	 * @param array<string, mixed>|null $main
	 * @param array<string, mixed>      $found
	 * @return array<string, mixed>
	 */
	private static function sections( string $id, ?array $type, ?array $main, array $found ): array {
		$items = array();
		if ( $type ) {
			$items[] = array_merge( Defaults::section(), array( 'id' => 's_' . $type['slug'], 'type' => $type['slug'], 'taxonomy' => $type['taxonomy'] ) );
		} elseif ( $main && $main['children'] > 1 ) {
			$items[] = array_merge( Defaults::section(), array( 'id' => 's_page', 'type' => 'page', 'taxonomy' => '', 'pages' => array( (int) $main['id'] ) ) );
		}
		if ( $found['posts'] > 0 && 'onepage' !== $id ) {
			$items[] = array_merge( Defaults::section(), array( 'id' => 's_post' ) );
		}
		return array(
			'enabled' => (bool) $items,
			'items'   => $items,
			'style'   => 'projects' === $id || 'restaurant' === $id ? 'circles' : 'chips',
			'single'  => 'bottom',
		);
	}

	/**
	 * @param array<string, mixed>|null $type
	 * @param array<string, mixed>|null $main
	 * @param array<string, mixed>      $found
	 * @return array<string, mixed>
	 */
	private static function directory( string $id, ?array $type, ?array $main, array $found ): array {
		$items = array();
		// Si ya tiene su página de servicios (o proyectos, o carta), no se propone otra.
		if ( $type && ! $main ) {
			$items[] = array(
				'id'       => Normalizer::id( $type['slug'] ),
				'title'    => $type['label'],
				'type'     => $type['slug'],
				'taxonomy' => $type['taxonomy'],
				'layout'   => array( 'projects' => 'tiles', 'restaurant' => 'chips' )[ $id ] ?? 'cards',
			);
		} elseif ( 'blog' === $id && $found['posts'] > 0 ) {
			$items[] = array(
				'id'       => 'temas',
				'title'    => 'Temas',
				'type'     => 'post',
				'taxonomy' => 'category',
				'layout'   => 'list',
				'orderby'  => 'date',
			);
		}
		return array(
			'enabled' => (bool) $items,
			'items'   => array_map( static fn( array $d ): array => array_merge( Defaults::directory(), $d ), $items ),
		);
	}

	/**
	 * @param array<string, array<string, mixed>> $pages
	 * @param array<int, string>                  $roles
	 * @return array<string, mixed>|null
	 */
	private static function first( array $pages, array $roles ): ?array {
		foreach ( $roles as $role ) {
			if ( isset( $pages[ $role ] ) ) {
				return $pages[ $role ];
			}
		}
		return null;
	}

	/**
	 * @param list<array<string, mixed>> $types
	 * @param array<int, string>         $roles
	 * @return array<string, mixed>|null
	 */
	private static function type_for( array $types, array $roles ): ?array {
		foreach ( $roles as $role ) {
			foreach ( $types as $type ) {
				if ( $role === $type['role'] ) {
					return $type;
				}
			}
		}
		return null;
	}
}
