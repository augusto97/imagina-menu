<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Compiler\Renderer;
use ImaginaMenu\Integrations\SiteScan;
use ImaginaMenu\Model\Normalizer;
use ImaginaMenu\Model\SiteTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures/content-wp.php';

/** v0.14: inicio por tipo de sitio. */
final class SiteTypesTest extends TestCase {

	private const NOTHING = array( 'pages' => array(), 'types' => array(), 'posts' => 0, 'blog' => '' );

	/** @return array{id: int, title: string, url: string, children: int} */
	private static function page( int $id, string $title, string $url, int $children = 0 ): array {
		return compact( 'id', 'title', 'url', 'children' );
	}

	/** @return array{slug: string, label: string, role: string, taxonomy: string, archive: string} */
	private static function type( string $slug, string $role, string $taxonomy = '', string $archive = '' ): array {
		return array( 'slug' => $slug, 'label' => ucfirst( $slug ), 'role' => $role, 'taxonomy' => $taxonomy, 'archive' => $archive );
	}

	/**
	 * @param array<string, mixed> $found
	 * @return array<string, mixed>
	 */
	private static function kit( string $id, array $found = array() ): array {
		return array_column( SiteTypes::all( $found + self::NOTHING ), null, 'id' )[ $id ]['patch'];
	}

	public function test_every_kit_survives_the_normalizer_even_on_an_empty_site(): void {
		$full = array(
			'pages' => array( 'booking' => self::page( 3, 'Citas', '/citas/' ), 'contact' => self::page( 4, 'Contacto', '/contacto/' ), 'services' => self::page( 5, 'Servicios', '/servicios/', 4 ) ),
			'types' => array( self::type( 'servicio', 'services' ), self::type( 'proyecto', 'projects', 'sector', '/proyectos/' ), self::type( 'plato', 'dishes', 'tipo-plato' ) ),
			'posts' => 8,
			'blog'  => '/blog/',
		);
		foreach ( array( self::NOTHING, $full ) as $found ) {
			$kits = SiteTypes::all( $found );
			$this->assertSame( SiteTypes::IDS, array_column( $kits, 'id' ) );
			foreach ( $kits as $kit ) {
				$clean = Normalizer::profile( $kit['patch'] );
				$this->assertCount( count( $kit['patch']['bottom_bar']['items'] ), $clean['bottom_bar']['items'], $kit['id'] );
				$this->assertCount( count( $kit['patch']['action_bar']['items'] ), $clean['action_bar']['items'], $kit['id'] );
				$this->assertCount( count( $kit['patch']['sections']['items'] ), $clean['sections']['items'], $kit['id'] );
				$this->assertSame( array_column( $kit['patch']['directory']['items'], 'id' ), array_column( $clean['directory']['items'], 'id' ), $kit['id'] );
				$this->assertLessThanOrEqual( 5, count( $clean['bottom_bar']['items'] ) );
				$this->assertSame( 'drawer', end( $clean['bottom_bar']['items'] )['action'], 'El menú siempre a la mano' );
			}
		}
	}

	public function test_buttons_never_point_to_a_page_that_does_not_exist(): void {
		$bar = self::kit( 'clinic' )['bottom_bar']['items'];
		$this->assertSame( array( 'Inicio', 'WhatsApp', 'Menú' ), array_column( $bar, 'label' ), 'Sin páginas: ni «Servicios» ni «Agendar»' );
		$this->assertSame( 'whatsapp', self::kit( 'clinic' )['app_bar']['actions'][0]['action'], 'Sin página de citas, por WhatsApp' );
		$with = self::kit( 'clinic', array( 'pages' => array( 'booking' => self::page( 3, 'Citas', '/citas/' ) ) ) );
		$this->assertSame( '/citas/', $with['app_bar']['actions'][0]['url'] );
		$this->assertContains( '/citas/', array_column( $with['bottom_bar']['items'], 'url' ) );
	}

