<?php
declare(strict_types=1);

namespace ImaginaMenu\Compiler;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Model\Hours;
use ImaginaMenu\Sources\SourceResolver;

/**
 * Piezas para el contenido que no es tienda: barra de acción de servicios y proyectos, secciones a un
 * toque, páginas de directorio y sedes. Lo que depende de la página se rellena en cada visita
 * (Frontend\ActionBar, Frontend\Sections, Frontend\Catalog).
 */
final class ContentParts {

	/** Nombre de lo que se ve (barra de acción). */
	public const TITLE_ON  = '<!--imm:an-->';
	public const TITLE_OFF = '<!--/imm:an-->';

	/** Botón cuyo destino sale de un campo personalizado: `<!--imm:af0-->…%%IMM_AF0%%…<!--/imm:af0-->`. */
	public const FIELD     = '<!--imm:af';
	public const FIELD_END = '<!--/imm:af';
	public const FIELD_URL = '%%IMM_AF';

	/** Icono de cada acción si no se eligió otro. */
	private const ICONS = array(
		'link'     => 'arrow-up-right',
		'whatsapp' => 'si-whatsapp',
		'phone'    => 'phone',
		'email'    => 'mail',
		'map'      => 'map-pin',
		'share'    => 'share-2',
	);

	private const NAMES = array(
		'link'     => 'Más información',
		'whatsapp' => 'WhatsApp',
		'phone'    => 'Llamar',
		'email'    => 'Escribir',
		'map'      => 'Cómo llegar',
		'share'    => 'Compartir',
	);

	/** @var array<string, string> id => texto, para la analítica. */
	public array $labels = array();

	/**
	 * @param array<string, mixed>     $profile
	 * @param array<string, mixed>     $site
	 * @param \Closure(string): string $s Textos propios en el idioma que se compila.
	 */
	public function __construct( private array $profile, private array $site, private Icons $icons, private \Closure $s ) {}

	private function s( string $source ): string {
		return ( $this->s )( $source );
	}

	/** @return array<string, string> */
	public function render(): array {
		$parts = array();
		$ab    = $this->profile['action_bar'];
		if ( $ab['enabled'] ) {
			foreach ( $ab['items'] as $i => $bar ) {
				$parts[ 'act_' . $i ] = $this->action_bar( $bar );
			}
			$parts['acthead'] = $ab['items'] && self::action_head_on( $this->profile ) ? $this->action_head() : '';
		}
		if ( $this->profile['sections']['enabled'] && $this->profile['sections']['items'] ) {
			$parts['sections'] = $this->sections();
		}
		if ( $this->profile['directory']['enabled'] ) {
			foreach ( $this->profile['directory']['items'] as $dir ) {
				$parts[ 'dir_' . $dir['id'] ] = $this->directory( $dir );
			}
		}
		return $parts;
	}

	// ── Barra de acción ─────────────────────────────────────────────────────────────────────────

	/**
	 * La cabecera con volver y compartir reemplaza a la barra superior: solo con ella activa (si no,
	 * taparía la cabecera del tema).
	 *
	 * @param array<string, mixed> $profile
	 */
	public static function action_head_on( array $profile ): bool {
		return ! empty( $profile['action_bar']['enabled'] ) && 'normal' !== $profile['action_bar']['header'] && ! empty( $profile['app_bar']['enabled'] );
	}

	/** @param array<string, mixed> $bar */
	private function action_bar( array $bar ): string {
		$ab      = $this->profile['action_bar'];
		$icons   = '';
		$buttons = '';
		$full    = $bar['name'] && 2 === count( array_filter( $bar['buttons'], static fn( $b ) => 'icon' !== $b['style'] ) );
		foreach ( $bar['buttons'] as $n => $b ) {
			$html = $this->action_button( $bar, $b, (int) $n, $full );
			if ( 'icon' === $b['style'] ) {
				$icons .= $html;
			} else {
				$buttons .= $html;
			}
		}
		if ( '' === $icons . $buttons ) {
			return '';
		}
		$name = $bar['name'] ? '<div class="imm-buy-price imm-act-n">' . self::TITLE_ON . self::TITLE_OFF . '</div>' : '';
		return '<div class="imm-buy imm-buy--' . esc_attr( $ab['shape'] ) . ' imm-buy--' . esc_attr( $ab['bar'] ) . ( $full ? ' imm-buy--full' : '' ) . '" data-imm-product data-mode="' . esc_attr( $ab['bar'] ) . '" role="region" aria-label="' . esc_attr( $this->s( 'Acciones' ) ) . '"><div class="imm-buy-row">'
			. $icons . $name . ( '' !== $buttons ? '<div class="imm-buy-btns">' . $buttons . '</div>' : '' ) . '</div></div>';
	}

