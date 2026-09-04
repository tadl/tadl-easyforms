<?php
/**
 * Remove role capabilities while intentionally retaining forms and entries.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wp_roles;

if ( $wp_roles instanceof WP_Roles ) {
	foreach ( array_keys( $wp_roles->roles ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role ) {
			$role->remove_cap( 'manage_easyforms' );
		}
	}
}