	public function test_content_types_win_and_an_existing_page_is_not_duplicated(): void {
		$types = array( self::type( 'servicio', 'services' ) );
		$kit   = self::kit( 'services', array( 'types' => $types ) );
		$this->assertSame( array( 'servicio' ), $kit['action_bar']['items'][0]['types'] );
		$this->assertSame( 'servicio', $kit['directory']['items'][0]['type'] );

		$kit = self::kit( 'services', array( 'types' => $types, 'pages' => array( 'services' => self::page( 5, 'Servicios', '/servicios/' ) ) ) );
		$this->assertFalse( $kit['directory']['enabled'], 'Ya tiene su página de servicios' );
		$this->assertContains( '/servicios/', array_column( $kit['bottom_bar']['items'], 'url' ) );
	}

	public function test_services_made_with_pages_use_the_parent_page(): void {
		$kit = self::kit( 'services', array( 'pages' => array( 'services' => self::page( 5, 'Servicios', '/servicios/', 4 ) ) ) );
		$this->assertSame( array( 5 ), $kit['action_bar']['items'][0]['pages'] );
		$this->assertSame( array(), $kit['action_bar']['items'][0]['types'] );
		$this->assertSame( array( 5 ), $kit['sections']['items'][0]['pages'] );
	}

	public function test_blog_and_one_page_do_not_sell(): void {
		$blog = self::kit( 'blog', array( 'posts' => 5, 'blog' => '/blog/' ) );
		$this->assertFalse( $blog['action_bar']['enabled'] );
		$this->assertSame( array(), $blog['app_bar']['actions'] );
		$this->assertSame( 'temas', $blog['directory']['items'][0]['id'] );
		$this->assertContains( 'share', array_column( $blog['bottom_bar']['items'], 'action' ) );
		$one = self::kit( 'onepage', array( 'posts' => 5 ) );
		$this->assertFalse( $one['sections']['enabled'] );
		$this->assertTrue( $one['drawer']['mark_section'] );
	}

	/** @return array<string, array{string, string, string}> */
	public static function names(): array {
		return array(
			'servicios'       => array( 'nuestros-servicios', 'page', 'services' ),
			'tratamientos'    => array( 'tratamiento Tratamientos', 'type', 'services' ),
			'propiedades'     => array( 'property Propiedades', 'type', 'projects' ),
			'citas'           => array( 'agenda-tu-cita', 'page', 'booking' ),
			'cotización'      => array( 'Cotización', 'page', 'quote' ),
			'platos'          => array( 'plato Platos', 'type', 'dishes' ),
			'sedes'           => array( 'sedes', 'page', 'places' ),
			'nosotros'        => array( 'quienes-somos', 'page', 'about' ),
			'no es la carta'  => array( 'cartagena', 'page', '' ),
			'no es una cita'  => array( 'solicitar-empleo', 'page', '' ),
			'nada'            => array( 'testimonios', 'page', '' ),
		);
	}

	#[DataProvider( 'names' )]
	public function test_roles_by_name( string $text, string $kind, string $role ): void {
		$this->assertSame( $role, SiteScan::role( $text, $kind ) );
	}

	public function test_call_buttons_use_the_panel_number(): void {
		$site = array( 'name' => 'X', 'logo' => '', 'home_url' => 'https://tienda.test/', 'account_url' => '', 'cart_url' => '', 'wishlist_url' => '', 'search_post_type' => '', 'breakpoint' => 1024, 'now' => 1780000000 );
		$raw  = array(
			'bottom_bar' => array( 'enabled' => true, 'items' => array( array( 'id' => 'b1', 'action' => 'phone', 'label' => 'Llamar', 'icon' => 'phone' ), array( 'id' => 'b2', 'action' => 'drawer', 'label' => 'Menú', 'icon' => 'menu' ) ) ),
			'app_bar'    => array( 'enabled' => true, 'actions' => array( array( 'id' => 'a1', 'action' => 'phone', 'label' => 'Llamar', 'icon' => 'phone' ) ) ),
		);
		$html = static fn( array $extra ): string => implode( '', array_filter( ( new Renderer( Normalizer::profile( array_replace_recursive( $raw, $extra ) ), $site ) )->render( array() ), 'is_string' ) );
		$this->assertStringNotContainsString( 'tel:', $html( array() ), 'Sin número, sin botón' );
		$this->assertSame( 2, substr_count( $html( array( 'drawer' => array( 'call' => array( 'number' => '+576061234567' ) ) ) ), 'href="tel:+576061234567"' ) );
	}
}