	/**
	 * @param array<string, mixed> $bar
	 * @param array<string, mixed> $b
	 * @param bool                 $full Con el nombre y dos botones no cabe el icono dentro de cada uno.
	 */
	private function action_button( array $bar, array $b, int $n, bool $full ): string {
		$action = (string) $b['action'];
		$label  = '' !== $b['label'] ? (string) $b['label'] : $this->s( self::NAMES[ $action ] );
		$small  = 'icon' === $b['style'];
		$icon   = '' !== $b['icon'] ? (string) $b['icon'] : ( $small || 'link' !== $action ? self::ICONS[ $action ] : '' );
		$svg    = '' !== $icon && ( $small || ! $full ) ? $this->icons->use( $icon ) : '';
		$class  = $small ? 'imm-buy-ic' : 'imm-buy-b ' . ( 'whatsapp' === $action && 'alt' === $b['style'] ? 'imm-buy-wa' : ( 'alt' === $b['style'] ? 'imm-buy-2' : 'imm-buy-1' ) );
		$inner  = $small ? '<span class="imm-sr">' . esc_html( $label ) . '</span>' . $svg : $svg . '<span>' . esc_html( $label ) . '</span>';
		$id     = $bar['id'] . '_' . $b['id'];
		$track  = '';
		if ( ! empty( $this->site['track'] ) ) {
			$this->labels[ $id ] = $label;
			$track               = ' data-imm-id="' . esc_attr( $id ) . '"';
		}
		if ( 'share' === $action ) {
			// Sin JS no hay menú de compartir: sale oculto y product.js lo muestra donde se puede.
			return '<button type="button" class="' . $class . '" data-imm-share hidden' . $track . '>' . $inner . '</button>';
		}
		$value = self::fallback( $b, $this->profile );
		$blank = in_array( $action, array( 'whatsapp', 'map' ), true ) || ( 'link' === $action && preg_match( '#^https?://#i', $value ) && ! str_starts_with( $value, (string) $this->site['home_url'] ) );
		$extra = ( $blank ? ' target="_blank" rel="noopener"' : '' ) . $track;
		if ( str_contains( $value, '{campo:' ) ) {
			return self::FIELD . $n . '--><a class="' . $class . '" href="' . self::FIELD_URL . $n . '%%"' . $extra . '>' . $inner . '</a>' . self::FIELD_END . $n . '-->';
		}
		$url = self::action_url( $action, $value, (string) $b['message'] );
		return '' !== $url ? '<a class="' . $class . '" href="' . esc_url( $url, array( 'http', 'https', 'tel', 'mailto' ) ) . '"' . $extra . '>' . $inner . '</a>' : '';
	}

	/**
	 * Sin número propio, el de WhatsApp o el teléfono del panel.
	 *
	 * @param array<string, mixed> $b
	 * @param array<string, mixed> $profile
	 */
	public static function fallback( array $b, array $profile ): string {
		if ( '' !== $b['value'] ) {
			return (string) $b['value'];
		}
		return match ( $b['action'] ) {
			'whatsapp' => (string) $profile['drawer']['whatsapp']['number'],
			'phone'    => (string) $profile['drawer']['call']['number'],
			default    => '',
		};
	}

	/**
	 * Destino de un botón. {titulo} y {url} quedan codificados: Frontend::finish los cambia en cada
	 * visita por los de la página.
	 */
	public static function action_url( string $action, string $value, string $message ): string {
		if ( '' === $value ) {
			return '';
		}
		switch ( $action ) {
			case 'whatsapp':
				// Sin número («consultar», vacío) no hay botón: el enlace abriría WhatsApp sin destinatario.
				return '' !== \ImaginaMenu\Model\Normalizer::phone( $value ) ? Renderer::whatsapp_url( $value, $message ) : '';
			case 'phone':
				$number = \ImaginaMenu\Model\Normalizer::phone( $value );
				return '' !== $number ? 'tel:' . $number : '';
			case 'email':
				$email = sanitize_email( $value );
				return '' !== $email ? 'mailto:' . $email . ( '' !== $message ? '?subject=' . rawurlencode( $message ) : '' ) : '';
			case 'map':
				return self::map_url( $value );
		}
		$marks = array(
			'{titulo}' => Renderer::PAGE_TITLE_TOKEN,
			'{url}'    => Renderer::PAGE_URL_TOKEN,
		);
		return SourceResolver::absolute( strtr( $value, $marks ) );
	}

