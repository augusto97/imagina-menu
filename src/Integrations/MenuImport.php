<?php
declare(strict_types=1);

namespace ImaginaMenu\Integrations;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Compiler\Icons;

/**
 * Copia un menú de WordPress como ítems editables. Los plugins de menú usan los mismos menús de
 * WordPress y guardan sus iconos en cada ítem: se traen también, aunque el plugin ya esté desactivado.
 *
 * Reconoce WP Mobile Menu, Max Mega Menu, Responsive Menu, ShiftNav, Menu Icons y Menu Image. Los
 * iconos de Dashicons y Font Awesome se cambian por su equivalente de Lucide; los que no lo tienen
 * quedan sin icono.
 */
final class MenuImport {

	/** Dashicons y Font Awesome (sin prefijo) → Lucide. Lo que ya se llama igual no se anota. */
	private const MAP = array(
		'address-book'     => 'contact',
		'address-card'     => 'contact',
		'admin-comments'   => 'message-circle',
		'admin-customizer' => 'paintbrush',
		'admin-generic'    => 'settings',
		'admin-home'       => 'house',
		'admin-links'      => 'link',
		'admin-media'      => 'image',
		'admin-page'       => 'file-text',
		'admin-post'       => 'pin',
		'admin-settings'   => 'sliders-horizontal',
		'admin-site'       => 'globe',
		'admin-tools'      => 'wrench',
		'admin-users'      => 'user',
		'align-justify-1'  => 'menu',
		'album'            => 'disc-3',
		'awards'           => 'award',
		'baby-carriage'    => 'baby',
		'bank'             => 'landmark',
		'bars'             => 'menu',
		'basket'           => 'shopping-basket',
		'blender'          => 'cooking-pot',
		'bolt'             => 'zap',
		'book-alt'         => 'book',
		'building'         => 'building-2',
		'bullhorn'         => 'megaphone',
		'burger'           => 'hamburger',
		'businessman'      => 'user',
		'businesswoman'    => 'user',
		'calendar-alt'     => 'calendar-days',
		'cart'             => 'shopping-cart',
		'cart-arrow-down'  => 'shopping-cart',
		'cart-plus'        => 'shopping-cart',
		'cart-shopping'    => 'shopping-cart',
		'category'         => 'folder',
		'certificate'      => 'badge-check',
		'chart-bar'        => 'chart-column',
		'chart-line'       => 'chart-line',
		'clipboard-list'   => 'clipboard-list',
		'clock-four'       => 'clock',
		'cog'              => 'settings',
		'cogs'             => 'settings',
		'comment'          => 'message-circle',
		'comments'         => 'messages-square',
		'commenting'       => 'message-circle-more',
		'couch'            => 'sofa',
		'cutlery'          => 'utensils',
		'dashboard'        => 'gauge',
		'desktop'          => 'monitor',
		'dollar'           => 'dollar-sign',
		'dollar-sign'      => 'dollar-sign',
		'email'            => 'mail',
		'envelope'         => 'mail',
		'envelope-open'    => 'mail-open',
		'exclamation-circle' => 'circle-alert',
		'female'           => 'user',
		'fire'             => 'flame',
		'fire-flame'       => 'flame',
		'format-aside'     => 'file-text',
		'format-audio'     => 'music',
		'format-chat'      => 'messages-square',
		'format-gallery'   => 'images',
		'format-image'     => 'image',
		'format-status'    => 'message-circle',
		'format-video'     => 'video',
		'futbol'           => 'volleyball',
		'games'            => 'gamepad-2',
		'gamepad'          => 'gamepad-2',
		'gear'             => 'settings',
		'gears'            => 'settings',
		'gem'              => 'gem',
		'grid-view'        => 'layout-grid',
		'groups'           => 'users',
		'guitar'           => 'guitar',
		'handbag'          => 'handbag',
		'hat-cowboy'       => 'hat-glasses',
		'headphones-simple' => 'headphones',
		'headset'          => 'headset',
		'heartbeat'        => 'heart-pulse',
		'home'             => 'house',
		'hospital-o'       => 'hospital',
		'id-badge'         => 'id-card',
		'id'               => 'id-card',
		'image-filter'     => 'images',
		'images-alt'       => 'images',
		'images-alt2'      => 'images',
		'info'             => 'info',
		'info-circle'      => 'info',
		'info-outline'     => 'info',
		'item-dinner'      => 'utensils',
		'laptop-code'      => 'laptop',
		'lightbulb'        => 'lightbulb',
		'list-ul'          => 'list',
		'list-view'        => 'list',
		'location'         => 'map-pin',
		'location-dot'     => 'map-pin',
		'magic'            => 'wand-sparkles',
		'magnifying-glass' => 'search',
		'male'             => 'user',
		'map-marker'       => 'map-pin',
		'medal'            => 'medal',
		'microphone'       => 'mic',
		'mobile'           => 'smartphone',
		'mobile-screen'    => 'smartphone',
		'money'            => 'banknote',
		'money-bill'       => 'banknote',
		'money-check'      => 'banknote',
		'mug-hot'          => 'coffee',
		'mug-saucer'       => 'coffee',
		'pencil'           => 'pencil',
		'percentage'       => 'percent',
		'pets'             => 'paw-print',
		'paw'              => 'paw-print',
		'phone-square'     => 'phone',
		'phone-volume'     => 'phone-call',
		'photo'            => 'image',
		'pizza-slice'      => 'pizza',
		'portfolio'        => 'briefcase',
		'products'         => 'shopping-bag',
		'question-circle'  => 'circle-question-mark',
		'circle-question'  => 'circle-question-mark',
		'editor-help'      => 'circle-question-mark',
		'rss-squared'      => 'rss',
		'shipping-fast'    => 'truck',
		'shoe-prints'      => 'footprints',
		'shop'             => 'store',
		'shopping-bag'     => 'shopping-bag',
		'sign-in'          => 'log-in',
		'sign-in-alt'      => 'log-in',
		'sign-out'         => 'log-out',
		'sign-out-alt'     => 'log-out',
		'smartphone'       => 'smartphone',
		'soccer-ball'      => 'volleyball',
		'spa'              => 'flower-2',
		'spoon'            => 'utensils',
		'star-empty'       => 'star',
		'star-filled'      => 'star',
		'star-half'        => 'star-half',
		'suitcase'         => 'briefcase',
		'support'          => 'life-buoy',
		'sos'              => 'life-buoy',
		'table-cells'      => 'layout-grid',
		'tagcloud'         => 'tags',
		'television'       => 'tv',
		'testimonial'      => 'quote',
		'th'               => 'layout-grid',
		'th-large'         => 'layout-grid',
		'th-list'          => 'list',
		'tickets'          => 'ticket',
		'tickets-alt'      => 'ticket',
		'tint'             => 'droplet',
		'tools'            => 'wrench',
		'tooth'            => 'smile',
		'translation'      => 'languages',
		'trash'            => 'trash-2',
		'truck-fast'       => 'truck',
		'tshirt'           => 'shirt',
		'universal-access' => 'accessibility',
		'user-circle'      => 'circle-user',
		'utensil-spoon'    => 'utensils',
		'video-camera'     => 'video',
		'warning'          => 'triangle-alert',
		'welcome-learn-more' => 'graduation-cap',
		'welcome-write-blog' => 'square-pen',
		'wine-glass'       => 'wine',
		'archive'          => 'archive',
		'facebook-f'       => 'si-facebook',
		'facebook-alt'     => 'si-facebook',
		'square-facebook'  => 'si-facebook',
		'square-instagram' => 'si-instagram',
		'square-whatsapp'  => 'si-whatsapp',
		'twitter'          => 'si-x',
		'x-twitter'        => 'si-x',
		'youtube-play'     => 'si-youtube',
	);

