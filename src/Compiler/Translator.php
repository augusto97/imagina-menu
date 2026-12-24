<?php
declare(strict_types=1);

namespace ImaginaMenu\Compiler;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Integrations\Languages;
use ImaginaMenu\Model\Normalizer;

/**
 * Traduce los textos escritos por el usuario (etiquetas, descripciones, insignias y textos del perfil)
 * con WPML o Polylang, y recoge esas cadenas para registrarlas en su pantalla de traducción.
 *
 * Los ítems generados por fuentes dinámicas no pasan por aquí: llegan ya traducidos desde WordPress.
 */
final class Translator {

	/** @var array<string, string> Cadenas encontradas (nombre => texto original). */
	private array $strings = array();

	public function __construct( private string $lang ) {}

	/** @return array<string, string> */
	public function strings(): array {
		return $this->strings;
	}

	/**
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	public function items( array $items, int $menu_id ): array {
		foreach ( $items as &$item ) {
			if ( in_array( $item['type'], array( 'link', 'heading' ), true ) ) {
				$base                  = 'menu' . $menu_id . '_' . $item['id'];
				$item['label']         = $this->t( $base . '_label', (string) $item['label'] );
				$item['description']   = $this->t( $base . '_desc', (string) $item['description'] );
				$item['badge']['text'] = $this->t( $base . '_badge', (string) $item['badge']['text'] );
			}
			$item['children'] = $this->items( $item['children'] ?? array(), $menu_id );
		}
		unset( $item );
		return $items;
	}

	/**
	 * @param array<string, mixed> $p
	 * @return array<string, mixed>
	 */
	public function profile( array $p ): array {
		$b                                = 'profile' . (int) $p['id'] . '_';
		$p['trigger']['label']            = $this->t( $b . 'trigger', (string) $p['trigger']['label'] );
		$p['drawer']['title']             = $this->t( $b . 'title', (string) $p['drawer']['title'] );
		$p['desktop']['bar']['label']     = $this->t( $b . 'hbar', (string) $p['desktop']['bar']['label'] );
		$p['drawer']['back_label']        = $this->t( $b . 'back', (string) $p['drawer']['back_label'] );
		$p['drawer']['view_all_label']    = $this->t( $b . 'view_all', (string) $p['drawer']['view_all_label'] );
		$p['drawer']['whatsapp']['label'] = $this->t( $b . 'wa_label', (string) $p['drawer']['whatsapp']['label'] );
		$p['drawer']['whatsapp']['message'] = $this->t( $b . 'wa_message', (string) $p['drawer']['whatsapp']['message'] );
		$p['drawer']['cta']['label']      = $this->t( $b . 'cta', (string) $p['drawer']['cta']['label'] );
		$p['drawer']['call']['label']     = $this->t( $b . 'call', (string) $p['drawer']['call']['label'] );
		if ( $p['drawer']['block']['enabled'] ) {
			// Es HTML: la traducción (que puede escribir otra persona) se limpia igual que el original.
			$p['drawer']['block']['content'] = Normalizer::rich( $this->t( $b . 'block', (string) $p['drawer']['block']['content'] ) );
		}
		foreach ( $p['drawer']['footer_links'] as $i => $link ) {
			$p['drawer']['footer_links'][ $i ]['label'] = Languages::local_label_of_url( $this->t( $b . 'link' . $i, (string) $link['label'] ), (string) $link['url'], $this->lang );
		}
		foreach ( $p['app_bar']['actions'] as $i => $action ) {
			$p['app_bar']['actions'][ $i ]['label'] = $this->t( $b . 'ab_' . $action['id'], (string) $action['label'] );
		}
		foreach ( $p['bottom_bar']['items'] as $i => $item ) {
			if ( preg_match( '/^p_(\d+)$/', (string) $item['target'], $m ) ) {
				$p['bottom_bar']['items'][ $i ]['target'] = 'p_' . Languages::object_id( (int) $m[1], 'post', (string) get_post_type( (int) $m[1] ), $this->lang );
			}
			if ( preg_match( '/^t_(\d+)$/', (string) $item['target'], $m ) ) {
				// Categoría de una fuente dinámica: su traducción es otro término.
				$term = get_term( (int) $m[1] );
				$id   = $term instanceof \WP_Term ? Languages::object_id( $term->term_id, 'term', $term->taxonomy, $this->lang ) : 0;
				$p['bottom_bar']['items'][ $i ]['target'] = $id > 0 ? 't_' . $id : $item['target'];
			}
			$p['bottom_bar']['items'][ $i ]['label'] = Languages::local_label_of_url( $this->t( $b . 'bar_' . $item['id'], (string) $item['label'] ), (string) $item['url'], $this->lang );
		}
		$p['search']['placeholder'] = $this->t( $b . 'search', (string) $p['search']['placeholder'] );
		$p['product']['add_label']  = $this->t( $b . 'p_add', (string) $p['product']['add_label'] );
		$p['product']['buy_label']  = $this->t( $b . 'p_buy', (string) $p['product']['buy_label'] );
		$p['product']['message']    = $this->t( $b . 'p_msg', (string) $p['product']['message'] );
		foreach ( $p['action_bar']['items'] as $i => $bar ) {
			foreach ( $bar['buttons'] as $n => $button ) {
				$key = $b . 'act_' . $bar['id'] . '_' . $button['id'];
				$p['action_bar']['items'][ $i ]['buttons'][ $n ]['label']   = $this->t( $key, (string) $button['label'] );
				$p['action_bar']['items'][ $i ]['buttons'][ $n ]['message'] = $this->t( $key . '_msg', (string) $button['message'] );
			}
		}
		foreach ( $p['directory']['items'] as $i => $dir ) {
			$p['directory']['items'][ $i ]['title'] = $this->t( $b . 'dir_' . $dir['id'], (string) $dir['title'] );
		}
		if ( $p['drawer']['places']['enabled'] ) {
			$p['drawer']['places']['title'] = $this->t( $b . 'places', (string) $p['drawer']['places']['title'] );
			foreach ( $p['drawer']['places']['items'] as $i => $place ) {
				$p['drawer']['places']['items'][ $i ]['name'] = $this->t( $b . 'place_' . $place['id'], (string) $place['name'] );
			}
		}
		foreach ( $p['announce']['items'] as $i => $m ) {
			$p['announce']['items'][ $i ]['text'] = $this->t( $b . 'ann_' . $m['id'], (string) $m['text'] );
		}
		foreach ( $p['catalog']['banners'] as $i => $banner ) {
			$p['catalog']['banners'][ $i ]['term'] = Languages::object_id( (int) $banner['term'], 'term', 'product_cat', $this->lang );
		}
		foreach ( $p['search']['popular'] as $i => $term ) {
			$p['search']['popular'][ $i ] = $this->t( $b . 'popular' . $i, (string) $term );
		}
		return $p;
	}

	/**
	 * Textos propios del menú («Hola, inicia sesión», «Cerrar menú»…) en el idioma que se compila.
	 *
	 * @param array<string, string> $defaults texto fuente => texto con la traducción de WordPress
	 * @return array<string, string>
	 */
	public function ui( array $defaults ): array {
		$out = array();
		foreach ( $defaults as $source => $text ) {
			$out[ $source ] = $this->t( 'ui: ' . $source, $text );
		}
		return $out;
	}

	private function t( string $name, string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		$this->strings[ $name ] = $value;
		return Languages::translate( $name, $value, $this->lang );
	}
}
