<?php
// Servidor de PHP para las pruebas (php -S host:puerto -t RUTA router.php): los archivos se sirven tal
// cual y lo demás lo resuelve WordPress, como en Apache. Con -d zlib.output_compression=1, el texto
// (HTML, CSS, JS) viaja comprimido como en cualquier hosting: sin eso los tiempos no se parecen a nada.
$root = $_SERVER['DOCUMENT_ROOT'];
if ( 'https' === ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) {
	$_SERVER['HTTPS'] = 'on'; // Viene de tests/ci/h2.mjs.
}
$path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$file = $root . rawurldecode( $path );
if ( is_dir( $file ) && is_file( rtrim( $file, '/' ) . '/index.php' ) && '/' !== $path ) {
	if ( ! str_ends_with( $path, '/' ) ) {
		header( 'Location: ' . $path . '/' );
		exit;
	}
	$path .= 'index.php';
	$file  = rtrim( $file, '/' ) . '/index.php';
} elseif ( is_file( $file ) && ! str_ends_with( $file, '.php' ) ) {
	$text = array( 'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript', 'svg' => 'image/svg+xml', 'json' => 'application/json', 'txt' => 'text/plain', 'html' => 'text/html' );
	$type = $text[ strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ] ?? '';
	if ( '' === $type ) {
		// Imágenes y fuentes: ya vienen comprimidas.
		ini_set( 'zlib.output_compression', '0' );
		header( 'Content-Length: ' . filesize( $file ) );
	}
	header( 'Content-Type: ' . ( $type ? $type . '; charset=utf-8' : ( mime_content_type( $file ) ?: 'application/octet-stream' ) ) );
	header( 'Cache-Control: max-age=31536000' );
	readfile( $file );
	return true;
}
if ( '/' === $path || ! is_file( $file ) ) {
	$path = '/index.php';
	$file = $root . $path;
}
$_SERVER['SCRIPT_NAME'] = $path;
$_SERVER['PHP_SELF']    = $path;
chdir( dirname( $file ) );
require $file;
