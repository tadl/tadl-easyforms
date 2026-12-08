<?php
/**
 * Plugin Name:       TADL EasyForms
 * Description:       Secure drag-and-drop forms with stored entries, conditional fields, and routed notifications.
 * Version:           0.3.2
 * Update URI:        https://wordpress.tools.tadl.org/plugins/tadl-easyforms
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  tadl-site-versions
 * Author:            Traverse Area District Library
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-easyforms
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WP_EASYFORMS_VERSION', '0.3.2' );
define( 'WP_EASYFORMS_FILE', __FILE__ );
define( 'WP_EASYFORMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_EASYFORMS_URL', plugin_dir_url( __FILE__ ) );

( require WP_EASYFORMS_DIR . 'includes/tadl-plugin-updates.php' )( __FILE__ );

require_once WP_EASYFORMS_DIR . 'includes/class-wp-easyforms-autoloader.php';

WP_EasyForms_Autoloader::register();

register_activation_hook( __FILE__, array( 'WP_EasyForms_Activator', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		WP_EasyForms_Plugin::instance()->boot();
	}
);