	private static ?Icons $icons = null;

	/**
	 * Menús de WordPress que usa cada plugin de menú instalado: el selector los señala.
	 *
	 * @return array<int, string> id del menú => nombre del plugin
	 */
	public static function used(): array {
		$out = array();
		$add = static function ( $menu, string $plugin ) use ( &$out ): void {
			$object = is_scalar( $menu ) && '' !== (string) $menu ? wp_get_nav_menu_object( $menu ) : false;
			if ( $object ) {
				$out[ (int) $object->term_id ] = $plugin;
			}
		};
		$locations = (array) get_nav_menu_locations();
		foreach ( (array) get_option( 'megamenu_settings', array() ) as $location => $conf ) {
			if ( is_array( $conf ) && ! empty( $conf['enabled'] ) ) {
				$add( $locations[ $location ] ?? '', 'Max Mega Menu' );
			}
		}
		foreach ( self::responsive_menus() as $conf ) {
			$add( $conf['menu_to_use'] ?? '', 'Responsive Menu' );
			$add( 'on' === ( $conf['different_menu_for_mobile'] ?? '' ) ? ( $conf['menu_to_use_in_mobile'] ?? '' ) : '', 'Responsive Menu' );
		}
		$mobile = self::unpack( get_option( 'mobmenu_options' ) );
		$add( $mobile['right_menu'] ?? '', 'WP Mobile Menu' );
		$add( $mobile['left_menu'] ?? '', 'WP Mobile Menu' );
		return $out;
	}