	/** Cómo llegar: el enlace propio o la búsqueda de la dirección (abre la aplicación de mapas del celular). */
	public static function map_url( string $place ): string {
		if ( preg_match( '#^https?://#i', $place ) ) {
			return $place;
		}
		return '' !== trim( $place ) ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( trim( $place ) ) : '';
	}

	/** Cabecera de un servicio o proyecto: volver, nombre, buscar, compartir y menú. */
	private function action_head(): string {
		$ab   = $this->profile['action_bar'];
		$btn  = static fn( string $tag, string $attrs, string $svg ) => '<' . $tag . ' class="imm-ph-btn"' . $attrs . '>' . $svg . '</' . $tag . '>';
		$html = '<div class="imm-ph' . ( 'solid' === $ab['header'] ? ' imm-solid' : '' ) . '" data-imm-ph' . ( 'solid' === $ab['header'] ? '="solid"' : '' ) . ' role="navigation" aria-label="' . esc_attr( $this->s( 'Barra superior' ) ) . '">'
			. $btn( 'a', ' href="' . Renderer::P_BACK . '" data-imm-back aria-label="' . esc_attr( $this->s( 'Volver' ) ) . '"', $this->icons->inline( 'arrow-left' ) )
			. '<span class="imm-ph-t">' . ( $ab['title'] ? Renderer::P_TITLE : '' ) . '</span>'
			. $btn( 'button', ' type="button" popovertarget="imm-search" data-imm-search aria-label="' . esc_attr( $this->s( 'Buscar' ) ) . '"', $this->icons->inline( 'search' ) );
		if ( $ab['share'] ) {
			$html .= $btn( 'button', ' type="button" data-imm-share hidden aria-label="' . esc_attr( $this->s( 'Compartir' ) ) . '"', $this->icons->inline( 'share-2' ) );
		}
		if ( $this->profile['drawer']['enabled'] ) {
			$html .= $btn( 'button', ' type="button" popovertarget="imm-drawer" aria-controls="imm-drawer" aria-expanded="false" aria-label="' . esc_attr( $this->s( 'Abrir menú' ) ) . '" data-imm-open', $this->icons->inline( $this->profile['trigger']['icon'] ) );
		}
		return $html . '</div>';
	}

	// ── Secciones a un toque ────────────────────────────────────────────────────────────────────

	/** Envoltorio y «Todo»; las secciones de cada página salen del mapa compilado (Frontend\Sections). */
	private function sections(): string {
		$l    = $this->profile['sections'];
		$html = '<div class="' . esc_attr( 'imm-lst imm-secs imm-lst--' . str_replace( '_', '-', $l['style'] ) . ( 'md' !== $l['size'] ? ' imm-lst--' . $l['size'] : '' ) ) . '"><nav class="imm-sub" aria-label="' . esc_attr( $this->s( 'Secciones' ) ) . '">';
		if ( $l['all'] ) {
			$img   = 'chips' === $l['style'] ? '' : '<span class="imm-sub-img" aria-hidden="true">' . $this->icons->inline( 'layout-grid' ) . '</span>';
			$html .= Renderer::L_ALL_ON . '<a class="imm-sub-i imm-sub-all" href="' . Renderer::L_ALL_URL . '"' . Renderer::L_ALL_CUR . '>' . $img . '<span class="imm-sub-t">' . esc_html( $this->s( 'Todo' ) ) . '</span></a>' . Renderer::L_ALL_OFF;
		}
		return $html . Renderer::L_SUBS . '</nav></div>';
	}

	// ── Directorios ─────────────────────────────────────────────────────────────────────────────

