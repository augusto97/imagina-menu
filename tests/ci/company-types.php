<?php
/**
 * Solo para las pruebas (mu-plugin): los tipos de contenido de un sitio de empresa sin WooCommerce.
 */
add_action(
	'init',
	static function () {
		foreach ( array( 'servicio' => 'Servicios', 'proyecto' => 'Proyectos', 'sede' => 'Sedes' ) as $type => $label ) {
			register_post_type(
				$type,
				array(
					'label'        => $label,
					'public'       => true,
					'has_archive'  => 'proyecto' === $type ? 'proyectos' : false,
					'hierarchical' => 'servicio' === $type,
					'show_in_rest' => true,
					'supports'     => array( 'title', 'editor', 'thumbnail', 'page-attributes', 'excerpt' ),
				)
			);
		}
		register_taxonomy( 'sector', 'proyecto', array( 'label' => 'Sectores', 'public' => true, 'hierarchical' => true, 'show_in_rest' => true ) );
	}
);