	/**
	 * Copia un menú de WordPress como ítems editables, con los iconos e imágenes de su plugin de menú.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function items( int $menu_id ): array {
		$items = wp_get_nav_menu_items( $menu_id );
		if ( ! is_array( $items ) ) {
			return array();
		}
		$extra     = self::responsive_icons();
		$by_parent = array();
		foreach ( $items as $item ) {
			$by_parent[ (int) $item->menu_item_parent ][] = $item;
		}
		return self::level( $by_parent, 0, $extra );
	}

	/**
	 * @param array<int, list<object>> $by_parent
	 * @param array<int, string>       $extra
	 * @return list<array<string, mixed>>
	 */
	private static function level( array $by_parent, int $parent, array $extra, int $depth = 0 ): array {
		$out = array();
		foreach ( $depth < 10 ? ( $by_parent[ $parent ] ?? array() ) : array() as $item ) {
			$id     = (int) $item->ID;
			$object = array(
				'kind' => '',
				'id'   => 0,
				'type' => '',
			);
			if ( 'post_type' === $item->type || 'taxonomy' === $item->type ) {
				$object = array(
					'kind' => 'taxonomy' === $item->type ? 'term' : 'post',
					'id'   => (int) $item->object_id,
					'type' => (string) $item->object,
				);
			}
			$mega = get_post_meta( $id, '_megamenu', true );
			if ( is_array( $mega ) && 'true' === ( $mega['hide_on_mobile'] ?? '' ) ) {
				continue; // Su dueño ya lo había quitado del celular.
			}
			$out[] = array(
				'id'          => 'w' . $id,
				'label'       => html_entity_decode( wp_strip_all_tags( (string) $item->title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'description' => wp_strip_all_tags( (string) $item->description ),
				'url'         => (string) $item->url,
				'object'      => $object,
				'icon'        => self::item_icon( $id, $extra ),
				'image'       => self::item_image( $id ),
				'target'      => '_blank' === $item->target ? '_blank' : '_self',
				'children'    => self::level( $by_parent, $id, $extra, $depth + 1 ),
			);
		}
		return $out;
	}

	/** @param array<int, string> $extra Iconos de Responsive Menu, que los guarda aparte. */
	private static function item_icon( int $id, array $extra ): string {
		$found = array( $extra[ $id ] ?? '', get_post_meta( $id, '_mobmenu_icon', true ), get_post_meta( $id, '_menu_image_icon', true ) );
		foreach ( array( '_megamenu', 'menu-icons', '_shiftnav_settings' ) as $key ) {
			$meta    = get_post_meta( $id, $key, true );
			$found[] = is_array( $meta ) ? ( $meta['icon'] ?? '' ) : '';
		}
		foreach ( $found as $name ) {
			$icon = is_string( $name ) ? self::icon( $name ) : '';
			if ( '' !== $icon ) {
				return $icon;
			}
		}
		return '';
	}

	/** @return array{id: int, url: string} */
	private static function item_image( int $id ): array {
		$meta  = get_post_meta( $id, 'menu-icons', true );
		$image = is_array( $meta ) && 'image' === ( $meta['type'] ?? '' ) ? (int) ( $meta['icon'] ?? 0 ) : (int) get_post_meta( $id, '_thumbnail_id', true ); // Menu Image.
		$url   = $image > 0 ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : '';
		return array(
			'id'  => '' !== $url ? $image : 0,
			'url' => $url,
		);
	}

	/** «fas fa-shopping-cart», «dashicons-cart» o «basket-1» → nombre de la librería del plugin («» si no hay). */
	public static function icon( string $class ): string {
		$class = strtolower( trim( $class ) );
		// La clase que nombra el dibujo: la última que empieza por fa-, dashicons- o mob-icon-.
		if ( preg_match_all( '/(?:^|\s)(?:fa|dashicons|mob-icon|genericon|foundation-icons|elusive)-([a-z0-9][a-z0-9-]*)/', $class, $m ) ) {
			$sizes = array( 'solid', 'regular', 'brands', 'light', 'fw', 'lg', 'xs', 'sm', '2x', '3x' );
			$names = array_values( array_diff( $m[1], $sizes ) );
			$class = (string) end( $names );
		}
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,40}$/', $class ) || ctype_digit( $class ) ) {
			return '';
		}
		if ( null === self::$icons ) {
			self::$icons = new Icons();
		}
		// «star-1», «clock-o», «cart-alt» son dibujos de «star», «clock» y «cart».
		$bare = (string) preg_replace( '/(-(\d+|o|alt\d?|outline|squared|circled|simple))+$/', '', $class );
		foreach ( array_unique( array( $class, $bare ) ) as $name ) {
			foreach ( array( self::MAP[ $name ] ?? '', $name, 'si-' . $name ) as $try ) {
				if ( '' !== $try && self::$icons->exists( $try ) ) {
					return $try;
				}
			}
		}
		return '';
	}

