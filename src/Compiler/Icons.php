<?php
declare(strict_types=1);

namespace ImaginaMenu\Compiler;

defined( 'ABSPATH' ) || exit;

use ImaginaMenu\Repository\IconRepository;

/**
 * Iconos del menú. Al renderizar se registran los usados y al final se genera un sprite SVG con
 * solo esos símbolos (se incrusta una vez en la página: cero peticiones).
 *
 * Nombres: los de Lucide ("shopping-cart"), los de marca con prefijo "si-" ("si-whatsapp"), los propios
 * del sitio ("own-…") y los emojis ("emoji-1f525").
 */
final class Icons {

	/** @var array{lucide: array<string, string>, brands: array<string, string>}|null */
	private static ?array $library = null;

	/** @var array<string, true> */
	private array $used = array();

	public function use( string $name, string $class = 'imm-i' ): string {
		$name = $this->resolve( $name );
		if ( '' === $name ) {
			return '';
		}
		$this->used[ $name ] = true;
		return '<svg class="' . esc_attr( $class ) . '" aria-hidden="true"><use href="#imm-i-' . esc_attr( $name ) . '"/></svg>';
	}

	/**
	 * Icono con su dibujo dentro (sin <use>): para lo que se ve en el primer pintado, antes de que
	 * llegue el sprite del final del <body> (barra superior).
	 */
	public function inline( string $name, string $class = 'imm-i' ): string {
		$name = $this->resolve( $name );
		if ( '' === $name ) {
			return '';
		}
		list( $attrs, $body ) = self::shape( $name );
		return '<svg class="' . esc_attr( $class ) . '" aria-hidden="true" ' . $attrs . '>' . $body . '</svg>';
	}

	public function exists( string $name ): bool {
		return '' !== $this->resolve( $name );
	}

	public function sprite(): string {
		if ( ! $this->used ) {
			return '';
		}
		$symbols = '';
		foreach ( array_keys( $this->used ) as $name ) {
			list( $attrs, $body ) = self::shape( (string) $name );
			$symbols             .= '<symbol id="imm-i-' . $name . '" ' . $attrs . '>' . $body . '</symbol>';
		}
		// Los atributos de trazo van en cada <symbol>: el contenido clonado por <use> hereda del
		// <svg> que lo usa, no del sprite.
		return '<svg class="imm-sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden">' . $symbols . '</svg>';
	}

	/** @return list<string> */
	public function used(): array {
		return array_keys( $this->used );
	}

	private function resolve( string $name ): string {
		$name = strtolower( trim( $name ) );
		return '' !== $name && null !== self::shape( $name ) ? $name : '';
	}

	/**
	 * Atributos del <svg> o <symbol> y su dibujo. Cuatro orígenes: Lucide (trazo), marcas («si-»), los
	 * propios del sitio («own-») y emojis («emoji-1f525», los códigos del carácter).
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private static function shape( string $name ): ?array {
		$lib = self::library();
		if ( str_starts_with( $name, 'si-' ) ) {
			$body = $lib['brands'][ substr( $name, 3 ) ] ?? '';
			return '' !== $body ? array( 'viewBox="0 0 24 24" fill="currentColor" stroke="none"', $body ) : null;
		}
		if ( str_starts_with( $name, 'own-' ) ) {
			$own = IconRepository::all()[ substr( $name, 4 ) ] ?? null;
			return $own ? array( 'viewBox="' . esc_attr( $own['vb'] ) . '" stroke="none"', $own['body'] ) : null;
		}
		if ( str_starts_with( $name, 'emoji-' ) ) {
			$text = self::emoji( substr( $name, 6 ) );
			return '' !== $text ? array( 'viewBox="0 0 24 24"', '<text x="12" y="19.5" font-size="20" text-anchor="middle" stroke="none" fill="currentColor">' . $text . '</text>' ) : null;
		}
		$body = $lib['lucide'][ $name ] ?? '';
		return '' !== $body ? array( 'viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"', $body ) : null;
	}

	/** «1f468-200d-1f373» como entidades; vacío si algún código no es de un emoji. */
	private static function emoji( string $codes ): string {
		$out  = '';
		$real = false;
		foreach ( explode( '-', $codes ) as $code ) {
			$n = preg_match( '/^[0-9a-f]{2,5}$/', $code ) ? (int) hexdec( $code ) : 0;
			// Dibujos, y lo que los une: ZWJ, selector de variante, teclas (1️⃣) y banderas.
			$drawing = ( $n >= 0x203c && $n <= 0x3299 ) || ( $n >= 0x1f000 && $n <= 0x1faff ) || 0xa9 === $n || 0xae === $n;
			if ( ! $drawing && ! in_array( $n, array( 0x200d, 0xfe0f, 0x20e3, 0x23, 0x2a ), true ) && ! ( $n >= 0x30 && $n <= 0x39 ) && ! ( $n >= 0xe0020 && $n <= 0xe007f ) ) {
				return '';
			}
			$real = $real || $drawing || 0x20e3 === $n;
			$out .= '&#x' . dechex( $n ) . ';';
		}
		return $real ? $out : '';
	}

	/** @return array{lucide: array<string, string>, brands: array<string, string>} */
	private static function library(): array {
		if ( null === self::$library ) {
			$file          = IMM_DIR . '/icons/icons.json';
			$data          = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			self::$library = array(
				'lucide' => is_array( $data['lucide'] ?? null ) ? $data['lucide'] : array(),
				'brands' => is_array( $data['brands'] ?? null ) ? $data['brands'] : array(),
			);
		}
		return self::$library;
	}
}
