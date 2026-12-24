<?php
/**
 * Desinstalación de Imagina Menu. Solo borra los datos si el usuario lo pidió en Ajustes → Avanzado.
 *
 * @package ImaginaMenu
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

define( 'IMM_DIR', __DIR__ );
spl_autoload_register(
	function ( $class_name ) {
		$prefix = 'ImaginaMenu\\';
		if ( 0 === strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_file( $file ) ) {
				require_once $file;
			}
		}
	}
);

// Multisitio: cada sitio tiene sus datos y decidió por su cuenta si se borran.
$imm_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( 0 );
foreach ( $imm_sites as $imm_site ) {
	if ( $imm_site ) {
		switch_to_blog( (int) $imm_site );
	}
	$imm_settings = get_option( 'imm_settings', array() );
	if ( is_array( $imm_settings ) && ! empty( $imm_settings['delete_on_uninstall'] ) ) {
		\ImaginaMenu\Core\Installer::uninstall();
	} else {
		// Se conserva todo; solo se borran los archivos compilados (el frontend ya no los usa).
		foreach ( (array) glob( \ImaginaMenu\Compiler\Storage::config_dir() . '/config*.php' ) as $imm_file ) {
			if ( is_string( $imm_file ) ) {
				wp_delete_file( $imm_file );
			}
		}
	}
	if ( $imm_site ) {
		restore_current_blog();
	}
}