	/** @return array<int, string> Ítem del menú => clase del icono, de todos los menús de Responsive Menu. */
	private static function responsive_icons(): array {
		$out = array();
		foreach ( self::responsive_menus() as $conf ) {
			$icons = is_array( $conf['menu_font_icons'] ?? null ) ? $conf['menu_font_icons'] : array();
			foreach ( (array) ( $icons['id'] ?? array() ) as $i => $id ) {
				// Guarda el <span class="fas fa-home …"></span> completo.
				$html = $icons['icon'][ $i ] ?? '';
				if ( (int) $id > 0 && is_string( $html ) ) {
					$out[ (int) $id ] = preg_match( '/class=["\']([^"\']+)["\']/', $html, $m ) ? $m[1] : $html;
				}
			}
		}
		return $out;
	}

	/** @return list<array<string, mixed>> */
	private static function responsive_menus(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'        => 'rmp_menu',
				'post_status'      => 'any',
				'numberposts'      => 10,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		foreach ( $posts as $id ) {
			$conf = self::unpack( get_post_meta( (int) $id, 'rmp_menu_meta', true ) );
			if ( $conf ) {
				$out[] = $conf;
			}
		}
		return $out;
	}

	/**
	 * Algunos plugins guardan sus opciones serializadas dos veces.
	 *
	 * @param mixed $value
	 * @return array<string, mixed>
	 */
	private static function unpack( $value ): array {
		if ( is_string( $value ) && is_serialized( $value ) ) {
			$value = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- opciones de otro plugin, sin crear objetos.
		}
		return is_array( $value ) ? $value : array();
	}
}
