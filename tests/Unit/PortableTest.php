<?php
declare(strict_types=1);

namespace ImaginaMenu\Tests\Unit;

use ImaginaMenu\Core\Portable;
use ImaginaMenu\Integrations\Languages;
use PHPUnit\Framework\TestCase;

/** Llevar la configuración a otro sitio (v0.10): lo que no se puede reencontrar nunca apunta a otra cosa. */
final class PortableTest extends TestCase {

	/** @return array<string, mixed> */
	private static function data( string $site ): array {
		return array(
			'plugin'   => 'imagina-menu',
			'site'     => $site,
			'menus'    => array(
				array(
					'id'    => 5,
					'title' => 'M',
					'items' => array(
						array( 'type' => 'link', 'label' => 'Zapatos', 'url' => $site . '/zapatos/', 'object' => array( 'kind' => 'term', 'id' => 52, 'type' => 'product_cat' ) ),
						array( 'type' => 'link', 'label' => 'Promo', 'url' => $site . '/promo/?x=1', 'image' => array( 'id' => 9, 'url' => $site . '/a.jpg' ) ),
						array( 'type' => 'link', 'label' => 'Ajena', 'url' => $site . 'x/promo/' ),
					),
				),
			),
			'profiles' => array(
				array( 'id' => 7, 'title' => 'P', 'rules' => array( 'match' => 'all', 'conditions' => array( array( 'type' => 'page', 'ids' => array( 3 ) ) ) ) ),
			),
		);
	}

	public function test_other_site_never_keeps_foreign_ids(): void {
		$p     = new Portable( self::data( 'https://otra.test' ) );
		$items = $p->data()['menus'][0]['items'];
		$this->assertSame( 0, $items[0]['object']['id'] );
		$this->assertSame( '', $items[0]['url'] );
		$this->assertSame( 'https://tienda.test/promo/?x=1', $items[1]['url'] );
		$this->assertSame( 0, $items[1]['image']['id'] );
		$this->assertSame( 'https://otra.test/a.jpg', $items[1]['image']['url'], 'La imagen sigue donde está el archivo' );
		$this->assertSame( 'https://otra.testx/promo/', $items[2]['url'] );
		$this->assertSame( array( 'Zapatos', 'reglas de «P»' ), $p->missing() );
		$this->assertSame( 1, $p->images() );
		$this->assertTrue( $p->data()['profiles'][0]['_lost_rules'] );
	}

	public function test_backup_of_the_same_site_and_old_exports_stay_as_they_are(): void {
		foreach ( array( 'https://tienda.test', 'http://tienda.test/', '' ) as $site ) {
			$data = self::data( $site );
			$p    = new Portable( $data );
			$this->assertSame( $data, $p->data() );
			$this->assertSame( array(), $p->missing() );
		}
	}

	public function test_garbage_does_not_break_the_import(): void {
		$p = new Portable( array( 'site' => 'https://otra.test', 'refs' => 'x', 'menus' => array( 1, null ), 'profiles' => 'no', 'settings' => 3 ) );
		$this->assertSame( array(), $p->data()['menus'] );
		$this->assertSame( array(), $p->data()['profiles'] );
	}

	public function test_without_a_language_plugin_links_and_labels_do_not_change(): void {
		$this->assertSame( '', Languages::local_url( '/contacto/', '' ) );
		$this->assertSame( 'Contacto', Languages::local_label( 'Contacto', 'post', 'page', 3, '' ) );
		$this->assertSame( 'Contacto', Languages::local_label_of_url( 'Contacto', '/contacto/', '' ) );
	}
}
