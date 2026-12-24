<?php
/**
 * Solo para las pruebas (mu-plugin): ?sin_menu=1 muestra la misma página sin Imagina Menu, para
 * comparar cuánto pesa. Con el visitante nunca se instala.
 */
if ( isset( $_GET['sin_menu'] ) && ! defined( 'IMM_DISABLE' ) ) {
	define( 'IMM_DISABLE', true );
}
