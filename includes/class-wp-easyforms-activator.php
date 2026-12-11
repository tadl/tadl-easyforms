<?php
/**
 * Database installation and upgrades.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Activator {
	const DB_VERSION = '2';

	/**
	 * Install plugin storage.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install();
		$administrator = get_role( 'administrator' );
		if ( $administrator ) {
			$administrator->add_cap( 'manage_easyforms' );
		}
		flush_rewrite_rules();
	}

	/**
	 * Apply schema changes after plugin updates.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( 'wp_easyforms_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * Create or update custom entry tables.
	 *
	 * @return void
	 */
	private static function install() {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'easyforms_entries';
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'unread',
			values_json longtext NOT NULL,
			field_labels_json longtext NULL,
			user_id bigint(20) unsigned DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY form_created_id (form_id,created_at,id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( 'wp_easyforms_db_version', self::DB_VERSION, false );
	}
}
