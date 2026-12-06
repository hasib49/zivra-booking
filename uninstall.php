<?php
/**
 * Runs when the plugin is deleted (not when it is turned off).
 * Bookings are kept unless the site owner adds this to wp-config.php:
 *   define( 'ZB_DELETE_DATA_ON_UNINSTALL', true );
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( defined( 'ZB_DELETE_DATA_ON_UNINSTALL' ) && ZB_DELETE_DATA_ON_UNINSTALL ) {
	global $wpdb;
	foreach ( array( 'bookings', 'services', 'staff' ) as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'zb_' . $t ); // phpcs:ignore
	}
	delete_option( 'zb_settings' );
	delete_option( 'zb_db_version' );
	delete_option( 'zb_mail_log' );
	delete_option( 'zb_last_cron' );
	remove_role( 'zb_clinic_staff' );
}
wp_clear_scheduled_hook( 'zb_tick' );