	/** @param array<string, mixed> $dir */
	private function directory( array $dir ): string {
		$top = $dir['search'] ? '<button type="button" class="imm-cat-s" popovertarget="imm-search" data-imm-search>' . $this->icons->inline( 'search' ) . '<span>' . esc_html( $this->profile['search']['placeholder'] ) . '</span></button>' : '';
		return '<div data-imm-catalog>' . $top . '<div class="imm-cat imm-cat--' . esc_attr( $dir['layout'] ) . '" role="group" aria-label="' . esc_attr( '' !== $dir['title'] ? $dir['title'] : $this->s( 'Secciones' ) ) . '">' . Renderer::C_BODY . '</div></div>'
			. Renderer::C_ALL_ON . esc_html( $this->s( 'Ver todo' ) ) . Renderer::C_ALL_OFF . Renderer::C_CHEV_ON . $this->icons->inline( 'chevron-right' ) . Renderer::C_CHEV_OFF;
	}

	// ── Sedes ───────────────────────────────────────────────────────────────────────────────────

	/**
	 * Sedes en el panel: dirección, horario y botones de cómo llegar, llamar y WhatsApp. El horario se
	 * lee sin JS; con JS (hours.js, al abrir el panel) dice además si está abierta ahora.
	 */
	public function places( int $offset ): string {
		$p = $this->profile['drawer']['places'];
		if ( ! $p['enabled'] ) {
			return '';
		}
		$list = '';
		foreach ( $p['items'] as $place ) {
			$list .= $this->place( $place, $offset, count( $p['items'] ) > 2 );
		}
		if ( '' === $list ) {
			return '';
		}
		return '<section class="imm-blk imm-pl"' . ( '' !== $p['title'] ? ' aria-label="' . esc_attr( $p['title'] ) . '"><p><small>' . esc_html( $p['title'] ) . '</small></p>' : '>' ) . $list . '</section>';
	}

	/** @param array<string, mixed> $place */
	private function place( array $place, int $offset, bool $folded ): string {
		$links = '';
		$map   = self::map_url( '' !== $place['map'] ? $place['map'] : $place['address'] );
		foreach ( array(
			array( $map, 'map-pin', $this->s( 'Cómo llegar' ), true ),
			array( '' !== $place['phone'] ? 'tel:' . $place['phone'] : '', 'phone', $this->s( 'Llamar' ), false ),
			array( '' !== $place['whatsapp'] ? Renderer::whatsapp_url( $place['whatsapp'], '' ) : '', 'si-whatsapp', 'WhatsApp', true ),
		) as list( $url, $icon, $label, $blank ) ) {
			if ( '' !== $url ) {
				$links .= '<a href="' . esc_url( $url, array( 'http', 'https', 'tel' ) ) . '"' . ( $blank ? ' target="_blank" rel="noopener"' : '' ) . '>' . $this->icons->use( $icon ) . esc_html( $label ) . '</a>';
			}
		}
		$hours = Hours::lines( $place['hours'], fn( string $t ): string => $this->s( $t ) );
		if ( '' === $place['name'] && '' === $place['address'] && '' === $links ) {
			return '';
		}
		$name  = '' !== $place['name'] ? $place['name'] : $place['address'];
		$texts = implode( '|', array_map( fn( string $t ): string => $this->s( $t ), array_merge( array( 'Abierto ahora', 'cierra a las %s', 'Cerrado', 'abre %1$s a las %2$s', 'hoy', 'mañana' ), Hours::DAYS ) ) );
		$state = $hours ? '<br><small hidden data-imm-hours="' . esc_attr( Hours::attr( $place['hours'], $offset ) ) . '" data-t="' . esc_attr( $texts ) . '"></small>' : '';
		$body  = ( '' !== $place['address'] && '' !== $place['name'] ? '<p>' . esc_html( $place['address'] ) . '</p>' : '' )
			. ( $hours ? '<p class="imm-pl-hr">' . implode( '<br>', array_map( 'esc_html', $hours ) ) . '</p>' : '' )
			. ( '' !== $links ? '<p class="imm-acl">' . $links . '</p>' : '' );
		$head  = '<strong>' . esc_html( $name ) . '</strong>' . $state;
		return $folded
			? '<details class="imm-pl-i"><summary>' . $head . '</summary>' . $body . '</details>'
			: '<div class="imm-pl-i"><p>' . $head . '</p>' . $body . '</div>';
	}
}
