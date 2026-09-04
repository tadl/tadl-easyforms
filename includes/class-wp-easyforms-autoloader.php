<?php
/**
 * Lightweight class loader for plugin classes.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Autoloader {
	/**
	 * Register the class loader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Load plugin classes from the includes directory.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( 0 !== strpos( $class_name, 'WP_EasyForms_' ) ) {
			return;
		}

		$filename = 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		$path     = WP_EASYFORMS_DIR . 'includes/' . $filename;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
