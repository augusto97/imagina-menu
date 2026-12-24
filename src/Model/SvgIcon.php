<?php
declare(strict_types=1);

namespace ImaginaMenu\Model;

defined( 'ABSPATH' ) || exit;

/**
 * Icono propio a partir de un archivo SVG. No se guarda el archivo: se leen sus formas y se vuelven a
 * escribir desde cero con una lista corta de elementos y atributos permitidos. Nada de scripts,
 * enlaces, imágenes, estilos ni referencias externas puede pasar.
 *
 * Con un solo color se pinta con el del menú (como los demás iconos); con varios, conserva los suyos.
 */
final class SvgIcon {

	private const MAX_IN  = 60000;
	private const MAX_OUT = 16000;

	/** Un icono no pasa de esto; sin tope, un archivo pequeño preparado a propósito ocuparía el servidor. */
	private const MAX_NODES   = 2000;
	private const MAX_CLASSES = 8;

	private const SHAPES = array( 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon' );

	private const NUM = '/^-?(\d+\.?\d*|\.\d+)(e-?\d+)?(px)?$/i';

	/** Atributo => forma válida de su valor. */
	private const ATTRS = array(
		'd'                 => '/^[\sMmLlHhVvCcSsQqTtAaZz0-9eE+\-.,]+$/',
		'points'            => '/^[\s0-9eE+\-.,]+$/',
		'cx'                => self::NUM,
		'cy'                => self::NUM,
		'r'                 => self::NUM,
		'rx'                => self::NUM,
		'ry'                => self::NUM,
		'x'                 => self::NUM,
		'y'                 => self::NUM,
		'x1'                => self::NUM,
		'y1'                => self::NUM,
		'x2'                => self::NUM,
		'y2'                => self::NUM,
		'width'             => self::NUM,
		'height'            => self::NUM,
		'transform'         => '/^((matrix|translate|scale|rotate|skewX|skewY)\([0-9eE+\-.,\s]+\)[\s,]*)+$/',
		'stroke-width'      => self::NUM,
		'stroke-linecap'    => '/^(butt|round|square)$/',
		'stroke-linejoin'   => '/^(miter|round|bevel)$/',
		'stroke-miterlimit' => self::NUM,
		'stroke-dasharray'  => '/^[\s0-9.,]+$/',
		'fill-rule'         => '/^(evenodd|nonzero)$/',
		'opacity'           => self::NUM,
		'fill-opacity'      => self::NUM,
		'stroke-opacity'    => self::NUM,
	);

	/** @var array<string, array<string, string>> Clases de <style> (Illustrator exporta así los colores). */
	private array $classes = array();

	/** @var array<string, true> */
	private array $colors = array();

	private bool $shapes = false;

	private int $nodes = 0;

	/**
	 * @return array{vb: string, body: string, mono: bool}|null
	 */
	public static function clean( string $svg ): ?array {
		$svg = trim( $svg );
		// Solo UTF-8: en otra codificación, los filtros de abajo no verían lo que el lector sí entiende.
		if ( '' === $svg || strlen( $svg ) > self::MAX_IN || ! class_exists( \DOMDocument::class ) || ! mb_check_encoding( $svg, 'UTF-8' ) || str_contains( $svg, "\0" ) || false !== stripos( $svg, '<!ENTITY' ) ) {
			return null;
		}
		$svg = (string) preg_replace( '/^(?:\xEF\xBB\xBF)?\s*<\?xml[^>]*\?>/i', '', $svg ); // Sin la línea que dice otra codificación.
		// El DOCTYPE de Illustrator apunta a una dirección de Internet: fuera antes de leerlo.
		$svg  = (string) preg_replace( '/<!DOCTYPE[^>]*>/i', '', $svg );
		$dom  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$ok   = $dom->loadXML( $svg, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$root = $ok && null === $dom->doctype ? $dom->documentElement : null;
		if ( ! $root || 'svg' !== strtolower( $root->localName ) ) {
			return null;
		}
		return ( new self() )->read( $root );
	}

	/** @return array{vb: string, body: string, mono: bool}|null */
	private function read( \DOMElement $root ): ?array {
		$box = array_map( 'floatval', (array) preg_split( '/[\s,]+/', trim( $root->getAttribute( 'viewBox' ) ) ) );
		if ( 4 !== count( $box ) || $box[2] <= 0 || $box[3] <= 0 ) {
			$box = array( 0.0, 0.0, (float) $root->getAttribute( 'width' ), (float) $root->getAttribute( 'height' ) );
			if ( $box[2] <= 0 || $box[3] <= 0 ) {
				return null;
			}
		}
		foreach ( $root->getElementsByTagName( 'style' ) as $style ) {
			$this->read_classes( $style->textContent );
		}
		// Primera pasada: qué colores usa. Con uno solo, el icono toma el color del menú.
		$this->node( $root, false );
		if ( ! $this->shapes || $this->nodes > self::MAX_NODES ) {
			return null;
		}
		$mono = count( $this->colors ) < 2;
		$body = $this->node( $root, $mono );
		if ( strlen( $body ) > self::MAX_OUT ) {
			return null;
		}
		return array(
			'vb'   => implode( ' ', array_map( static fn( float $n ): string => rtrim( rtrim( number_format( $n, 3, '.', '' ), '0' ), '.' ), $box ) ),
			'body' => $body,
			'mono' => $mono,
		);
	}

	private function read_classes( string $css ): void {
		$css = (string) preg_replace( array( '~/\*.*?\*/~s', '/@import[^;]*;/i' ), '', $css );
		if ( ! preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER ) ) {
			return;
		}
		foreach ( array_slice( $rules, 0, 200 ) as $rule ) {
			foreach ( explode( ',', $rule[1] ) as $selector ) {
				if ( preg_match( '/^\s*\.([\w-]+)\s*$/', $selector, $m ) ) {
					$this->classes[ $m[1] ] = array_merge( $this->classes[ $m[1] ] ?? array(), self::declarations( $rule[2] ) );
				}
			}
		}
	}

	/** @return array<string, string> */
	private static function declarations( string $css ): array {
		$out = array();
		foreach ( explode( ';', $css ) as $line ) {
			$parts = explode( ':', $line, 2 );
			$name  = strtolower( trim( $parts[0] ) );
			if ( 2 === count( $parts ) && ( isset( self::ATTRS[ $name ] ) || in_array( $name, array( 'fill', 'stroke', 'display', 'visibility' ), true ) ) ) {
				$out[ $name ] = trim( $parts[1] );
			}
		}
		return $out;
	}

	/** Vuelve a escribir un nodo y sus hijos: solo formas y grupos. */
	private function node( \DOMElement $el, bool $mono, int $depth = 0 ): string {
		$name = strtolower( $el->localName );
		$top  = 0 === $depth;
		if ( ++$this->nodes > 2 * self::MAX_NODES || $depth > 12 || ( ! $top && 'g' !== $name && ! in_array( $name, self::SHAPES, true ) ) ) {
			return ''; // defs, mask, use, image, text, script…
		}
		$shape = ! $top && 'g' !== $name;
		$attrs = $this->attrs( $el, $mono, $top, $shape );
		if ( null === $attrs ) {
			return ''; // Oculto (display: none).
		}
		if ( $shape ) {
			$this->shapes = true;
			return '<' . $name . $attrs . '/>';
		}
		$body = '';
		foreach ( $el->childNodes as $child ) {
			if ( $child instanceof \DOMElement ) {
				$body .= $this->node( $child, $mono, $depth + 1 );
			}
		}
		return '' === $body ? '' : ( '' === $attrs ? $body : '<g' . $attrs . '>' . $body . '</g>' );
	}

	private function attrs( \DOMElement $el, bool $mono, bool $top, bool $shape ): ?string {
		$raw = array();
		foreach ( $el->attributes ?? array() as $attr ) {
			$raw[ strtolower( $attr->nodeName ) ] = trim( (string) $attr->nodeValue );
		}
		// Orden de CSS: atributos, clases y, al final, style.
		foreach ( (array) preg_split( '/\s+/', $raw['class'] ?? '', self::MAX_CLASSES ) as $class ) {
			$raw = array_merge( $raw, $this->classes[ (string) $class ] ?? array() );
		}
		$raw = array_merge( $raw, self::declarations( $raw['style'] ?? '' ) );
		if ( 'none' === ( $raw['display'] ?? '' ) || 'hidden' === ( $raw['visibility'] ?? '' ) ) {
			return null;
		}
		$out = '';
		foreach ( self::ATTRS as $key => $pattern ) {
			// El tamaño del <svg> no es el de una forma.
			if ( isset( $raw[ $key ] ) && '' !== $raw[ $key ] && ! ( $top && in_array( $key, array( 'width', 'height', 'x', 'y' ), true ) ) && 1 === preg_match( $pattern, $raw[ $key ] ) ) {
				$out .= ' ' . $key . '="' . esc_attr( $raw[ $key ] ) . '"';
			}
		}
		foreach ( array( 'fill', 'stroke' ) as $key ) {
			$value = isset( $raw[ $key ] ) ? self::paint( $raw[ $key ] ) : null;
			if ( null === $value ) {
				if ( $top && 'fill' === $key ) {
					$out .= ' fill="currentColor"'; // Sin color: el del menú, no negro.
				}
				continue;
			}
			if ( '' !== $value && 'none' !== $value && 'currentColor' !== $value ) {
				if ( $shape || 'stroke' === $key || ! $top ) {
					$this->colors[ $value ] = true;
				}
				$value = $mono ? 'currentColor' : $value;
			}
			$out .= ' ' . $key . '="' . esc_attr( '' === $value ? 'currentColor' : $value ) . '"';
		}
		return $out;
	}

	/** Color permitido: hexadecimal, rgb() o nombre; los degradados y las tramas pasan al color del menú. */
	private static function paint( string $value ): ?string {
		$value = strtolower( trim( $value ) );
		if ( '' === $value || 'inherit' === $value ) {
			return null;
		}
		if ( 'none' === $value || 'transparent' === $value ) {
			return 'none';
		}
		if ( 'currentcolor' === $value ) {
			return 'currentColor';
		}
		if ( preg_match( '/^#[0-9a-f]{3}$/', $value ) ) {
			return '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
		}
		return preg_match( '/^(#[0-9a-f]{6}([0-9a-f]{2})?|rgba?\([0-9.,%\s\/]+\)|[a-z]{3,20})$/', $value ) ? $value : '';
	}
}
